<?php

namespace App\Services;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\ProductionFinishedBatch;
use App\Models\ProductionMakeupPlanDemand;
use App\Models\ProductionOrder;
use App\Models\SalesOrderLotAllocation;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class SalesOrderPlanner
{
    public function plan(Order $order, ?int $userId, array $plannedQuantities = [], ?array $selectedItemIds = null): bool
    {
        return DB::transaction(function () use ($order, $userId, $plannedQuantities, $selectedItemIds) {
            $lockedOrder = Order::with([
                'items.product',
                'items.lotAllocations.finishedBatch.productionOrder',
                'items.lotAllocations.finishedBatch.orderAllocations',
                'items.lotAllocations.supplierBatch',
            ])
                ->whereKey($order->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedOrder->status !== 'pending_planning') {
                throw new DomainException('Đơn hàng không còn ở trạng thái chờ hoạch định.');
            }

            if ($lockedOrder->items->isEmpty()) {
                throw new DomainException('Đơn hàng không có sản phẩm để hoạch định.');
            }

            $planningItems = $lockedOrder->isMixOrder()
                ? $lockedOrder->items->reject(fn (OrderItem $item) => $item->line_type === 'DLT')
                : $lockedOrder->items;
            if ($planningItems->isEmpty()) {
                throw new DomainException('Đơn hàng không có sản phẩm để hoạch định.');
            }
            $orderItemIds = $planningItems->pluck('id')->map(fn ($id) => (int) $id)->all();
            $selectedItemIds = $selectedItemIds === null
                ? null
                : array_values(array_unique(array_map('intval', $selectedItemIds)));
            if ($selectedItemIds !== null && array_diff($selectedItemIds, $orderItemIds)) {
                throw new DomainException('Danh sách dòng hàng được chọn không thuộc đơn này.');
            }
            if ($selectedItemIds !== null && $selectedItemIds === []) {
                throw new DomainException('Chọn ít nhất một mặt hàng còn thiếu để lập kế hoạch.');
            }
            $submittedItemIds = array_map('intval', array_keys($plannedQuantities));
            if (array_diff($submittedItemIds, $orderItemIds)) {
                throw new DomainException('Số lượng kế hoạch có dòng hàng không thuộc đơn này.');
            }

            $hasProductionShortage = false;

            foreach ($planningItems as $item) {
                if ($selectedItemIds !== null && ! in_array((int) $item->id, $selectedItemIds, true)) {
                    continue;
                }

                $requestedQuantity = max(0, (float) $item->quantity - (float) $item->actual_quantity);
                $availableQuantity = $this->availableCoverage($item);
                $shortage = round($requestedQuantity - $availableQuantity, 4);

                if ($shortage <= 0) {
                    continue;
                }

                $plannedQuantity = isset($plannedQuantities[$item->id])
                    ? round((float) $plannedQuantities[$item->id], 4)
                    : $shortage;
                if ($plannedQuantity + 0.0001 < $shortage) {
                    throw new DomainException("Số lượng kế hoạch {$item->product->name} không được thấp hơn phần đơn còn thiếu ({$shortage}).");
                }
                if ($plannedQuantity <= 0) {
                    throw new DomainException("Nhập số lượng sản xuất lớn hơn 0 cho {$item->product->name}.");
                }

                ProductionOrder::create([
                    'production_code' => $this->productionCode($lockedOrder, $item),
                    'order_id' => $lockedOrder->id,
                    'order_item_id' => $item->id,
                    'product_id' => $item->product_id,
                    'planned_quantity' => $plannedQuantity,
                    'unit' => $item->product->unit,
                    'yield_rate' => 1,
                    'status' => 'pending_director_approval',
                    'created_by' => $userId,
                ]);
                $hasProductionShortage = true;
            }

            $lockedOrder->update([
                'status' => $hasProductionShortage
                    ? 'pending_production_approval'
                    : (($this->hasUnreceivedAllocatedFinishedGoods($lockedOrder)
                        || $this->hasUnreceivedProductionOutput($lockedOrder)
                        || $this->hasUnapprovedAllocatedFinishedGoods($lockedOrder))
                        ? 'waiting_finished_goods_receipt'
                        : 'ready_to_ship'),
                'production_plan_approved_at' => null,
                'production_plan_approved_by' => null,
                'production_plan_rejection_reason' => null,
            ]);

            return $hasProductionShortage;
        });
    }

    public function availableCoverage(OrderItem $item): float
    {
        $item->loadMissing([
            'lotAllocations.finishedBatch.productionOrder',
            'lotAllocations.finishedBatch.orderAllocations',
            'lotAllocations.supplierBatch',
        ]);

        $lotCoverage = 0.0;
        foreach ($item->lotAllocations->where('status', 'reserved') as $allocation) {
            $reservedForItem = max(0, (float) $allocation->reserved_quantity - (float) $allocation->shipped_quantity);
            if ($reservedForItem <= 0) {
                continue;
            }

            $batch = $allocation->finishedBatch ?? $allocation->supplierBatch;
            if (! $batch) {
                continue;
            }

            $qcFailed = $allocation->finishedBatch && $batch->qc_result === 'failed';
            $onHand = $qcFailed ? 0 : max(0, (float) $batch->current_quantity);
            if ($allocation->finishedBatch) {
                $hasProductionSource = $batch->production_order_id !== null || $batch->orderAllocations->isNotEmpty();
                if (! $qcFailed && $hasProductionSource && in_array($batch->status, ['pending_qa', 'active'], true)) {
                    $onHand += max(0, (float) $batch->pending_warehouse_quantity);
                }
                $reservationColumn = 'production_finished_batch_id';
            } else {
                $reservationColumn = 'supplier_batch_id';
            }

            $otherReservations = (float) SalesOrderLotAllocation::query()
                ->where($reservationColumn, $batch->id)
                ->where('order_item_id', '!=', $item->id)
                ->where('status', 'reserved')
                ->selectRaw('COALESCE(SUM(reserved_quantity - shipped_quantity), 0) as reserved_quantity')
                ->value('reserved_quantity');
            $lotCoverage += min($reservedForItem, max(0, $onHand - $otherReservations));
        }

        $unreceivedProductionOutput = (float) ProductionOrder::query()
            ->where('order_item_id', $item->id)
            ->where('status', 'completed')
            ->sum('pending_finished_quantity');

        $remainingDemand = max(0, (float) $item->quantity - (float) $item->actual_quantity);

        return min($remainingDemand, $lotCoverage + max(0, $unreceivedProductionOutput));
    }

    public function activeMakeupPlanQuantities(): Collection
    {
        return ProductionMakeupPlanDemand::query()
            ->whereHas('line.plan', fn ($query) => $query->whereIn('status', ['pending_approval', 'approved']))
            ->selectRaw('order_item_id, SUM(planned_quantity - allocated_quantity) as quantity')
            ->groupBy('order_item_id')
            ->pluck('quantity', 'order_item_id');
    }

    public function unplannedMakeupQuantity(OrderItem $item, float $activePlannedQuantity = 0): float
    {
        $demand = max(0, (float) $item->quantity - (float) $item->actual_quantity);

        return max(0, $demand - $this->availableCoverage($item) - $activePlannedQuantity);
    }

    public function unplannedMakeupOrderCount(): int
    {
        $activePlanned = $this->activeMakeupPlanQuantities();

        return Order::query()
            ->with([
                'items.lotAllocations.finishedBatch.productionOrder',
                'items.lotAllocations.finishedBatch.orderAllocations',
                'items.lotAllocations.supplierBatch',
            ])
            ->where('status', 'pending_planning')
            ->get()
            ->filter(function (Order $order) use ($activePlanned): bool {
                return $order->items->contains(fn (OrderItem $item) => ! ($order->isMixOrder() && $item->line_type === 'DLT') && $this->unplannedMakeupQuantity(
                    $item,
                    (float) ($activePlanned[$item->id] ?? 0),
                ) > 0.0001);
            })
            ->count();
    }

    private function hasUnreceivedProductionOutput(Order $order): bool
    {
        return ProductionOrder::query()
            ->where('order_id', $order->id)
            ->where('status', 'completed')
            ->where('pending_finished_quantity', '>', 0.0001)
            ->exists();
    }

    private function hasUnapprovedAllocatedFinishedGoods(Order $order): bool
    {
        return $order->items->contains(function (OrderItem $item) {
            return $item->lotAllocations->where('status', 'reserved')->contains(function ($allocation) {
                $batch = $allocation->finishedBatch;

                return $batch
                    && $batch->status === 'active'
                    && (float) $batch->current_quantity > 0.0001
                    && ! $batch->qaReleasedForSales();
            });
        });
    }

    public function releaseOrdersWaitingForFinishedGoods(ProductionFinishedBatch $batch): void
    {
        $orderItemIds = SalesOrderLotAllocation::query()
            ->where('production_finished_batch_id', $batch->id)
            ->where('status', 'reserved')
            ->pluck('order_item_id');
        $orderIds = OrderItem::whereIn('id', $orderItemIds)->pluck('order_id')->unique()->sort();

        foreach ($orderIds as $orderId) {
            $order = Order::whereKey($orderId)->lockForUpdate()->first();
            if (! $order || $order->status !== 'waiting_finished_goods_receipt') {
                continue;
            }

            $order->load(['items.lotAllocations.finishedBatch', 'items.lotAllocations.supplierBatch']);
            $planningItems = $order->isMixOrder()
                ? $order->items->reject(fn (OrderItem $item) => $item->line_type === 'DLT')
                : $order->items;
            $allItemsReady = $planningItems->isNotEmpty() && $planningItems->every(function (OrderItem $item) {
                $allocations = $item->lotAllocations->where('status', 'reserved');
                $allocatedQuantity = $allocations->sum(fn ($allocation) => max(
                    0,
                    (float) $allocation->reserved_quantity - (float) $allocation->shipped_quantity,
                ));
                $remainingDemand = max(0, (float) $item->quantity - (float) $item->actual_quantity);
                if ($allocatedQuantity + 0.0001 < $remainingDemand) {
                    return false;
                }

                foreach ($allocations as $allocation) {
                    if ((float) $allocation->reserved_quantity - (float) $allocation->shipped_quantity <= 0.0001) {
                        continue;
                    }

                    $finishedBatch = $allocation->finishedBatch;
                    $supplierBatch = $allocation->supplierBatch;
                    $lot = $finishedBatch ?? $supplierBatch;
                    if (
                        ! $lot
                        || $lot->status !== 'active'
                        || ($finishedBatch && ! $finishedBatch->qaReleasedForSales())
                        || ($supplierBatch && ! $supplierBatch->coa_file)
                    ) {
                        return false;
                    }

                    $allocationColumn = $finishedBatch
                        ? 'production_finished_batch_id'
                        : 'supplier_batch_id';
                    $reservedQuantity = (float) SalesOrderLotAllocation::query()
                        ->where($allocationColumn, $lot->id)
                        ->where('status', 'reserved')
                        ->selectRaw('COALESCE(SUM(reserved_quantity - shipped_quantity), 0) as reserved_quantity')
                        ->value('reserved_quantity');
                    if ((float) $lot->current_quantity + 0.0001 < $reservedQuantity) {
                        return false;
                    }
                }

                return true;
            });

            if ($allItemsReady) {
                $order->update(['status' => 'ready_to_ship']);
            }
        }
    }

    private function hasUnreceivedAllocatedFinishedGoods(Order $order): bool
    {
        foreach ($order->items as $item) {
            $allocatedQuantity = $item->lotAllocations
                ->where('status', 'reserved')
                ->sum(fn ($allocation) => max(0, (float) $allocation->reserved_quantity - (float) $allocation->shipped_quantity));
            $remainingDemand = max(0, (float) $item->quantity - (float) $item->actual_quantity);
            if ($allocatedQuantity + 0.0001 < $remainingDemand) {
                continue;
            }

            foreach ($item->lotAllocations->where('status', 'reserved') as $allocation) {
                if ((float) $allocation->reserved_quantity - (float) $allocation->shipped_quantity <= 0.0001) {
                    continue;
                }

                $batch = $allocation->finishedBatch;
                if (! $batch) {
                    continue;
                }

                $reservedQuantity = (float) SalesOrderLotAllocation::query()
                    ->where('production_finished_batch_id', $batch->id)
                    ->where('status', 'reserved')
                    ->selectRaw('COALESCE(SUM(reserved_quantity - shipped_quantity), 0) as reserved_quantity')
                    ->value('reserved_quantity');

                if ($batch->status !== 'active' || (float) $batch->current_quantity + 0.0001 < $reservedQuantity) {
                    return true;
                }
            }
        }

        return false;
    }

    private function productionCode(Order $order, OrderItem $item): string
    {
        $sequence = ProductionOrder::where('order_item_id', $item->id)->count() + 1;

        return 'MO-'.now()->format('Ymd').'-'.$order->id.'-'.$item->id.'-'.$sequence;
    }
}
