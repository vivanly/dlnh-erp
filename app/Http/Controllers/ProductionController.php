<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Ppcb;
use App\Models\Product;
use App\Models\ProductionFinishedBatch;
use App\Models\ProductionMaterialLot;
use App\Models\ProductionOrder;
use App\Models\RawMaterial;
use App\Models\SalesOrderLotAllocation;
use App\Models\SupplierBatch;
use App\Models\WarehouseStockIssue;
use App\Services\InventoryLedger;
use App\Services\ProductionLabelWorkflow;
use App\Services\SalesOrderPlanner;
use App\Services\SupplierBatchAvailability;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class ProductionController extends Controller
{
    private function userCanManageBom(): bool
    {
        $user = auth()->user();

        return $user && (
            (method_exists($user, 'isQADepartment') && $user->isQADepartment()) ||
            (method_exists($user, 'isITDepartment') && $user->isITDepartment())
        );
    }

    private function userCanWorkInWarehouse(): bool
    {
        $user = auth()->user();

        return $user && (
            (method_exists($user, 'isWarehouseDepartment') && $user->isWarehouseDepartment()) ||
            (method_exists($user, 'isWarehouseManager') && $user->isWarehouseManager()) ||
            (method_exists($user, 'isITDepartment') && $user->isITDepartment())
        );
    }

    private function userCanWorkInProduction(): bool
    {
        $user = auth()->user();

        return $user && (
            (method_exists($user, 'isProductionDepartment') && $user->isProductionDepartment()) ||
            (method_exists($user, 'isITDepartment') && $user->isITDepartment())
        );
    }

    private function userCanManageQuality(): bool
    {
        $user = auth()->user();

        return $user && (
            (method_exists($user, 'isQCDepartment') && $user->isQCDepartment()) ||
            (method_exists($user, 'isITDepartment') && $user->isITDepartment())
        );
    }

    private function userCanReleaseFinishedBatches(): bool
    {
        $user = auth()->user();

        return $user && (
            (method_exists($user, 'isQADepartment') && $user->isQADepartment()) ||
            (method_exists($user, 'isITDepartment') && $user->isITDepartment())
        );
    }

    public function index(Request $request)
    {
        $user = auth()->user();
        $canPlanOrders = $user && (
            (method_exists($user, 'isSalesDepartment') && $user->isSalesDepartment()) ||
            (method_exists($user, 'isITDepartment') && $user->isITDepartment())
        );
        abort_unless($user, 403);

        $productionOrders = ProductionOrder::with(['order.customer', 'order.productionOrders', 'product', 'materials.product', 'monthlyPlanLine.plan', 'makeupPlanLine.plan'])
            ->whereIn('status', ['pending_director_approval', 'released', 'materials_issued', 'production_started', 'production_reported'])
            ->when($request->filled('search'), function ($query) use ($request) {
                $search = trim($request->input('search'));
                $query->where(function ($subQuery) use ($search) {
                    $subQuery->where('production_code', 'like', "%{$search}%")
                        ->orWhereHas('order', function ($orderQuery) use ($search) {
                            $orderQuery->where('order_code', 'like', "%{$search}%");
                        })
                        ->orWhereHas('makeupPlanLine.plan', fn ($planQuery) => $planQuery->where('plan_code', 'like', "%{$search}%"))
                        ->orWhereHas('product', function ($productQuery) use ($search) {
                            $productQuery->where('name', 'like', "%{$search}%")
                                ->orWhere('sku', 'like', "%{$search}%");
                        })
                        ->orWhereHas('materials.product', function ($productQuery) use ($search) {
                            $productQuery->where('name', 'like', "%{$search}%")
                                ->orWhere('sku', 'like', "%{$search}%");
                        })
                        ->orWhereHas('materials.lots.supplierBatch', function ($batchQuery) use ($search) {
                            $batchQuery->where('batch_number', 'like', "%{$search}%");
                        })
                        ->orWhereHas('finishedBatches', function ($batchQuery) use ($search) {
                            $batchQuery->where('batch_number', 'like', "%{$search}%");
                        })
                        ->orWhereHas('allocatedFinishedBatches', function ($batchQuery) use ($search) {
                            $batchQuery->where('batch_number', 'like', "%{$search}%");
                        });
                });
            })
            ->latest()
            ->paginate($this->perPage($request))
            ->withQueryString();

        return view('production-orders.index', compact('productionOrders'));
    }

    public function outputReports(Request $request)
    {
        $query = ProductionOrder::with([
            'order',
            'orderItem',
            'product',
            'makeupPlanLine.demands.orderItem',
            'labelRequests.lines.prints.deliveries',
            'labelRequests.lines.packagings',
        ])
            ->where('status', 'production_started')
            ->when($request->filled('search'), function ($query) use ($request) {
                $search = trim($request->input('search'));
                $query->where(function ($subQuery) use ($search) {
                    $subQuery->where('production_code', 'like', "%{$search}%")
                        ->orWhereHas('order', fn ($orderQuery) => $orderQuery->where('order_code', 'like', "%{$search}%"))
                        ->orWhereHas('product', fn ($productQuery) => $productQuery
                            ->where('name', 'like', "%{$search}%")
                            ->orWhere('sku', 'like', "%{$search}%"));
                });
            });

        $readyOrders = $query->latest()->get()
            ->filter(fn (ProductionOrder $order) => ProductionLabelWorkflow::readyForOutputReport($order))
            ->values();
        $perPage = $this->perPage($request);
        $page = LengthAwarePaginator::resolveCurrentPage();
        $productionOrders = new LengthAwarePaginator(
            $readyOrders->forPage($page, $perPage)->values(),
            $readyOrders->count(),
            $perPage,
            $page,
            ['path' => $request->url(), 'query' => $request->query()],
        );

        return view('production.output-reports.index', compact('productionOrders'));
    }

    public function salesOrderPackingQueue(Request $request)
    {
        $orders = Order::with([
            'customer',
            'items.product',
            'items.rawMaterial',
            'items.manualLabelPrints.deliveries',
            'items.lotAllocations.supplierBatch',
            'items.lotAllocations.finishedBatch',
        ])
            ->where(function ($query) {
                $query->where(fn ($query) => $query->awaitingShipment()->where('order_type', '!=', 'DLT'))
                    ->orWhere(fn ($query) => $query->where('order_type', 'MIX')
                        ->whereNotNull('sales_approved_at')
                        ->whereNotIn('status', ['cancelled', 'completed'])
                        ->whereHas('items', fn ($query) => $query
                            ->where('production_packing_status', 'pending')
                            ->orWhere('packed_quantity', '>', 0)))
                    ->orWhere(fn ($query) => $query->where('order_type', 'DLT')
                        ->where('status', 'ready_to_ship')
                        ->whereNotNull('material_exported_at'));
            })
            ->whereNull('production_packaged_at')
            ->whereNull('warehouse_packed_at')
            ->when($request->filled('search'), function ($query) use ($request) {
                $search = trim($request->input('search'));
                $query->where(function ($subQuery) use ($search) {
                    $subQuery->where('order_code', 'like', "%{$search}%")
                        ->orWhereHas('customer', fn ($customer) => $customer->where('name', 'like', "%{$search}%"))
                        ->orWhereHas('items.product', fn ($product) => $product->where('name', 'like', "%{$search}%")
                            ->orWhere('sku', 'like', "%{$search}%"));
                });
            })
            ->orderBy('delivery_date')
            ->paginate($this->perPage($request))
            ->withQueryString();

        $canConfirmPacking = $this->userCanWorkInProduction();
        $labelWorkflow = app(\App\Services\ManualLabelWorkflow::class);
        $orders->getCollection()->each(fn (Order $order) => $order->items->each(
            fn (OrderItem $item) => $item->setAttribute('label_delivery_complete', $labelWorkflow->labelsDelivered($item))
        ));

        return view('production.sales-order-packings', compact('orders', 'canConfirmPacking'));
    }

    public function confirmSalesOrderPacking(Request $request, Order $order)
    {
        abort_unless($this->userCanWorkInProduction(), 403);

        if ($order->isMixOrder()) {
            if ($request->boolean('finalize')) {
                return $this->finalizeMixOrderPacking($order);
            }

            return $this->confirmMixOrderItemPacking($request, $order);
        }
        if ($order->order_type === 'DLT') {
            return $this->confirmDltOrderPacking($request, $order);
        }

        $order->load('items');
        $validated = $request->validate([
            'items' => ['required', 'array'],
            'items.*' => ['required', 'numeric', 'decimal:0,4', 'min:0'],
        ]);
        if (count($validated['items']) !== $order->items->count()) {
            return back()->withErrors(['items' => 'Vui lòng nhập số lượng đóng hàng cho tất cả sản phẩm.'])->withInput();
        }

        try {
            DB::transaction(function () use ($order, $validated) {
                $lockedOrder = Order::with(['items.product', 'items.lotAllocations'])
                    ->whereKey($order->id)
                    ->lockForUpdate()
                    ->firstOrFail();
                if ($lockedOrder->order_type === 'DLT'
                    || $lockedOrder->status !== 'ready_to_ship'
                    || ! $lockedOrder->qa_confirmed_at
                    || $lockedOrder->warehouse_confirmed_at
                    || $lockedOrder->production_packaged_at
                    || $lockedOrder->warehouse_packed_at) {
                    throw new DomainException('Đơn hàng không còn chờ Sản xuất đóng hàng.');
                }

                $submittedItemIds = array_map('intval', array_keys($validated['items']));
                $expectedItemIds = $lockedOrder->items->modelKeys();
                sort($submittedItemIds);
                sort($expectedItemIds);
                if ($submittedItemIds !== $expectedItemIds) {
                    throw new DomainException('Vui lòng nhập số lượng đóng hàng cho tất cả sản phẩm trong đơn.');
                }

                $hasPackedQuantity = false;
                foreach ($lockedOrder->items as $item) {
                    $packedQuantity = round((float) $validated['items'][$item->id], 4);
                    $availableReserved = $item->lotAllocations
                        ->where('status', 'reserved')
                        ->sum(fn ($allocation) => max(0, (float) $allocation->reserved_quantity - (float) $allocation->shipped_quantity));
                    if ($packedQuantity > $availableReserved) {
                        throw new DomainException("Số lượng đóng hàng {$item->product->name} vượt lượng đã phân lô còn lại.");
                    }

                    $remainingOrderQuantity = max(0, (float) $item->quantity - (float) $item->actual_quantity);
                    if ($packedQuantity > $remainingOrderQuantity) {
                        throw new DomainException("Số lượng đóng hàng {$item->product->name} vượt lượng còn lại của đơn.");
                    }

                    $item->update(['packed_quantity' => $packedQuantity]);
                    $hasPackedQuantity = $hasPackedQuantity || $packedQuantity > 0;
                }

                if (! $hasPackedQuantity) {
                    throw new DomainException('Đợt đóng hàng phải có ít nhất một sản phẩm với số lượng lớn hơn 0.');
                }

                $lockedOrder->update([
                    'production_packaged_at' => now(),
                    'production_packaged_by' => auth()->id(),
                ]);
            });
        } catch (DomainException $exception) {
            return back()->withInput()->withErrors(['items' => $exception->getMessage()]);
        }

        return redirect()->route('production.sales-orders.packing')
            ->with('success', 'Đã xác nhận đóng hàng theo đơn. Đơn đã chuyển sang Kế hoạch phân bổ xe.');
    }

    private function confirmDltOrderPacking(Request $request, Order $order)
    {
        $validated = $request->validate([
            'items' => ['required', 'array'],
            'items.*' => ['required', 'numeric', 'decimal:0,4', 'min:0'],
        ]);

        try {
            DB::transaction(function () use ($order, $validated) {
                $lockedOrder = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
                if ($lockedOrder->order_type !== 'DLT' || $lockedOrder->status !== 'ready_to_ship'
                    || ! $lockedOrder->material_exported_at || $lockedOrder->production_packaged_at
                    || $lockedOrder->warehouse_confirmed_at || $lockedOrder->warehouse_packed_at) {
                    throw new DomainException('Đơn DLT chưa xuất đủ nguyên liệu hoặc không còn chờ Sản xuất đóng gói.');
                }

                $items = $lockedOrder->items()->with('rawMaterial')->lockForUpdate()->get();
                if ($items->isEmpty()) {
                    throw new DomainException('Đơn DLT chưa có dòng nguyên liệu để đóng gói.');
                }

                $submittedItemIds = array_map('intval', array_keys($validated['items']));
                $expectedItemIds = $items->modelKeys();
                sort($submittedItemIds);
                sort($expectedItemIds);
                if ($submittedItemIds !== $expectedItemIds) {
                    throw new DomainException('Vui lòng nhập số lượng đóng cho tất cả dòng DLT.');
                }

                $labelWorkflow = app(\App\Services\ManualLabelWorkflow::class);
                $hasPackedQuantity = false;
                foreach ($items as $item) {
                    $remaining = round((float) $item->quantity - (float) $item->actual_quantity, 4);
                    $packedQuantity = round((float) $validated['items'][$item->id], 4);
                    $lots = $item->raw_material_packed_lots;
                    if ($packedQuantity > $remaining) {
                        throw new DomainException('Số lượng đóng vượt số lượng DLT còn lại của đơn.');
                    }
                    if ($packedQuantity <= 0) {
                        $item->update(['packed_quantity' => 0, 'production_packing_status' => $remaining > 0 ? 'pending' : 'packed']);
                        continue;
                    }
                    if ($item->material_export_status !== 'exported' || ! is_array($lots) || ! $lots
                        || collect($lots)->sum('quantity') + 0.0001 < $packedQuantity) {
                        throw new DomainException('Dòng DLT được chọn đóng chưa xuất đủ nguyên liệu theo lô.');
                    }
                    if ($lockedOrder->require_label_printing && ! $item->require_label_printing) {
                        throw new DomainException('Đơn DLT yêu cầu in nhãn nhưng dòng được chọn chưa cấu hình đối soát nhãn.');
                    }
                    if (! $labelWorkflow->labelsDelivered($item)) {
                        throw new DomainException('Chưa in và bàn giao đủ số nhãn yêu cầu cho dòng DLT được chọn.');
                    }

                    $item->update([
                        'packed_quantity' => $packedQuantity,
                        'production_packing_status' => 'packed',
                        'production_packed_at' => now(),
                    ]);
                    $hasPackedQuantity = true;
                }
                if (! $hasPackedQuantity) {
                    throw new DomainException('Lượt đóng hàng phải có ít nhất một dòng DLT với số lượng lớn hơn 0.');
                }

                $lockedOrder->update([
                    'production_packaged_at' => now(),
                    'production_packaged_by' => auth()->id(),
                ]);
            });
        } catch (DomainException $exception) {
            return back()->withErrors(['items' => $exception->getMessage()]);
        }

        return redirect()->route('production.sales-orders.packing')
            ->with('success', 'Đã xác nhận đóng gói đơn DLT. Đơn chờ Kế hoạch phân bổ xe.');
    }

    private function confirmMixOrderItemPacking(Request $request, Order $order)
    {
        $validated = $request->validate([
            'item_id' => ['required', 'integer'],
            'packed_quantity' => ['nullable', 'numeric', 'decimal:0,4', 'min:0'],
        ]);

        try {
            DB::transaction(function () use ($order, $validated, $request) {
                $locked = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
                if (! $locked->isMixOrder() || ! $locked->sales_approved_at
                    || in_array($locked->status, ['cancelled', 'completed'], true)
                    || $locked->production_packaged_at || $locked->warehouse_confirmed_at) {
                    throw new DomainException('Đơn không còn chờ đóng hàng.');
                }
                $item = $locked->items()->whereKey($validated['item_id'])->with('lotAllocations')->lockForUpdate()->first();
                if (! $item || $item->production_packing_status !== 'pending') {
                    throw new DomainException('Dòng hàng không còn chờ đóng hàng.');
                }
                $remaining = round((float) $item->quantity - (float) $item->actual_quantity, 4);
                if ($remaining <= 0) {
                    throw new DomainException('Dòng hàng không còn số lượng cần đóng.');
                }
                $packedQuantity = $request->filled('packed_quantity')
                    ? round((float) $validated['packed_quantity'], 4)
                    : $remaining;
                if ($packedQuantity <= 0 || $packedQuantity > $remaining) {
                    throw new DomainException('Số lượng đóng phải lớn hơn 0 và không vượt số lượng còn lại.');
                }

                if ($item->line_type === 'DLT') {
                    if ($item->material_export_status !== 'exported'
                        || ! app(\App\Services\ManualLabelWorkflow::class)->labelsDelivered($item)) {
                        throw new DomainException('Dòng dược liệu chưa xuất nguyên liệu hoặc chưa in và bàn giao đủ nhãn.');
                    }
                    $lots = $item->raw_material_packed_lots;
                    if (! is_array($lots) || ! $lots || collect($lots)->sum('quantity') + 0.0001 < $packedQuantity) {
                        throw new DomainException('Dòng dược liệu thiếu thông tin lô đã giữ.');
                    }
                } elseif (in_array($item->line_type, ['DLSC', 'VTCT', 'TPCN'], true)) {
                    $reserved = $item->lotAllocations->where('status', 'reserved')
                        ->sum(fn ($allocation) => max(0, (float) $allocation->reserved_quantity - (float) $allocation->shipped_quantity));
                    if ($locked->status !== 'ready_to_ship' || ! $locked->qa_confirmed_at || $reserved + 0.0001 < $remaining) {
                        throw new DomainException('Dòng sản phẩm chưa đủ hàng hoặc chưa hoàn tất kiểm tra chất lượng.');
                    }
                } else {
                    throw new DomainException('Loại hàng của dòng MIX không hợp lệ.');
                }

                $item->update([
                    'packed_quantity' => $packedQuantity,
                    'material_export_status' => $item->line_type === 'DLT' ? 'exported' : 'skipped',
                    'production_packing_status' => 'packed',
                    'production_packed_at' => now(),
                ]);
            });
        } catch (DomainException $exception) {
            return back()->withErrors(['items' => $exception->getMessage()]);
        }

        return back()->with('success', 'Đã xác nhận đóng hàng cho dòng MIX.');
    }

    private function finalizeMixOrderPacking(Order $order)
    {
        try {
            DB::transaction(function () use ($order) {
                $locked = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
                if (! $locked->isMixOrder() || ! $locked->hasRequiredShipmentApproval()
                    || in_array($locked->status, ['cancelled', 'completed'], true)
                    || $locked->production_packaged_at || $locked->warehouse_confirmed_at
                    || ! $locked->hasPackedMixItemsForShipment()) {
                    throw new DomainException('Chọn và xác nhận đóng ít nhất một dòng trước khi chốt lượt gửi MIX.');
                }

                $locked->update([
                    'production_packaged_at' => now(),
                    'production_packaged_by' => auth()->id(),
                ]);
            });
        } catch (DomainException $exception) {
            return back()->withErrors(['items' => $exception->getMessage()]);
        }

        return redirect()->route('production.sales-orders.packing')->with('success', 'Đã chốt các dòng đã đóng cho lượt gửi MIX.');
    }

    public function showOutputReport(ProductionOrder $productionOrder)
    {
        if ($productionOrder->status !== 'production_started') {
            return redirect()->route('production.output-reports.index')
                ->with('error', 'Chỉ lệnh đang sản xuất mới được xác nhận sản lượng.');
        }

        $productionOrder->load([
            'order',
            'orderItem',
            'product',
            'materials.product',
            'materials.lots.supplierBatch',
            'stockIssues',
            'labelRequests.lines.prints.deliveries',
            'labelRequests.lines.packagings',
        ]);
        if (! ProductionLabelWorkflow::readyForOutputReport($productionOrder)) {
            return redirect()->route('production.work-orders.show', $productionOrder)
                ->with('error', 'Chỉ xác nhận sản lượng sau khi nhãn được in, cấp phát và đóng gói đủ.');
        }
        $productionOrder->labelRequests->each(function ($labelRequest) {
            $labelRequest->lines->each(function ($line) {
                $line->setAttribute('label_stats', ProductionLabelWorkflow::lineStats($line));
            });
        });

        $canReportOutput = $this->userCanWorkInProduction();

        return view('production.output-reports.show', compact('productionOrder', 'canReportOutput'));
    }

    public function qaFinishedBatches(Request $request)
    {
        abort_unless(auth()->check(), 403);
        $canManageQuality = $this->userCanManageQuality();

        $batches = ProductionFinishedBatch::with(['product', 'productionOrder.order', 'orderAllocations.productionOrder', 'ppcb'])
            ->awaitingQcAction()
            ->when($request->filled('search'), function ($query) use ($request) {
                $search = trim($request->input('search'));
                $query->where(function ($query) use ($search) {
                    $query->where('batch_number', 'like', "%{$search}%")
                        ->orWhere('provisional_batch_number', 'like', "%{$search}%")
                        ->orWhereHas('product', fn ($product) => $product->where('name', 'like', "%{$search}%"));
                });
            })
            ->latest()
            ->paginate($this->perPage($request))
            ->withQueryString();

        return view('qa.production-batches', compact('batches', 'canManageQuality'));
    }

    public function finishedBatchesAwaitingQaRelease(Request $request)
    {
        $canReleaseBatches = $this->userCanReleaseFinishedBatches();

        $batches = ProductionFinishedBatch::with(['product', 'qcApprover'])
            ->awaitingQaRelease()
            ->when($request->filled('search'), function ($query) use ($request) {
                $search = trim($request->input('search'));
                $query->where(function ($query) use ($search) {
                    $query->where('batch_number', 'like', "%{$search}%")
                        ->orWhere('qc_test_report', 'like', "%{$search}%")
                        ->orWhereHas('product', function ($productQuery) use ($search) {
                            $productQuery->where('name', 'like', "%{$search}%")
                                ->orWhere('sku', 'like', "%{$search}%");
                        });
                });
            })
            ->latest('warehouse_received_at')
            ->paginate($this->perPage($request))
            ->withQueryString();

        return view('qa.production-batch-releases', compact('batches', 'canReleaseBatches'));
    }

    public function batchAssignmentQueue(Request $request)
    {
        abort_unless(auth()->check(), 403);

        $canManageLots = $this->userCanManageBom();
        $productionOrders = ProductionOrder::with(['product', 'order', 'orderItem', 'monthlyPlanLine.plan', 'makeupPlanLine.plan'])
            ->awaitingBatchAssignment()
            ->when($request->filled('search'), function ($query) use ($request) {
                $search = trim($request->input('search'));
                $query->where(function ($query) use ($search) {
                    $query->where('production_code', 'like', "%{$search}%")
                        ->orWhereHas('product', fn ($product) => $product->where('name', 'like', "%{$search}%")->orWhere('sku', 'like', "%{$search}%"))
                        ->orWhereHas('order', fn ($order) => $order->where('order_code', 'like', "%{$search}%"))
                        ->orWhereHas('makeupPlanLine.plan', fn ($plan) => $plan->where('plan_code', 'like', "%{$search}%"));
                });
            })
            ->latest()
            ->paginate($this->perPage($request))
            ->withQueryString();

        return view('qa.production-batch-assignments', [
            'productionOrders' => $productionOrders,
            'canManageLots' => $canManageLots,
            'ppcbs' => $canManageLots ? Ppcb::query()->orderBy('ten_ppcb')->get(['id', 'ma', 'ten_ppcb']) : collect(),
        ]);
    }

    public function createInternalLot(Request $request)
    {
        abort_unless($this->userCanManageBom(), 403);

        $sourceProductionOrder = null;
        if ($request->filled('production_order_id')) {
            $sourceProductionOrder = ProductionOrder::with('product')
                ->whereKey($request->integer('production_order_id'))
                ->where('status', 'completed')
                ->where('pending_finished_quantity', '>', 0)
                ->firstOrFail();
        }

        $products = Product::query()->orderBy('name')->get(['id', 'name', 'sku', 'unit', 'classification', 'origin']);
        $ppcbs = Ppcb::query()->orderBy('ten_ppcb')->get(['id', 'ma', 'ten_ppcb']);
        $availableProductionOrders = ProductionOrder::with(['product', 'monthlyPlanLine.plan', 'makeupPlanLine.plan'])
            ->where('status', 'completed')
            ->where('pending_finished_quantity', '>', 0)
            ->orderByDesc('completed_at')
            ->get();

        return view('qa.internal-lots.create', compact('products', 'ppcbs', 'sourceProductionOrder', 'availableProductionOrders'));
    }

    public function internalLotsIndex(Request $request)
    {
        abort_unless(auth()->check(), 403);
        $canManageLots = $this->userCanManageBom();

        $batches = ProductionFinishedBatch::with(['product', 'productionOrder', 'orderAllocations.productionOrder', 'ppcb'])
            ->withCount(['salesOrderAllocations', 'inventoryMovements', 'inputs', 'codeHistories'])
            ->withSum(['inventoryMovements as received_quantity' => fn ($query) => $query->where('direction', 'in')], 'quantity')
            ->when($request->filled('search'), function ($query) use ($request) {
                $search = trim($request->input('search'));
                $query->where(function ($subQuery) use ($search) {
                    $subQuery->where('batch_number', 'like', "%{$search}%")
                        ->orWhere('provisional_batch_number', 'like', "%{$search}%")
                        ->orWhere('origin', 'like', "%{$search}%")
                        ->orWhere('qc_test_report', 'like', "%{$search}%")
                        ->orWhere('license_number', 'like', "%{$search}%")
                        ->orWhereHas('product', fn ($product) => $product->where('name', 'like', "%{$search}%")->orWhere('sku', 'like', "%{$search}%"))
                        ->orWhereHas('ppcb', fn ($ppcb) => $ppcb->where('ma', 'like', "%{$search}%")->orWhere('ten_ppcb', 'like', "%{$search}%"))
                        ->orWhereHas('productionOrder', fn ($order) => $order->where('production_code', 'like', "%{$search}%"))
                        ->orWhereHas('orderAllocations.productionOrder', fn ($order) => $order->where('production_code', 'like', "%{$search}%"));
                });
            })
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->input('status')))
            ->latest()
            ->paginate($this->perPage($request))
            ->withQueryString();

        foreach ($batches as $batch) {
            $batch->setAttribute('can_delete', $this->canDeleteInternalLot($batch));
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

        $availableProductionOrders = ProductionOrder::with('product')
            ->where('status', 'completed')
            ->where('pending_finished_quantity', '>', 0)
            ->orderByDesc('completed_at')
            ->get();

        $lotsToClose = ProductionFinishedBatch::with('product')
            ->where('status', 'active')
            ->where('current_quantity', '<=', 0.000001)
            ->where('pending_warehouse_quantity', '<=', 0.000001)
            ->where('qc_result', 'passed')
            ->whereNotNull('qc_test_report_file')
            ->whereDoesntHave('salesOrderAllocations', function ($query) {
                $query->where('status', 'reserved')
                    ->whereRaw('reserved_quantity - shipped_quantity > 0.000001');
            })
            ->latest()
            ->paginate($this->perPage($request), ['*'], 'close_page')
            ->withQueryString();

        return view('qa.internal-lots.index', compact('batches', 'lotsToClose', 'canManageLots', 'availableProductionOrders'));
    }

    public function editInternalLot(ProductionFinishedBatch $productionFinishedBatch)
    {
        abort_unless($this->userCanManageBom(), 403);

        $productionFinishedBatch->load(['product', 'productionOrder', 'orderAllocations.productionOrder']);
        $products = Product::query()->orderBy('name')->get(['id', 'name', 'sku', 'unit', 'classification', 'origin']);
        $ppcbs = Ppcb::query()->orderBy('ten_ppcb')->get(['id', 'ma', 'ten_ppcb']);
        $canEditDefinition = $this->canEditInternalLotDefinition($productionFinishedBatch);
        $canEditProductionAllocations = $this->canEditInternalLotProductionAllocations($productionFinishedBatch);
        $existingProductionOrderIds = $productionFinishedBatch->orderAllocations->pluck('production_order_id')->all();
        if ($productionFinishedBatch->orderAllocations->isEmpty() && $productionFinishedBatch->production_order_id) {
            $existingProductionOrderIds[] = $productionFinishedBatch->production_order_id;
        }
        $availableProductionOrders = ProductionOrder::with('product')
            ->where('status', 'completed')
            ->where(function ($query) use ($existingProductionOrderIds) {
                $query->where('pending_finished_quantity', '>', 0);
                if ($existingProductionOrderIds) {
                    $query->orWhereIn('id', $existingProductionOrderIds);
                }
            })
            ->orderByDesc('completed_at')
            ->get();

        return view('qa.internal-lots.edit', compact('productionFinishedBatch', 'products', 'ppcbs', 'canEditDefinition', 'canEditProductionAllocations', 'availableProductionOrders'));
    }

    public function updateInternalLot(Request $request, ProductionFinishedBatch $productionFinishedBatch)
    {
        abort_unless($this->userCanManageBom(), 403);

        $validated = $request->validate([
            'batch_number' => ['required', 'string', 'max:255', 'unique:production_finished_batches,batch_number,'.$productionFinishedBatch->id],
            'product_id' => ['nullable', 'exists:products,id'],
            'planned_quantity' => ['nullable', 'numeric', 'gt:0'],
            'mfg_date' => ['nullable', 'date'],
            'exp_date' => ['nullable', 'date', 'after_or_equal:mfg_date'],
            'origin' => ['nullable', 'string', 'max:255'],
            'ppcb_id' => ['nullable', 'exists:ppcb,id'],
            'license_number' => ['nullable', 'string', 'max:255'],
            'production_order_allocations' => ['sometimes', 'array'],
            'production_order_allocations.*' => ['nullable', 'numeric', 'gte:0'],
        ]);

        try {
            DB::transaction(function () use ($productionFinishedBatch, $validated) {
                $batch = ProductionFinishedBatch::whereKey($productionFinishedBatch->id)->lockForUpdate()->firstOrFail();
                $productionOrder = $batch->production_order_id
                    ? ProductionOrder::whereKey($batch->production_order_id)->lockForUpdate()->first()
                    : null;
                $canEditDefinition = $this->canEditInternalLotDefinition($batch);
                $canEditProductionAllocations = $this->canEditInternalLotProductionAllocations($batch);
                $newCode = trim($validated['batch_number']);
                if (array_key_exists('production_order_allocations', $validated) && ! $canEditProductionAllocations) {
                    throw new DomainException('Khong the sua phan bo lenh sau khi QA duyet hoac Kho da nhap lo.');
                }
                if ($newCode !== $batch->batch_number && $batch->salesOrderAllocations()->whereHas('labelPrints')->exists()) {
                    throw new DomainException('Không thể đổi số lô sau khi đã in nhãn cho đơn hàng.');
                }
                if ($newCode !== $batch->batch_number && $productionOrder && (
                    $productionOrder->status !== 'released'
                    || $productionOrder->materials_issued_at
                    || (float) $productionOrder->actual_quantity > 0
                )) {
                    throw new DomainException('Không thể đổi số lô sau khi lệnh đã bắt đầu xuất nguyên liệu hoặc sản xuất.');
                }
                if (! $canEditDefinition && (isset($validated['product_id']) || isset($validated['planned_quantity']))) {
                    throw new DomainException('Không thể đổi sản phẩm hoặc cỡ lô sau khi lô đã được nhập kho, phân bổ hoặc phát sinh giao dịch.');
                }

                if ($newCode !== $batch->batch_number) {
                    $batch->codeHistories()->create([
                        'old_batch_number' => $batch->batch_number,
                        'new_batch_number' => $newCode,
                        'changed_by' => auth()->id(),
                    ]);
                }

                $updates = [
                    'batch_number' => $newCode,
                    'mfg_date' => $validated['mfg_date'] ?? null,
                    'exp_date' => $validated['exp_date'] ?? null,
                    'origin' => $validated['origin'] ?? null,
                    'ppcb_id' => $validated['ppcb_id'] ?? null,
                    'license_number' => $validated['license_number'] ?? null,
                ];
                if ($canEditDefinition) {
                    $product = Product::findOrFail($validated['product_id']);
                    $updates['product_id'] = $product->id;
                    $updates['unit'] = $product->unit;
                    $updates['planned_quantity'] = $validated['planned_quantity'];
                    $updates['pending_warehouse_quantity'] = $batch->status === 'planned'
                        ? 0
                        : $validated['planned_quantity'];
                }

                $batch->update($updates);
                if ($productionOrder && $newCode !== $productionOrder->provisional_batch_number) {
                    $productionOrder->update(['provisional_batch_number' => $newCode]);
                    $batch->update([
                        'batch_number_assigned_at' => now(),
                        'batch_number_assigned_by' => auth()->id(),
                    ]);
                }
                if (array_key_exists('production_order_allocations', $validated)) {
                    $this->syncInternalLotProductionAllocations($batch, $validated['production_order_allocations'] ?? []);
                }
            });
        } catch (DomainException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }

        return redirect()->route('qa.internal-lots.index')->with('success', 'Đã cập nhật lô nội bộ.');
    }

    public function destroyInternalLot(ProductionFinishedBatch $productionFinishedBatch)
    {
        abort_unless($this->userCanManageBom(), 403);

        try {
            DB::transaction(function () use ($productionFinishedBatch) {
                $batch = ProductionFinishedBatch::whereKey($productionFinishedBatch->id)->lockForUpdate()->firstOrFail();
                if (! $this->canDeleteInternalLot($batch)) {
                    throw new DomainException('Chỉ xóa được lô độc lập chưa nhập kho và chưa được phân bổ hoặc ghi nhận giao dịch.');
                }
                $batch->delete();
            });
        } catch (DomainException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return redirect()->route('qa.internal-lots.index')->with('success', 'Đã xóa lô nội bộ chưa phát sinh giao dịch.');
    }

    private function canEditInternalLotDefinition(ProductionFinishedBatch $batch): bool
    {
        return ! $batch->production_order_id
            && ! $batch->orderAllocations()->exists()
            && ! $batch->warehouse_received_at
            && (float) $batch->current_quantity <= 0.000001
            && ! $batch->salesOrderAllocations()->exists()
            && ! $batch->inventoryMovements()->exists()
            && ! $batch->inputs()->exists();
    }

    private function canEditInternalLotProductionAllocations(ProductionFinishedBatch $batch): bool
    {
        return $batch->status === 'pending_qa'
            && ! $batch->production_order_id
            && ! $batch->qc_approved_at
            && ! $batch->qc_test_report_file
            && ! $batch->warehouse_received_at
            && (float) $batch->current_quantity <= 0.000001
            && ! $batch->salesOrderAllocations()->exists()
            && ! $batch->inventoryMovements()->exists();
    }

    private function syncInternalLotProductionAllocations(ProductionFinishedBatch $batch, array $requestedAllocations): void
    {
        $newAllocations = collect($requestedAllocations)
            ->mapWithKeys(fn ($quantity, $orderId) => [(int) $orderId => (float) ($quantity ?? 0)])
            ->filter(fn ($quantity) => $quantity > 0);
        $newTotal = (float) $newAllocations->sum();
        if ($newTotal > (float) $batch->planned_quantity + 0.000001) {
            throw new DomainException('Tong san luong phan bo khong duoc vuot suc chua cua lo.');
        }

        $existingAllocations = $batch->orderAllocations()->get();
        $previousAllocations = $existingAllocations->mapWithKeys(
            fn ($allocation) => [(int) $allocation->production_order_id => (float) $allocation->quantity],
        );
        if ($previousAllocations->isEmpty() && $batch->production_order_id && (float) $batch->initial_quantity > 0) {
            $previousAllocations->put((int) $batch->production_order_id, (float) $batch->initial_quantity);
        }

        $orderIds = $previousAllocations->keys()->merge($newAllocations->keys())->unique()->sort()->values();
        $orders = ProductionOrder::whereIn('id', $orderIds)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        if ($orders->count() !== $orderIds->count()) {
            throw new DomainException('Khong tim thay mot lenh san xuat dang lien ket.');
        }

        foreach ($previousAllocations as $orderId => $quantity) {
            $orders->get($orderId)->increment('pending_finished_quantity', $quantity);
        }

        $batch->orderAllocations()->delete();
        $batch->inputs()->delete();

        foreach ($newAllocations as $orderId => $quantity) {
            $order = $orders->get($orderId);
            if (
                $order->status !== 'completed'
                || (int) $order->product_id !== (int) $batch->product_id
                || (float) $order->pending_finished_quantity + 0.000001 < $quantity
            ) {
                throw new DomainException('Lenh phai hoan thanh, dung san pham va con du san luong chua phan bo.');
            }
            if ($order->finishedBatches()->exists()) {
                throw new DomainException('Lệnh đã có lô được gán trước sản xuất; không thể phân bổ đầu ra của lệnh sang lô khác.');
            }

            $availableBeforeAllocation = (float) $order->pending_finished_quantity;
            $batch->orderAllocations()->create([
                'production_order_id' => $order->id,
                'quantity' => $quantity,
            ]);
            $order->decrement('pending_finished_quantity', $quantity);
            $this->allocateOrderInputsToBatch($order, $batch, $quantity, $availableBeforeAllocation);
        }

        $batch->update([
            'production_order_id' => $newAllocations->count() === 1 ? $newAllocations->keys()->first() : null,
            'initial_quantity' => $newTotal,
            'pending_warehouse_quantity' => max(
                0,
                $newTotal - (float) $batch->inventoryMovements()->where('direction', 'in')->sum('quantity'),
            ),
        ]);
    }

    private function canDeleteInternalLot(ProductionFinishedBatch $batch): bool
    {
        return ! $batch->production_order_id
            && ! $batch->orderAllocations()->exists()
            && ! $batch->warehouse_received_at
            && (float) $batch->current_quantity <= 0.000001
            && ((float) $batch->pending_warehouse_quantity > 0 || $batch->status === 'planned')
            && ! $batch->salesOrderAllocations()->exists()
            && ! $batch->inventoryMovements()->exists()
            && ! $batch->inputs()->exists()
            && ! $batch->codeHistories()->exists();
    }

    public function storeInternalLot(Request $request)
    {
        abort_unless($this->userCanManageBom(), 403);

        $validated = $request->validate([
            'product_id' => ['required', 'exists:products,id'],
            'batch_number' => ['required', 'string', 'max:255', 'unique:production_finished_batches,batch_number'],
            'ppcb_id' => ['nullable', 'exists:ppcb,id'],
            'planned_quantity' => ['required', 'numeric', 'gt:0'],
            'mfg_date' => ['nullable', 'date'],
            'exp_date' => ['nullable', 'date', 'after_or_equal:mfg_date'],
            'license_number' => ['nullable', 'string', 'max:255'],
            'production_order_allocations' => ['nullable', 'array'],
            'production_order_allocations.*' => ['nullable', 'numeric', 'gt:0'],
        ]);

        try {
            DB::transaction(function () use ($validated) {
                $product = Product::findOrFail($validated['product_id']);
                $capacity = (float) $validated['planned_quantity'];
                $batch = ProductionFinishedBatch::create([
                    'product_id' => $product->id,
                    'origin' => $product->origin,
                    'ppcb_id' => $validated['ppcb_id'] ?? null,
                    'license_number' => $validated['license_number'] ?? null,
                    'batch_number' => trim($validated['batch_number']),
                    'provisional_batch_number' => trim($validated['batch_number']),
                    'planned_quantity' => $capacity,
                    'initial_quantity' => 0,
                    'current_quantity' => 0,
                    'pending_warehouse_quantity' => 0,
                    'unit' => $product->unit,
                    'mfg_date' => $validated['mfg_date'] ?? null,
                    'exp_date' => $validated['exp_date'] ?? null,
                    'status' => 'pending_qa',
                ]);

                $allocations = collect($validated['production_order_allocations'] ?? [])
                    ->mapWithKeys(fn ($quantity, $orderId) => [(int) $orderId => (float) $quantity])
                    ->filter(fn ($quantity) => $quantity > 0);
                $allocationTotal = (float) $allocations->sum();
                if ($allocationTotal > $capacity + 0.000001) {
                    throw new DomainException('Total allocated production quantity cannot exceed the lot capacity.');
                }

                foreach ($allocations as $orderId => $quantity) {
                    $order = ProductionOrder::whereKey($orderId)->lockForUpdate()->firstOrFail();
                    if (
                        $order->status !== 'completed'
                        || (int) $order->product_id !== (int) $product->id
                        || (float) $order->pending_finished_quantity + 0.000001 < $quantity
                    ) {
                        throw new DomainException('A selected production order has insufficient unallocated output or a different product.');
                    }
                    if ($order->finishedBatches()->exists()) {
                        throw new DomainException('Lệnh đã có lô được gán trước sản xuất; không thể gộp đầu ra vào lô độc lập khác.');
                    }

                    $availableBeforeAllocation = (float) $order->pending_finished_quantity;
                    $existingAllocation = $batch->orderAllocations()->where('production_order_id', $order->id)->first();
                    $batch->orderAllocations()->updateOrCreate(
                        ['production_order_id' => $order->id],
                        ['quantity' => (float) ($existingAllocation?->quantity ?? 0) + $quantity],
                    );
                    $order->decrement('pending_finished_quantity', $quantity);
                    $this->allocateOrderInputsToBatch($order, $batch, $quantity, $availableBeforeAllocation);
                }

                $batch->update([
                    'initial_quantity' => $allocationTotal,
                    'pending_warehouse_quantity' => $capacity,
                ]);
            });
        } catch (DomainException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }

        return redirect()->route('qa.internal-lots.index')
            ->with('success', 'Đã tạo mã lô độc lập với sản lượng/lệnh sản xuất. QA có thể phân bổ lượng dự kiến ngay; Kho nhập số lượng thực tế theo từng lần, không vượt lượng dự kiến.');
    }

    public function allocateProductionOrderToLot(Request $request, ProductionFinishedBatch $productionFinishedBatch)
    {
        abort_unless($this->userCanManageBom(), 403);
        $validated = $request->validate([
            'production_order_id' => ['required', 'integer', 'exists:production_orders,id'],
            'quantity' => ['required', 'numeric', 'gt:0'],
        ]);

        try {
            DB::transaction(function () use ($productionFinishedBatch, $validated) {
                $batch = ProductionFinishedBatch::whereKey($productionFinishedBatch->id)->lockForUpdate()->firstOrFail();
                if (
                    ! in_array($batch->status, ['pending_qa', 'active'], true)
                    || $batch->qc_approved_at !== null
                    || $batch->qc_test_report_file !== null
                    || ((float) $batch->initial_quantity > (float) $batch->orderAllocations()->sum('quantity') + 0.000001)
                ) {
                    throw new DomainException('Production can only be allocated before QA approval and must belong to the same lot genealogy.');
                }

                $order = ProductionOrder::whereKey($validated['production_order_id'])->lockForUpdate()->firstOrFail();
                $quantity = (float) $validated['quantity'];
                if ($batch->production_order_id && (int) $batch->production_order_id !== (int) $order->id) {
                    throw new DomainException('Lô đã được gán trước sản xuất cho một lệnh khác; không thể gộp đầu ra từ nhiều lệnh vào cùng lô.');
                }
                if (
                    $order->status !== 'completed'
                    || (int) $order->product_id !== (int) $batch->product_id
                    || (float) $order->pending_finished_quantity + 0.000001 < $quantity
                ) {
                    throw new DomainException('The production order must have enough unallocated output and match the lot product.');
                }
                if ($order->finishedBatches()->exists()) {
                    throw new DomainException('Lệnh đã có lô được gán trước sản xuất; không thể phân bổ đầu ra của lệnh sang lô khác.');
                }
                if ((float) $batch->initial_quantity + $quantity > (float) $batch->planned_quantity + 0.000001) {
                    throw new DomainException('Allocated output cannot exceed the lot capacity.');
                }

                $availableBeforeAllocation = (float) $order->pending_finished_quantity;
                $existingAllocation = $batch->orderAllocations()->where('production_order_id', $order->id)->first();
                $newInitialQuantity = (float) $batch->initial_quantity + $quantity;
                $batch->orderAllocations()->updateOrCreate(
                    ['production_order_id' => $order->id],
                    ['quantity' => (float) ($existingAllocation?->quantity ?? 0) + $quantity],
                );
                $batch->update([
                    'initial_quantity' => $newInitialQuantity,
                    'pending_warehouse_quantity' => max(
                        0,
                        $newInitialQuantity
                            - (float) $batch->inventoryMovements()->where('direction', 'in')->sum('quantity'),
                    ),
                    'status' => $batch->warehouse_received_at ? 'active' : 'pending_qa',
                ]);
                $order->decrement('pending_finished_quantity', $quantity);
                $this->allocateOrderInputsToBatch($order, $batch, $quantity, $availableBeforeAllocation);
            });
        } catch (DomainException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }

        return back()->with('success', 'Production output was allocated to the internal lot.');
    }

    public function closeFinishedBatch(ProductionFinishedBatch $productionFinishedBatch)
    {
        abort_unless($this->userCanManageBom(), 403);

        try {
            DB::transaction(function () use ($productionFinishedBatch) {
                $batch = ProductionFinishedBatch::whereKey($productionFinishedBatch->id)->lockForUpdate()->firstOrFail();
                if ($batch->status !== 'active') {
                    throw new DomainException('Chỉ chốt được lô đã QC đạt và đang hoạt động.');
                }
                if ($batch->qc_result !== 'passed' || ! $batch->qc_test_report_file) {
                    throw new DomainException('Chỉ chốt lô đã có PKN đạt do QC xác nhận.');
                }
                if ((float) $batch->current_quantity > 0.000001 || (float) $batch->pending_warehouse_quantity > 0.000001) {
                    throw new DomainException('Lô vẫn còn tồn thực tế hoặc lượng chờ Kho nhập.');
                }
                $reservedQuantity = (float) SalesOrderLotAllocation::query()
                    ->where('production_finished_batch_id', $batch->id)
                    ->where('status', 'reserved')
                    ->selectRaw('COALESCE(SUM(reserved_quantity - shipped_quantity), 0) as reserved_quantity')
                    ->value('reserved_quantity');
                if ($reservedQuantity > 0.000001) {
                    throw new DomainException('Lô còn số lượng đã giữ cho đơn chưa giao.');
                }

                $batch->update(['status' => 'closed']);
            });
        } catch (DomainException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()->with('success', 'Đã chốt lô thành phẩm đã dùng hết.');
    }

    private function allocateOrderInputsToBatch(ProductionOrder $order, ProductionFinishedBatch $batch, float $quantity, float $unallocatedBefore): void
    {
        $order->loadMissing('materials.lots.finishedBatchInputs');
        $actualQuantity = (float) $order->actual_quantity;
        if ($actualQuantity <= 0) {
            throw new DomainException('Production order has no confirmed actual output to allocate.');
        }

        $isFinalAllocation = $quantity >= $unallocatedBefore - 0.000001;
        foreach ($order->materials as $material) {
            foreach ($material->lots as $materialLot) {
                $consumed = max(0, (float) $materialLot->issued_quantity - (float) $materialLot->returned_quantity);
                $alreadyAssigned = (float) $materialLot->finishedBatchInputs()->sum('consumed_quantity');
                $remaining = max(0, $consumed - $alreadyAssigned);
                $inputQuantity = $isFinalAllocation
                    ? $remaining
                    : min($remaining, round($consumed * $quantity / $actualQuantity, 4));
                if ($inputQuantity <= 0) {
                    continue;
                }

                $existingInput = $batch->inputs()->where('production_material_lot_id', $materialLot->id)->first();
                if ($existingInput) {
                    $existingInput->update(['consumed_quantity' => (float) $existingInput->consumed_quantity + $inputQuantity]);
                } else {
                    $batch->inputs()->create([
                        'production_material_lot_id' => $materialLot->id,
                        'consumed_quantity' => $inputQuantity,
                        'unit' => $material->unit,
                    ]);
                }
            }
        }
    }

    public function recordFinishedBatchQcResult(Request $request, ProductionFinishedBatch $productionFinishedBatch)
    {
        abort_unless($this->userCanManageQuality(), 403);

        $validated = $request->validate([
            'qc_test_report' => ['required', 'string', 'max:255'],
            'qc_date' => ['required', 'date'],
            'qc_test_report_file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
            'qc_result' => ['required', 'in:passed,failed'],
        ]);

        $oldReportPath = $productionFinishedBatch->qc_test_report_file;
        $reportPath = null;

        try {
            DB::transaction(function () use ($productionFinishedBatch, $validated, $request, &$reportPath) {
                $batch = ProductionFinishedBatch::whereKey($productionFinishedBatch->id)->lockForUpdate()->firstOrFail();
                if ($batch->status !== 'active' || ! $batch->warehouse_received_at) {
                    throw new DomainException('QC chỉ kiểm nghiệm lô sau khi Kho đã nhập thành phẩm.');
                }
                if ($batch->qc_approved_at || $batch->qa_approved_at) {
                    throw new DomainException('Lô đã được QC duyệt; không thể thay đổi kết quả PKN đã ban hành.');
                }

                $reportPath = $request->file('qc_test_report_file')->store('qc-reports', 'local');

                $batch->update([
                    'qc_test_report' => trim($validated['qc_test_report']),
                    'qc_date' => $validated['qc_date'],
                    'qc_test_report_file' => $reportPath,
                    'qc_result' => $validated['qc_result'],
                    'qc_approved_at' => null,
                    'qc_approved_by' => null,
                ]);
            });
        } catch (DomainException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        if ($oldReportPath && $oldReportPath !== $reportPath) {
            Storage::disk('local')->delete($oldReportPath);
        }

        return back()->with('success', $validated['qc_result'] === 'passed'
            ? 'Đã ghi nhận PKN đạt. QC cần duyệt phiếu; sau đó QA ban hành lô trước khi Kho được phân bổ.'
            : 'Đã ghi nhận PKN không đạt; lô bị chặn xuất giao.');
    }

    public function approveFinishedBatchQc(ProductionFinishedBatch $productionFinishedBatch)
    {
        abort_unless($this->userCanManageQuality(), 403);

        try {
            DB::transaction(function () use ($productionFinishedBatch) {
                $batch = ProductionFinishedBatch::whereKey($productionFinishedBatch->id)
                    ->lockForUpdate()
                    ->firstOrFail();
                if (
                    $batch->status !== 'active'
                    || ! $batch->warehouse_received_at
                    || $batch->qc_result !== 'passed'
                    || ! $batch->qc_test_report_file
                    || $batch->qc_approved_at
                    || $batch->qa_approved_at
                ) {
                    throw new DomainException('Chỉ QC được duyệt phiếu kiểm nghiệm của lô đã nhập kho và có PKN đạt.');
                }

                $batch->update([
                    'qc_approved_at' => now(),
                    'qc_approved_by' => auth()->id(),
                ]);
            });
        } catch (DomainException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()->with('success', 'QC đã duyệt phiếu kiểm nghiệm. Lô chuyển QA xem xét ban hành.');
    }

    public function releaseFinishedBatch(ProductionFinishedBatch $productionFinishedBatch)
    {
        abort_unless($this->userCanReleaseFinishedBatches(), 403);

        try {
            DB::transaction(function () use ($productionFinishedBatch) {
                $batch = ProductionFinishedBatch::whereKey($productionFinishedBatch->id)
                    ->lockForUpdate()
                    ->firstOrFail();
                if (
                    $batch->status !== 'active'
                    || ! $batch->warehouse_received_at
                    || $batch->qc_result !== 'passed'
                    || ! $batch->qc_test_report_file
                    || ! $batch->qc_approved_at
                    || $batch->qa_approved_at
                ) {
                    throw new DomainException('Chỉ QA được ban hành lô đã nhập kho, có PKN đạt và đã được QC duyệt phiếu.');
                }

                $batch->update([
                    'qa_approved_at' => now(),
                    'qa_approved_by' => auth()->id(),
                ]);

                $batch->loadMissing('productionOrder.makeupPlanLine.plan');
                $makeupPlanLine = $batch->productionOrder?->makeupPlanLine;
                if ($makeupPlanLine) {
                    $makeupPlanLine->reconcileDemandWithQcOutput();
                    $makeupPlanLine->plan?->refreshCompletionStatus();
                }

                if ((float) $batch->current_quantity > 0.0001) {
                    Order::query()
                        ->where('status', 'pending_planning')
                        ->whereNotNull('sales_approved_at')
                        ->where(function ($query) {
                            $query->whereNull('order_type')->orWhere('order_type', '!=', 'DLT');
                        })
                        ->whereHas('items', fn ($query) => $query->where('product_id', $batch->product_id))
                        ->update(['status' => 'pending_warehouse_check']);
                }

                app(SalesOrderPlanner::class)->releaseOrdersWaitingForFinishedGoods($batch);
            });
        } catch (DomainException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()->with('success', 'QA đã ban hành lô thành phẩm. Kho có thể phân bổ lô vào đơn hàng.');
    }

    public function show(ProductionOrder $productionOrder)
    {
        $user = auth()->user();
        abort_unless($user, 403);
        $workArea = match (true) {
            request()->routeIs('qa.production-batch-assignments.show') => 'qa',
            request()->routeIs('warehouse.production-issues.show') => 'warehouse',
            request()->routeIs('production.work-orders.show') => 'production',
            default => 'overview',
        };

        $productionOrder->load([
            'order.customer',
            'orderItem.product',
            'product',
            'materials.product',
            'materials.lots.supplierBatch',
            'finishedBatches',
            'allocatedFinishedBatches',
            'monthlyPlanLine.plan',
            'makeupPlanLine.plan',
            'makeupPlanLine.demands.orderItem',
            'labelRequests.lines.prints.deliveries',
            'labelRequests.lines.packagings',
            'finishedBatches.ppcb',
            'allocatedFinishedBatches.ppcb',
        ]);
        $productionOrder->setRelation(
            'allFinishedBatches',
            $productionOrder->finishedBatches->merge($productionOrder->allocatedFinishedBatches)->unique('id')->values(),
        );
        $ppcbs = $workArea === 'qa' && $this->userCanManageBom()
            ? Ppcb::query()->orderBy('ten_ppcb')->get(['id', 'ma', 'ten_ppcb'])
            : collect();

        $materialLots = collect();
        $rawMaterials = collect();
        if ($workArea === 'warehouse' && $this->userCanWorkInWarehouse() && in_array($productionOrder->status, ['released', 'materials_issued', 'production_started'], true)) {
            $rawMaterials = RawMaterial::query()->orderBy('name')->get(['id', 'name', 'sku']);
            $pairs = \App\Models\MaterialStockMovement::select('material_type', 'material_id')->distinct()->get();
            foreach ($pairs as $pair) {
                $catalogItem = \App\Models\CatalogItem::findByType($pair->material_type, (int) $pair->material_id);
                if (!$catalogItem) {
                    continue;
                }
                $lots = $pair->material_type === 'raw_material'
                    ? \App\Models\MaterialStockMovement::availableRawMaterialLots((int) $pair->material_id)
                    : \App\Models\MaterialStockMovement::lotBalances($pair->material_type, (int) $pair->material_id);
                foreach ($lots as $lot) {
                    $materialLots->push((object) [
                        'type' => $pair->material_type,
                        'id' => $pair->material_id,
                        'item' => $catalogItem,
                        'batch' => $lot->batch,
                        'material_lot_id' => $pair->material_type === 'raw_material' ? null : $lot->material_lot_id,
                        'mfg_date' => $lot->mfg_date,
                        'exp_date' => $lot->exp_date,
                        'first_received_at' => $lot->first_received_at,
                        'balance' => $lot->balance,
                    ]);
                }
            }
        }
        return view('production-orders.show', [
            'productionOrder' => $productionOrder,
            'stockIssues' => $productionOrder->stockIssues,
            'ppcbs' => $ppcbs,
            'productionLabelRequests' => $productionOrder->labelRequests->map(function ($labelRequest) {
                $labelRequest->lines->each(function ($line) {
                    $line->setAttribute('label_stats', ProductionLabelWorkflow::lineStats($line));
                });

                return $labelRequest;
            }),
            'canConfirmLabelPackaging' => ProductionLabelWorkflow::readyForPackaging($productionOrder),
            'canReportOutput' => ProductionLabelWorkflow::readyForOutputReport($productionOrder),
            'materialLots' => $materialLots,
            'rawMaterials' => $rawMaterials,
            'canIssueMaterials' => $this->userCanWorkInWarehouse(),
            'canReceiveFinishedBatch' => $this->userCanWorkInWarehouse(),
            'canManageLots' => $this->userCanManageBom(),
            'canWorkInProduction' => $this->userCanWorkInProduction(),
            'workArea' => $workArea,
            'hasAssignedBatch' => $productionOrder->hasPreassignedBatch(),
        ]);
    }

    public function assignBatchNumber(Request $request, ProductionOrder $productionOrder)
    {
        abort_unless($this->userCanManageBom(), 403);

        $validated = $request->validate([
            'batch_number' => ['required', 'string', 'max:255', 'unique:production_finished_batches,batch_number'],
            'mfg_date' => ['nullable', 'date'],
            'exp_date' => ['nullable', 'date', 'after_or_equal:mfg_date'],
            'ppcb_id' => ['nullable', 'exists:ppcb,id'],
        ]);

        try {
            DB::transaction(function () use ($productionOrder, $validated) {
                $order = ProductionOrder::whereKey($productionOrder->id)->lockForUpdate()->firstOrFail();
                if ($order->status !== 'released' || $order->materials_issued_at || $order->materials()->whereHas('lots', fn ($query) => $query->where('issued_quantity', '>', 0))->exists()) {
                    throw new DomainException('Chỉ gán số lô cho lệnh đã duyệt và chưa xuất nguyên liệu.');
                }
                if ($order->finishedBatches()->exists() || $order->allocatedFinishedBatches()->exists()) {
                    throw new DomainException('Lệnh sản xuất đã có lô thành phẩm; không thể gán thêm lô.');
                }

                $order->loadMissing(['product', 'orderItem', 'monthlyPlanLine', 'makeupPlanLine']);
                $batchNumber = trim($validated['batch_number']);
                if ($batchNumber === '') {
                    throw new DomainException('Số lô không được để trống.');
                }

                $ppcbId = $order->orderItem?->ppcb_id
                    ?? $order->monthlyPlanLine?->ppcb_id
                    ?? $order->makeupPlanLine?->ppcb_id
                    ?? $order->product?->ppcb_id;
                $selectedPpcbId = array_key_exists('ppcb_id', $validated) ? $validated['ppcb_id'] : $ppcbId;
                $mfgDate = array_key_exists('mfg_date', $validated)
                    ? $validated['mfg_date']
                    : $order->makeupPlanLine?->proposed_mfg_date;
                $expDate = array_key_exists('exp_date', $validated)
                    ? $validated['exp_date']
                    : $order->makeupPlanLine?->proposed_exp_date;
                if ($mfgDate && $expDate && strtotime($expDate) < strtotime($mfgDate)) {
                    throw new DomainException('Hạn sử dụng lô không được trước ngày sản xuất.');
                }
                $finishedBatch = ProductionFinishedBatch::create([
                    'production_order_id' => $order->id,
                    'product_id' => $order->product_id,
                    'batch_number_assigned_at' => now(),
                    'batch_number_assigned_by' => auth()->id(),
                    'origin' => $order->product?->origin,
                    'ppcb_id' => $selectedPpcbId,
                    'batch_number' => $batchNumber,
                    'provisional_batch_number' => $batchNumber,
                    'planned_quantity' => $order->planned_quantity,
                    'initial_quantity' => 0,
                    'current_quantity' => 0,
                    'pending_warehouse_quantity' => 0,
                    'unit' => $order->unit,
                    'mfg_date' => $mfgDate,
                    'exp_date' => $expDate,
                    'status' => 'planned',
                ]);
                $order->update(['provisional_batch_number' => $batchNumber]);

                if ($order->order_item_id) {
                    $orderItem = OrderItem::whereKey($order->order_item_id)->lockForUpdate()->firstOrFail();
                    $alreadyReserved = (float) $orderItem->lotAllocations()
                        ->where('status', 'reserved')
                        ->selectRaw('COALESCE(SUM(reserved_quantity - shipped_quantity), 0) as reserved_quantity')
                        ->value('reserved_quantity');
                    $quantityToReserve = min(
                        (float) $order->planned_quantity,
                        max(0, (float) $orderItem->quantity - (float) $orderItem->actual_quantity - $alreadyReserved),
                    );
                    if ($quantityToReserve > 0) {
                        SalesOrderLotAllocation::create([
                            'order_item_id' => $orderItem->id,
                                'production_finished_batch_id' => $finishedBatch->id,
                            'reserved_quantity' => $quantityToReserve,
                            'status' => 'reserved',
                        ]);
                    }
                    Order::whereKey($orderItem->order_id)->lockForUpdate()->firstOrFail()
                        ->update(['qa_confirmed_at' => now()]);
                }
            });
        } catch (DomainException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }

        $redirect = $request->boolean('return_to_queue')
            ? redirect()->route('qa.production-batch-assignments.index')
            : redirect()->route('qa.production-batch-assignments.show', $productionOrder);

        return $redirect->with('success', 'Đã gán số lô trước sản xuất. Lô chỉ được nhập kho sau khi lệnh hoàn tất và vẫn phải qua QC.');
    }

    public function reportProductionOutput(Request $request, ProductionOrder $productionOrder)
    {
        abort_unless($this->userCanWorkInProduction(), 403);

        if ($productionOrder->status !== 'production_started') {
            return back()->with('error', 'Lệnh chỉ được báo sản lượng sau khi Sản xuất xác nhận bắt đầu.');
        }

        $validated = $request->validate([
            'actual_quantity' => ['required', 'numeric', 'min:0.0001'],
            'packaging_loss_quantity' => ['nullable', 'numeric', 'min:0'],
            'packaging_loss_reason' => ['nullable', 'string', 'max:500'],
            'reported_returned_materials' => ['nullable', 'array'],
            'reported_returned_materials.*' => ['nullable', 'numeric', 'min:0'],
            'issued_lot_snapshot_present' => ['nullable', 'in:1'],
            'issued_lot_ids' => ['nullable', 'array'],
            'issued_lot_ids.*' => ['required', 'integer', 'distinct'],
        ]);

        try {
            $hasReturnedMaterials = DB::transaction(function () use ($productionOrder, $validated) {
                $lockedOrder = ProductionOrder::whereKey($productionOrder->id)->lockForUpdate()->firstOrFail();
                if ($lockedOrder->status !== 'production_started') {
                    throw new DomainException('Lệnh không còn ở trạng thái Sản xuất đang thực hiện.');
                }
                $lockedOrder->load('materials.lots');
                $isCustomerReturnRework = \App\Models\SalesOrderReturnItem::where('rework_production_order_id', $lockedOrder->id)
                    ->where('status', 'rework')->exists();
                if ($isCustomerReturnRework) {
                    $reportedQuantity = (float) $validated['actual_quantity'] + (float) ($validated['packaging_loss_quantity'] ?? 0);
                    if ($reportedQuantity > (float) $lockedOrder->planned_quantity + 0.0001) {
                        throw new DomainException('Sản lượng và hao hụt tái sản xuất vượt số lượng hàng trả đã được duyệt.');
                    }
                } else {
                    ProductionLabelWorkflow::assertReadyForCompletion(
                        $lockedOrder,
                        (float) $validated['actual_quantity'],
                        (float) ($validated['packaging_loss_quantity'] ?? 0),
                        $validated['packaging_loss_reason'] ?? null,
                    );
                }

                $issuedLots = $lockedOrder->materials
                    ->flatMap(fn ($material) => $material->lots)
                    ->filter(fn ($allocation) => (float) $allocation->issued_quantity > 0);
                if (isset($validated['issued_lot_snapshot_present'])) {
                    $snapshotIds = array_map('intval', $validated['issued_lot_ids'] ?? []);
                    $currentIds = $issuedLots->pluck('id')->map(fn ($id) => (int) $id)->all();
                    sort($snapshotIds);
                    sort($currentIds);
                    if ($snapshotIds !== $currentIds) {
                        throw new DomainException('Nguyên liệu đã thay đổi do Kho xuất bổ sung. Vui lòng kiểm tra lại các lô và lượng dự kiến trả trước khi báo sản lượng.');
                    }
                }
                $submittedReturnIds = array_map('intval', array_keys($validated['reported_returned_materials'] ?? []));
                if (array_diff($submittedReturnIds, $issuedLots->pluck('id')->map(fn ($id) => (int) $id)->all())) {
                    throw new DomainException('A returned material does not belong to this production order.');
                }
                $hasReturnedMaterials = false;
                foreach ($issuedLots as $allocation) {
                    $reportedReturn = round((float) ($validated['reported_returned_materials'][$allocation->id] ?? 0), 4);
                    if ($reportedReturn > (float) $allocation->issued_quantity + 0.0001) {
                        throw new DomainException('Reported returned material cannot exceed the issued quantity.');
                    }
                    $allocation->update(['reported_returned_quantity' => $reportedReturn]);
                    $hasReturnedMaterials = $hasReturnedMaterials || $reportedReturn > 0;
                }

                $actualOutputQuantity = (float) $validated['actual_quantity'];
                $outputBatch = $lockedOrder->finishedBatches()
                    ->where('status', 'planned')
                    ->lockForUpdate()
                    ->first();
                if (! $outputBatch || $outputBatch->batch_number !== $lockedOrder->provisional_batch_number) {
                    throw new DomainException('Lệnh chưa có số lô đã gán trước sản xuất. Liên hệ QA để xử lý trước khi ghi nhận sản lượng.');
                }

                $outputBatch->update([
                    'planned_quantity' => max((float) $outputBatch->planned_quantity, $actualOutputQuantity),
                    'initial_quantity' => $actualOutputQuantity,
                    'pending_warehouse_quantity' => $actualOutputQuantity,
                    'status' => 'pending_qa',
                    'received_by' => auth()->id(),
                ]);
                SalesOrderLotAllocation::where('production_finished_batch_id', $outputBatch->id)
                    ->where('status', 'reserved')
                    ->lockForUpdate()
                    ->get()
                    ->each(fn (SalesOrderLotAllocation $allocation) => $allocation->update([
                        'reserved_quantity' => min(
                            (float) $allocation->reserved_quantity,
                            $actualOutputQuantity,
                        ),
                    ]));
                $outputBatch->orderAllocations()->updateOrCreate(
                    ['production_order_id' => $lockedOrder->id],
                    ['quantity' => $actualOutputQuantity],
                );

                $lockedOrder->update([
                    'actual_quantity' => $actualOutputQuantity,
                    'packaging_loss_quantity' => (float) ($validated['packaging_loss_quantity'] ?? 0),
                    'packaging_loss_reason' => trim((string) ($validated['packaging_loss_reason'] ?? '')) ?: null,
                    'pending_finished_quantity' => 0,
                    'status' => $hasReturnedMaterials ? 'production_reported' : 'completed',
                    'production_reported_at' => now(),
                    'production_reported_by' => auth()->id(),
                    'completed_at' => $hasReturnedMaterials ? null : now(),
                ]);

                if (! $hasReturnedMaterials) {
                    foreach ($lockedOrder->materials as $material) {
                        $consumedTotal = 0.0;
                        foreach ($material->lots as $allocation) {
                            $issuedQuantity = (float) $allocation->issued_quantity;
                            if ($issuedQuantity <= 0) {
                                continue;
                            }

                            $allocation->update(['returned_quantity' => 0]);
                            $consumedTotal += $issuedQuantity;
                            $outputBatch->inputs()->create([
                                'production_material_lot_id' => $allocation->id,
                                'consumed_quantity' => $issuedQuantity,
                                'unit' => $material->unit,
                            ]);
                        }
                        $material->update(['consumed_quantity' => $consumedTotal]);
                    }

                    if ($lockedOrder->order_id) {
                        $lockedOrder->order()->update(['status' => 'waiting_finished_goods_receipt']);
                    }
                }

                return $hasReturnedMaterials;
            });
        } catch (DomainException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }

        return redirect()->route('production.output-reports.index')
            ->with('success', $hasReturnedMaterials
                ? 'Đã báo sản lượng. Lệnh đang chờ Kho lập phiếu nhập nguyên liệu trả.'
                : 'Đã báo sản lượng và hoàn tất lệnh. Thành phẩm / bán thành phẩm đang chờ Kho lập phiếu nhập.');
    }

    public function startProduction(ProductionOrder $productionOrder)
    {
        abort_unless($this->userCanWorkInProduction(), 403);

        try {
            DB::transaction(function () use ($productionOrder) {
                $order = ProductionOrder::whereKey($productionOrder->id)->lockForUpdate()->firstOrFail();
                if ($order->status !== 'materials_issued' || ! $order->materials_issued_at) {
                    throw new DomainException('Chỉ bắt đầu sản xuất sau khi Kho đã xuất ít nhất một phiếu nguyên liệu.');
                }

                $order->update([
                    'status' => 'production_started',
                    'production_started_at' => now(),
                ]);
            });
        } catch (DomainException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return redirect()->route('production-orders.label-requests.create', $productionOrder)
            ->with('success', 'Đã xác nhận bắt đầu sản xuất. Lệnh này được phép in nhãn.');
    }

    public function issueMaterials(Request $request, ProductionOrder $productionOrder, InventoryLedger $inventoryLedger, SupplierBatchAvailability $availability)
    {
        abort_unless($this->userCanWorkInWarehouse(), 403);

        if (! in_array($productionOrder->status, ['released', 'materials_issued', 'production_started'], true)) {
            return back()->with('error', 'Chỉ được xuất nguyên liệu sau khi lệnh được duyệt và trước khi Sản xuất báo sản lượng.');
        }
        if (! $productionOrder->finishedBatches()->where('status', 'planned')->where('batch_number', $productionOrder->provisional_batch_number)->exists()) {
            return back()->with('error', 'QA phải gán số lô thành phẩm cho lệnh trước khi Kho xuất nguyên liệu.');
        }
        $validated = $request->validate([
            'lots' => ['nullable', 'array'],
            'lots.*' => ['nullable', 'numeric', 'min:0'],
            'material_lots' => ['nullable', 'array'],
            'material_lots.*.type' => ['required', 'in:raw_material,ingredient,accessory,excipient,packaging'],
            'material_lots.*.id' => ['required', 'integer'],
            'material_lots.*.batch' => ['nullable', 'string', 'max:255'],
            'material_lots.*.material_lot_id' => ['nullable', 'integer', 'exists:material_lots,id'],
            'material_lots.*.quantity' => ['nullable', 'numeric', 'min:0'],
        ]);
        $materialSelected = collect($validated['material_lots'] ?? [])
            ->map(fn ($row) => [
                'type' => $row['type'],
                'id' => (int) $row['id'],
                'batch' => (string) ($row['batch'] ?? ''),
                'material_lot_id' => isset($row['material_lot_id']) ? (int) $row['material_lot_id'] : null,
                'quantity' => round((float) ($row['quantity'] ?? 0), 4),
            ])
            ->filter(fn ($row) => $row['quantity'] > 0)
            ->groupBy(fn ($row) => $row['type'] . '|' . $row['id'] . '|' . ($row['material_lot_id'] ?? $row['batch']))
            ->map(fn ($rows) => [
                'type' => $rows[0]['type'],
                'id' => $rows[0]['id'],
                'batch' => $rows[0]['batch'],
                'material_lot_id' => $rows[0]['material_lot_id'],
                'quantity' => round($rows->sum('quantity'), 4),
            ])
            ->values();
        $selected = collect($validated['lots'] ?? [])
            ->mapWithKeys(fn ($quantity, $batchId) => [(int) $batchId => round((float) $quantity, 4)])
            ->filter(fn ($quantity) => $quantity > 0);
        if ($selected->isEmpty() && $materialSelected->isEmpty()) {
            return back()->withInput()->with('error', 'Kho chưa chọn lô nguyên liệu và số lượng xuất.');
        }

        try {
            $isSupplementary = DB::transaction(function () use ($productionOrder, $selected, $materialSelected, $inventoryLedger, $availability) {
                $lockedOrder = ProductionOrder::whereKey($productionOrder->id)->lockForUpdate()->firstOrFail();
                if (! in_array($lockedOrder->status, ['released', 'materials_issued', 'production_started'], true)) {
                    throw new DomainException('Lệnh sản xuất không còn chờ xuất nguyên liệu.');
                }
                $isSupplementary = $lockedOrder->status !== 'released';
                if (! $lockedOrder->finishedBatches()->where('status', 'planned')->where('batch_number', $lockedOrder->provisional_batch_number)->exists()) {
                    throw new DomainException('QA phải gán số lô thành phẩm cho lệnh trước khi Kho xuất nguyên liệu.');
                }
                $issue = WarehouseStockIssue::create([
                    'type' => 'production',
                    'production_order_id' => $lockedOrder->id,
                    'issued_by' => auth()->id(),
                    'reference_code' => $lockedOrder->production_code,
                    'recipient' => 'Bộ phận sản xuất',
                ]);

                $batches = SupplierBatch::with('product')
                    ->whereIn('id', $selected->keys())
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get();
                if ($batches->count() !== $selected->count()) {
                    throw new DomainException('Có lô nguyên liệu được chọn không tồn tại.');
                }
                $availability->addTo($batches, [], true);

                $materials = [];
                foreach ($batches as $batch) {
                    $quantity = $selected->get($batch->id);
                    if (round((float) $batch->available_quantity - $quantity, 4) < 0) {
                        throw new DomainException("Lô {$batch->batch_number} không còn đủ tồn khả dụng để xuất.");
                    }

                    $material = $materials[$batch->product_id] ??= $lockedOrder->materials()->firstOrCreate(
                        ['product_id' => $batch->product_id],
                        ['required_quantity' => 0, 'issued_quantity' => 0, 'unit' => $batch->product->unit],
                    );
                    $issuedLot = $material->lots()->create([
                        'supplier_batch_id' => $batch->id,
                        'allocated_quantity' => $quantity,
                        'issued_quantity' => $quantity,
                        'issued_at' => now(),
                        'assigned_by' => auth()->id(),
                    ]);
                    $inventoryLedger->post(
                        $batch,
                        'EXPORT_PRODUCTION',
                        'out',
                        $quantity,
                        $material->unit,
                        ProductionOrder::class,
                        $lockedOrder->id,
                        auth()->id(),
                        $isSupplementary ? 'Xuất bổ sung nguyên liệu sản xuất' : null,
                    );
                    $issue->items()->create([
                        'item_name' => $batch->product->name,
                        'item_sku' => $batch->product->sku,
                        'lot_label' => $batch->batch_number,
                        'unit' => $material->unit,
                        'quantity' => $quantity,
                        'source_type' => ProductionMaterialLot::class,
                        'source_id' => $issuedLot->id,
                    ]);
                    $material->issued_quantity = (float) $material->issued_quantity + $quantity;
                }

                foreach ($materialSelected as $row) {
                    $catalogModel = \App\Models\CatalogItem::modelForType($row['type']);
                    $catalogItem = $catalogModel::whereKey($row['id'])->lockForUpdate()->first();
                    if (!$catalogItem) {
                        throw new DomainException('Có nguyên liệu/phụ liệu được chọn không tồn tại.');
                    }
                    $lotBalance = $row['type'] === 'raw_material'
                        ? (float) \App\Models\MaterialStockMovement::availableRawMaterialLots($row['id'], true)
                            ->first(fn ($lot) => $lot->batch === $row['batch'])?->balance
                        : ($row['material_lot_id']
                        ? \App\Models\MaterialStockMovement::layerBalance($row['type'], $row['id'], $row['material_lot_id'], true)
                        : \App\Models\MaterialStockMovement::lotBalance($row['type'], $row['id'], $row['batch'], true));
                    if (round($lotBalance - $row['quantity'], 4) < 0) {
                        $layerLabel = $row['type'] === 'raw_material'
                            ? 'Lô ' . $row['batch']
                            : ($row['material_lot_id'] ? 'Lần nhập #' . $row['material_lot_id'] : 'Tồn cũ');
                        throw new DomainException("{$layerLabel} của {$catalogItem->name} không đủ tồn để xuất (tồn {$lotBalance}).");
                    }

                    $key = $row['type'] . '|' . $row['id'];
                    $material = $materials[$key] ??= $lockedOrder->materials()->firstOrCreate(
                        ['material_type' => $row['type'], 'material_id' => $row['id']],
                        ['required_quantity' => 0, 'issued_quantity' => 0, 'unit' => $catalogItem->unit ?: 'kg'],
                    );
                    $issuedLot = $material->lots()->create([
                        'batch_number' => $row['batch'] !== '' ? $row['batch'] : null,
                        'material_lot_id' => $row['type'] === 'raw_material' ? null : $row['material_lot_id'],
                        'allocated_quantity' => $row['quantity'],
                        'issued_quantity' => $row['quantity'],
                        'issued_at' => now(),
                        'assigned_by' => auth()->id(),
                    ]);
                    \App\Models\MaterialStockMovement::create([
                        'material_type' => $row['type'],
                        'material_id' => $row['id'],
                        'movement_type' => 'ISSUE_PRODUCTION',
                        'direction' => 'out',
                        'quantity' => $row['quantity'],
                        'unit' => $material->unit,
                        'batch_number' => $row['type'] === 'raw_material' && $row['batch'] !== '' ? $row['batch'] : null,
                        'material_lot_id' => $row['type'] === 'raw_material' ? null : $row['material_lot_id'],
                        'user_id' => auth()->id(),
                        'note' => ($isSupplementary ? 'Xuất bổ sung sản xuất theo lệnh ' : 'Xuất sản xuất theo lệnh ') . $lockedOrder->id,
                    ]);
                    $issue->items()->create([
                        'item_name' => $catalogItem->name,
                        'item_sku' => $catalogItem->sku,
                        'lot_label' => $row['type'] === 'raw_material'
                            ? ($row['batch'] ?: null)
                            : ($row['material_lot_id'] ? 'Lần nhập #'.$row['material_lot_id'] : 'Tồn cũ'),
                        'unit' => $material->unit,
                        'quantity' => $row['quantity'],
                        'source_type' => ProductionMaterialLot::class,
                        'source_id' => $issuedLot->id,
                    ]);
                    $material->issued_quantity = (float) $material->issued_quantity + $row['quantity'];
                }

                foreach ($materials as $material) {
                    $material->update([
                        'issued_quantity' => $material->issued_quantity,
                        'required_quantity' => $material->issued_quantity,
                    ]);
                }

                $lockedOrder->update([
                    'status' => $lockedOrder->status === 'released' ? 'materials_issued' : $lockedOrder->status,
                    'materials_issued_at' => $lockedOrder->materials_issued_at ?? now(),
                ]);
                if ($lockedOrder->order_id) {
                    $lockedOrder->order()->update(['status' => 'processing']);
                }

                return $isSupplementary;
            });
        } catch (DomainException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }

        return back()->with('success', $isSupplementary
            ? 'Đã xuất bổ sung nguyên liệu theo lô và trừ kho.'
            : 'Đã xuất nguyên liệu theo lô và ghi nhận giao dịch EXPORT_PRODUCTION.');
    }
    public function confirmProductionCompletion(Request $request, ProductionOrder $productionOrder, InventoryLedger $inventoryLedger)
    {
        abort_unless($this->userCanWorkInWarehouse(), 403);

        if ($productionOrder->status !== 'production_reported') {
            return back()->with('error', 'Chỉ được nhập thành phẩm sau khi nguyên liệu đã xuất cho sản xuất.');
        }

        $rules = [
            'returned_materials' => 'nullable|array',
            'returned_materials.*' => 'nullable|numeric|min:0',
        ];
        $validated = $request->validate($rules);

        try {
            DB::transaction(function () use ($productionOrder, $validated, $inventoryLedger) {
                $lockedOrder = ProductionOrder::whereKey($productionOrder->id)->lockForUpdate()->firstOrFail();
                if ($lockedOrder->status !== 'production_reported') {
                    throw new DomainException('Lệnh sản xuất không còn chờ nhập thành phẩm.');
                }
                $lockedOrder->load(['materials.product', 'materials.lots']);
                $actualOutputQuantity = (float) $lockedOrder->actual_quantity;
                $stagedBatches = [];
                $outputBatches = $lockedOrder->finishedBatches()
                    ->where('status', 'pending_qa')
                    ->where('pending_warehouse_quantity', '>', 0)
                    ->lockForUpdate()
                    ->get();
                foreach ($outputBatches as $outputBatch) {
                    $stagedBatches[] = [
                        'batch' => $outputBatch,
                        'quantity' => (float) $outputBatch->pending_warehouse_quantity,
                    ];
                }

                $issuedLotIds = $lockedOrder->materials
                    ->flatMap(fn ($material) => $material->lots)
                    ->filter(fn ($allocation) => (float) $allocation->issued_quantity > 0)
                    ->pluck('id')
                    ->map(fn ($id) => (int) $id)
                    ->all();
                $submittedReturnIds = array_map('intval', array_keys($validated['returned_materials'] ?? []));
                if (array_diff($submittedReturnIds, $issuedLotIds)) {
                    throw new DomainException('Phiếu trả có lô không thuộc nguyên liệu đã xuất của lệnh này.');
                }

                foreach ($lockedOrder->materials as $material) {
                    $consumedTotal = 0.0;
                    foreach ($material->lots as $allocation) {
                        if ((float) $allocation->issued_quantity <= 0) {
                            continue;
                        }
                        $lockedAllocation = ProductionMaterialLot::whereKey($allocation->id)->lockForUpdate()->firstOrFail();
                        $returnedQuantity = (float) ($validated['returned_materials'][$lockedAllocation->id] ?? 0);
                        if ($returnedQuantity > (float) $lockedAllocation->issued_quantity + 0.0001) {
                            throw new DomainException('Lượng nguyên liệu trả về không được vượt lượng đã xuất.');
                        }

                        $consumedQuantity = max(0, (float) $lockedAllocation->issued_quantity - $returnedQuantity);
                        $lockedAllocation->update(['returned_quantity' => $returnedQuantity]);
                        $consumedTotal += $consumedQuantity;

                        if ($returnedQuantity > 0) {
                            if (! $lockedAllocation->supplier_batch_id && $material->material_type) {
                                \App\Models\MaterialStockMovement::create([
                                    'material_type' => $material->material_type,
                                    'material_id' => $material->material_id,
                                    'movement_type' => 'RETURN_PRODUCTION',
                                    'direction' => 'in',
                                    'quantity' => $returnedQuantity,
                                    'unit' => $material->unit,
                                    'batch_number' => $lockedAllocation->batch_number,
                                    'material_lot_id' => $lockedAllocation->material_lot_id,
                                    'user_id' => auth()->id(),
                                    'note' => 'Trả về kho từ lệnh sản xuất ' . $lockedOrder->id,
                                ]);
                            } else {
                                if (! $lockedAllocation->supplier_batch_id) {
                                    throw new DomainException('Chỉ nhận trả về đúng lô NCC đã xuất cho lệnh.');
                                }
                                $supplierSourceBatch = SupplierBatch::whereKey($lockedAllocation->supplier_batch_id)->lockForUpdate()->firstOrFail();
                                $inventoryLedger->post(
                                    $supplierSourceBatch,
                                    'RETURN_PRODUCTION',
                                    'in',
                                    $returnedQuantity,
                                    $material->unit,
                                    ProductionOrder::class,
                                    $lockedOrder->id,
                                    auth()->id(),
                                );
                            }
                        }

                        if ($consumedQuantity > 0) {
                            $consumedInputs[] = [
                                'production_material_lot_id' => $lockedAllocation->id,
                                'consumed_quantity' => $consumedQuantity,
                                'unit' => $material->unit,
                            ];
                        }
                    }
                    $material->update(['consumed_quantity' => $consumedTotal]);
                }

                $totalStagedQuantity = array_sum(array_column($stagedBatches, 'quantity'));
                if ($actualOutputQuantity > 0 && $totalStagedQuantity > 0) {
                    foreach ($consumedInputs ?? [] as $input) {
                        $remainingInput = round((float) $input['consumed_quantity'] * $totalStagedQuantity / $actualOutputQuantity, 4);
                        foreach ($stagedBatches as $index => $stagedBatch) {
                            $isLastBatch = $index === count($stagedBatches) - 1;
                            $inputQuantity = $isLastBatch
                                ? $remainingInput
                                : min($remainingInput, round((float) $input['consumed_quantity'] * $stagedBatch['quantity'] / $actualOutputQuantity, 4));
                            if ($inputQuantity > 0) {
                                $stagedBatch['batch']->inputs()->create([
                                    'production_material_lot_id' => $input['production_material_lot_id'],
                                    'consumed_quantity' => $inputQuantity,
                                    'unit' => $input['unit'],
                                ]);
                            }
                            $remainingInput -= $inputQuantity;
                        }
                    }
                }

                $lockedOrder->update([
                    'status' => 'completed',
                    'completed_at' => now(),
                    'warehouse_confirmed_at' => now(),
                    'warehouse_confirmed_by' => auth()->id(),
                ]);

                if ($lockedOrder->order_id) {
                    $order = Order::with('items.lotAllocations.finishedBatch')
                        ->whereKey($lockedOrder->order_id)
                        ->lockForUpdate()
                        ->firstOrFail();
                    $order->update([
                        'status' => 'waiting_finished_goods_receipt',
                    ]);
                }
            });
        } catch (DomainException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return redirect()->route('warehouse.production-batches')->with('success', 'Đã ghi nhận sản lượng và tiêu hao; thành phẩm đang chờ Kho nhập tồn. QC có thể bổ sung PKN trước khi xuất hàng.');
    }
}
