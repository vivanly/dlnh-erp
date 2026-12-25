<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\MaterialStockMovement;
use App\Models\ProductBom;
use App\Models\ProductionFinishedBatch;
use App\Models\ProductionOrder;
use App\Models\SalesOrderLotAllocation;
use App\Models\SalesOrderReturn;
use App\Models\SalesOrderReturnItem;
use App\Models\SupplierBatch;
use App\Services\InventoryLedger;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class SalesOrderReturnController extends Controller
{
    public function index()
    {
        $pendingReturns = SalesOrderReturn::with(['order.customer', 'items.orderItem.product', 'items.orderItem.rawMaterial', 'items.allocation.finishedBatch', 'items.allocation.supplierBatch'])
            ->where('status', 'pending_warehouse_receipt')
            ->latest('reported_at')
            ->get();

        $returnItems = SalesOrderReturnItem::with([
            'salesOrderReturn.order.customer',
            'orderItem.product',
            'orderItem.rawMaterial',
            'allocation',
            'productionFinishedBatch',
            'supplierBatch',
            'reworkProductionOrder',
            'reworkProductionOrder.finishedBatches',
            'reworkFinishedBatch',
            'warehouseDisposition',
        ])
            ->latest()
            ->paginate(30);

        $canReceiveReturns = $this->canReceiveReturns();
        $canInspectReturns = $this->canInspectReturns();
        $user = auth()->user();
        $canPlanRework = $user && ($user->isPlanningDepartment() || $user->isITDepartment());
        $canPackageRework = $user && ($user->isProductionDepartment() || $user->isITDepartment());

        return view('warehouse.customer-returns', compact('pendingReturns', 'returnItems', 'canReceiveReturns', 'canInspectReturns', 'canPlanRework', 'canPackageRework'));
    }

    public function report(Request $request, Order $order)
    {
        abort_unless($this->canReportReturns(), 403);
        $validated = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.quantity' => ['nullable', 'numeric', 'min:0'],
            'items.*.return_type' => ['nullable', 'in:quality_defect,damaged,wrong_item,excess,customer_request,other'],
            'items.*.reason' => ['nullable', 'string', 'max:1000'],
        ]);

        try {
            DB::transaction(function () use ($order, $validated) {
                $lockedOrder = Order::with('items')->whereKey($order->id)->lockForUpdate()->firstOrFail();
                if ($lockedOrder->locked_at) {
                    throw new DomainException('ÄÆ¡n Ä‘Ã£ khÃ³a vÃ  lÆ°u trá»¯; khÃ´ng thá»ƒ ghi nháº­n hÃ ng tráº£ má»›i.');
                }
                if (! in_array($lockedOrder->status, ['completed', 'ready_to_ship'], true) || ! $lockedOrder->hasShippedQuantity()) {
                    throw new DomainException('Chỉ ghi nhận hàng khách trả sau khi Kho đã xác nhận gửi đơn.');
                }

                $return = SalesOrderReturn::create([
                    'order_id' => $lockedOrder->id,
                    'reported_by' => auth()->id(),
                    'reported_at' => now(),
                    'status' => 'pending_warehouse_receipt',
                    'note' => 'Kinh doanh ghi nhận hàng khách trả; chờ Kho xác nhận thực nhận.',
                ]);
                $created = 0;

                foreach ($validated['items'] as $sourceKey => $data) {
                    $quantity = round((float) ($data['quantity'] ?? 0), 4);
                    if ($quantity <= 0) {
                        continue;
                    }
                    $type = $data['return_type'] ?? null;
                    $reason = trim((string) ($data['reason'] ?? ''));
                    if (! $type || $reason === '') {
                        throw new DomainException('Mỗi mặt hàng khách trả cần có loại trả và lý do.');
                    }

                    if (preg_match('/^dlt_(\d+)_([0-9a-f]*)$/', (string) $sourceKey, $match)) {
                        $item = $lockedOrder->items->firstWhere('id', (int) $match[1]);
                        $batch = hex2bin($match[2]) ?: '';
                        $isDlt = $lockedOrder->order_type === 'DLT' || ($lockedOrder->isMixOrder() && $item?->line_type === 'DLT');
                        if (! $item || ! $isDlt || ! $item->raw_material_id) {
                            throw new DomainException('Chỉ ghi nhận dòng DLT đã giao.');
                        }
                        $shipped = (float) MaterialStockMovement::query()->where('material_type', 'raw_material')->where('material_id', $item->raw_material_id)
                            ->where('order_item_id', $item->id)->where('movement_type', 'ISSUE_SALE')->where('direction', 'out')
                            ->where(fn ($query) => $batch === '' ? $query->whereNull('batch_number')->orWhere('batch_number', '') : $query->where('batch_number', $batch))->sum('quantity');
                        $alreadyReported = (float) SalesOrderReturnItem::where('order_item_id', $item->id)->where('raw_material_batch', $batch)->where('status', '!=', 'not_received')->sum('reported_quantity');
                        if ($quantity > max(0, $shipped - $alreadyReported) + 0.0001) {
                            throw new DomainException('Số lượng khách báo trả vượt số DLT đã giao còn lại.');
                        }
                        $return->items()->create(['order_item_id' => $item->id, 'raw_material_batch' => $batch, 'reported_quantity' => $quantity,
                            'quantity' => 0, 'return_type' => $type, 'return_reason' => $reason, 'status' => 'pending_warehouse_receipt']);
                        $created++;
                        continue;
                    }

                    $allocation = SalesOrderLotAllocation::with('orderItem')->whereKey($sourceKey)->lockForUpdate()->first();
                    if (! $allocation || (int) $allocation->orderItem->order_id !== (int) $lockedOrder->id || (float) $allocation->shipped_quantity <= 0) {
                        throw new DomainException('Lô trả không thuộc đơn đã giao này.');
                    }
                    $alreadyReported = (float) SalesOrderReturnItem::where('sales_order_lot_allocation_id', $allocation->id)->where('status', '!=', 'not_received')->sum('reported_quantity');
                    if ($quantity > max(0, (float) $allocation->shipped_quantity - $alreadyReported) + 0.0001) {
                        throw new DomainException('Số lượng khách báo trả vượt số lượng lô đã giao còn lại.');
                    }
                    $return->items()->create(['order_item_id' => $allocation->order_item_id, 'sales_order_lot_allocation_id' => $allocation->id,
                        'production_finished_batch_id' => $allocation->production_finished_batch_id, 'supplier_batch_id' => $allocation->supplier_batch_id,
                        'reported_quantity' => $quantity, 'quantity' => 0, 'return_type' => $type, 'return_reason' => $reason, 'status' => 'pending_warehouse_receipt']);
                    $created++;
                }

                if ($created === 0) {
                    throw new DomainException('Nhập số lượng khách trả lớn hơn 0 cho ít nhất một lô đã giao.');
                }
            });
        } catch (DomainException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }

        return back()->with('success', 'Đã ghi nhận hàng khách trả. Phiếu đã chuyển sang Kho chờ xác nhận số thực nhận.');
    }

    public function receive(Request $request, SalesOrderReturn $salesOrderReturn)
    {
        abort_unless($this->canReceiveReturns(), 403);
        $validated = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.quantity' => ['required', 'numeric', 'min:0'],
            'note' => ['required', 'string', 'max:2000'],
        ]);

        try {
            DB::transaction(function () use ($salesOrderReturn, $validated) {
                $return = SalesOrderReturn::with('items')->whereKey($salesOrderReturn->id)->lockForUpdate()->firstOrFail();
                if ($return->status !== 'pending_warehouse_receipt') {
                    throw new DomainException('Phiếu trả này đã được Kho tiếp nhận hoặc xử lý.');
                }
                foreach ($return->items as $item) {
                    $row = $validated['items'][$item->id] ?? null;
                    if (! $row) {
                        throw new DomainException('Kho cần xác nhận số thực nhận cho từng mặt hàng trên phiếu.');
                    }
                    $quantity = round((float) $row['quantity'], 4);
                    if ($quantity > (float) $item->reported_quantity + 0.0001) {
                        throw new DomainException('Số Kho nhận không được vượt số lượng Kinh doanh ghi nhận.');
                    }
                    $item->update(['quantity' => $quantity, 'status' => $quantity > 0 ? 'pending_inspection' : 'not_received']);
                }
                $hasReceived = $return->items()->where('quantity', '>', 0)->exists();
                $return->update(['received_by' => auth()->id(), 'received_at' => now(), 'note' => trim($validated['note']),
                    'status' => $hasReceived ? 'pending_inspection' : 'not_received']);
            });
        } catch (DomainException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }

        return back()->with('success', 'Đã xác nhận số hàng thực nhận và chuyển hàng vào khu cách ly chờ QC. Tồn kho chưa thay đổi.');
    }

    public function inspect(Request $request, SalesOrderReturnItem $salesOrderReturnItem)
    {
        abort_unless($this->canInspectReturns(), 403);
        $validated = $request->validate([
            'decision' => ['required', 'in:restock,rework,discard'],
            'inspection_note' => ['required', 'string', 'max:2000'],
        ]);

        try {
            DB::transaction(function () use ($salesOrderReturnItem, $validated) {
                $item = SalesOrderReturnItem::with(['orderItem.product', 'salesOrderReturn'])
                    ->whereKey($salesOrderReturnItem->id)
                    ->lockForUpdate()
                    ->firstOrFail();
                if ($item->status !== 'pending_inspection') {
                    throw new DomainException('Phiếu trả này đã được QC xử lý.');
                }

                $decision = $validated['decision'];
                if ($decision === 'rework') {
                    if ($item->raw_material_batch !== null) {
                        throw new DomainException('Hàng DLT khách trả chỉ có thể nhập lại đúng lô hoặc hủy; không hỗ trợ tái sản xuất.');
                    }
                    $orderItem = $item->orderItem()->lockForUpdate()->firstOrFail();
                    $order = Order::whereKey($item->salesOrderReturn->order_id)->lockForUpdate()->firstOrFail();
                    $bom = ProductBom::where('product_id', $orderItem->product_id)
                        ->where('is_active', true)
                        ->latest('version')
                        ->first();
                    if (! $bom) {
                        throw new DomainException('Không thể tái sản xuất vì sản phẩm chưa có BOM đang được duyệt.');
                    }
                    $productionOrder = ProductionOrder::create([
                        'production_code' => 'MO-RETURN-'.now()->format('Ymd').'-'.$item->id,
                        'order_id' => $order->id,
                        'order_item_id' => $orderItem->id,
                        'product_bom_id' => $bom->id,
                        'product_id' => $orderItem->product_id,
                        'planned_quantity' => $item->quantity,
                        'unit' => $orderItem->product->unit,
                        'yield_rate' => 1,
                        'status' => 'pending_director_approval',
                        'created_by' => auth()->id(),
                        'notes' => 'Tái sản xuất từ hàng khách trả, phiếu trả #'.$item->sales_order_return_id,
                    ]);
                    $item->rework_production_order_id = $productionOrder->id;
                }

                $item->update([
                    'status' => match ($decision) {
                        'restock' => 'qc_passed_pending_restock',
                        'discard' => 'qc_failed_pending_disposal',
                        default => 'rework',
                    },
                    'inspection_note' => $validated['inspection_note'],
                    'inspected_by' => auth()->id(),
                    'inspected_at' => now(),
                ]);

                $return = SalesOrderReturn::whereKey($item->sales_order_return_id)->lockForUpdate()->firstOrFail();
                $return->update(['status' => $this->returnDocumentStatus($return)]);
            });
        } catch (DomainException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()->with('success', 'Đã ghi nhận kết quả QC. Hàng đạt hoặc NG đang chờ Kho lập phiếu xử lý; tồn khả dụng chưa thay đổi.');
    }

    public function warehouseDisposition(Request $request, SalesOrderReturnItem $salesOrderReturnItem, InventoryLedger $inventoryLedger)
    {
        abort_unless($this->canReceiveReturns(), 403);
        $validated = $request->validate(['note' => ['required', 'string', 'max:1000']]);

        try {
            DB::transaction(function () use ($salesOrderReturnItem, $validated, $inventoryLedger) {
                $item = SalesOrderReturnItem::with(['orderItem.product', 'orderItem.rawMaterial', 'salesOrderReturn.order'])
                    ->whereKey($salesOrderReturnItem->id)->lockForUpdate()->firstOrFail();
                if (! in_array($item->status, ['qc_passed_pending_restock', 'qc_failed_pending_disposal'], true)) {
                    throw new DomainException('Chỉ hàng đã có kết luận QC Đạt hoặc NG mới được Kho lập phiếu xử lý.');
                }
                if ($item->warehouseDisposition()->exists()) {
                    throw new DomainException('Phiếu xử lý kho cho hàng trả này đã được lập.');
                }

                $restock = $item->status === 'qc_passed_pending_restock';
                $documentNumber = ($restock ? 'NHT' : 'HHT').'-'.now()->format('ymd').'-'.str_pad((string) $item->id, 6, '0', STR_PAD_LEFT);
                $inventoryMovementId = null;
                $materialMovementId = null;
                $orderItem = $item->orderItem;
                if ($restock && $item->raw_material_batch !== null) {
                    $rawMaterial = $orderItem?->rawMaterial;
                    $sourceLot = $rawMaterial
                        ? MaterialStockMovement::lotBalances('raw_material', (int) $rawMaterial->id, false, true)
                            ->firstWhere('batch', (string) $item->raw_material_batch)
                        : null;
                    if (! $rawMaterial || ! $sourceLot
                        || ($sourceLot->exp_date && substr((string) $sourceLot->exp_date, 0, 10) < today()->toDateString())) {
                        throw new DomainException('Lô DLT nguồn không còn hợp lệ hoặc đã hết hạn; Kho không thể lập phiếu nhập lại lô.');
                    }
                    $movement = MaterialStockMovement::create([
                        'material_type' => 'raw_material', 'material_id' => $rawMaterial->id,
                        'movement_type' => 'CUSTOMER_RETURN', 'direction' => 'in', 'quantity' => $item->quantity,
                        'unit' => $rawMaterial->unit, 'batch_number' => $item->raw_material_batch !== '' ? $item->raw_material_batch : null,
                        'order_item_id' => $orderItem->id, 'sales_order_return_item_id' => $item->id,
                        'user_id' => auth()->id(),
                        'note' => 'Phiếu '.$documentNumber.' · Đơn '.$item->salesOrderReturn->order->order_code.' · nhập lại sau QC đạt',
                    ]);
                    $materialMovementId = $movement->id;
                } elseif ($restock) {
                    $batch = $item->production_finished_batch_id
                        ? ProductionFinishedBatch::whereKey($item->production_finished_batch_id)->lockForUpdate()->firstOrFail()
                        : SupplierBatch::whereKey($item->supplier_batch_id)->lockForUpdate()->firstOrFail();
                    if ($batch->status !== 'active') {
                        throw new DomainException('Lô nguồn không còn hoạt động; không thể nhập lại tồn.');
                    }
                    if ($batch instanceof ProductionFinishedBatch && ($batch->qc_result !== 'passed' || ! $batch->qc_test_report_file)) {
                        throw new DomainException('Lô thành phẩm chưa có PKN đạt nên không thể nhập lại tồn.');
                    }
                    if ($batch instanceof SupplierBatch && ! $batch->coa_file) {
                        throw new DomainException('Lô NCC chưa có COA được duyệt nên không thể nhập lại tồn.');
                    }
                    $movement = $inventoryLedger->post(
                        $batch, 'CUSTOMER_RETURN', 'in', (float) $item->quantity,
                        $orderItem->product->unit, SalesOrderReturnItem::class, $item->id, auth()->id(),
                        'Phiếu '.$documentNumber.' · nhập lại sau QC đạt · đơn '.$item->salesOrderReturn->order->order_code,
                    );
                    $inventoryMovementId = $movement->id;
                }

                \App\Models\SalesOrderReturnDisposition::create([
                    'sales_order_return_item_id' => $item->id,
                    'document_number' => $documentNumber,
                    'disposition' => $restock ? 'restock' : 'discard',
                    'quantity' => $item->quantity,
                    'inventory_movement_id' => $inventoryMovementId,
                    'material_stock_movement_id' => $materialMovementId,
                    'warehouse_user_id' => auth()->id(),
                    'note' => trim($validated['note']),
                    'completed_at' => now(),
                ]);
                $item->update(['status' => $restock ? 'restocked' : 'discarded']);

                $return = SalesOrderReturn::whereKey($item->sales_order_return_id)->lockForUpdate()->firstOrFail();
                $return->update(['status' => $this->returnDocumentStatus($return)]);
            });
        } catch (DomainException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()->with('success', 'Đã lập phiếu kho và chốt xử lý hàng trả; tồn chỉ thay đổi một lần theo phiếu.');
    }

    public function recordReworkQc(Request $request, SalesOrderReturnItem $salesOrderReturnItem)
    {
        abort_unless($this->canInspectReturns(), 403);
        $validated = $request->validate([
            'qc_result' => ['required', 'in:passed,failed'],
            'qc_test_report' => ['required', 'string', 'max:255'],
            'qc_date' => ['required', 'date'],
            'qc_test_report_file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
            'qc_note' => ['required', 'string', 'max:2000'],
        ]);

        $reportPath = null;
        try {
            DB::transaction(function () use ($request, $salesOrderReturnItem, $validated, &$reportPath) {
                $item = SalesOrderReturnItem::with('reworkProductionOrder.finishedBatches')
                    ->whereKey($salesOrderReturnItem->id)->lockForUpdate()->firstOrFail();
                $productionOrder = $item->reworkProductionOrder;
                if ($item->status !== 'rework' || ! $productionOrder || $productionOrder->status !== 'completed') {
                    throw new DomainException('Chỉ kiểm tra lại sau khi lệnh tái sản xuất đã báo cáo xong thành phẩm.');
                }
                $batch = $productionOrder->finishedBatches
                    ->where('status', 'pending_qa')
                    ->whereNull('warehouse_received_at')
                    ->first();
                if (! $batch || $batch->inventoryMovements()->where('direction', 'in')->exists()) {
                    throw new DomainException('Không tìm thấy lô đầu ra đang chờ QC hoặc lô đã phát sinh nhập kho.');
                }

                $reportPath = $request->file('qc_test_report_file')->store('qc-reports', 'local');
                $batch->update([
                    'qc_test_report' => trim($validated['qc_test_report']),
                    'qc_date' => $validated['qc_date'],
                    'qc_test_report_file' => $reportPath,
                    'qc_result' => $validated['qc_result'],
                    'qc_approved_at' => now(),
                    'qc_approved_by' => auth()->id(),
                ]);
                $item->update([
                    'rework_finished_batch_id' => $batch->id,
                    'rework_qc_result' => $validated['qc_result'],
                    'rework_qc_report' => trim($validated['qc_test_report']),
                    'rework_qc_date' => $validated['qc_date'],
                    'rework_qc_report_file' => $reportPath,
                    'rework_qc_note' => trim($validated['qc_note']),
                    'rework_qc_by' => auth()->id(),
                    'rework_qc_at' => now(),
                    'status' => $validated['qc_result'] === 'passed'
                        ? 'rework_qc_passed_pending_packaging'
                        : 'rework_qc_failed_pending_plan',
                ]);
                $return = SalesOrderReturn::whereKey($item->sales_order_return_id)->lockForUpdate()->firstOrFail();
                $return->update(['status' => $this->returnDocumentStatus($return)]);
            });
        } catch (DomainException $exception) {
            if ($reportPath) {
                Storage::disk('local')->delete($reportPath);
            }
            return back()->with('error', $exception->getMessage());
        }

        return back()->with('success', $validated['qc_result'] === 'passed'
            ? 'QC lô tái sản xuất đạt. Lô chưa cộng tồn; chờ Sản xuất xác nhận đóng gói.'
            : 'QC lô tái sản xuất NG. Lô chưa cộng tồn; đã chuyển lại Kế hoạch xử lý.');
    }

    public function confirmReworkPackaging(Request $request, SalesOrderReturnItem $salesOrderReturnItem)
    {
        $user = auth()->user();
        abort_unless($user && ($user->isProductionDepartment() || $user->isITDepartment()), 403);
        $validated = $request->validate([
            'packaged_quantity' => ['required', 'numeric', 'gt:0'],
            'packaging_note' => ['required', 'string', 'max:1000'],
        ]);

        try {
            DB::transaction(function () use ($salesOrderReturnItem, $validated) {
                $item = SalesOrderReturnItem::with('reworkFinishedBatch')
                    ->whereKey($salesOrderReturnItem->id)->lockForUpdate()->firstOrFail();
                $batch = $item->reworkFinishedBatch;
                if ($item->status !== 'rework_qc_passed_pending_packaging' || ! $batch
                    || $batch->qc_result !== 'passed' || ! $batch->qc_test_report_file || ! $batch->qc_approved_at
                    || $batch->warehouse_received_at) {
                    throw new DomainException('Chỉ đóng gói được lô tái sản xuất đã QC đạt và chưa nhập kho.');
                }
                if (abs((float) $validated['packaged_quantity'] - (float) $batch->initial_quantity) > 0.0001) {
                    throw new DomainException('Số lượng đóng gói phải khớp toàn bộ số lượng QC đã đạt của lô.');
                }
                $item->update([
                    'rework_packaging_quantity' => $validated['packaged_quantity'],
                    'rework_packaging_note' => trim($validated['packaging_note']),
                    'rework_packaged_by' => auth()->id(),
                    'rework_packaged_at' => now(),
                    'status' => 'rework_packaged_pending_receipt',
                ]);
                $return = SalesOrderReturn::whereKey($item->sales_order_return_id)->lockForUpdate()->firstOrFail();
                $return->update(['status' => $this->returnDocumentStatus($return)]);
            });
        } catch (DomainException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()->with('success', 'Đã xác nhận đóng gói lô tái sản xuất; Kho mới có thể lập phiếu nhập thành phẩm.');
    }

    public function planReworkAgain(SalesOrderReturnItem $salesOrderReturnItem)
    {
        $user = auth()->user();
        abort_unless($user && ($user->isPlanningDepartment() || $user->isITDepartment()), 403);

        try {
            DB::transaction(function () use ($salesOrderReturnItem) {
                $item = SalesOrderReturnItem::with('orderItem.product', 'salesOrderReturn.order')
                    ->whereKey($salesOrderReturnItem->id)->lockForUpdate()->firstOrFail();
                if ($item->status !== 'rework_qc_failed_pending_plan') {
                    throw new DomainException('Chỉ lập lại kế hoạch khi QC lô tái sản xuất kết luận NG.');
                }
                $orderItem = $item->orderItem;
                $order = Order::whereKey($item->salesOrderReturn->order_id)->lockForUpdate()->firstOrFail();
                $bom = ProductBom::where('product_id', $orderItem->product_id)->where('is_active', true)->latest('version')->first();
                if (! $bom) {
                    throw new DomainException('Sản phẩm chưa có BOM đang duyệt để lập lệnh tái sản xuất lại.');
                }

                $retry = ProductionOrder::where('order_item_id', $orderItem->id)
                    ->where('production_code', 'like', 'MO-RETURN-'.now()->format('Ymd').'-'.$orderItem->id.'-R%')
                    ->count() + 2;
                $productionOrder = $order->productionOrders()->create([
                    'production_code' => 'MO-RETURN-'.now()->format('Ymd').'-'.$item->id.'-R'.$retry,
                    'order_item_id' => $orderItem->id,
                    'product_bom_id' => $bom->id,
                    'product_id' => $orderItem->product_id,
                    'planned_quantity' => $item->quantity,
                    'unit' => $orderItem->product->unit,
                    'yield_rate' => 1,
                    'status' => 'pending_director_approval',
                    'created_by' => auth()->id(),
                    'notes' => 'Tái sản xuất lại sau QC NG lô hàng trả, phiếu trả #'.$item->sales_order_return_id,
                ]);
                $item->update([
                    'rework_production_order_id' => $productionOrder->id,
                    'rework_finished_batch_id' => null,
                    'rework_qc_result' => null,
                    'rework_qc_report' => null,
                    'rework_qc_date' => null,
                    'rework_qc_report_file' => null,
                    'rework_qc_note' => null,
                    'rework_qc_by' => null,
                    'rework_qc_at' => null,
                    'rework_packaging_quantity' => null,
                    'rework_packaging_note' => null,
                    'rework_packaged_by' => null,
                    'rework_packaged_at' => null,
                    'status' => 'rework',
                ]);
                $return = SalesOrderReturn::whereKey($item->sales_order_return_id)->lockForUpdate()->firstOrFail();
                $return->update(['status' => 'awaiting_rework']);
            });
        } catch (DomainException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()->with('success', 'Đã lập lệnh tái sản xuất lại và chuyển Kế hoạch duyệt.');
    }

    private function returnDocumentStatus(SalesOrderReturn $return): string
    {
        if ($return->items()->where('status', 'pending_inspection')->exists()) {
            return 'pending_inspection';
        }
        if ($return->items()->whereIn('status', ['qc_passed_pending_restock', 'qc_failed_pending_disposal'])->exists()) {
            return 'awaiting_warehouse_disposition';
        }
        if ($return->items()->whereIn('status', [
            'rework', 'rework_qc_passed_pending_packaging', 'rework_qc_failed_pending_plan', 'rework_packaged_pending_receipt',
        ])->exists()) {
            return 'awaiting_rework';
        }

        return 'processed';
    }

    private function canReceiveReturns(): bool
    {
        $user = auth()->user();

        return $user && ($user->isITDepartment() || $user->isWarehouseDepartment());
    }

    private function canReportReturns(): bool
    {
        $user = auth()->user();

        return $user && ($user->isITDepartment() || $user->canConfirmDelivery());
    }

    private function canInspectReturns(): bool
    {
        $user = auth()->user();

        return $user && ($user->isITDepartment() || $user->isQCDepartment());
    }
}
