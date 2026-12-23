<?php

namespace App\Http\Controllers;

use App\Models\MaterialLot;
use App\Models\PurchaseOrderItem;
use App\Models\PurchaseOrder;
use App\Models\SupplierReturnOrder;
use App\Services\PurchaseOrderWorkflow;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SupplierReturnController extends Controller
{
    private function canManage(): bool
    {
        $user = auth()->user();

        return $user && ($user->isQCDepartment() || $user->isQADepartment() || $user->isWarehouseDepartment() || $user->isWarehouseManager() || $user->isITDepartment());
    }

    public function index(Request $request)
    {
        abort_unless(auth()->check(), 403);

        $items = PurchaseOrderItem::with([
            'purchaseOrder.supplier',
            'product',
            'rawMaterial',
            'ingredient',
            'accessory',
            'excipient',
            'packagingMaterial',
            'materialLots' => fn ($query) => $query->whereIn('status', ['pending_purchase_decision', 'pending_supplier_return', 'rejected'])->orderBy('id'),
            'materialLots.supplierReturns',
            'supplierReturns' => fn ($query) => $query->with('materialLot')->latest('id'),
        ])
            ->where(fn ($query) => $query
                ->whereHas('materialLots', fn ($lots) => $lots->whereIn('status', ['pending_purchase_decision', 'pending_supplier_return', 'rejected']))
                ->orWhereHas('supplierReturns'))
            ->when($request->filled('search'), function ($query) use ($request) {
                $search = trim($request->input('search'));
                $query->where(fn ($subQuery) => $subQuery
                    ->whereHas('purchaseOrder', fn ($po) => $po->where('po_number', 'like', "%{$search}%"))
                    ->orWhereHas('rawMaterial', fn ($material) => $material->where('name', 'like', "%{$search}%")->orWhere('sku', 'like', "%{$search}%"))
                    ->orWhereHas('ingredient', fn ($material) => $material->where('name', 'like', "%{$search}%")->orWhere('sku', 'like', "%{$search}%"))
                    ->orWhereHas('accessory', fn ($material) => $material->where('name', 'like', "%{$search}%")->orWhere('sku', 'like', "%{$search}%"))
                    ->orWhereHas('excipient', fn ($material) => $material->where('name', 'like', "%{$search}%")->orWhere('sku', 'like', "%{$search}%"))
                    ->orWhereHas('packagingMaterial', fn ($material) => $material->where('name', 'like', "%{$search}%")->orWhere('sku', 'like', "%{$search}%"))
                    ->orWhereHas('product', fn ($product) => $product->where('name', 'like', "%{$search}%")->orWhere('sku', 'like', "%{$search}%")));
            })
            ->latest()
            ->paginate($this->perPage($request))
            ->withQueryString();

        $items->getCollection()->each(function (PurchaseOrderItem $item) {
            $lots = $item->materialLots->whereIn('status', ['pending_supplier_return', 'rejected'])->map(function (MaterialLot $lot) {
                $returned = (float) $lot->supplierReturns->sum('quantity');

                return (object) [
                    'id' => $lot->id,
                    'batch' => $lot->batch_number ?: 'Lô nhập #' . $lot->id,
                    'returnable' => max(0, (float) $lot->quantity - $returned),
                    'qc_note' => $lot->qc_note,
                ];
            });
            $item->setAttribute('lots', $lots);
            $item->setAttribute('returnable', $lots->sum('returnable'));
        });

        $legacyReturns = SupplierReturnOrder::with(['supplier', 'purchaseOrder', 'materialLot', 'supplierBatch.product'])
            ->whereNull('purchase_order_item_id')
            ->latest()
            ->paginate($this->perPage($request), ['*'], 'legacy_page')
            ->withQueryString();

        $canManage = $this->canManage();
        $canResolve = auth()->user()->canSubmitOrders();

        return view('warehouse.supplier-returns', compact('items', 'legacyReturns', 'canManage', 'canResolve'));
    }

    public function store(Request $request, PurchaseOrderItem $purchaseOrderItem)
    {
        abort_unless($this->canManage(), 403, 'Bạn không có quyền lập đơn trả nhà cung cấp.');

        $validated = $request->validate([
            'material_lot_id' => ['required', 'integer', 'exists:material_lots,id'],
            'quantity' => ['required', 'numeric', 'min:0.0001'],
            'reason' => ['required', 'string', 'max:1000'],
            'qc_test_report' => ['nullable', 'string', 'max:255'],
            'qc_date' => ['nullable', 'date'],
        ]);

        try {
            $returnOrder = DB::transaction(function () use ($purchaseOrderItem, $validated) {
                $item = PurchaseOrderItem::with('purchaseOrder')->whereKey($purchaseOrderItem->id)->lockForUpdate()->firstOrFail();
                if (!$item->material_type) {
                    throw new DomainException('Chỉ lập đơn trả cho hàng hóa thuộc nhóm nguyên liệu.');
                }

                $lot = MaterialLot::whereKey($validated['material_lot_id'])
                    ->where('purchase_order_item_id', $item->id)
                    ->lockForUpdate()
                    ->first();
                if (!$lot || ! in_array($lot->status, ['pending_supplier_return', 'rejected'], true)) {
                    throw new DomainException('Chỉ được lập đơn cho lô đang chờ trả nhà cung cấp.');
                }

                $returned = (float) SupplierReturnOrder::where('material_lot_id', $lot->id)->sum('quantity');
                $returnable = max(0, (float) $lot->quantity - $returned);
                $quantity = (float) $validated['quantity'];
                if ($quantity > $returnable + 0.0001) {
                    throw new DomainException('Số lượng trả vượt quá lượng còn lại của lô chờ trả (' . \App\Support\QuantityFormatter::format($returnable) . ').');
                }

                $returnOrder = SupplierReturnOrder::create([
                    'supplier_id' => $item->purchaseOrder->supplier_id,
                    'purchase_order_id' => $item->purchase_order_id,
                    'purchase_order_item_id' => $item->id,
                    'material_lot_id' => $lot->id,
                    'material_type' => \App\Models\CatalogItem::normalizeType($item->material_type),
                    'material_id' => $item->material_id,
                    'quantity' => $quantity,
                    'unit' => $item->unit ?: 'kg',
                    'reason' => trim($validated['reason']),
                    'qc_test_report' => isset($validated['qc_test_report']) ? trim($validated['qc_test_report']) : null,
                    'qc_date' => $validated['qc_date'] ?? null,
                    'status' => 'pending_dispatch',
                    'created_by' => auth()->id(),
                    'resolution' => $lot->return_resolution,
                    'resolved_by' => $lot->return_decided_by,
                    'resolved_at' => $lot->return_decided_at,
                ]);
                $returnOrder->update(['return_code' => 'RTN-' . now()->format('Ymd') . '-' . str_pad((string) $returnOrder->id, 6, '0', STR_PAD_LEFT)]);

                return $returnOrder;
            });
        } catch (DomainException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }

        return back()->with('success', "Đã lập đơn trả {$returnOrder->return_code} cho lô chờ trả NCC.");
    }

    public function dispatch(SupplierReturnOrder $supplierReturnOrder)
    {
        abort_unless($this->canManage(), 403);

        try {
            DB::transaction(function () use ($supplierReturnOrder) {
                $order = PurchaseOrder::whereKey($supplierReturnOrder->purchase_order_id)->lockForUpdate()->firstOrFail();
                $return = SupplierReturnOrder::whereKey($supplierReturnOrder->id)->lockForUpdate()->firstOrFail();
                if ($return->status !== 'pending_dispatch') {
                    throw new DomainException('Đơn trả không còn chờ giao.');
                }
                if (! $return->resolution) {
                    throw new DomainException('Kinh doanh cần chọn cách xử lý trước khi xác nhận giao trả.');
                }
                $return->update(['status' => 'dispatched']);
                if ($return->material_lot_id) {
                    $lot = MaterialLot::whereKey($return->material_lot_id)->lockForUpdate()->firstOrFail();
                    $dispatched = SupplierReturnOrder::where('material_lot_id', $lot->id)->where('status', 'dispatched')->sum('quantity');
                    if ((float) $dispatched + 0.0001 >= (float) $lot->quantity) {
                        $lot->update(['status' => 'returned_supplier']);
                    }
                }
                app(PurchaseOrderWorkflow::class)->sync($order);
            });
        } catch (DomainException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()->with('success', 'Đã xác nhận giao trả hàng cho nhà cung cấp.');
    }

    public function resolve(Request $request, SupplierReturnOrder $supplierReturnOrder)
    {
        abort_unless(auth()->user()->canSubmitOrders(), 403);
        $data = $request->validate(['resolution' => ['required', 'in:close,replace']]);

        try {
            DB::transaction(function () use ($supplierReturnOrder, $data) {
                $order = PurchaseOrder::whereKey($supplierReturnOrder->purchase_order_id)->lockForUpdate()->firstOrFail();
                $return = SupplierReturnOrder::whereKey($supplierReturnOrder->id)->lockForUpdate()->firstOrFail();
                if ($return->resolution && $return->status !== 'pending_dispatch') {
                    throw new DomainException('Không thể thay đổi cách xử lý sau khi đã giao trả.');
                }
                $return->update([
                    'resolution' => $data['resolution'],
                    'resolved_by' => auth()->id(),
                    'resolved_at' => now(),
                ]);
                app(PurchaseOrderWorkflow::class)->sync($order);
            });
        } catch (DomainException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()->with('success', 'Đã ghi nhận cách xử lý phần hàng trả nhà cung cấp.');
    }
}
