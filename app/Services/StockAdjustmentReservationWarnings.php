<?php

namespace App\Services;

use App\Models\ProductionMaterialLot;
use App\Models\ProductionFinishedBatch;
use App\Models\SalesOrderLotAllocation;
use App\Models\WarehouseStockAdjustmentItem;
use Illuminate\Support\Collection;

class StockAdjustmentReservationWarnings
{
    public function current(): Collection
    {
        $adjusted = WarehouseStockAdjustmentItem::query()
            ->whereHas('adjustment', fn ($query) => $query->whereNull('cancelled_at'))
            ->where(fn ($query) => $query->whereNotNull('supplier_batch_id')->orWhereNotNull('production_finished_batch_id'))
            ->get(['supplier_batch_id', 'production_finished_batch_id']);

        $supplierIds = $adjusted->pluck('supplier_batch_id')->filter()->unique()->values();
        $finishedIds = $adjusted->pluck('production_finished_batch_id')->filter()->unique()->values();
        if ($supplierIds->isEmpty() && $finishedIds->isEmpty()) {
            return collect();
        }

        $allocations = SalesOrderLotAllocation::query()
            ->with(['orderItem.order', 'supplierBatch.product', 'finishedBatch.product'])
            ->where('status', 'reserved')
            ->whereColumn('reserved_quantity', '>', 'shipped_quantity')
            ->where(fn ($query) => $query->whereIn('supplier_batch_id', $supplierIds)
                ->orWhereIn('production_finished_batch_id', $finishedIds))
            ->get();
        $productionReservations = ProductionMaterialLot::query()
            ->with(['supplierBatch.product', 'material.productionOrder.order'])
            ->whereIn('supplier_batch_id', $supplierIds)
            ->whereColumn('allocated_quantity', '>', 'issued_quantity')
            ->whereHas('material.productionOrder', fn ($query) => $query->whereIn('status', ['planned', 'materials_assigned', 'released']))
            ->get()
            ->groupBy('supplier_batch_id');
        $salesByBatch = $allocations->groupBy(fn ($allocation) => $allocation->supplier_batch_id
            ? 'supplier:' . $allocation->supplier_batch_id
            : 'finished:' . $allocation->production_finished_batch_id);
        $keys = $salesByBatch->keys()->merge($productionReservations->keys()->map(fn ($id) => 'supplier:' . $id))->unique();

        return $keys
            ->map(function ($key) use ($salesByBatch, $productionReservations) {
                $sales = $salesByBatch->get($key, collect());
                $production = str_starts_with($key, 'supplier:')
                    ? $productionReservations->get((int) substr($key, strlen('supplier:')), collect())
                    : collect();
                $first = $sales->first();
                $batch = $first?->supplierBatch ?? $first?->finishedBatch ?? $production->first()?->supplierBatch;
                if (! $batch) {
                    return null;
                }

                $reserved = (float) $sales->sum(fn ($allocation) => (float) $allocation->reserved_quantity - (float) $allocation->shipped_quantity)
                    + (float) $production->sum(fn ($allocation) => (float) $allocation->allocated_quantity - (float) $allocation->issued_quantity);
                $shortage = round($reserved - (float) $batch->current_quantity, 4);
                if ($shortage <= 0) {
                    return null;
                }

                return [
                    'batch_number' => $batch->batch_number,
                    'product_name' => $batch->product->name ?? 'Sản phẩm',
                    'unit' => $batch instanceof ProductionFinishedBatch
                        ? ($batch->unit ?: ($batch->product->unit ?? ''))
                        : ($batch->product->unit ?? ''),
                    'shortage' => $shortage,
                    'orders' => $sales->map(fn ($allocation) => $allocation->orderItem?->order)
                        ->merge($production->map(fn ($allocation) => $allocation->material?->productionOrder?->order))
                        ->filter()->unique('id')->values(),
                    'productionOrders' => $production->map(fn ($allocation) => $allocation->material?->productionOrder)
                        ->filter()->unique('id')->values(),
                ];
            })
            ->filter()->values();
    }
}
