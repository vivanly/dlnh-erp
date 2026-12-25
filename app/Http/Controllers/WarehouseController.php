<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\ProductionFinishedBatch;
use App\Models\ProductionMakeupPlan;
use App\Models\ProductionMakeupPlanDemand;
use App\Models\ProductionMaterialLot;
use App\Models\ProductionOrder;
use App\Models\ProductionOrderBatchAllocation;
use App\Models\PurchaseOrder;
use App\Models\SalesOrderLotAllocation;
use App\Models\SupplierBatch;
use App\Models\WarehouseStockIssue;
use App\Models\ProductionStockReceipt;
use App\Services\InventoryLedger;
use App\Services\SalesOrderPlanner;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class WarehouseController extends Controller
{
    private function ensureWarehouseAccess(): void
    {
        abort_unless($this->canManageWarehouse(), 403);
    }

    private function canManageWarehouse(): bool
    {
        $user = auth()->user();

        return $user && (
            (method_exists($user, 'isWarehouseDepartment') && $user->isWarehouseDepartment()) ||
            (method_exists($user, 'isWarehouseManager') && $user->isWarehouseManager()) ||
            (method_exists($user, 'isITDepartment') && $user->isITDepartment())
        );
    }

    private function ensureWarehouseViewAccess(): void
    {
        abort_unless(auth()->check(), 403);
    }

    public function printStockIssue(WarehouseStockIssue $issue)
    {
        $this->ensureWarehouseViewAccess();
        $issue->load(['items', 'issuer']);

        return view('warehouse.stock-issue-print', compact('issue'));
    }

    public function stockIssues()
    {
        $this->ensureWarehouseViewAccess();
        $issues = WarehouseStockIssue::with('issuer')->latest('id')->paginate(20);

        return view('warehouse.stock-issues', compact('issues'));
    }

    public function productionStockReceipts()
    {
        $this->ensureWarehouseViewAccess();
        $receipts = ProductionStockReceipt::with('receiver')->latest('id')->paginate(20);

        return view('warehouse.production-stock-receipts', compact('receipts'));
    }

    public function printProductionStockReceipt(ProductionStockReceipt $receipt)
    {
        $this->ensureWarehouseViewAccess();
        $receipt->load('receiver');

        return view('warehouse.production-stock-receipt-print', compact('receipt'));
    }

    public function purchaseOrders(Request $request)
    {
        $this->ensureWarehouseViewAccess();

        $purchaseOrders = PurchaseOrder::with([
            'supplier',
            'user',
            'items.product',
            'items.goodsReceiptItems.goodsReceipt.receiver',
            'items.materialLots.supplierReturns',
            'items.materialMovements',
        ])
            ->whereIn('status', ['approved', 'delivered'])
            ->when($request->filled('search'), function ($query) use ($request) {
                $search = trim($request->input('search'));
                $query->where(function ($subQuery) use ($search) {
                    $subQuery->where('po_number', 'like', "%{$search}%")
                        ->orWhereHas('supplier', function ($supplierQuery) use ($search) {
                            $supplierQuery->where('name', 'like', "%{$search}%");
                        })
                        ->orWhereHas('goodsReceipts', function ($receiptQuery) use ($search) {
                            $receiptQuery->where('receipt_code', 'like', "%{$search}%");
                        });
                });
            })
            ->latest()
            ->paginate($this->perPage($request))
            ->withQueryString();

        $purchaseOrders->getCollection()->each(function (PurchaseOrder $order) {
            $order->setAttribute('workflow_state', app(\App\Services\PurchaseOrderWorkflow::class)->snapshot($order));
        });

        $canManageWarehouse = $this->canManageWarehouse();

        return view('warehouse.purchase-orders', compact('purchaseOrders', 'canManageWarehouse'));
    }

    public function markPurchaseOrderDelivered(PurchaseOrder $purchaseOrder)
    {
        $this->ensureWarehouseAccess();

        try {
            DB::transaction(function () use ($purchaseOrder) {
                $order = PurchaseOrder::whereKey($purchaseOrder->id)->lockForUpdate()->firstOrFail();
                if ($order->status !== 'approved') {
                    throw new DomainException('Chỉ đơn đã duyệt và đang chờ giao mới có thể xác nhận hàng đến.');
                }
                $order->update([
                    'status' => 'delivered',
                    'warehouse_confirmed_at' => now(),
                ]);
            });
        } catch (DomainException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()->with('success', 'Đã xác nhận hàng đến công ty. Có thể lập phiếu nhập kho tạm cho đơn này.');
    }

    public function salesOrderStockChecks(Request $request)
    {
        $this->ensureWarehouseViewAccess();

        $orders = Order::with(['customer', 'items.product'])
            ->where('status', 'pending_warehouse_check')
            ->whereNotNull('sales_approved_at')
            ->when($request->filled('search'), function ($query) use ($request) {
                $search = trim($request->input('search'));
                $query->where(function ($subQuery) use ($search) {
                    $subQuery->where('order_code', 'like', "%{$search}%")
                        ->orWhereHas('customer', fn ($customerQuery) => $customerQuery->where('name', 'like', "%{$search}%"))
                        ->orWhereHas('items.product', fn ($productQuery) => $productQuery->where('name', 'like', "%{$search}%"));
                });
            })
            ->orderBy('delivery_date')
            ->orderBy('id')
            ->paginate($this->perPage($request))
            ->withQueryString();

        $orders->getCollection()->each(function (Order $order) {
            foreach ($order->items as $item) {
                if ($order->isMixOrder() && $item->line_type === 'DLT') {
                    continue;
                }
                $lots = $this->availableSalesLots($order, $item);
                $remainingToSuggest = max(
                    0,
                    (float) $item->quantity
                        - (float) $item->actual_quantity
                        - (float) $item->warehouse_stock_confirmed_quantity,
                );
                foreach ($lots as &$lot) {
                    $lot['suggested_quantity'] = min($remainingToSuggest, $lot['available_quantity']);
                    $remainingToSuggest -= $lot['suggested_quantity'];
                }
                unset($lot);
                $item->setAttribute('stock_check_lots', $lots);
                $item->setAttribute('stock_check_available', collect($lots)->sum('available_quantity'));
                $remainingNeed = max(
                    0,
                    (float) $item->quantity - (float) $item->actual_quantity - (float) $item->warehouse_stock_confirmed_quantity,
                );
                $earlierNeed = $this->earlierBackorderNeed($order, $item);
                $item->setAttribute('priority_override_required', $earlierNeed > 0.0001
                    && (float) $item->stock_check_available + 0.0001 < $remainingNeed + $earlierNeed);
                $item->setAttribute('earlier_backorder_need', $earlierNeed);
            }
        });

        $canManageWarehouse = $this->canManageWarehouse();

        return view('warehouse.sales-order-stock-checks', compact('orders', 'canManageWarehouse'));
    }

    public function confirmSalesOrderStockCheck(Request $request, Order $order)
    {
        $this->ensureWarehouseAccess();
        $validated = $request->validate([
            'confirmed_quantities' => ['required', 'array'],
            'confirmed_quantities.*' => ['required', 'numeric', 'min:0'],
            'lot_quantities' => ['nullable', 'array'],
            'lot_quantities.*' => ['nullable', 'array'],
            'lot_quantities.*.*' => ['nullable', 'array'],
            'lot_quantities.*.*.*' => ['nullable', 'numeric', 'min:0'],
            'fefo_override_reasons' => ['nullable', 'array'],
            'fefo_override_reasons.*' => ['nullable', 'string', 'max:1000'],
            'order_priority_override_reasons' => ['nullable', 'array'],
            'order_priority_override_reasons.*' => ['nullable', 'string', 'max:1000'],
        ]);

        try {
            DB::transaction(function () use ($order, $validated) {
                $lockedOrder = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
                if ($lockedOrder->status !== 'pending_warehouse_check' || ! $lockedOrder->sales_approved_at) {
                    throw new DomainException('Đơn hàng chưa được Giám đốc Kinh doanh duyệt hoặc không còn chờ Kho xác nhận tồn.');
                }

                $items = $lockedOrder->items()->get();
                if ($lockedOrder->isMixOrder()) {
                    $items = $items->reject(fn (OrderItem $item) => $item->line_type === 'DLT');
                }
                $submittedItemIds = array_map('intval', array_keys($validated['confirmed_quantities']));
                $expectedItemIds = $items->modelKeys();
                sort($submittedItemIds);
                sort($expectedItemIds);
                if ($submittedItemIds !== $expectedItemIds) {
                    throw new DomainException('Vui lòng xác nhận số lượng cho tất cả sản phẩm trong đơn.');
                }

                $hasShortage = false;
                foreach ($items as $item) {
                    $lots = $this->availableSalesLots($lockedOrder, $item, true);
                    $availableQuantity = collect($lots)->sum('available_quantity');
                    $selectedQuantities = $validated['lot_quantities'][$item->id] ?? [];
                    $availableLots = collect($lots)->keyBy(fn (array $lot) => $lot['allocation_column'].':'.$lot['id']);
                    $confirmedQuantity = 0.0;
                    $selectedByKey = [];

                    foreach ($selectedQuantities as $allocationColumn => $batchQuantities) {
                        foreach ($batchQuantities as $batchId => $quantity) {
                            $quantity = round((float) $quantity, 4);
                            if ($quantity <= 0) {
                                continue;
                            }

                            $key = $allocationColumn.':'.$batchId;
                            $lot = $availableLots->get($key);
                            if (! $lot) {
                                throw new DomainException("Lô được chọn cho {$item->product->name} không còn khả dụng. Vui lòng tải lại danh sách.");
                            }
                            if (round((float) $lot['available_quantity'] - $quantity, 4) < 0) {
                                throw new DomainException("Số lượng chọn tại lô {$lot['code']} vượt tồn khả dụng ({$lot['available_quantity']}).");
                            }

                            $selectedByKey[$key] = $quantity;
                            $confirmedQuantity += $quantity;
                        }
                    }

                    $confirmedQuantity = round($confirmedQuantity, 4);
                    $submittedTotal = round((float) $validated['confirmed_quantities'][$item->id], 4);
                    if (round($confirmedQuantity - $submittedTotal, 4) !== 0.0) {
                        throw new DomainException("Tổng số lượng chọn theo lô của {$item->product->name} không khớp số lượng xác nhận.");
                    }

                    $alreadyReserved = (float) $item->lotAllocations()
                        ->where('status', 'reserved')
                        ->selectRaw('COALESCE(SUM(reserved_quantity - shipped_quantity), 0) as reserved_quantity')
                        ->value('reserved_quantity');
                    $remainingNeed = max(0, (float) $item->quantity - (float) $item->actual_quantity - $alreadyReserved);
                    if (round($remainingNeed - $confirmedQuantity, 4) < 0) {
                        throw new DomainException("Số lượng Kho xác nhận bổ sung của {$item->product->name} vượt nhu cầu còn thiếu ({$remainingNeed}).");
                    }
                    if (round($availableQuantity - $confirmedQuantity, 4) < 0) {
                        throw new DomainException("Số lượng Kho xác nhận của {$item->product->name} vượt tồn khả dụng ({$availableQuantity}).");
                    }

                    $remainingForFefo = $confirmedQuantity;
                    $overridesFefo = false;
                    foreach ($lots as $lot) {
                        $key = $lot['allocation_column'].':'.$lot['id'];
                        $expectedQuantity = min($remainingForFefo, (float) $lot['available_quantity']);
                        $actualQuantity = (float) ($selectedByKey[$key] ?? 0);
                        if (abs($expectedQuantity - $actualQuantity) > 0.0001) {
                            $overridesFefo = true;
                        }
                        $remainingForFefo -= $expectedQuantity;
                    }

                    $overrideReason = trim((string) ($validated['fefo_override_reasons'][$item->id] ?? ''));
                    if ($overridesFefo && $overrideReason === '') {
                        throw new DomainException("Chọn lô khác gợi ý FEFO cho {$item->product->name} cần ghi rõ lý do.");
                    }
                    $priorityOverrideReason = trim((string) ($validated['order_priority_override_reasons'][$item->id] ?? ''));
                    $earlierNeed = $this->earlierBackorderNeed($lockedOrder, $item);
                    $priorityOverrideRequired = $earlierNeed > 0.0001
                        && $availableQuantity + 0.0001 < $remainingNeed + $earlierNeed;
                    if ($priorityOverrideRequired && $confirmedQuantity > 0.0001 && $priorityOverrideReason === '') {
                        throw new DomainException("Đơn có hạn giao muộn hơn đang cạnh tranh tồn với đơn đến hạn sớm hơn. Ghi lý do ưu tiên {$lockedOrder->order_code} trước.");
                    }

                    foreach ($selectedByKey as $key => $reserveQuantity) {
                        $lot = $availableLots->get($key);
                        SalesOrderLotAllocation::create([
                            'order_item_id' => $item->id,
                            'supplier_batch_id' => $lot['allocation_column'] === 'supplier_batch_id' ? $lot['id'] : null,
                            'production_finished_batch_id' => $lot['allocation_column'] === 'production_finished_batch_id' ? $lot['id'] : null,
                            'reserved_quantity' => $reserveQuantity,
                            'status' => 'reserved',
                            'fefo_override_reason' => $overridesFefo ? $overrideReason : null,
                            'order_priority_override_reason' => $priorityOverrideRequired ? $priorityOverrideReason : null,
                        ]);
                    }
                    $makeupPlanIds = $this->allocateMakeupPlanDemand($item, $confirmedQuantity);

                    $totalConfirmed = $alreadyReserved + $confirmedQuantity;
                    $shortage = round(max(0, (float) $item->quantity - (float) $item->actual_quantity - $totalConfirmed), 4);
                    $hasShortage = $hasShortage || $shortage > 0;
                    $item->update([
                        'warehouse_stock_available_quantity' => $availableQuantity,
                        'warehouse_stock_confirmed_quantity' => $totalConfirmed,
                    ]);
                    foreach ($makeupPlanIds as $makeupPlanId) {
                        ProductionMakeupPlan::find($makeupPlanId)?->refreshCompletionStatus();
                    }
                }

                $lockedOrder->update([
                    'status' => $hasShortage ? 'pending_planning' : 'ready_to_ship',
                    'warehouse_stock_checked_at' => now(),
                    'warehouse_stock_checked_by' => auth()->id(),
                ]);

                if (! $hasShortage) {
                    $lockedOrder->update(['qa_confirmed_at' => now()]);
                }
            });
        } catch (DomainException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }

        return redirect()->route('warehouse.sales-order-stock-checks')->with('success', 'Đã giữ hàng theo lô Kho chọn. Đơn đủ hàng chờ Kho đóng/gửi; đơn thiếu được chuyển sang Kế hoạch.');
    }

    private function availableSalesLots(Order $order, OrderItem $item, bool $lockLots = false): array
    {
        $isHerbalMaterialLine = $order->order_type === 'DL'
            || (in_array($order->order_type, ['DLVTCT', 'DLVT'], true) && $item->product?->classification === 'DL');
        $definitions = $isHerbalMaterialLine
            ? [
                [SupplierBatch::class, 'supplier_batch_id', 'batch_number', 'Lô NCC'],
                [ProductionFinishedBatch::class, 'production_finished_batch_id', 'batch_number', 'Lô nội bộ'],
            ]
            : [
                [ProductionFinishedBatch::class, 'production_finished_batch_id', 'batch_number', 'Lô nội bộ'],
            ];
        $rows = [];

        foreach ($definitions as [$model, $allocationColumn, $codeColumn, $typeLabel]) {
            $batches = $model::query()
                ->where('product_id', $item->product_id)
                ->where('status', 'active')
                ->where('current_quantity', '>', 0)
                ->when($model === SupplierBatch::class, fn ($query) => $query->whereNotNull('coa_file'))
                ->when($model === ProductionFinishedBatch::class, fn ($query) => $query
                    ->where('qc_result', 'passed')
                    ->whereNotNull('qc_test_report_file')
                    ->whereNotNull('qc_approved_at')
                    ->whereNotNull('warehouse_received_at')
                    ->whereNotNull('qa_approved_at'))
                ->where(function ($query) {
                    $query->whereNull('exp_date')->orWhereDate('exp_date', '>=', today());
                })
                ->when($lockLots, fn ($query) => $query->lockForUpdate())
                ->get();

            foreach ($batches as $batch) {
                $salesReservations = (float) SalesOrderLotAllocation::query()
                    ->where($allocationColumn, $batch->id)
                    ->where('status', 'reserved')
                    ->when($lockLots, fn ($query) => $query->lockForUpdate())
                    ->selectRaw('COALESCE(SUM(reserved_quantity - shipped_quantity), 0) as reserved_quantity')
                    ->value('reserved_quantity');
                $productionReservations = $allocationColumn === 'supplier_batch_id'
                    ? (float) ProductionMaterialLot::query()
                        ->where($allocationColumn, $batch->id)
                        ->whereHas('material.productionOrder', fn ($query) => $query->whereIn('status', ['planned', 'materials_assigned', 'released']))
                        ->when($lockLots, fn ($query) => $query->lockForUpdate())
                        ->selectRaw('COALESCE(SUM(allocated_quantity - issued_quantity), 0) as reserved_quantity')
                        ->value('reserved_quantity')
                    : 0.0;
                $available = max(0, (float) $batch->current_quantity - $salesReservations - $productionReservations);
                if ($available <= 0) {
                    continue;
                }

                $rows[] = [
                    'id' => (int) $batch->id,
                    'allocation_column' => $allocationColumn,
                    'type' => $typeLabel,
                    'code' => $batch->{$codeColumn},
                    'exp_date' => $batch->exp_date?->toDateString(),
                    'mfg_date' => $batch->mfg_date?->toDateString(),
                    'receipt_timestamp' => ($batch instanceof ProductionFinishedBatch
                        ? ($batch->warehouse_received_at ?? $batch->created_at)
                        : $batch->created_at)?->getTimestamp() ?? 0,
                    'current_quantity' => (float) $batch->current_quantity,
                    'available_quantity' => $available,
                ];
            }
        }

        usort($rows, function (array $left, array $right) {
            if ($left['exp_date'] === null || $right['exp_date'] === null) {
                if ($left['exp_date'] !== $right['exp_date']) {
                    return $left['exp_date'] === null ? 1 : -1;
                }
            } else {
                $expiryComparison = strcmp($left['exp_date'], $right['exp_date']);
                if ($expiryComparison !== 0) {
                    return $expiryComparison;
                }
            }

            return ($left['receipt_timestamp'] <=> $right['receipt_timestamp'])
                ?: ($left['id'] <=> $right['id']);
        });

        return $rows;
    }

    private function allocateMakeupPlanDemand(OrderItem $item, float $quantity): array
    {
        $remaining = $quantity;
        $planIds = [];
        $demands = ProductionMakeupPlanDemand::query()
            ->where('order_item_id', $item->id)
            ->whereColumn('allocated_quantity', '<', 'planned_quantity')
            ->whereHas('line.plan', fn ($query) => $query->where('status', 'approved'))
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        foreach ($demands as $demand) {
            if ($remaining <= 0.0001) {
                break;
            }

            $toAllocate = min(
                $remaining,
                (float) $demand->planned_quantity - (float) $demand->allocated_quantity,
            );
            if ($toAllocate <= 0.0001) {
                continue;
            }

            $demand->increment('allocated_quantity', $toAllocate);
            $remaining -= $toAllocate;
            $planIds[] = (int) $demand->line()->value('production_makeup_plan_id');
        }

        return array_values(array_unique($planIds));
    }

    private function earlierBackorderNeed(Order $order, OrderItem $item): float
    {
        return (float) OrderItem::query()
            ->where('product_id', $item->product_id)
            ->whereHas('order', fn ($query) => $query
                ->where('status', 'pending_warehouse_check')
                ->whereNotNull('sales_approved_at')
                ->whereDate('delivery_date', '<', $order->delivery_date))
            ->with('lotAllocations')
            ->get()
            ->sum(function (OrderItem $earlierItem) {
                $reserved = $earlierItem->lotAllocations
                    ->where('status', 'reserved')
                    ->sum(fn ($allocation) => max(0, (float) $allocation->reserved_quantity - (float) $allocation->shipped_quantity));

                return max(0, (float) $earlierItem->quantity - (float) $earlierItem->actual_quantity - $reserved);
            });
    }

    public function salesOrders(Request $request)
    {
        $this->ensureWarehouseViewAccess();

        $orders = Order::with(['customer', 'items.product', 'items.lotAllocations.supplierBatch', 'items.lotAllocations.finishedBatch', 'deliveryAssignments'])
            ->awaitingShipment()
            ->when($request->filled('search'), function ($query) use ($request) {
                $search = trim($request->input('search'));
                $query->where(function ($subQuery) use ($search) {
                    $subQuery->where('order_code', 'like', "%{$search}%")
                        ->orWhereHas('customer', function ($customerQuery) use ($search) {
                            $customerQuery->where('name', 'like', "%{$search}%");
                        })
                        ->orWhereHas('items.lotAllocations.supplierBatch', function ($lotQuery) use ($search) {
                            $lotQuery->where('batch_number', 'like', "%{$search}%");
                        })
                        ->orWhereHas('items.lotAllocations.finishedBatch', function ($lotQuery) use ($search) {
                            $lotQuery->where('batch_number', 'like', "%{$search}%");
                        });
                });
            })
            ->latest()
            ->paginate($this->perPage($request))
            ->withQueryString();

        $canManageWarehouse = $this->canManageWarehouse();

        return view('warehouse.sales-orders', compact('orders', 'canManageWarehouse'));
    }

    public function deliveredSalesOrders(Request $request)
    {
        $this->ensureWarehouseViewAccess();

        $orders = Order::with([
            'customer',
            'items.product',
            'items.lotAllocations.supplierBatch',
            'items.lotAllocations.finishedBatch',
        ])
            ->where('status', 'completed')
            ->whereNotNull('warehouse_confirmed_at')
            ->when($request->filled('search'), function ($query) use ($request) {
                $search = trim($request->input('search'));
                $query->where(function ($subQuery) use ($search) {
                    $subQuery->where('order_code', 'like', "%{$search}%")
                        ->orWhereHas('customer', fn ($customer) => $customer->where('name', 'like', "%{$search}%"))
                        ->orWhereHas('items.product', fn ($product) => $product->where('name', 'like', "%{$search}%"))
                        ->orWhereHas('items.lotAllocations.supplierBatch', fn ($batch) => $batch->where('batch_number', 'like', "%{$search}%"))
                        ->orWhereHas('items.lotAllocations.finishedBatch', fn ($batch) => $batch->where('batch_number', 'like', "%{$search}%"));
                });
            })
            ->latest('warehouse_confirmed_at')
            ->paginate($this->perPage($request))
            ->withQueryString();

        $movements = InventoryMovement::query()
            ->where('reference_type', Order::class)
            ->whereIn('reference_id', $orders->getCollection()->modelKeys())
            ->where('movement_type', 'SALE_SHIPMENT')
            ->where('direction', 'out')
            ->get(['reference_id', 'product_id', 'supplier_batch_id', 'production_finished_batch_id', 'quantity', 'unit']);

        $orders->getCollection()->each(function (Order $order) use ($movements) {
            $orderMovements = $movements->where('reference_id', $order->id);
            foreach ($order->items as $item) {
                $supplierBatchIds = $item->lotAllocations->pluck('supplier_batch_id')->filter()->map(fn ($id) => (int) $id)->all();
                $finishedBatchIds = $item->lotAllocations->pluck('production_finished_batch_id')->filter()->map(fn ($id) => (int) $id)->all();
                $deductedQuantity = $orderMovements
                    ->filter(fn ($movement) => (int) $movement->product_id === (int) $item->product_id
                        && $movement->unit === ($item->product->unit ?? '')
                        && (
                            in_array((int) $movement->supplier_batch_id, $supplierBatchIds, true)
                            || in_array((int) $movement->production_finished_batch_id, $finishedBatchIds, true)
                        ))
                    ->sum('quantity');
                $item->setAttribute('ledger_deducted_quantity', $deductedQuantity);
                $item->setAttribute('stock_deduction_matches', abs($deductedQuantity - (float) $item->actual_quantity) <= 0.0001);
            }

            $hasMissingDeductions = $order->items->contains(fn (OrderItem $item) => ! $item->stock_deduction_matches);
            $order->setAttribute('has_missing_stock_deductions', $hasMissingDeductions || $orderMovements->isEmpty());
        });

        return view('warehouse.delivered-sales-orders', compact('orders'));
    }

    public function productionBatchReceipts(Request $request)
    {
        $this->ensureWarehouseViewAccess();

        $batches = ProductionFinishedBatch::with([
            'product',
            'qcApprover',
            'productionOrder.order',
            'productionOrder.reworkReturnItems',
            'productionOrder.monthlyPlanLine.plan',
            'productionOrder.makeupPlanLine.plan',
            'orderAllocations.productionOrder.monthlyPlanLine',
            'orderAllocations.productionOrder.makeupPlanLine',
        ])
            ->withCount(['salesOrderAllocations', 'inputs', 'inventoryMovements', 'orderAllocations'])
            ->withSum(['inventoryMovements as received_quantity' => fn ($query) => $query->where('direction', 'in')], 'quantity')
            ->awaitingWarehouseReceipt()
            ->where(fn ($query) => $query->whereDoesntHave('productionOrder.reworkReturnItems')
                ->orWhereHas('productionOrder.reworkReturnItems', fn ($returns) => $returns
                    ->where('status', 'rework_packaged_pending_receipt')
                    ->whereColumn('sales_order_return_items.rework_finished_batch_id', 'production_finished_batches.id')))
            ->when($request->filled('search'), function ($query) use ($request) {
                $search = trim($request->input('search'));
                $query->where(function ($subQuery) use ($search) {
                    $subQuery->where('batch_number', 'like', "%{$search}%")
                        ->orWhereHas('product', fn ($productQuery) => $productQuery->where('name', 'like', "%{$search}%"))
                        ->orWhereHas('productionOrder', fn ($orderQuery) => $orderQuery
                            ->where('production_code', 'like', "%{$search}%")
                            ->orWhereHas('makeupPlanLine.plan', fn ($planQuery) => $planQuery->where('plan_code', 'like', "%{$search}%")))
                        ->orWhereHas('orderAllocations.productionOrder', fn ($orderQuery) => $orderQuery->where('production_code', 'like', "%{$search}%"));
                });
            })
            ->oldest()
            ->paginate($this->perPage($request))
            ->withQueryString();

        foreach ($batches as $batch) {
            if (! $batch->production_order_id) {
                $receivedQuantity = (float) $batch->received_quantity;
                if ($receivedQuantity <= 0.000001 && $batch->warehouse_received_at) {
                    $receivedQuantity = (float) $batch->initial_quantity;
                }
                $batch->setAttribute('pending_warehouse_quantity', max(
                    0,
                    (float) $batch->planned_quantity - $receivedQuantity,
                ));
            }
        }

        $productionOrders = ProductionOrder::with(['monthlyPlanLine.plan', 'makeupPlanLine.plan', 'order'])
            ->where('status', 'completed')
            ->where('actual_quantity', '>', 0)
            ->orderByDesc('completed_at')
            ->get();

        foreach ($productionOrders as $order) {
            $received = (float) ProductionOrderBatchAllocation::query()
                ->where('production_order_id', $order->id)
                ->sum('received_quantity');
            $order->setAttribute('warehouse_remaining_quantity', max(0, (float) $order->actual_quantity - $received));
        }

        $canManageWarehouse = $this->canManageWarehouse();

        return view('warehouse.production-batch-receipts', compact('batches', 'canManageWarehouse', 'productionOrders'));
    }

    public function receiveProductionBatch(ProductionFinishedBatch $productionFinishedBatch, InventoryLedger $inventoryLedger)
    {
        $this->ensureWarehouseAccess();
        $validated = request()->validate([
            'received_quantity' => ['required', 'numeric', 'gt:0'],
            'production_order_id' => ['nullable', 'integer', 'exists:production_orders,id'],
        ]);

        try {
            $receipt = DB::transaction(function () use ($productionFinishedBatch, $inventoryLedger, $validated) {
                $batch = ProductionFinishedBatch::whereKey($productionFinishedBatch->id)
                    ->lockForUpdate()
                    ->firstOrFail();
                $quantity = (float) $validated['received_quantity'];
                if (! in_array($batch->status, ['pending_qa', 'active'], true)) {
                    throw new DomainException('Lô không còn số lượng chờ Kho nhập.');
                }
                $receivedQuantity = (float) InventoryMovement::query()
                    ->where('production_finished_batch_id', $batch->id)
                    ->where('direction', 'in')
                    ->sum('quantity');
                if ($receivedQuantity <= 0.000001 && $batch->warehouse_received_at) {
                    $receivedQuantity = (float) $batch->initial_quantity;
                }
                $pendingQuantity = $batch->production_order_id
                    ? (float) $batch->pending_warehouse_quantity
                    : max(0, (float) $batch->planned_quantity - $receivedQuantity);
                if ($pendingQuantity <= 0) {
                    throw new DomainException('Lô không còn số lượng chờ Kho nhập.');
                }
                if ($quantity > $pendingQuantity + 0.000001) {
                    throw new DomainException('Số lượng nhập thực tế vượt lượng lô còn chờ nhập.');
                }
                $existingBatchOrderIds = $batch->orderAllocations()->pluck('production_order_id');
                $productionOrderId = $validated['production_order_id']
                    ?? $batch->production_order_id
                    ?? ($existingBatchOrderIds->count() === 1 ? $existingBatchOrderIds->first() : null);
                if (! $productionOrderId) {
                    throw new DomainException('Phải chọn lệnh sản xuất cho lô trước khi nhập thành phẩm.');
                }
                if ($batch->production_order_id && (int) $productionOrderId !== (int) $batch->production_order_id) {
                    throw new DomainException('Số lô đã được gán trước sản xuất cho một lệnh khác; không thể gộp đầu ra từ nhiều lệnh vào cùng lô.');
                }
                $productionOrder = ProductionOrder::whereKey($productionOrderId)
                    ->lockForUpdate()
                    ->firstOrFail();
                $actualProductionQuantity = (float) $productionOrder->actual_quantity > 0
                    ? (float) $productionOrder->actual_quantity
                    : (float) $productionOrder->planned_quantity;
                if ($productionOrder->status !== 'completed' || (int) $productionOrder->product_id !== (int) $batch->product_id || $actualProductionQuantity <= 0) {
                    throw new DomainException('Chỉ nhận thành phẩm theo lệnh đã hoàn thành, còn sản lượng và đúng sản phẩm.');
                }
                $returnReworkItem = \App\Models\SalesOrderReturnItem::where('rework_production_order_id', $productionOrder->id)
                    ->where('rework_finished_batch_id', $batch->id)
                    ->lockForUpdate()
                    ->first();
                if ($returnReworkItem && ($returnReworkItem->status !== 'rework_packaged_pending_receipt'
                    || $returnReworkItem->rework_qc_result !== 'passed'
                    || (float) $returnReworkItem->rework_packaging_quantity + 0.0001 < $quantity)) {
                    throw new DomainException('Lô tái sản xuất hàng trả chỉ được nhập sau khi QC đạt và Sản xuất xác nhận đóng gói đủ.');
                }
                $allocation = $batch->orderAllocations()
                    ->where('production_order_id', $productionOrder->id)
                    ->lockForUpdate()
                    ->first();
                if (! $allocation && (int) $batch->production_order_id === (int) $productionOrder->id && (float) $batch->initial_quantity > 0) {
                    $allocation = $batch->orderAllocations()->create([
                        'production_order_id' => $productionOrder->id,
                        'quantity' => (float) $batch->initial_quantity,
                        'received_quantity' => 0,
                        'is_receipt_linked' => false,
                    ]);
                }
                $hasMatchingAllocation = $allocation !== null;
                $extendableReceiptAllocation = $allocation && $allocation->is_receipt_linked;
                if ($allocation && ! $extendableReceiptAllocation && (float) $allocation->received_quantity + $quantity > (float) $allocation->quantity + 0.000001) {
                    throw new DomainException('Số lượng nhập vượt số lượng lệnh đã phân bổ cho lô này.');
                }
                $receivedAgainstOrder = (float) ProductionOrderBatchAllocation::query()
                    ->where('production_order_id', $productionOrder->id)
                    ->sum('received_quantity');
                $orderRemainingQuantity = max(0, $actualProductionQuantity - $receivedAgainstOrder);
                $mustConsumePendingOutput = ! $hasMatchingAllocation
                    || $extendableReceiptAllocation;
                if ($mustConsumePendingOutput && $quantity > (float) $productionOrder->pending_finished_quantity + 0.000001) {
                    throw new DomainException('Số lượng nhập vượt sản lượng chưa phân bổ còn lại của lệnh.');
                }
                $remainingProductionQuantity = $mustConsumePendingOutput
                    ? max(0, (float) $productionOrder->pending_finished_quantity - $quantity)
                    : max(0, (float) $productionOrder->pending_finished_quantity);
                if ($quantity > $orderRemainingQuantity + 0.000001) {
                    throw new DomainException('Số lượng nhập vượt sản lượng thực tế còn lại của lệnh.');
                }
                $productionOrder->load('materials.lots.finishedBatchInputs');
                $plannedCapacity = (float) $batch->planned_quantity;
                $isProductionAllocationBatch = $hasMatchingAllocation
                    && ! $allocation->is_receipt_linked;
                $authorizedQuantity = $isProductionAllocationBatch
                    ? min($plannedCapacity, (float) $batch->initial_quantity)
                    : $plannedCapacity;
                if ($isProductionAllocationBatch && (float) $batch->initial_quantity > $plannedCapacity + 0.000001) {
                    throw new DomainException("Số lượng nhập vượt lượng dự kiến của lô {$batch->batch_number} ({$plannedCapacity} {$batch->unit}).");
                }
                $remainingCapacity = max(0, $authorizedQuantity - $receivedQuantity);
                $maximumReceivableQuantity = min($pendingQuantity, $remainingCapacity);
                if ($plannedCapacity <= 0 || $quantity > $maximumReceivableQuantity + 0.000001) {
                    throw new DomainException("Số lượng nhập vượt sức chứa còn được phép của lô ({$maximumReceivableQuantity} {$batch->unit}).");
                }
                $movement = $inventoryLedger->post(
                    $batch,
                    'RECEIVE_PRODUCTION',
                    'in',
                    $quantity,
                    $batch->unit,
                    ProductionFinishedBatch::class,
                    $batch->id,
                    auth()->id(),
                );
                $batch->loadMissing('product');
                $receipt = ProductionStockReceipt::create([
                    'inventory_movement_id' => $movement->id,
                    'production_finished_batch_id' => $batch->id,
                    'production_order_id' => $productionOrder->id,
                    'received_by' => auth()->id(),
                    'production_code' => $productionOrder->production_code,
                    'item_name' => $batch->product->name,
                    'item_sku' => $batch->product->sku,
                    'classification' => $batch->product->classification_label,
                    'batch_number' => $batch->batch_number,
                    'mfg_date' => $batch->mfg_date,
                    'exp_date' => $batch->exp_date,
                    'unit' => $batch->unit,
                    'quantity' => $quantity,
                ]);
                if ($productionOrder) {
                    $isFinalReceipt = $quantity >= $orderRemainingQuantity - 0.000001;
                    foreach ((! $hasMatchingAllocation || $extendableReceiptAllocation)
                        ? $productionOrder->materials
                        : collect() as $material) {
                        foreach ($material->lots as $materialLot) {
                            $consumedQuantity = max(0, (float) $materialLot->issued_quantity - (float) $materialLot->returned_quantity);
                            $alreadyAssigned = (float) $materialLot->finishedBatchInputs->sum('consumed_quantity');
                            $remainingConsumed = max(0, $consumedQuantity - $alreadyAssigned);
                            $inputQuantity = $isFinalReceipt
                                ? $remainingConsumed
                                : min(
                                    $remainingConsumed,
                                    round($consumedQuantity * $quantity / $actualProductionQuantity, 4),
                                );
                            if ($inputQuantity <= 0) {
                                continue;
                            }

                            $existingInput = $batch->inputs()
                                ->where('production_material_lot_id', $materialLot->id)
                                ->lockForUpdate()
                                ->first();
                            if ($existingInput) {
                                $existingInput->update([
                                    'consumed_quantity' => (float) $existingInput->consumed_quantity + $inputQuantity,
                                ]);
                            } else {
                                $batch->inputs()->create([
                                    'production_material_lot_id' => $materialLot->id,
                                    'consumed_quantity' => $inputQuantity,
                                    'unit' => $material->unit,
                                ]);
                            }
                        }
                    }
                    if ($mustConsumePendingOutput) {
                        $productionOrder->update(['pending_finished_quantity' => $remainingProductionQuantity]);
                    }
                    if ($allocation) {
                        $allocation->increment('received_quantity', $quantity);
                        if ($extendableReceiptAllocation) {
                            $allocation->increment('quantity', $quantity);
                        }
                    } else {
                        $batch->orderAllocations()->create([
                            'production_order_id' => $productionOrder->id,
                            'quantity' => $quantity,
                            'received_quantity' => $quantity,
                            'is_receipt_linked' => true,
                        ]);
                    }
                }

                $pendingAfterReceipt = min(
                    max(0, $pendingQuantity - $quantity),
                    max(0, $remainingCapacity - $quantity),
                );
                $batch->update([
                    'production_order_id' => $batch->production_order_id,
                    'initial_quantity' => $isProductionAllocationBatch
                        ? $batch->initial_quantity
                        : (float) $batch->initial_quantity + $quantity,
                    'pending_warehouse_quantity' => $pendingAfterReceipt,
                    'status' => 'active',
                    'warehouse_received_at' => $batch->warehouse_received_at ?? now(),
                    'warehouse_received_by' => $batch->warehouse_received_by ?? auth()->id(),
                ]);

                $this->releaseOrdersWaitingForFinishedGoodsReceipt($batch);

                $reworkReturnItems = \App\Models\SalesOrderReturnItem::query()
                    ->where('rework_production_order_id', $productionOrder->id)
                    ->where('status', 'rework_packaged_pending_receipt')
                    ->get();
                $receivedForReworkOrder = (float) ProductionOrderBatchAllocation::query()
                    ->where('production_order_id', $productionOrder->id)
                    ->sum('received_quantity');
                if ($reworkReturnItems->isNotEmpty() && $receivedForReworkOrder + 0.0001 >= $actualProductionQuantity) {
                    foreach ($reworkReturnItems as $returnItem) {
                        $returnItem->update(['status' => 'reworked_received']);
                        $return = \App\Models\SalesOrderReturn::whereKey($returnItem->sales_order_return_id)->lockForUpdate()->first();
                        if ($return) {
                            $openItemsRemain = $return->items()->whereIn('status', [
                                'pending_inspection', 'qc_passed_pending_restock', 'qc_failed_pending_disposal', 'rework',
                                'rework_qc_passed_pending_packaging', 'rework_qc_failed_pending_plan', 'rework_packaged_pending_receipt',
                            ])->exists();
                            if (! $openItemsRemain) {
                                $return->update(['status' => 'processed']);
                            }
                        }
                    }
                }

                return $receipt;
            });
        } catch (DomainException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()->with('success', 'Đã ghi nhận số lượng thực nhập; phần còn lại tiếp tục chờ Kho nhập. PKN chỉ bắt buộc trước khi xác nhận xuất hàng.')
            ->with('production_stock_receipt_id', $receipt->id);
    }

    private function releaseOrdersWaitingForFinishedGoodsReceipt(ProductionFinishedBatch $receivedBatch): void
    {
        app(SalesOrderPlanner::class)->releaseOrdersWaitingForFinishedGoods($receivedBatch);
    }

    public function materialStock(Request $request)
    {
        $this->ensureWarehouseViewAccess();

        $type = $request->input('type');
        $search = trim((string) $request->input('search'));
        $selectedItemId = $request->integer('item_id') ?: null;

        $allowedTypes = ['raw_material', 'ingredient', 'accessory', 'excipient', 'packaging'];
        $validated = $request->validate([
            'type' => ['nullable', 'in:' . implode(',', $allowedTypes)],
        ]);
        $type = $validated['type'] ?? null;
        $rows = collect([
            'raw_material' => \App\Models\RawMaterial::class,
            'ingredient' => \App\Models\Ingredient::class,
            'accessory' => \App\Models\Accessory::class,
            'excipient' => \App\Models\Excipient::class,
            'packaging' => \App\Models\PackagingMaterial::class,
        ])
            ->when($type, fn ($c) => $c->only([$type]))
            ->flatMap(function ($model, $materialType) use ($search, $selectedItemId) {
                return $model::query()
                    ->when($selectedItemId, fn ($q) => $q->whereKey($selectedItemId))
                    ->when($search !== '', fn ($q) => $q->where(fn ($s) => $s->where('name', 'like', "%{$search}%")->orWhere('sku', 'like', "%{$search}%")))
                    ->orderBy('name')
                    ->get()
                    ->map(function ($item) use ($materialType) {
                        $in = (float) \App\Models\MaterialStockMovement::where('material_type', $materialType)->where('material_id', $item->id)->where('direction', 'in')->whereNotIn('movement_type', ['STOCK_ADJUSTMENT_REVERSAL', 'RETURN_PRODUCTION'])->sum('quantity');
                        $returnedProduction = (float) \App\Models\MaterialStockMovement::where('material_type', $materialType)->where('material_id', $item->id)->where('movement_type', 'RETURN_PRODUCTION')->where('direction', 'in')->sum('quantity');
                        $adjusted = (float) \App\Models\MaterialStockMovement::where('material_type', $materialType)->where('material_id', $item->id)->where('movement_type', 'STOCK_ADJUSTMENT')->sum('quantity')
                            - (float) \App\Models\MaterialStockMovement::where('material_type', $materialType)->where('material_id', $item->id)->where('movement_type', 'STOCK_ADJUSTMENT_REVERSAL')->sum('quantity');
                        $out = (float) \App\Models\MaterialStockMovement::where('material_type', $materialType)->where('material_id', $item->id)->where('direction', 'out')->where('movement_type', '<>', 'STOCK_ADJUSTMENT')->sum('quantity');

                        $lots = \App\Models\MaterialStockMovement::lotBalances($materialType, $item->id, false)
                            ->sortByDesc('first_id')
                            ->values();

                        return (object) ['type' => $materialType, 'item' => $item, 'in' => $in, 'returnedProduction' => $returnedProduction, 'out' => $out, 'adjusted' => $adjusted, 'balance' => $in + $returnedProduction - $out - $adjusted, 'lots' => $lots];
                    });
            })
            ->values();

        return view('warehouse.material-stock', compact('rows', 'type', 'search', 'selectedItemId'));
    }

    public function materialStockLotMovements(Request $request)
    {
        $this->ensureWarehouseViewAccess();

        $validated = $request->validate([
            'type' => ['required', 'in:raw_material,ingredient,accessory,excipient,packaging'],
            'item_id' => ['required', 'integer', 'min:1'],
            'batch_number' => ['nullable', 'string', 'max:255'],
            'material_lot_id' => ['nullable', 'integer', 'min:1', 'required_if:legacy,0'],
            'legacy' => ['required', 'boolean'],
        ]);
        $type = $validated['type'];
        $itemId = (int) $validated['item_id'];

        abort_unless(\App\Models\CatalogItem::findByType($type, $itemId), 404);

        $query = \App\Models\MaterialStockMovement::query()
            ->where('material_type', $type)
            ->where('material_id', $itemId);

        if ($type === 'raw_material') {
            $batchNumber = (string) ($validated['batch_number'] ?? '');
            $query->where(function ($query) use ($batchNumber) {
                $query->where('batch_number', $batchNumber);
                if ($batchNumber === '') {
                    $query->orWhereNull('batch_number');
                }
            });
        } elseif ((bool) $validated['legacy']) {
            $query->whereNull('material_lot_id');
        } else {
            $query->where('material_lot_id', $validated['material_lot_id']);
        }

        $movements = $query->orderByDesc('created_at')->orderByDesc('id')->get();

        $movements->load(['orderItem.order', 'salesOrderReturnItem.salesOrderReturn.order']);

        return view('warehouse.partials.material-stock-lot-movements', compact('movements'));
    }

    public function productionIssues()
    {
        $this->ensureWarehouseViewAccess();

        $productionOrders = \App\Models\ProductionOrder::with(['order.customer', 'product', 'finishedBatches'])
            ->whereIn('status', ['released', 'materials_issued', 'production_started', 'production_reported'])
            ->latest()
            ->paginate(20);

        return view('warehouse.production-issues', compact('productionOrders'));
    }

    public function materialIssues()
    {
        $this->ensureWarehouseViewAccess();

        $orders = Order::with(['customer', 'items.rawMaterial'])
            ->where(function ($query) {
                $query->where(fn ($query) => $query->where('order_type', 'DLT')->where('status', 'pending_material_issue'))
                    ->orWhere(fn ($query) => $query->where('order_type', 'MIX')
                        ->whereNotNull('sales_approved_at')
                        ->whereNotIn('status', ['cancelled', 'completed'])
                        ->whereHas('items', fn ($query) => $query->where('line_type', 'DLT')->where('material_export_status', 'pending')));
            })
            ->latest()
            ->paginate(20);

        $orders->getCollection()->each(function (Order $order) {
            if ($order->isMixOrder()) {
                $order->setRelation('items', $order->items->filter(
                    fn (OrderItem $item) => $item->line_type === 'DLT' && $item->material_export_status === 'pending'
                )->values());
            }
            $remainingLots = [];
            foreach ($order->items as $item) {
                $materialId = (int) $item->raw_material_id;
                if (! isset($remainingLots[$materialId])) {
                    $remainingLots[$materialId] = \App\Models\MaterialStockMovement::saleableRawMaterialLots($materialId);
                }
                $item->setAttribute('stock_balance', round($remainingLots[$materialId]->sum('balance'), 4));
                $remaining = (float) $item->quantity;
                $lots = $remainingLots[$materialId]->map(function ($lot) use (&$remaining) {
                    $displayLot = clone $lot;
                    $displayLot->suggested = round(min($remaining, $lot->balance), 4);
                    $remaining = round($remaining - $displayLot->suggested, 4);
                    $lot->balance = round($lot->balance - $displayLot->suggested, 4);

                    return $displayLot;
                });
                $item->setAttribute('lots', $lots);
            }
        });

        $canManageWarehouse = $this->canManageWarehouse();

        return view('warehouse.material-issues', compact('orders', 'canManageWarehouse'));
    }

    public function issueMaterialOrder(Request $request, Order $order)
    {
        $this->ensureWarehouseAccess();
        $validated = $request->validate([
            'item_id' => ['nullable', 'integer'],
            'required_label_count' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'required_label_counts' => ['nullable', 'array'],
            'required_label_counts.*' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'lots' => ['nullable', 'array'],
            'lots.*' => ['nullable', 'array'],
            'lots.*.*' => ['array'],
            'lots.*.*.batch' => ['nullable', 'string', 'max:255'],
            'lots.*.*.quantity' => ['nullable', 'numeric', 'min:0'],
        ]);
        $picked = collect($validated['lots'] ?? []);

        try {
            DB::transaction(function () use ($order, $picked, $validated) {
                $locked = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
                $isMix = $locked->isMixOrder();
                if ((! $isMix && ($locked->order_type !== 'DLT' || $locked->status !== 'pending_material_issue'))
                    || ($isMix && (! $locked->sales_approved_at || in_array($locked->status, ['cancelled', 'completed'], true)))) {
                    throw new DomainException('Đơn không còn chờ xuất dược liệu thô.');
                }

                if ($isMix && empty($validated['item_id'])) {
                    throw new DomainException('Vui lòng chọn dòng dược liệu cần xuất.');
                }
                $items = $locked->items()->with('rawMaterial')
                    ->when($isMix, fn ($query) => $query->whereKey($validated['item_id'])
                        ->where('line_type', 'DLT')->where('material_export_status', 'pending'))
                    ->get();
                if ($items->isEmpty() || $items->contains(fn ($item) => ! $item->raw_material_id)) {
                    throw new DomainException('Đơn không có đủ thông tin dược liệu để xuất kho.');
                }
                $materialIds = $items->pluck('raw_material_id')->map(fn ($id) => (int) $id)->unique()->sort()->values();
                $materials = \App\Models\RawMaterial::whereIn('id', $materialIds)->orderBy('id')->lockForUpdate()->get();
                if ($materials->count() !== $materialIds->count()) {
                    throw new DomainException('Dược liệu trong đơn không còn tồn tại.');
                }

                $remainingLots = [];
                foreach ($items as $item) {
                    $needed = round((float) $item->quantity, 4);
                    if ($needed <= 0) {
                        throw new DomainException('Số lượng dược liệu cần xuất phải lớn hơn 0.');
                    }
                    $materialId = (int) $item->raw_material_id;
                    if (! isset($remainingLots[$materialId])) {
                        $remainingLots[$materialId] = \App\Models\MaterialStockMovement::saleableRawMaterialLots($materialId, true);
                    }
                    $eligibleLots = $remainingLots[$materialId];
                    $rows = collect($picked->get($item->id, []))
                        ->map(function ($row) {
                            $quantity = (float) ($row['quantity'] ?? 0);
                            if (abs($quantity - round($quantity, 4)) > 0.0000001) {
                                throw new DomainException('Số lượng xuất chỉ được tối đa 4 chữ số thập phân.');
                            }

                            return ['batch' => (string) ($row['batch'] ?? ''), 'quantity' => round($quantity, 4)];
                        })
                        ->filter(fn ($r) => $r['quantity'] > 0)
                        ->groupBy('batch')
                        ->map(fn ($group, $batch) => ['batch' => (string) $batch, 'quantity' => round($group->sum('quantity'), 4)])
                        ->values();
                    if ($rows->isNotEmpty()) {
                        if (round($rows->sum('quantity') - $needed, 4) !== 0.0) {
                            throw new DomainException('Tổng số lượng các lô đã chọn của ' . ($item->rawMaterial->name ?? 'nguyên liệu') . ' phải bằng số lượng cần xuất (' . $needed . ').');
                        }
                        $lotsToUse = $rows->map(function ($r) use ($eligibleLots) {
                            $lot = $eligibleLots->first(fn ($lot) => $lot->batch === $r['batch']);
                            if (! $lot || round($lot->balance - $r['quantity'], 4) < 0) {
                                throw new DomainException('Lô ' . ($r['batch'] ?: '---') . ' đã hết hạn hoặc không đủ tồn khả dụng.');
                            }

                            return ['lot' => $lot, 'quantity' => $r['quantity']];
                        });
                    } else {
                        $lotsToUse = $eligibleLots->map(fn ($lot) => ['lot' => $lot, 'quantity' => $lot->balance]);
                    }
                    $packedLots = [];
                    foreach ($lotsToUse as $entry) {
                        if ($needed <= 0) {
                            break;
                        }
                        $lot = $entry['lot'];
                        $take = min($needed, $entry['quantity']);
                        if ($take <= 0) {
                            continue;
                        }
                        $packedLots[] = [
                            'batch' => $lot->batch,
                            'quantity' => $take,
                            'mfg_date' => $lot->mfg_date,
                            'exp_date' => $lot->exp_date,
                        ];
                        $lot->balance = round($lot->balance - $take, 4);
                        $needed = round($needed - $take, 4);
                    }
                    if ($needed > 0) {
                        throw new DomainException('Không đủ tồn dược liệu còn hạn cho ' . ($item->rawMaterial->name ?? 'nguyên liệu') . " (còn thiếu {$needed}).");
                    }
                    $item->update([
                        'raw_material_packed_lots' => $packedLots,
                        'packed_quantity' => 0,
                        'require_label_printing' => $isMix
                            ? $item->require_label_printing
                            : $locked->require_label_printing,
                        'required_label_count' => $isMix
                            ? ($item->require_label_printing && ! empty($validated['required_label_count']) ? (int) $validated['required_label_count'] : null)
                            : ($locked->require_label_printing && ! empty($validated['required_label_counts'][$item->id] ?? null) ? (int) $validated['required_label_counts'][$item->id] : null),
                        'material_export_status' => 'exported',
                        'material_exported_at' => now(),
                        'label_print_status' => ($isMix ? $item->require_label_printing : $locked->require_label_printing)
                            ? 'pending'
                            : 'skipped',
                    ]);
                }

                if (! $isMix) {
                    $locked->update([
                        'status' => 'ready_to_ship',
                        'material_exported_at' => now(),
                        'warehouse_packed_at' => null,
                    ]);
                }
            });
        } catch (DomainException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return redirect()->route('warehouse.material-issues')->with('success', $order->isMixOrder()
            ? 'Đã xuất nguyên liệu cho dòng MIX và giữ tồn theo lô; tồn được trừ khi xác nhận gửi.'
            : 'Đã xuất dược liệu thô; đơn chờ Sản xuất đóng gói sau khi hoàn tất nhãn nếu có yêu cầu.');
    }

    public function reopenMaterialOrderPacking(Order $order)
    {
        $this->ensureWarehouseAccess();

        try {
            DB::transaction(function () use ($order) {
                $locked = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
                if ($locked->order_type !== 'DLT' || $locked->status !== 'ready_to_ship'
                    || ! $locked->warehouse_packed_at || $locked->warehouse_confirmed_at) {
                    throw new DomainException('Đơn không còn ở trạng thái đã đóng chờ gửi.');
                }
                if ($locked->deliveryAssignments()->whereNull('shipped_at')->exists()) {
                    throw new DomainException('Kế hoạch phải hủy xe chưa gửi trước khi Kho đóng lại hàng.');
                }
                $locked->items()->update(['packed_quantity' => 0, 'raw_material_packed_lots' => null]);
                $locked->update(['status' => 'pending_material_issue', 'warehouse_packed_at' => null]);
            });
        } catch (DomainException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return redirect()->route('warehouse.material-issues')->with('success', 'Đã mở lại đơn để chọn lô và đóng hàng.');
    }

    public function stockOverview(Request $request)
    {
        $this->ensureWarehouseViewAccess();

        $filters = $this->stockCheckFilters($request, ['product_name', 'exp_date', 'quantity']);
        $stockRows = $this->getStockCheckRows(...array_values($filters));
        $products = $stockRows->groupBy('product_id')->map(function ($rows) {
            $first = $rows->first();
            $quantityByUnit = $rows->groupBy('product_unit')->map(fn ($unitRows) => $unitRows->sum('quantity'));
            $expirations = $rows->pluck('exp_date')->filter()->sort()->values();

            return [
                'product_id' => $first['product_id'],
                'product_name' => $first['product_name'],
                'product_sku' => $first['product_sku'],
                'quantity_by_unit' => $quantityByUnit,
                'available_quantity_by_unit' => $rows->groupBy('product_unit')->map(fn ($unitRows) => $unitRows->sum('available_quantity')),
                'quantity_sort' => $quantityByUnit->get($first['base_unit'], $quantityByUnit->first() ?? 0),
                'lot_count' => $rows->count(),
                'supplier_lot_count' => $rows->where('lot_type', 'Lô NCC')->count(),
                'internal_lot_count' => $rows->where('lot_type', 'Lô nội bộ')->count(),
                'earliest_exp_date' => $expirations->first(),
            ];
        })->values()->sort(function ($left, $right) use ($filters) {
            if ($filters['sortBy'] === 'exp_date' && ($left['earliest_exp_date'] === null || $right['earliest_exp_date'] === null)) {
                return $left['earliest_exp_date'] === $right['earliest_exp_date'] ? 0 : ($left['earliest_exp_date'] === null ? 1 : -1);
            }

            $comparison = match ($filters['sortBy']) {
                'quantity' => $left['quantity_sort'] <=> $right['quantity_sort'],
                'product_name' => strcasecmp($left['product_name'], $right['product_name']),
                default => strcmp($left['earliest_exp_date'] ?? '', $right['earliest_exp_date'] ?? ''),
            };

            return $filters['sortDirection'] === 'desc' ? -$comparison : $comparison;
        })->values();

        $stockByUnit = $stockRows->groupBy('product_unit')->map(fn ($rows) => $rows->sum('quantity'));
        $availableStockByUnit = $stockRows->groupBy('product_unit')->map(fn ($rows) => $rows->sum('available_quantity'));
        return view('warehouse.stock', [
            'products' => $products,
            'stockRows' => $stockRows,
            'stockByUnit' => $stockByUnit,
            'availableStockByUnit' => $availableStockByUnit,
            ...$filters,
        ]);
    }

    public function showStockProduct(Request $request, Product $product)
    {
        $this->ensureWarehouseViewAccess();

        $filters = $this->stockCheckFilters($request, ['exp_date', 'quantity', 'lot_code']);
        $adjustedBatches = ['supplier' => [], 'internal' => []];
        $losses = DB::table('warehouse_stock_adjustment_items as items')
            ->join('warehouse_stock_adjustments as adjustments', 'adjustments.id', '=', 'items.warehouse_stock_adjustment_id')
            ->where('items.product_id', $product->id)
            ->whereNull('adjustments.cancelled_at')
            ->select('items.supplier_batch_id', 'items.production_finished_batch_id')
            ->selectRaw('SUM(items.quantity) as quantity')
            ->groupBy('items.supplier_batch_id', 'items.production_finished_batch_id')
            ->get();
        foreach ($losses as $loss) {
            if ($loss->supplier_batch_id !== null) {
                $adjustedBatches['supplier'][$loss->supplier_batch_id] = (float) $loss->quantity;
            } elseif ($loss->production_finished_batch_id !== null) {
                $adjustedBatches['internal'][$loss->production_finished_batch_id] = (float) $loss->quantity;
            }
        }
        $stockRows = $this->getStockCheckRows(
            $filters['productQuery'],
            $filters['hsdFilter'],
            $filters['lotType'],
            $filters['sortBy'],
            $filters['sortDirection'],
            $product->id,
            $adjustedBatches
        );
        $stockByUnit = $stockRows->groupBy('product_unit')->map(fn ($rows) => $rows->sum('quantity'));
        $availableStockByUnit = $stockRows->groupBy('product_unit')->map(fn ($rows) => $rows->sum('available_quantity'));

        if ($request->boolean('modal')) {
            return view('warehouse.partials.stock-product-details', compact('product', 'stockRows', 'stockByUnit', 'availableStockByUnit'));
        }

        return view('warehouse.stock-product', compact('product', 'stockRows', 'stockByUnit', 'availableStockByUnit') + $filters);
    }

    public function stockProductLotMovements(Request $request)
    {
        $this->ensureWarehouseViewAccess();

        $validated = $request->validate([
            'product_id' => ['required', 'integer', 'min:1'],
            'lot_type' => ['required', 'in:supplier,internal'],
            'lot_id' => ['required', 'integer', 'min:1'],
        ]);
        $productId = (int) $validated['product_id'];
        $lotId = (int) $validated['lot_id'];

        $batchColumn = $validated['lot_type'] === 'supplier'
            ? 'supplier_batch_id'
            : 'production_finished_batch_id';
        $batchModel = $validated['lot_type'] === 'supplier'
            ? \App\Models\SupplierBatch::class
            : \App\Models\ProductionFinishedBatch::class;
        $batchModel::query()->where('product_id', $productId)->findOrFail($lotId);

        $movements = \App\Models\InventoryMovement::query()
            ->where('product_id', $productId)
            ->where($batchColumn, $lotId)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();

        return view('warehouse.partials.stock-product-lot-movements', compact('movements'));
    }

    private function stockCheckFilters(Request $request, array $allowedSorts): array
    {
        $sortBy = $request->input('sort_by', 'exp_date');

        return [
            'productQuery' => trim((string) $request->input('product', '')),
            'hsdFilter' => in_array($request->input('hsd_status'), ['all', 'expiring', 'expired', 'valid'], true)
                ? $request->input('hsd_status', 'all') : 'all',
            'lotType' => in_array($request->input('lot_type'), ['all', 'supplier', 'internal'], true)
                ? $request->input('lot_type', 'all') : 'all',
            'sortBy' => in_array($sortBy, $allowedSorts, true) ? $sortBy : 'exp_date',
            'sortDirection' => in_array($request->input('sort_direction'), ['asc', 'desc'], true)
                ? $request->input('sort_direction', 'asc') : 'asc',
        ];
    }

    private function getStockCheckRows(
        string $productQuery,
        string $hsdFilter,
        string $lotType,
        string $sortBy,
        string $sortDirection,
        ?int $productId = null,
        array $adjustedBatches = []
    ) {
        $applyFilters = function ($query, array $adjustments) use ($productQuery, $hsdFilter, $productId) {
            $query->where(function ($query) use ($adjustments) {
                $query->where('current_quantity', '>', 0);
                if ($adjustments) {
                    $query->orWhere(fn ($query) => $query->where('current_quantity', 0)->whereIn('id', array_keys($adjustments)));
                }
            })
                ->when($productId !== null, fn ($query) => $query->where('product_id', $productId))
                ->when($productQuery !== '', function ($query) use ($productQuery) {
                    $query->whereHas('product', function ($product) use ($productQuery) {
                        $product->where('name', 'like', "%{$productQuery}%")
                            ->orWhere('sku', 'like', "%{$productQuery}%");
                    });
                })
                ->when($hsdFilter === 'expiring', function ($query) {
                    $query->whereNotNull('exp_date')->whereDate('exp_date', '>=', today())->whereDate('exp_date', '<=', now()->addDays(30));
                })
                ->when($hsdFilter === 'expired', fn ($query) => $query->whereNotNull('exp_date')->whereDate('exp_date', '<', today()))
                ->when($hsdFilter === 'valid', function ($query) {
                    $query->whereNotNull('exp_date')->whereDate('exp_date', '>', now()->addDays(30));
                });
        };

        $stockRows = collect();
        $reservations = [
            'supplier' => $this->stockReservationQuantities('supplier_batch_id', true),
            'internal' => $this->stockReservationQuantities('production_finished_batch_id', false),
        ];
        if ($lotType === 'all' || $lotType === 'supplier') {
            $adjustments = $adjustedBatches['supplier'] ?? [];
            foreach (SupplierBatch::with('product')->tap(fn ($query) => $applyFilters($query, $adjustments))->get() as $batch) {
                $stockRows->push($this->stockCheckRow($batch, 'Lô NCC', $batch->batch_number, $batch->product->unit ?? '---', $reservations['supplier'][$batch->id] ?? 0, $adjustments[$batch->id] ?? 0));
            }
        }
        if ($lotType === 'all' || $lotType === 'internal') {
            $adjustments = $adjustedBatches['internal'] ?? [];
            foreach (ProductionFinishedBatch::with('product')->tap(fn ($query) => $applyFilters($query, $adjustments))->get() as $batch) {
                $stockRows->push($this->stockCheckRow($batch, 'Lô nội bộ', $batch->batch_number, $batch->unit ?: ($batch->product->unit ?? '---'), $reservations['internal'][$batch->id] ?? 0, $adjustments[$batch->id] ?? 0));
            }
        }

        return $stockRows->sort(function ($left, $right) use ($sortBy, $sortDirection) {
            if ($sortBy === 'exp_date' && ($left['exp_date'] === null || $right['exp_date'] === null)) {
                return $left['exp_date'] === $right['exp_date'] ? 0 : ($left['exp_date'] === null ? 1 : -1);
            }

            $comparison = match ($sortBy) {
                'quantity' => $left['quantity'] <=> $right['quantity'],
                'lot_code' => strcasecmp($left['lot_code'], $right['lot_code']),
                'product_name' => strcasecmp($left['product_name'], $right['product_name']),
                default => strcmp($left['exp_date'] ?? '', $right['exp_date'] ?? ''),
            };

            return $sortDirection === 'desc' ? -$comparison : $comparison;
        })->values();
    }

    private function stockReservationQuantities(string $allocationColumn, bool $includeProduction): array
    {
        $salesReservations = SalesOrderLotAllocation::query()
            ->whereNotNull($allocationColumn)
            ->where('status', 'reserved')
            ->selectRaw("{$allocationColumn} as batch_id, COALESCE(SUM(reserved_quantity - shipped_quantity), 0) as quantity")
            ->groupBy($allocationColumn)
            ->pluck('quantity', 'batch_id');

        $productionReservations = collect();
        if ($includeProduction) {
            $productionReservations = ProductionMaterialLot::query()
                ->whereNotNull($allocationColumn)
                ->whereHas('material.productionOrder', fn ($query) => $query->whereIn('status', ['planned', 'materials_assigned', 'released']))
                ->selectRaw("{$allocationColumn} as batch_id, COALESCE(SUM(allocated_quantity - issued_quantity), 0) as quantity")
                ->groupBy($allocationColumn)
                ->pluck('quantity', 'batch_id');
        }

        return $salesReservations->keys()->merge($productionReservations->keys())->unique()
            ->mapWithKeys(fn ($id) => [(int) $id => (float) $salesReservations->get($id, 0) + (float) $productionReservations->get($id, 0)])
            ->all();
    }

    private function stockCheckRow($batch, string $lotType, string $lotCode, string $unit, float $reservedQuantity, float $adjustedQuantity): array
    {
        $expDate = $batch->exp_date ? date('Y-m-d', strtotime($batch->exp_date)) : null;
        $status = ! $expDate ? 'Chưa có HSD' : ($expDate < today()->toDateString()
            ? 'Hết HSD'
            : ($expDate <= now()->addDays(30)->toDateString() ? 'Sắp hết HSD' : 'Còn HSD'));
        $qaApproved = $batch->status === 'active';
        $isUnexpired = ! $expDate || $expDate >= today()->toDateString();
        $availableQuantity = $qaApproved && $isUnexpired
            ? max(0, (float) $batch->current_quantity - $reservedQuantity)
            : 0.0;

        return [
            'product_id' => $batch->product_id,
            'product_name' => $batch->product->name ?? '---',
            'product_sku' => $batch->product->sku ?? '---',
            'base_unit' => $batch->product->unit ?? $unit,
            'product_unit' => $unit,
            'lot_type' => $lotType,
            'lot_id' => (int) $batch->id,
            'lot_code' => $lotCode,
            'quantity' => (float) $batch->current_quantity,
            'adjusted_quantity' => $adjustedQuantity,
            'reserved_quantity' => $reservedQuantity,
            'available_quantity' => $availableQuantity,
            'qa_status' => $qaApproved ? 'Đã QA cho phép' : 'Chưa được QA cho phép',
            'initial_quantity' => (float) $batch->initial_quantity,
            'mfg_date' => $batch->mfg_date ? date('Y-m-d', strtotime($batch->mfg_date)) : null,
            'exp_date' => $expDate,
            'status' => $status,
        ];
    }

    public function showSalesOrder(Order $order)
    {
        $this->ensureWarehouseViewAccess();

        if ($order->status !== 'ready_to_ship' || ! $order->hasRequiredShipmentApproval() || $order->warehouse_confirmed_at) {
            return redirect()->route('warehouse.sales-orders')->with('error', 'Đơn hàng không còn chờ Kho xác nhận.');
        }
        $order->load([
            'customer',
            'items.product',
            'items.rawMaterial',
            'items.lotAllocations.supplierBatch',
            'items.lotAllocations.finishedBatch',
            'deliveryAssignments.driver',
        ]);

        $shipmentBlockers = [];
        $openAssignment = $order->deliveryAssignments->filter(fn ($assignment) => $assignment->belongsToCurrentPacking($order))->sortBy('scheduled_date')->first();
        $isPackedForShipment = (bool) ($order->production_packaged_at ?? $order->warehouse_packed_at);
        if ($isPackedForShipment && ! $openAssignment) {
            $shipmentBlockers[] = 'Kế hoạch chưa phân bổ xe giao hàng cho đơn này.';
        }
        foreach ($order->items as $item) {
            foreach ($item->lotAllocations->where('status', 'reserved') as $allocation) {
                if ($allocation->finishedBatch && ! $allocation->finishedBatch->qaReleasedForSales()) {
                    $reason = $allocation->finishedBatch->qc_result === 'failed'
                        ? 'PKN không đạt'
                        : ($allocation->finishedBatch->qc_result !== 'passed' || ! $allocation->finishedBatch->qc_test_report_file
                            ? 'chưa có PKN đạt'
                            : (! $allocation->finishedBatch->qc_approved_at
                                ? 'chờ QC duyệt phiếu kiểm nghiệm'
                                : 'chờ QA ban hành lô'));
                    $shipmentBlockers[] = "Lô nội bộ {$allocation->finishedBatch->batch_number}: {$reason}.";
                } elseif ($allocation->supplierBatch && ($allocation->supplierBatch->status !== 'active' || ! $allocation->supplierBatch->coa_file)) {
                    $reason = $allocation->supplierBatch->status !== 'active' ? 'chưa được QC duyệt' : 'chưa có COA';
                    $shipmentBlockers[] = "Lô NCC {$allocation->supplierBatch->batch_number}: {$reason}.";
                }
            }
        }

        $canManageWarehouse = $this->canManageWarehouse();
        $reservationWarnings = app(\App\Services\StockAdjustmentReservationWarnings::class)->current()
            ->filter(fn ($warning) => $warning['orders']->contains('id', $order->id));

        return view('warehouse.sales-order-confirm', compact('order', 'canManageWarehouse', 'shipmentBlockers', 'openAssignment', 'reservationWarnings', 'isPackedForShipment'));
    }

    public function confirmSalesOrderShipment(Order $order, InventoryLedger $inventoryLedger)
    {
        $this->ensureWarehouseAccess();

        $packingTimestamp = $order->production_packaged_at ?? $order->warehouse_packed_at;
        if ($order->status !== 'ready_to_ship' || ! $order->hasRequiredShipmentApproval() || $order->warehouse_confirmed_at || ! $packingTimestamp) {
            return redirect()->route('warehouse.sales-orders')->with('error', 'Đơn hàng chưa được đóng hàng hoặc không còn chờ xác nhận gửi.');
        }

        try {
            $orderCompleted = DB::transaction(function () use ($order, $inventoryLedger) {
                $lockedOrder = Order::with(['items.product', 'items.rawMaterial', 'items.lotAllocations'])
                    ->whereKey($order->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $packingTimestamp = $lockedOrder->production_packaged_at ?? $lockedOrder->warehouse_packed_at;
                if (! $lockedOrder->hasPackedMixItemsForShipment() || $lockedOrder->status !== 'ready_to_ship' || ! $lockedOrder->hasRequiredShipmentApproval() || $lockedOrder->warehouse_confirmed_at || ! $packingTimestamp) {
                    throw new DomainException('Đơn hàng chưa được đóng hàng hoặc không còn chờ xác nhận gửi.');
                }

                $assignment = $lockedOrder->deliveryAssignments()->whereNull('shipped_at')
                    ->where('created_at', '>=', $packingTimestamp)
                    ->orderBy('scheduled_date')->lockForUpdate()->first();
                if (! $assignment) {
                    throw new DomainException('Kế hoạch chưa phân bổ xe giao hàng; chưa thể xác nhận xuất hàng.');
                }
                $lockedOrder->loadMissing('customer');
                $issue = \App\Models\WarehouseStockIssue::create([
                    'type' => 'sales',
                    'order_id' => $lockedOrder->id,
                    'delivery_assignment_id' => $assignment->id,
                    'issued_by' => auth()->id(),
                    'reference_code' => $lockedOrder->order_code,
                    'recipient' => $lockedOrder->customer->name ?? '---',
                ]);
                if ($lockedOrder->order_type === 'DLT') {
                    $this->shipPackedRawMaterialOrder($lockedOrder, $assignment, $issue);

                    return $lockedOrder->fresh()->status === 'completed';
                }

                foreach ($lockedOrder->items as $item) {
                    foreach ($item->lotAllocations->where('status', 'reserved') as $allocation) {
                        if ($allocation->production_finished_batch_id) {
                            $batch = ProductionFinishedBatch::whereKey($allocation->production_finished_batch_id)->lockForUpdate()->firstOrFail();
                            if (! $batch->qaReleasedForSales()) {
                                $reason = $batch->qc_result === 'failed'
                                    ? 'PKN không đạt'
                                    : ($batch->qc_result !== 'passed' || ! $batch->qc_test_report_file
                                        ? 'chưa có PKN đạt'
                                        : (! $batch->qc_approved_at
                                            ? 'chưa được QC duyệt phiếu kiểm nghiệm'
                                            : 'chưa được QA ban hành lô'));
                                throw new DomainException("Lô {$batch->batch_number} {$reason}; chưa thể xác nhận xuất hàng.");
                            }
                        } elseif ($allocation->supplier_batch_id) {
                            $batch = SupplierBatch::whereKey($allocation->supplier_batch_id)->lockForUpdate()->firstOrFail();
                            if ($batch->status !== 'active' || ! $batch->coa_file) {
                                throw new DomainException("Lô NCC {$batch->batch_number} chưa có COA được QC duyệt; chưa thể xác nhận xuất hàng.");
                            }
                        }
                    }
                }

                $allItemsShipped = true;
                foreach ($lockedOrder->items as $item) {
                    if ($lockedOrder->isMixOrder() && $item->line_type === 'DLT') {
                        if ((float) $item->packed_quantity > 0) {
                            $this->shipPackedRawMaterialItem($lockedOrder, $item, $issue);
                        }
                        if ((float) $item->actual_quantity + 0.0001 < (float) $item->quantity) {
                            $allItemsShipped = false;
                        }
                        continue;
                    }
                    $remainingToShip = (float) $item->packed_quantity;
                    $allocations = $item->lotAllocations->where('status', 'reserved');
                    $availableReserved = $allocations->sum(fn ($allocation) => max(0, (float) $allocation->reserved_quantity - (float) $allocation->shipped_quantity));
                    if ($remainingToShip > $availableReserved) {
                        throw new DomainException("Số lượng đã đóng của {$item->product->name} vượt quá lượng còn giữ theo lô.");
                    }

                    foreach ($allocations as $allocation) {
                        $allocationRemaining = max(0, (float) $allocation->reserved_quantity - (float) $allocation->shipped_quantity);
                        $shipQuantity = min($remainingToShip, $allocationRemaining);
                        if ($shipQuantity > 0) {
                            $this->decrementAllocatedLot($allocation, $shipQuantity, $item->product_id, $item->product->unit, $lockedOrder, $inventoryLedger);
                            $batch = $allocation->supplierBatch ?? $allocation->finishedBatch;
                            $issue->items()->create([
                                'item_name' => $item->product->name,
                                'item_sku' => $item->product->sku,
                                'lot_label' => $batch->batch_number,
                                'unit' => $item->product->unit,
                                'quantity' => $shipQuantity,
                                'source_type' => SalesOrderLotAllocation::class,
                                'source_id' => $allocation->id,
                            ]);
                            $allocation->shipped_quantity = (float) $allocation->shipped_quantity + $shipQuantity;
                            $remainingToShip -= $shipQuantity;
                        }

                        $allocation->status = (float) $allocation->shipped_quantity >= (float) $allocation->reserved_quantity ? 'shipped' : 'reserved';
                        $allocation->save();

                        if ($remainingToShip <= 0) {
                            break;
                        }
                    }

                    $cumulativeQuantity = (float) $item->actual_quantity + (float) $item->packed_quantity;
                    $item->update([
                        'actual_quantity' => $cumulativeQuantity,
                        'packed_quantity' => 0,
                        'production_packing_status' => $cumulativeQuantity + 0.0001 >= (float) $item->quantity ? 'packed' : 'pending',
                        'production_packed_at' => $cumulativeQuantity + 0.0001 >= (float) $item->quantity ? $item->production_packed_at : null,
                    ]);
                    if ($cumulativeQuantity + 0.0001 < (float) $item->quantity) {
                        $allItemsShipped = false;
                    }
                }

                $assignment->update(['shipped_at' => now()]);

                $lockedOrder->update([
                    'status' => $allItemsShipped ? 'completed' : 'ready_to_ship',
                    'warehouse_confirmed_at' => $allItemsShipped ? now() : null,
                    'delivery_confirmed_at' => null,
                    'delivery_confirmed_by' => null,
                    'warehouse_packed_at' => null,
                    'production_packaged_at' => null,
                    'production_packaged_by' => null,
                ]);

                return $allItemsShipped;
            });
        } catch (DomainException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return redirect()->route('warehouse.sales-orders')->with('success', $orderCompleted
            ? 'Đã xác nhận gửi đủ hàng, ghi nhận xuất kho và hoàn tất đơn.'
            : 'Đã xác nhận gửi hàng và ghi nhận xuất kho; đơn vẫn chờ giao phần còn lại.');
    }

    private function shipPackedRawMaterialItem(Order $order, OrderItem $item, WarehouseStockIssue $issue): void
    {
        $raw = \App\Models\RawMaterial::whereKey($item->raw_material_id)->lockForUpdate()->first();
        $rows = $item->raw_material_packed_lots;
        $packedQuantity = round((float) $item->packed_quantity, 4);
        $unshippedQuantity = round((float) $item->quantity - (float) $item->actual_quantity, 4);
        if (! $raw || ! is_array($rows) || ! $rows || $item->material_export_status !== 'exported'
            || $packedQuantity <= 0 || $packedQuantity > $unshippedQuantity
            || abs(collect($rows)->sum(fn ($row) => (float) ($row['quantity'] ?? 0)) - $unshippedQuantity) > 0.0001) {
            throw new DomainException('Dòng dược liệu chưa có đủ lô đã xuất hoặc số lượng đóng không hợp lệ.');
        }

        $available = \App\Models\MaterialStockMovement::availableRawMaterialLots($raw->id, true, $item->id);
        $remainingToShip = $packedQuantity;
        $remainingLots = [];
        foreach ($rows as $row) {
            if (! is_array($row) || ! isset($row['batch'], $row['quantity']) || ! is_string($row['batch'])
                || ! is_numeric($row['quantity']) || (float) $row['quantity'] <= 0) {
                throw new DomainException('Thông tin lô dược liệu đã xuất không hợp lệ.');
            }
            $heldQuantity = round((float) $row['quantity'], 4);
            $quantity = min($heldQuantity, $remainingToShip);
            if ($quantity > 0) {
                $lot = $available->first(fn ($candidate) => $candidate->batch === $row['batch']);
                if (! $lot || ($lot->exp_date && substr((string) $lot->exp_date, 0, 10) < today()->toDateString())
                    || round($lot->balance - $quantity, 4) < 0) {
                    throw new DomainException('Lô dược liệu đã hết hạn hoặc không còn đủ tồn để gửi.');
                }
                $movement = \App\Models\MaterialStockMovement::create([
                    'material_type' => 'raw_material', 'material_id' => $raw->id,
                    'movement_type' => 'ISSUE_SALE', 'direction' => 'out', 'quantity' => $quantity,
                    'unit' => $raw->unit, 'batch_number' => $row['batch'] ?: null,
                    'order_item_id' => $item->id, 'user_id' => auth()->id(),
                    'note' => 'Xuất bán theo đơn '.$order->order_code,
                ]);
                $issue->items()->create([
                    'item_name' => $raw->name, 'item_sku' => $raw->sku, 'lot_label' => $row['batch'] ?: null,
                    'unit' => $raw->unit, 'quantity' => $quantity,
                    'source_type' => \App\Models\MaterialStockMovement::class, 'source_id' => $movement->id,
                ]);
                $remainingToShip = round($remainingToShip - $quantity, 4);
            }
            $leftInLot = round($heldQuantity - $quantity, 4);
            if ($leftInLot > 0) {
                $remainingLots[] = array_merge($row, ['quantity' => $leftInLot]);
            }
        }
        if ($remainingToShip > 0.0001) {
            throw new DomainException('Không đủ số lượng theo lô đã xuất để gửi phần đã đóng.');
        }
        $actualQuantity = round((float) $item->actual_quantity + $packedQuantity, 4);
        $isComplete = $actualQuantity + 0.0001 >= (float) $item->quantity;
        $item->update([
            'actual_quantity' => $actualQuantity,
            'packed_quantity' => 0,
            'raw_material_packed_lots' => $remainingLots,
            'production_packing_status' => $isComplete ? 'packed' : 'pending',
            'production_packed_at' => $isComplete ? $item->production_packed_at : null,
        ]);
    }

    private function shipPackedRawMaterialOrder(Order $order, \App\Models\DeliveryAssignment $assignment, \App\Models\WarehouseStockIssue $issue): void
    {
        $items = $order->items;
        if ($items->isEmpty() || $items->contains(fn ($item) => ! $item->raw_material_id)) {
            throw new DomainException('Đơn không có đủ thông tin dược liệu để xuất kho.');
        }
        $materialIds = $items->pluck('raw_material_id')->map(fn ($id) => (int) $id)->unique()->sort()->values();
        if (\App\Models\RawMaterial::whereIn('id', $materialIds)->orderBy('id')->lockForUpdate()->get()->count() !== $materialIds->count()) {
            throw new DomainException('Dược liệu trong đơn không còn tồn tại.');
        }

        $hasShippedQuantity = false;
        $allItemsShipped = true;
        foreach ($items as $item) {
            if ((float) $item->packed_quantity > 0) {
                $this->shipPackedRawMaterialItem($order, $item, $issue);
                $hasShippedQuantity = true;
            }
            if ((float) $item->actual_quantity + 0.0001 < (float) $item->quantity) {
                $allItemsShipped = false;
            }
        }
        if (! $hasShippedQuantity) {
            throw new DomainException('Chưa có dòng DLT nào được đóng để xác nhận gửi.');
        }

        $assignment->update(['shipped_at' => now()]);
        $order->update([
            'status' => $allItemsShipped ? 'completed' : 'ready_to_ship',
            'warehouse_confirmed_at' => $allItemsShipped ? now() : null,
            'delivery_confirmed_at' => null,
            'delivery_confirmed_by' => null,
            'production_packaged_at' => null,
            'production_packaged_by' => null,
            'warehouse_packed_at' => null,
        ]);
    }

    private function decrementAllocatedLot(SalesOrderLotAllocation $allocation, float $quantity, int $productId, string $unit, Order $order, InventoryLedger $inventoryLedger): void
    {
        $lotRelations = [
            'supplier_batch_id' => [SupplierBatch::class, 'supplier_batch_id'],
            'production_finished_batch_id' => [ProductionFinishedBatch::class, 'production_finished_batch_id'],
        ];

        foreach ($lotRelations as $foreignKey => [$model, $movementForeignKey]) {
            if (! $allocation->{$foreignKey}) {
                continue;
            }

            $lot = $model::whereKey($allocation->{$foreignKey})->lockForUpdate()->firstOrFail();
            if ((float) $lot->current_quantity < $quantity) {
                throw new DomainException("Tồn lô không đủ để xuất đơn hàng {$order->order_code}.");
            }

            $inventoryLedger->post(
                $lot,
                'SALE_SHIPMENT',
                'out',
                $quantity,
                $unit,
                Order::class,
                $order->id,
                auth()->id(),
            );

            return;
        }

        throw new DomainException('Dòng đơn hàng chưa được giữ tồn theo lô.');
    }
}
