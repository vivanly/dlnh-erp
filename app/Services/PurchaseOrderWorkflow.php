<?php

namespace App\Services;

use App\Models\PurchaseOrder;
use App\Models\CatalogItem;
use App\Models\MaterialStockMovement;

class PurchaseOrderWorkflow
{
    public function snapshot(PurchaseOrder $order): array
    {
        $order->loadMissing(['items.materialLots.supplierReturns', 'items.materialMovements', 'items.goodsReceiptItems']);
        $remaining = false;
        $pending = false;
        $hasReturns = false;
        $hasArrival = false;
        $pendingReplacementReturn = false;
        $stages = [];

        foreach ($order->items as $item) {
            if (! $item->material_type) {
                $received = $item->goodsReceiptItems->sum(fn ($row) => (float) $row->received_quantity + (float) $row->returned_quantity);
                $hasArrival = $hasArrival || $received > 0;
                if ($received + 0.0001 < (float) $item->quantity) {
                    $remaining = true;
                }
                continue;
            }

            $lots = $item->materialLots;
            $movements = $item->materialMovements->where('material_type', CatalogItem::normalizeType($item->material_type));
            $recorded = $movements->whereIn('movement_type', ['RECEIVE_PURCHASE', 'REJECT_PURCHASE'])
                ->sum(fn ($movement) => (float) $movement->quantity);
            $hasArrival = $hasArrival || $lots->isNotEmpty() || $movements->isNotEmpty();
            $replacement = 0;
            foreach ($lots as $lot) {
                $returns = $lot->supplierReturns;
                $dispatched = $returns->where('status', 'dispatched');
                $replacement += $dispatched->where('resolution', 'replace')->sum(fn ($return) => (float) $return->quantity);
                if ($returns->contains(fn ($return) => $return->status !== 'dispatched' && $return->resolution === 'replace')
                    || (in_array($lot->status, ['pending_supplier_return', 'rejected'], true)
                        && $lot->return_resolution === 'replace'
                        && $returns->sum(fn ($return) => (float) $return->quantity) + 0.0001 < (float) $lot->quantity)) {
                    $pendingReplacementReturn = true;
                }

                if (in_array($lot->status, ['pending_supplier_return', 'rejected', 'returned_supplier'], true)) {
                    $hasReturns = true;
                    if ($dispatched->sum(fn ($return) => (float) $return->quantity) + 0.0001 < (float) $lot->quantity
                        || $returns->contains(fn ($return) => $return->status !== 'dispatched' || ! $return->resolution)) {
                        $pending = true;
                        $stages['return'] = 'Kho chờ trả NCC / chờ Kinh doanh xử lý';
                    }
                } elseif ($lot->status !== 'active') {
                    $pending = true;
                    $label = match ($lot->status) {
                        'temporary_stored' => 'Kho tạm · chờ chuyển QC',
                        'pending_sensory_inspection' => 'QC kiểm tra cảm quan',
                        'pending_qc_inspection' => 'Luồng QC cũ đã ngừng',
                        'pending_lab_inspection' => 'QC kiểm nghiệm',
                        'pending_purchase_decision' => 'Chờ Kinh doanh quyết định hàng QC không đạt',
                        'pending_qa', 'qa_release_pending' => 'Luồng QA/COA cũ đã ngừng',
                        'qc_passed_pending_receipt' => 'Kho nhập chính thức',
                        default => 'Lô đang xử lý',
                    };
                    $stages[$lot->status] = $label;
                }
            }

            $arrived = $lots->where('status', '!=', 'active')->sum(fn ($lot) => (float) $lot->quantity) + $recorded - $replacement;
            if ($arrived + 0.0001 < (float) $item->quantity) {
                $remaining = true;
            }
            if ($movements->whereIn('movement_type', ['REJECT_PURCHASE', MaterialStockMovement::REJECT_PURCHASE_REPLACE])->isNotEmpty()) {
                $hasReturns = true;
            }
        }

        $supplementalDelivery = ($remaining && $hasArrival) || $pendingReplacementReturn;
        if ($remaining) {
            $stages['delivery'] = $order->status === 'delivered'
                ? 'Đợt giao đã đến · chờ nhập tạm'
                : ($supplementalDelivery ? 'Chờ giao bổ sung' : 'Chờ hàng');
        }

        return [
            'remaining' => $remaining,
            'complete' => ! $remaining && ! $pending,
            'has_returns' => $hasReturns,
            'supplemental_delivery' => $supplementalDelivery,
            'stages' => array_values($stages),
        ];
    }

    public function sync(PurchaseOrder $order, bool $deliveryRecorded = false): void
    {
        if (! in_array($order->status, ['approved', 'delivered', 'processing', 'completed'], true)) {
            return;
        }

        $order->unsetRelation('items');
        $state = $this->snapshot($order);
        $status = $state['complete'] ? 'completed' : ($state['remaining'] ? 'approved' : 'processing');
        if ($order->status === 'delivered' && ! $deliveryRecorded && ! $state['complete']) {
            $status = 'delivered';
        }
        if ($order->status !== $status) {
            $order->update(['status' => $status]);
        }
    }
}
