<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MaterialStockMovement extends Model
{
    public const REJECT_PURCHASE_REPLACE = 'REJECT_PURCHASE_REPLACE';

    protected $guarded = [];

    public function orderItem()
    {
        return $this->belongsTo(OrderItem::class);
    }

    public function salesOrderReturnItem()
    {
        return $this->belongsTo(SalesOrderReturnItem::class);
    }

    public static function labelForType(string $type): string
    {
        return [
            'RECEIVE_PURCHASE' => 'Nhập mua',
            'REJECT_PURCHASE' => 'Trả NCC khi nhận',
            self::REJECT_PURCHASE_REPLACE => 'Không tiếp nhận · chờ giao bổ sung',
            'RETURN_SUPPLIER' => 'Đơn trả NCC',
            'ISSUE_SALE' => 'Xuất bán',
            'CUSTOMER_RETURN' => 'Khách trả hàng',
            'ISSUE_PRODUCTION' => 'Xuất sản xuất',
            'RETURN_PRODUCTION' => 'Trả từ sản xuất',
            'STOCK_ADJUSTMENT' => 'Điều chỉnh hao hụt',
            'STOCK_ADJUSTMENT_REVERSAL' => 'Hoàn tồn khi hủy phiếu',
        ][$type] ?? $type;
    }

    protected $casts = [
        'quantity' => 'decimal:4',
    ];

    public function getCatalogItemAttribute()
    {
        return CatalogItem::findByType($this->material_type, (int) $this->material_id);
    }

    public static function lotBalances(string $type, int $id, bool $onlyPositive = true, bool $lock = false)
    {
        $lots = static::where('material_type', $type)->where('material_id', $id)
            ->whereIn('direction', ['in', 'out'])->orderBy('id')
            ->when($lock, fn ($query) => $query->lockForUpdate())->get()
            ->groupBy(fn ($movement) => $type === 'raw_material'
                ? 'supplier:' . (string) $movement->batch_number
                : ($movement->material_lot_id ? 'material_lot:' . $movement->material_lot_id : 'legacy'))
            ->map(function ($group) use ($type) {
                $first = $group->firstWhere('direction', 'in');
                $firstReceipt = $group->first(fn ($movement) => $movement->direction === 'in'
                    && $movement->movement_type === 'RECEIVE_PURCHASE');

                return (object) [
                    'batch' => $type === 'raw_material' ? (string) $first?->batch_number : '',
                    'material_lot_id' => $first?->material_lot_id,
                    'received' => (float) $group->where('movement_type', 'RECEIVE_PURCHASE')->sum('quantity'),
                    'returned' => (float) $group->where('movement_type', 'RETURN_SUPPLIER')->sum('quantity'),
                    'customer_returned' => (float) $group->where('movement_type', 'CUSTOMER_RETURN')->sum('quantity'),
                    'issued' => (float) $group->whereIn('movement_type', ['ISSUE_SALE', 'ISSUE_PRODUCTION'])->sum('quantity') - (float) $group->where('movement_type', 'RETURN_PRODUCTION')->sum('quantity'),
                    'adjusted' => (float) $group->where('movement_type', 'STOCK_ADJUSTMENT')->sum('quantity')
                        - (float) $group->where('movement_type', 'STOCK_ADJUSTMENT_REVERSAL')->sum('quantity'),
                    'balance' => round((float) $group->where('direction', 'in')->sum('quantity') - (float) $group->where('direction', 'out')->sum('quantity'), 4),
                    'mfg_date' => $firstReceipt?->mfg_date,
                    'exp_date' => $first?->exp_date,
                    'first_received_at' => $firstReceipt?->created_at,
                    'first_id' => $first?->id ?? PHP_INT_MAX,
                ];
            })
            ->sort(fn ($a, $b) => $type === 'raw_material'
                ? [$a->exp_date ?? '9999-12-31', $a->first_id] <=> [$b->exp_date ?? '9999-12-31', $b->first_id]
                : $a->first_id <=> $b->first_id)
            ->values();

        if ($type !== 'raw_material') {
            $legacy = $lots->firstWhere('material_lot_id', null);
            if ($legacy && $legacy->balance < 0) {
                $remainingLegacyIssue = abs($legacy->balance);
                $layerLots = $lots->reject(fn ($lot) => $lot->material_lot_id === null)->values();

                foreach ($layerLots as $lot) {
                    if ($remainingLegacyIssue <= 0) {
                        break;
                    }

                    $allocatedIssue = min(max(0, $lot->balance), $remainingLegacyIssue);
                    $lot->balance = round($lot->balance - $allocatedIssue, 4);
                    $lot->issued += $allocatedIssue;
                    $remainingLegacyIssue = round($remainingLegacyIssue - $allocatedIssue, 4);
                }

                $lots = $remainingLegacyIssue > 0
                    ? $layerLots->push($legacy)
                    : $layerLots;
            }
        }

        return $onlyPositive ? $lots->filter(fn ($l) => $l->balance > 0)->values() : $lots;
    }

    public static function saleableRawMaterialLots(int $id, bool $lock = false)
    {
        return static::availableRawMaterialLots($id, $lock)
            ->filter(fn ($lot) => ! $lot->exp_date || substr((string) $lot->exp_date, 0, 10) >= today()->toDateString())
            ->values();
    }

    public static function availableRawMaterialLots(int $id, bool $lock = false, ?int $exceptItemId = null)
    {
        $lots = static::lotBalances('raw_material', $id, false, $lock);
        $reservations = OrderItem::query()
            ->where('raw_material_id', $id)
            ->where('line_type', 'DLT')
            ->where('material_export_status', 'exported')
            ->where(fn ($query) => $query->whereNull('actual_quantity')->orWhereColumn('actual_quantity', '<', 'quantity'))
            ->whereHas('order', fn ($query) => $query->where('order_type', 'MIX')->whereNotIn('status', ['cancelled', 'completed']))
            ->when($exceptItemId !== null, fn ($query) => $query->whereKeyNot($exceptItemId))
            ->when($lock, fn ($query) => $query->lockForUpdate())
            ->get();

        foreach ($reservations as $item) {
            $reservedLots = $item->raw_material_packed_lots;
            $remainingQuantity = max(0, round((float) $item->quantity - (float) $item->actual_quantity, 4));
            if (! is_array($reservedLots) || ! $reservedLots || $remainingQuantity <= 0) {
                throw new \DomainException('Thông tin giữ lô dược liệu của đơn MIX không hợp lệ.');
            }
            $total = 0.0;
            foreach ($reservedLots as $row) {
                if (! is_array($row) || ! array_key_exists('batch', $row) || ! is_string($row['batch'])
                    || ! isset($row['quantity']) || ! is_numeric($row['quantity']) || (float) $row['quantity'] <= 0) {
                    throw new \DomainException('Thông tin giữ lô dược liệu của đơn MIX không hợp lệ.');
                }
                if (! $lots->contains(fn ($candidate) => $candidate->batch === $row['batch'])) {
                    throw new \DomainException('Không tìm thấy lô dược liệu đang được giữ cho đơn MIX.');
                }
                $total += (float) $row['quantity'];
            }
            if (abs(round($total - $remainingQuantity, 4)) > 0.0001
                && abs(round($total - (float) $item->quantity, 4)) <= 0.0001
                && (float) $item->actual_quantity > 0) {
                // Older partial shipments kept the original lot split; trim sent quantity in the same FIFO order.
                $toRemove = (float) $item->actual_quantity;
                $reservedLots = collect($reservedLots)->map(function (array $row) use (&$toRemove) {
                    $quantity = (float) $row['quantity'];
                    $removed = min($quantity, $toRemove);
                    $toRemove = max(0, round($toRemove - $removed, 4));
                    return array_merge($row, ['quantity' => round($quantity - $removed, 4)]);
                })->filter(fn (array $row) => $row['quantity'] > 0)->values()->all();
                $total = array_sum(array_map(fn (array $row) => (float) $row['quantity'], $reservedLots));
            }
            if (abs(round($total - $remainingQuantity, 4)) > 0.0001) {
                throw new \DomainException('Số lượng giữ lô dược liệu của đơn MIX không khớp số lượng đơn.');
            }
            foreach ($reservedLots as $row) {
                $lot = $lots->first(fn ($candidate) => $candidate->batch === $row['batch']);
                $lot->balance = round($lot->balance - (float) $row['quantity'], 4);
            }
        }

        return $lots->filter(fn ($lot) => $lot->balance > 0)->values();
    }

    public static function lotBalance(string $type, int $id, ?string $batch, bool $lock = false): float
    {
        if ($type !== 'raw_material' && (string) $batch === '') {
            return (float) static::lotBalances($type, $id, false, $lock)
                ->where('batch', '')
                ->sum('balance');
        }

        return (float) static::lotBalances($type, $id, false, $lock)
            ->first(fn ($lot) => $lot->batch === (string) $batch)?->balance;
    }

    public static function layerBalance(string $type, int $id, int $materialLotId, bool $lock = false): float
    {
        return (float) static::lotBalances($type, $id, false, $lock)
            ->firstWhere('material_lot_id', $materialLotId)?->balance;
    }

    public static function balance(string $type, int $id): float
    {
        $in = (float) static::where('material_type', $type)->where('material_id', $id)->where('direction', 'in')->sum('quantity');
        $out = (float) static::where('material_type', $type)->where('material_id', $id)->where('direction', 'out')->sum('quantity');

        return $in - $out;
    }
}
