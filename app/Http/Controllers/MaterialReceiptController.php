<?php

namespace App\Http\Controllers;

use App\Models\MaterialLot;
use App\Models\MaterialReceipt;
use App\Models\MaterialStockMovement;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Services\PurchaseOrderWorkflow;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MaterialReceiptController extends Controller
{
    private function authorizeWarehouse(): void
    {
        $user = auth()->user();
        abort_unless($user && ($user->isWarehouseDepartment() || $user->isWarehouseManager() || $user->isITDepartment()), 403, 'Chỉ bộ phận Kho hoặc IT mới có quyền lập phiếu nhập kho tạm.');
    }

    private function materialItems(PurchaseOrder $purchaseOrder)
    {
        $items = $purchaseOrder->items()->whereNotNull('material_type')->with([
            'rawMaterial',
            'ingredient',
            'accessory',
            'excipient',
            'packagingMaterial',
        ])->get();
        foreach ($items as $item) {
            $item->setAttribute('remaining_quantity', max(0, (float) $item->quantity - $item->processedQuantity()));
        }

        return $items;
    }

    public function create(PurchaseOrder $purchaseOrder)
    {
        $this->authorizeWarehouse();

        if ($purchaseOrder->status !== 'delivered') {
            return redirect()->route('warehouse.purchase-orders')->with('error', 'Kho cần xác nhận hàng đã đến trước khi lập phiếu nhập kho tạm.');
        }

        $items = $this->materialItems($purchaseOrder);
        if ($items->isEmpty()) {
            return redirect()->route('warehouse.purchase-orders')->with('error', 'Đơn mua không có mặt hàng vật tư cần tiếp nhận tạm.');
        }

        return view('material-receipts.create', compact('purchaseOrder', 'items'));
    }

    public function store(Request $request, PurchaseOrder $purchaseOrder)
    {
        $this->authorizeWarehouse();

        $validated = $request->validate([
            'items' => 'required|array',
            'items.*.received_quantity' => 'required|numeric|min:0',
            'items.*.returned_quantity' => 'required|numeric|min:0',
            'items.*.lots' => 'nullable|array|min:1',
            'items.*.lots.*.quantity' => 'required_with:items.*.lots|numeric|min:0|decimal:0,4',
            'items.*.lots.*.batch_number' => 'nullable|string|max:255',
            'items.*.lots.*.mfg_date' => 'nullable|date',
            'items.*.lots.*.exp_date' => 'nullable|date',
            'items.*.temporary_location' => 'nullable|string|max:255',
            'items.*.note' => 'nullable|string|max:1000',
        ]);

        try {
            $receipt = DB::transaction(function () use ($purchaseOrder, $validated) {
                $locked = PurchaseOrder::whereKey($purchaseOrder->id)->lockForUpdate()->firstOrFail();
                if ($locked->status !== 'delivered') {
                    throw new DomainException('Đơn mua không còn chờ tiếp nhận kho tạm.');
                }

                $items = PurchaseOrderItem::where('purchase_order_id', $locked->id)->whereNotNull('material_type')->lockForUpdate()->get()->keyBy('id');
                $submitted = array_map('intval', array_keys($validated['items']));
                if (array_diff($items->keys()->all(), $submitted) || array_diff($submitted, $items->keys()->all())) {
                    throw new DomainException('Phiếu nhận phải khớp chính xác các dòng nguyên liệu/phụ liệu của đơn mua.');
                }

                $hasReceivedQuantity = collect($validated['items'])->contains(
                    fn (array $data) => (float) $data['received_quantity'] + (float) $data['returned_quantity'] > 0
                );
                if (!$hasReceivedQuantity) {
                    throw new DomainException('Nhập số lượng thực nhận hoặc số lượng không tiếp nhận.');
                }

                $receipt = MaterialReceipt::create([
                    'purchase_order_id' => $locked->id,
                    'received_by' => auth()->id(),
                    'received_at' => now(),
                ]);
                $receipt->update([
                    'receipt_code' => 'TMP-MR-' . now()->format('Ymd') . '-' . str_pad((string) $receipt->id, 6, '0', STR_PAD_LEFT),
                ]);

                foreach ($validated['items'] as $itemId => $data) {
                    $item = $items->get((int) $itemId);
                    $received = (float) $data['received_quantity'];
                    $returned = (float) $data['returned_quantity'];
                    $remaining = max(0, (float) $item->quantity - $item->processedQuantity());
                    if ($received + $returned > $remaining + 0.0001) {
                        throw new DomainException('Tổng lượng đạt và trả của ' . ($item->catalog_item->name ?? 'dòng hàng') . " vượt lượng PO còn chưa xử lý ({$remaining}).");
                    }

                    $materialType = \App\Models\CatalogItem::normalizeType($item->material_type);
                    $base = [
                        'material_type' => $materialType,
                        'material_id' => $item->material_id,
                        'unit' => $item->unit,
                        'purchase_order_item_id' => $item->id,
                        'material_receipt_id' => $receipt->id,
                        'user_id' => auth()->id(),
                        'note' => $data['note'] ?? null,
                    ];
                    if ($received > 0) {
                        $lotDetails = $materialType === 'raw_material'
                            ? array_values(array_filter($data['lots'] ?? [], fn (array $lot) => (float) $lot['quantity'] > 0))
                            : [['quantity' => $received]];
                        if ($materialType === 'raw_material' && $received > 0 && empty($lotDetails)) {
                            throw new DomainException('Vui lòng thêm ít nhất một lô DLT với số lô, ngày sản xuất và hạn sử dụng.');
                        }
                        if (abs(array_sum(array_map(fn (array $lot) => (float) $lot['quantity'], $lotDetails)) - $received) > 0.0001) {
                            throw new DomainException('Tổng số lượng các lô phải bằng số lượng DLT tiếp nhận.');
                        }

                        foreach ($lotDetails as $lotDetail) {
                            $batchNumber = trim((string) ($lotDetail['batch_number'] ?? ''));
                            $mfgDate = $lotDetail['mfg_date'] ?? null;
                            $expDate = $lotDetail['exp_date'] ?? null;
                            if ($materialType === 'raw_material'
                                && ($batchNumber === '' || ! $mfgDate || ! $expDate
                                    || \Illuminate\Support\Carbon::parse($mfgDate)->gt(\Illuminate\Support\Carbon::parse($expDate)))) {
                                throw new DomainException('Mỗi lô DLT bắt buộc có số lô, ngày sản xuất và hạn sử dụng hợp lệ.');
                            }

                            MaterialLot::create([
                                'purchase_order_item_id' => $item->id,
                                'material_receipt_id' => $receipt->id,
                                'material_type' => $materialType,
                                'material_id' => $item->material_id,
                                'batch_number' => $materialType === 'raw_material' ? $batchNumber : null,
                                'mfg_date' => $materialType === 'raw_material' ? $mfgDate : null,
                                'exp_date' => $materialType === 'raw_material' ? $expDate : null,
                                'quantity' => (float) $lotDetail['quantity'],
                                'unit' => $item->unit,
                                'status' => 'pending_sensory_inspection',
                                'received_by' => auth()->id(),
                            ]);
                        }
                    }
                    if ($returned > 0) {
                        MaterialStockMovement::create($base + [
                            'movement_type' => MaterialStockMovement::REJECT_PURCHASE_REPLACE,
                            'direction' => 'none',
                            'quantity' => $returned,
                        ]);
                    }
                }

                app(PurchaseOrderWorkflow::class)->sync($locked, true);

                return $receipt;
            });
        } catch (DomainException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }

        return redirect()->route('material-receipts.show', $receipt)
            ->with('success', 'Đã lập phiếu nhập tạm. Các lô tiếp nhận chuyển sang QC; hàng không tiếp nhận được ghi nhận trả ngay và chờ giao bổ sung.');
    }

    public function show(MaterialReceipt $materialReceipt)
    {
        abort_unless(auth()->check(), 403);

        $materialReceipt->load([
            'purchaseOrder.supplier',
            'receiver',
            'lots',
            'movements',
        ]);
        $lotGroups = $materialReceipt->lots->groupBy('purchase_order_item_id');
        $returnGroups = $materialReceipt->movements
            ->whereIn('movement_type', ['REJECT_PURCHASE', MaterialStockMovement::REJECT_PURCHASE_REPLACE])
            ->groupBy('purchase_order_item_id');
        $itemIds = $lotGroups->keys()->merge($returnGroups->keys())->unique()->values();
        $items = PurchaseOrderItem::with([
            'rawMaterial',
            'ingredient',
            'accessory',
            'excipient',
            'packagingMaterial',
        ])->whereIn('id', $itemIds)->get()->keyBy('id');
        $rows = $itemIds->map(function ($itemId) use ($items, $lotGroups, $returnGroups) {
            $item = $items->get($itemId);
            if (! $item) {
                return null;
            }

            return (object) [
                'item' => $item,
                'lots' => $lotGroups->get($itemId, collect()),
                'received_quantity' => (float) ($lotGroups->get($itemId)?->sum('quantity') ?? 0),
                'returned_quantity' => (float) ($returnGroups->get($itemId)?->sum('quantity') ?? 0),
            ];
        })->filter()->values();

        return view('material-receipts.show', compact('materialReceipt', 'rows'));
    }
}
