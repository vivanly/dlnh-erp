<?php

namespace App\Services;

use App\Models\Order;
use Illuminate\Support\Collection;

class OrderProgressTimeline
{
    public function build(Order $order): array
    {
        $status = (string) $order->status;
        $items = $order->items;
        $demands = $items->flatMap(fn ($item) => $item->makeupPlanDemands);
        $plans = $demands->map(fn ($demand) => $demand->line?->plan)->filter()->unique('id')->values();
        $approvedPlans = $plans->whereIn('status', ['approved', 'completed']);
        $pendingPlans = $plans->where('status', 'pending_approval');
        $productionOrders = $order->productionOrders->concat(
            $demands->filter(fn ($demand) => in_array($demand->line?->plan?->status, ['approved', 'completed'], true))
                ->map(fn ($demand) => $demand->line?->productionOrder)
                ->filter()
        )->unique('id')->values();
        $productionBatches = $productionOrders->flatMap(fn ($productionOrder) => $productionOrder->finishedBatches)->unique('id')->values();
        $isRawMaterialOrder = $order->order_type === 'DLT';
        $stages = [];

        $add = function (string $key, string $title, bool $done = false, $at = null, ?string $detail = null, bool $applicable = true, bool $rejected = false, bool $started = false, ?string $by = null) use (&$stages): void {
            $stages[] = compact('key', 'title', 'done', 'at', 'detail', 'applicable', 'rejected', 'started', 'by');
        };

        $salesApproved = (bool) $order->sales_approved_at;
        $add(
            'sales_approval',
            'Duyệt đơn hàng',
            $salesApproved,
            $order->sales_approved_at,
            $order->sales_rejection_reason ?: null,
            true,
            $status === 'sales_rejected',
            false,
            $order->salesApprovedBy?->name
        );

        if ($isRawMaterialOrder) {
            $movements = $items->flatMap(fn ($item) => $item->saleMovements);
            $movement = $movements->sortByDesc('created_at')->first();
            $issuedLines = $items->filter(fn ($item) => $item->saleMovements->isNotEmpty())->count();

            $add(
                'material_issue',
                'Kho xuất nguyên liệu',
                (bool) $order->material_exported_at || (bool) $movement,
                $order->material_exported_at ?? $movement?->created_at,
                $order->material_exported_at
                    ? 'Kho đã xuất đủ dược liệu; chờ Sản xuất xác nhận đóng gói.'
                    : ($issuedLines > 0 ? "Đã xuất cho {$issuedLines}/{$items->count()} dòng hàng" : null)
            );

            if ($order->require_label_printing) {
                $labelWorkflow = app(ManualLabelWorkflow::class);
                $labelsDelivered = $items->isNotEmpty() && $items->every(
                    fn ($item) => $labelWorkflow->labelsDelivered($item)
                );
                $add(
                    'label_printing',
                    'In và bàn giao nhãn',
                    $labelsDelivered,
                    $order->label_printed_at,
                    'In đủ số nhãn yêu cầu và ghi nhận bàn giao cho Kho.',
                    true,
                    false,
                    (bool) $order->label_printed_at && ! $labelsDelivered
                );
            }
        } else {
            $stockCheckAgain = $status === 'pending_warehouse_check' && (bool) $order->warehouse_stock_checked_at;
            $add(
                'warehouse_stock',
                'Kho xác nhận tồn và giữ lô',
                (bool) $order->warehouse_stock_checked_at && ! $stockCheckAgain,
                $order->warehouse_stock_checked_at,
                $stockCheckAgain ? 'Đã kiểm tra trước đó; chờ Kho xác nhận bổ sung.' : null,
                by: $order->warehouseStockCheckedBy?->name
            );

            $noProductionRequired = $productionOrders->isEmpty() && $approvedPlans->isEmpty() && $pendingPlans->isEmpty()
                && in_array($status, ['ready_to_ship', 'completed'], true);
            $productionApplicable = ! $noProductionRequired;
            $planDone = ((bool) $order->production_plan_approved_at || $approvedPlans->isNotEmpty()) && $pendingPlans->isEmpty();
            $planDetail = $plans->isNotEmpty()
                ? 'Kế hoạch liên quan: '.$plans->pluck('plan_code')->join(', ').' · '.$pendingPlans->count().' chờ duyệt, '.$approvedPlans->count().' đã duyệt / hoàn tất, '.$plans->where('status', 'rejected')->count().' bị từ chối.'
                : ($noProductionRequired ? 'Không ghi nhận kế hoạch sản xuất bù cho đơn.' : null);
            $add(
                'production_plan',
                'Kế hoạch sản xuất bù',
                $planDone,
                $order->production_plan_approved_at ?? $this->latestTimestamp($approvedPlans, 'approved_at'),
                $planDetail,
                $productionApplicable,
                by: $order->productionPlanApprovedBy?->name ?? ($approvedPlans->count() === 1 ? $approvedPlans->first()->approver?->name : null)
            );

            $hasProduction = $productionOrders->isNotEmpty();
            $assignedCount = $productionOrders->filter(fn ($productionOrder) => $productionOrder->provisional_batch_number
                && $productionOrder->finishedBatches->contains('batch_number', $productionOrder->provisional_batch_number))->count();
            $add(
                'production_batch_assignment',
                'QA gán số lô sản xuất',
                $hasProduction && $assignedCount === $productionOrders->count(),
                null,
                $hasProduction ? "{$assignedCount}/{$productionOrders->count()} lệnh đã gán số lô" : null,
                $productionApplicable,
                started: $assignedCount > 0 && $assignedCount < $productionOrders->count()
            );
            $allMaterialsIssued = $hasProduction && $productionOrders->every(fn ($productionOrder) => (bool) $productionOrder->materials_issued_at);
            $materialsIssuedCount = $productionOrders->filter(fn ($productionOrder) => (bool) $productionOrder->materials_issued_at)->count();
            $add(
                'materials_issue',
                'Kho xuất nguyên liệu sản xuất',
                $allMaterialsIssued,
                $this->latestTimestamp($productionOrders, 'materials_issued_at'),
                $hasProduction ? "{$materialsIssuedCount}/{$productionOrders->count()} lệnh đã xuất nguyên liệu" : null,
                $productionApplicable,
                false,
                $materialsIssuedCount > 0 && ! $allMaterialsIssued
            );

            $allReported = $hasProduction && $productionOrders->every(fn ($productionOrder) => (bool) $productionOrder->production_reported_at);
            $reportedCount = $productionOrders->filter(fn ($productionOrder) => (bool) $productionOrder->production_reported_at)->count();
            $add(
                'production_output',
                'Sản xuất báo cáo sản lượng',
                $allReported,
                $this->latestTimestamp($productionOrders, 'production_reported_at'),
                $hasProduction ? "{$reportedCount}/{$productionOrders->count()} lệnh đã báo cáo" : null,
                $productionApplicable,
                false,
                $reportedCount > 0 && ! $allReported
            );

            $allProductionComplete = $hasProduction && $productionOrders->every(fn ($productionOrder) => (bool) $productionOrder->completed_at);
            $completedProductionCount = $productionOrders->filter(fn ($productionOrder) => (bool) $productionOrder->completed_at)->count();
            $add(
                'production_completion',
                'Hoàn tất lệnh sản xuất',
                $allProductionComplete,
                $this->latestTimestamp($productionOrders, 'completed_at'),
                $hasProduction ? "{$completedProductionCount}/{$productionOrders->count()} lệnh hoàn tất" : null,
                $productionApplicable,
                false,
                $completedProductionCount > 0 && ! $allProductionComplete
            );

            $hasProducedBatches = $productionBatches->isNotEmpty();
            $allBatchesReceived = $hasProducedBatches && $productionBatches->every(fn ($batch) => (bool) $batch->warehouse_received_at);
            $receivedCount = $productionBatches->filter(fn ($batch) => (bool) $batch->warehouse_received_at)->count();
            $add(
                'finished_batch_receipt',
                'Kho nhập lô thành phẩm',
                $allBatchesReceived,
                $this->latestTimestamp($productionBatches, 'warehouse_received_at'),
                $hasProducedBatches ? "{$receivedCount}/{$productionBatches->count()} lô đã nhập kho" : null,
                $productionApplicable,
                false,
                $receivedCount > 0 && ! $allBatchesReceived
            );

            $allBatchesQcApproved = $hasProducedBatches && $productionBatches->every(fn ($batch) => (bool) $batch->qc_approved_at);
            $qcApprovedCount = $productionBatches->filter(fn ($batch) => (bool) $batch->qc_approved_at)->count();
            $failedCount = $productionBatches->where('qc_result', 'failed')->count();
            $add(
                'finished_batch_qc',
                'QC duyệt phiếu kiểm nghiệm',
                $allBatchesQcApproved,
                $this->latestTimestamp($productionBatches, 'qc_approved_at'),
                $hasProducedBatches ? "{$qcApprovedCount}/{$productionBatches->count()} lô đã duyệt · {$failedCount} lô không đạt" : null,
                $productionApplicable,
                $failedCount > 0,
                $qcApprovedCount > 0 && ! $allBatchesQcApproved
            );

            $allBatchesQaReleased = $hasProducedBatches && $productionBatches->every(fn ($batch) => (bool) $batch->qa_approved_at);
            $qaReleasedCount = $productionBatches->filter(fn ($batch) => (bool) $batch->qa_approved_at)->count();
            $add(
                'finished_batch_qa_release',
                'QA ban hành lô thành phẩm',
                $allBatchesQaReleased,
                $this->latestTimestamp($productionBatches, 'qa_approved_at'),
                $hasProducedBatches ? "{$qaReleasedCount}/{$productionBatches->count()} lô đã ban hành" : null,
                $productionApplicable,
                false,
                $qaReleasedCount > 0 && ! $allBatchesQaReleased
            );

        }

        $packingTimestamp = $order->current_packing_timestamp;
        $add(
            'warehouse_packaging',
            $isRawMaterialOrder ? 'Sản xuất đóng gói DLT' : 'Sản xuất đóng hàng theo đơn',
            (bool) $packingTimestamp || $status === 'completed',
            $packingTimestamp
        );
        $deliveryAssignments = $order->deliveryAssignments;
        $currentAssignment = $deliveryAssignments->filter(fn ($assignment) => $assignment->belongsToCurrentPacking($order))->sortBy('scheduled_date')->first();
        if ($status === 'completed') {
            $currentAssignment = $deliveryAssignments->whereNotNull('shipped_at')->sortByDesc('id')->first();
        }
        $add(
            'delivery_plan',
            'Kế hoạch phân bổ xe giao hàng',
            (bool) $currentAssignment,
            $currentAssignment?->created_at,
            $currentAssignment ? $currentAssignment->vehicle_plate.' · '.$currentAssignment->driver_label : null,
            by: $currentAssignment?->assignedBy?->name
        );
        $shippedLines = $items->filter(fn ($item) => (float) $item->actual_quantity >= (float) $item->quantity)->count();
        $add(
            'shipment',
            'Kho xác nhận gửi hàng',
            (bool) $order->warehouse_confirmed_at || $status === 'completed',
            $order->warehouse_confirmed_at ?? ($isRawMaterialOrder ? $movement?->created_at : null),
            $isRawMaterialOrder && $movement ? "Đã xuất cho {$issuedLines}/{$items->count()} dòng hàng" : "{$shippedLines}/{$items->count()} dòng đã gửi đủ"
        );

        $add(
            'delivery_confirmation',
            'Kinh doanh / Thầu xác nhận giao thành công',
            (bool) $order->delivery_confirmed_at,
            $order->delivery_confirmed_at,
            $order->delivery_issue_reported_at ? 'Báo hàng không đạt: '.$order->delivery_issue_note : null,
            true,
            by: $order->deliveryConfirmedBy?->name
        );
        $add(
            'order_lock',
            'Theo dõi đơn hàng và khóa đơn',
            (bool) $order->locked_at,
            $order->locked_at,
            null,
            true,
            by: $order->lockedBy?->name
        );

        $activeKey = $this->activeStage($order, $productionOrders, $pendingPlans, $productionBatches);

        return collect($stages)->map(function (array $stage) use ($activeKey, $status): array {
            $stage['state'] = match (true) {
                ! $stage['applicable'] => 'skipped',
                $stage['rejected'] => 'rejected',
                $status === 'pending_planning' && $stage['key'] === 'production_plan' && $stage['key'] === $activeKey => 'active',
                $stage['done'] => 'completed',
                $stage['key'] === $activeKey => 'active',
                $stage['started'] => 'active',
                default => 'pending',
            };

            return $stage;
        })->all();
    }

    private function activeStage(Order $order, Collection $productionOrders, Collection $pendingPlans, Collection $productionBatches): ?string
    {
        return match ($order->status) {
            'draft', 'pending_sales_approval', 'sales_rejected' => 'sales_approval',
            'pending_material_issue' => $order->order_type === 'DLT'
                ? (! $order->material_exported_at
                    ? 'material_issue'
                    : ($order->require_label_printing && ! $order->label_printed_at ? 'label_printing' : 'warehouse_packaging'))
                : 'warehouse_packaging',
            'pending_warehouse_check' => 'warehouse_stock',
            'pending_planning' => $this->makeupStage($productionOrders, $pendingPlans, $productionBatches),
            'pending_production_approval' => 'production_plan',
            'waiting_production' => $this->makeupStage($productionOrders, $pendingPlans, $productionBatches),
            'processing' => $productionOrders->contains(fn ($productionOrder) => ! $productionOrder->materials_issued_at) ? 'materials_issue' : 'production_output',
            'waiting_finished_goods_receipt' => $this->makeupStage($productionOrders, $pendingPlans, $productionBatches),
            'ready_to_ship' => $this->readyToShipStage($order),
            'completed' => ! $order->delivery_confirmed_at ? 'delivery_confirmation' : (! $order->locked_at ? 'order_lock' : null),
            default => null,
        };
    }

    private function makeupStage(Collection $productionOrders, Collection $pendingPlans, Collection $productionBatches): string
    {
        if ($pendingPlans->isNotEmpty() || $productionOrders->isEmpty()) {
            return 'production_plan';
        }
        if ($productionOrders->contains(fn ($productionOrder) => ! $productionOrder->provisional_batch_number
            || ! $productionOrder->finishedBatches->contains('batch_number', $productionOrder->provisional_batch_number))) {
            return 'production_batch_assignment';
        }
        if ($productionOrders->contains(fn ($productionOrder) => ! $productionOrder->materials_issued_at)) {
            return 'materials_issue';
        }
        if ($productionOrders->contains(fn ($productionOrder) => ! $productionOrder->production_reported_at)) {
            return 'production_output';
        }
        if ($productionOrders->contains(fn ($productionOrder) => ! $productionOrder->completed_at)) {
            return 'production_completion';
        }
        if ($productionBatches->isEmpty() || $productionBatches->contains(fn ($batch) => ! $batch->warehouse_received_at)) {
            return 'finished_batch_receipt';
        }
        if ($productionBatches->contains(fn ($batch) => ! $batch->qc_approved_at)) {
            return 'finished_batch_qc';
        }
        if ($productionBatches->contains(fn ($batch) => ! $batch->qa_approved_at)) {
            return 'finished_batch_qa_release';
        }

        return 'production_plan';
    }

    private function readyToShipStage(Order $order): string
    {
        if ($order->order_type === 'DLT' && $order->require_label_printing) {
            $labelWorkflow = app(ManualLabelWorkflow::class);
            if ($order->items->isEmpty() || $order->items->contains(fn ($item) => ! $labelWorkflow->labelsDelivered($item))) {
                return 'label_printing';
            }
        }
        if (! $order->current_packing_timestamp) {
            return 'warehouse_packaging';
        }
        if (! $order->deliveryAssignments->contains(fn ($assignment) => $assignment->belongsToCurrentPacking($order))) {
            return 'delivery_plan';
        }

        return 'shipment';
    }

    private function latestTimestamp(Collection $models, string $attribute)
    {
        return $models->pluck($attribute)
            ->filter()
            ->sortBy(fn ($date) => $date->getTimestamp())
            ->last();
    }
}
