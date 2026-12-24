<?php

namespace App\Http\Controllers;

use App\Models\CatalogItem;
use App\Models\MaterialLot;
use App\Models\MaterialStockMovement;
use App\Models\ProductionFinishedBatch;
use App\Models\SupplierBatch;
use App\Models\WarehouseStockAdjustment;
use App\Models\WarehouseStockAdjustmentItem;
use App\Services\InventoryLedger;
use App\Services\StockAdjustmentReservationWarnings;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class WarehouseStockAdjustmentController extends Controller
{
    private const MATERIAL_TYPES = ['raw_material', 'ingredient', 'accessory', 'excipient', 'packaging'];

    private function canManageWarehouse(): bool
    {
        $user = auth()->user();

        return $user && (
            $user->isWarehouseDepartment()
            || $user->isWarehouseManager()
            || $user->isITDepartment()
        );
    }

    public function index()
    {
        abort_unless(auth()->check(), 403);

        $stockOptions = $this->stockOptions();
        $adjustments = WarehouseStockAdjustment::with(['user', 'items', 'cancelledBy'])
            ->latest()
            ->paginate(20);
        $canManageWarehouse = $this->canManageWarehouse();
        $reservationWarnings = app(StockAdjustmentReservationWarnings::class)->current();

        return view('warehouse.stock-adjustments', compact('stockOptions', 'adjustments', 'canManageWarehouse', 'reservationWarnings'));
    }

    public function print(WarehouseStockAdjustment $adjustment)
    {
        abort_unless(auth()->check(), 403);
        $adjustment->load(['user', 'items', 'cancelledBy']);

        return view('warehouse.stock-adjustment-print', compact('adjustment'));
    }

    public function store(Request $request)
    {
        abort_unless($this->canManageWarehouse(), 403);

        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
            'note' => ['nullable', 'string', 'max:2000'],
            'items' => ['required', 'array', 'min:1', 'max:50'],
            'items.*.stock_key' => ['required', 'string', 'max:255', 'distinct'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0'],
        ], [
            'items.required' => 'Phiếu cần có ít nhất một dòng điều chỉnh.',
            'items.min' => 'Phiếu cần có ít nhất một dòng điều chỉnh.',
            'items.*.stock_key.distinct' => 'Không chọn trùng một lô trong cùng phiếu.',
            'items.*.quantity.gt' => 'Số lượng hao hụt phải lớn hơn 0.',
        ]);

        try {
            $adjustment = DB::transaction(function () use ($validated) {
                $adjustment = WarehouseStockAdjustment::create([
                    'reason' => trim($validated['reason']),
                    'note' => isset($validated['note']) ? trim($validated['note']) : null,
                    'user_id' => auth()->id(),
                ]);
                $adjustment->update([
                    'adjustment_number' => 'DC-' . now()->format('Ymd') . '-' . str_pad((string) $adjustment->id, 6, '0', STR_PAD_LEFT),
                ]);

                foreach ($validated['items'] as $entry) {
                    $quantity = (float) $entry['quantity'];
                    if (abs($quantity - round($quantity, 4)) > 0.0000001) {
                        throw new DomainException('Số lượng điều chỉnh chỉ được tối đa 4 chữ số thập phân.');
                    }

                    $this->postAdjustmentLine($adjustment, $entry['stock_key'], round($quantity, 4));
                }

                return $adjustment;
            });
        } catch (DomainException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }

        return redirect()->route('warehouse.stock-adjustments.index')
            ->with('success', 'Đã lập phiếu ' . $adjustment->adjustment_number . ' và ghi giảm tồn kho.');
    }

    public function cancel(Request $request, WarehouseStockAdjustment $adjustment)
    {
        abort_unless($this->canManageWarehouse(), 403);

        $validated = $request->validate([
            'cancellation_reason' => ['required', 'string', 'max:2000'],
        ], [
            'cancellation_reason.required' => 'Vui lòng nhập lý do hủy phiếu.',
        ]);

        try {
            DB::transaction(function () use ($adjustment, $validated) {
                $adjustment = WarehouseStockAdjustment::query()
                    ->with('items')
                    ->lockForUpdate()
                    ->findOrFail($adjustment->id);

                if ($adjustment->cancelled_at) {
                    throw new DomainException('Phiếu này đã được hủy trước đó.');
                }

                $reason = trim($validated['cancellation_reason']);
                $note = 'Hủy phiếu ' . $adjustment->adjustment_number . ' · ' . $reason;

                foreach ($adjustment->items as $item) {
                    if ($item->supplier_batch_id) {
                        $batch = SupplierBatch::query()->lockForUpdate()->findOrFail($item->supplier_batch_id);
                        app(InventoryLedger::class)->post(
                            $batch,
                            'STOCK_ADJUSTMENT_REVERSAL',
                            'in',
                            (float) $item->quantity,
                            $item->unit ?: 'Kg',
                            WarehouseStockAdjustment::class,
                            $adjustment->id,
                            auth()->id(),
                            $note,
                        );

                        continue;
                    }

                    if ($item->production_finished_batch_id) {
                        $batch = ProductionFinishedBatch::query()->lockForUpdate()->findOrFail($item->production_finished_batch_id);
                        app(InventoryLedger::class)->post(
                            $batch,
                            'STOCK_ADJUSTMENT_REVERSAL',
                            'in',
                            (float) $item->quantity,
                            $item->unit ?: 'Kg',
                            WarehouseStockAdjustment::class,
                            $adjustment->id,
                            auth()->id(),
                            $note,
                        );

                        continue;
                    }

                    if ($item->stock_type === 'material' && $item->material_type && $item->material_id) {
                        $model = CatalogItem::modelForType($item->material_type);
                        if (! $model) {
                            throw new DomainException('Không thể hủy phiếu vì loại vật tư không hợp lệ.');
                        }
                        $model::query()->lockForUpdate()->findOrFail($item->material_id);
                        MaterialStockMovement::create([
                            'material_type' => $item->material_type,
                            'material_id' => $item->material_id,
                            'movement_type' => 'STOCK_ADJUSTMENT_REVERSAL',
                            'direction' => 'in',
                            'quantity' => $item->quantity,
                            'unit' => $item->unit,
                            'batch_number' => $item->batch_number,
                            'material_lot_id' => $item->material_lot_id,
                            'user_id' => auth()->id(),
                            'reference_type' => WarehouseStockAdjustment::class,
                            'reference_id' => $adjustment->id,
                            'note' => $note,
                        ]);

                        continue;
                    }

                    throw new DomainException('Không thể hủy phiếu vì có dòng hàng không hợp lệ.');
                }

                $adjustment->update([
                    'cancelled_at' => now(),
                    'cancelled_by' => auth()->id(),
                    'cancellation_reason' => $reason,
                ]);
            });
        } catch (DomainException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }

        return redirect()->route('warehouse.stock-adjustments.index')
            ->with('success', 'Đã hủy phiếu ' . $adjustment->adjustment_number . ' và hoàn lại tồn kho.');
    }

    private function postAdjustmentLine(WarehouseStockAdjustment $adjustment, string $stockKey, float $quantity): void
    {
        if (preg_match('/^product:(supplier|finished):(\d+)$/', $stockKey, $match)) {
            $this->postProductAdjustment($adjustment, $match[1], (int) $match[2], $quantity);

            return;
        }

        if (preg_match('/^material:(raw_material|ingredient|accessory|excipient|packaging):(\d+):(batch|layer|legacy):(.+)$/', $stockKey, $match)) {
            $value = $match[3] === 'batch'
                ? (base64_decode(strtr($match[4], '-_', '+/')) ?: '')
                : rawurldecode($match[4]);
            $this->postMaterialAdjustment($adjustment, $match[1], (int) $match[2], $match[3], $value, $quantity);

            return;
        }

        throw new DomainException('Lô hàng được chọn không hợp lệ. Vui lòng tải lại trang và chọn lại.');
    }

    private function postProductAdjustment(WarehouseStockAdjustment $adjustment, string $batchType, int $batchId, float $quantity): void
    {
        $batch = $batchType === 'supplier'
            ? SupplierBatch::query()->with('product')->lockForUpdate()->findOrFail($batchId)
            : ProductionFinishedBatch::query()->with('product')->lockForUpdate()->findOrFail($batchId);
        $balance = (float) $batch->current_quantity;
        if (round($balance - $quantity, 4) < 0) {
            throw new DomainException("Số lượng hao hụt vượt tồn lô {$batch->batch_number} ({$balance} {$batch->product->unit}).");
        }

        $item = WarehouseStockAdjustmentItem::create([
            'warehouse_stock_adjustment_id' => $adjustment->id,
            'stock_type' => $batchType === 'supplier' ? 'supplier_batch' : 'finished_batch',
            'product_id' => $batch->product_id,
            'supplier_batch_id' => $batchType === 'supplier' ? $batch->id : null,
            'production_finished_batch_id' => $batchType === 'finished' ? $batch->id : null,
            'batch_number' => $batch->batch_number,
            'item_name' => $batch->product->name,
            'item_sku' => $batch->product->sku,
            'location_label' => 'Thành phẩm',
            'lot_label' => ($batchType === 'supplier' ? 'Lô NCC ' : 'Lô nội bộ ') . $batch->batch_number,
            'quantity' => $quantity,
            'balance_before' => $balance,
            'unit' => $batchType === 'finished' ? $batch->unit : ($batch->product->unit ?: 'Kg'),
        ]);

        app(InventoryLedger::class)->post(
            $batch,
            'STOCK_ADJUSTMENT',
            'out',
            $quantity,
            $item->unit,
            WarehouseStockAdjustmentItem::class,
            $item->id,
            auth()->id(),
            $adjustment->adjustment_number . ' · ' . $adjustment->reason,
        );
    }

    private function postMaterialAdjustment(
        WarehouseStockAdjustment $adjustment,
        string $type,
        int $itemId,
        string $lotType,
        string $lotValue,
        float $quantity,
    ): void {
        $model = CatalogItem::modelForType($type);
        abort_unless($model, 404);
        $catalogItem = $model::query()->lockForUpdate()->findOrFail($itemId);

        $materialLotId = null;
        $batchNumber = null;
        if ($lotType === 'layer') {
            $materialLotId = (int) $lotValue;
            $lot = MaterialLot::query()->lockForUpdate()->findOrFail($materialLotId);
            if ($lot->material_type !== $type || (int) $lot->material_id !== $itemId) {
                throw new DomainException('Lô nguyên liệu được chọn không còn hợp lệ.');
            }
            $balance = (float) MaterialStockMovement::lotBalances($type, $itemId, false, true)
                ->firstWhere('material_lot_id', $materialLotId)?->balance;
            $lotLabel = 'Lần nhập #' . $materialLotId;
        } elseif ($lotType === 'batch') {
            $batchNumber = $lotValue;
            $balance = $type === 'raw_material'
                ? (float) MaterialStockMovement::availableRawMaterialLots($itemId, true)
                    ->first(fn ($lot) => $lot->batch === $batchNumber)?->balance
                : MaterialStockMovement::lotBalance($type, $itemId, $batchNumber, true);
            $lotLabel = 'Lô NCC ' . ($batchNumber !== '' ? $batchNumber : '(không số lô)');
        } else {
            $balance = (float) MaterialStockMovement::lotBalances($type, $itemId, false, true)
                ->firstWhere('material_lot_id', null)?->balance;
            if ($type === 'raw_material') {
                throw new DomainException('Không thể điều chỉnh tồn dược liệu chưa xác định số lô.');
            }
            $lotLabel = 'Tồn cũ';
        }

        if (round($balance - $quantity, 4) < 0) {
            throw new DomainException("Số lượng hao hụt vượt tồn {$lotLabel} của {$catalogItem->name} ({$balance} {$catalogItem->unit}).");
        }

        $item = WarehouseStockAdjustmentItem::create([
            'warehouse_stock_adjustment_id' => $adjustment->id,
            'stock_type' => 'material',
            'material_type' => $type,
            'material_id' => $itemId,
            'material_lot_id' => $materialLotId,
            'batch_number' => $batchNumber,
            'item_name' => $catalogItem->name,
            'item_sku' => $catalogItem->sku,
            'location_label' => $type === 'raw_material' ? 'DLT' : match ($type) {
                'ingredient' => 'NL',
                'accessory' => 'PL',
                'excipient' => 'TD',
                'packaging' => 'BB',
            },
            'lot_label' => $lotLabel,
            'quantity' => $quantity,
            'balance_before' => $balance,
            'unit' => $catalogItem->unit,
        ]);

        MaterialStockMovement::create([
            'material_type' => $type,
            'material_id' => $itemId,
            'movement_type' => 'STOCK_ADJUSTMENT',
            'direction' => 'out',
            'quantity' => $quantity,
            'unit' => $catalogItem->unit,
            'batch_number' => $batchNumber,
            'material_lot_id' => $materialLotId,
            'user_id' => auth()->id(),
            'reference_type' => WarehouseStockAdjustmentItem::class,
            'reference_id' => $item->id,
            'note' => $adjustment->adjustment_number . ' · ' . $adjustment->reason,
        ]);
    }

    private function stockOptions(): Collection
    {
        $options = SupplierBatch::query()
            ->with('product')
            ->where('current_quantity', '>', 0)
            ->get()
            ->map(fn (SupplierBatch $batch) => [
                'key' => 'product:supplier:' . $batch->id,
                'category' => 'Thành phẩm',
                'name' => $batch->product->name,
                'sku' => $batch->product->sku,
                'lot' => 'Lô NCC ' . $batch->batch_number,
                'unit' => $batch->product->unit ?: 'Kg',
                'balance' => (float) $batch->current_quantity,
            ])
            ->toBase();

        $options = $options->merge(ProductionFinishedBatch::query()
            ->with('product')
            ->where('current_quantity', '>', 0)
            ->get()
            ->map(fn (ProductionFinishedBatch $batch) => [
                'key' => 'product:finished:' . $batch->id,
                'category' => 'Thành phẩm',
                'name' => $batch->product->name,
                'sku' => $batch->product->sku,
                'lot' => 'Lô nội bộ ' . $batch->batch_number,
                'unit' => $batch->unit ?: ($batch->product->unit ?: 'Kg'),
                'balance' => (float) $batch->current_quantity,
            ]));

        foreach (self::MATERIAL_TYPES as $type) {
            $model = CatalogItem::modelForType($type);
            foreach ($model::query()->orderBy('name')->get() as $catalogItem) {
                $lots = $type === 'raw_material'
                    ? MaterialStockMovement::availableRawMaterialLots((int) $catalogItem->id)
                    : MaterialStockMovement::lotBalances($type, (int) $catalogItem->id);
                foreach ($lots as $lot) {
                    if ($type === 'raw_material') {
                        $lotType = 'batch';
                        $lotValue = $lot->batch;
                        $lotLabel = 'Lô NCC ' . ($lot->batch !== '' ? $lot->batch : '(không số lô)');
                    } elseif ($lot->material_lot_id) {
                        $lotType = 'layer';
                        $lotValue = (string) $lot->material_lot_id;
                        $lotLabel = 'Lần nhập #' . $lot->material_lot_id;
                    } else {
                        $lotType = 'legacy';
                        $lotValue = 'legacy';
                        $lotLabel = 'Tồn cũ';
                    }

                    $encodedValue = $lotType === 'batch'
                        ? ($lotValue === '' ? '-' : rtrim(strtr(base64_encode($lotValue), '+/', '-_'), '='))
                        : rawurlencode((string) $lotValue);
                    $options->push([
                        'key' => 'material:' . $type . ':' . $catalogItem->id . ':' . $lotType . ':' . $encodedValue,
                        'category' => match ($type) {
                            'raw_material' => 'DLT',
                            'ingredient' => 'NL',
                            'accessory' => 'PL',
                            'excipient' => 'TD',
                            'packaging' => 'BB',
                        },
                        'name' => $catalogItem->name,
                        'sku' => $catalogItem->sku,
                        'lot' => $lotLabel,
                        'unit' => $catalogItem->unit ?: '---',
                        'balance' => (float) $lot->balance,
                    ]);
                }
            }
        }

        return $options->sortBy(fn ($option) => mb_strtolower($option['name'] . $option['lot']))->values();
    }
}
