<?php

namespace App\Services;

use App\Models\Order;
use App\Models\MaterialLot;
use App\Models\ProductBom;
use App\Models\ProductionFinishedBatch;
use App\Models\ProductionMonthlyPlan;
use App\Models\ProductionMakeupPlan;
use App\Models\ProductionOrder;
use App\Models\PurchaseOrder;
use App\Models\SalesOrderReturnItem;
use App\Models\SupplierBatch;
use App\Models\SupplierReturnOrder;
use App\Models\User;
use App\Services\ProductionLabelWorkflow;

class NotificationService
{
    public function __construct(private SalesOrderPlanner $salesOrderPlanner)
    {
    }

    /**
     * Danh sách việc đang chờ người dùng xử lý, mỗi mục gồm nhãn, số lượng và đường dẫn.
     */
    public function forUser(User $user): array
    {
        $items = [];
        $isExecutiveBoardMember = $user->isExecutiveBoardMember();
        $add = function (string $label, int $count, string $route, array $params = []) use (&$items) {
            if ($count > 0) {
                $items[] = ['label' => $label, 'count' => $count, 'url' => route($route, $params)];
            }
        };
        $needsProductionLabelNotifications = ! $isExecutiveBoardMember
            && ($user->isProductionDepartment() || $user->canPrintLabels());
        $activeProductionOrders = $needsProductionLabelNotifications
            ? ProductionOrder::with([
                'orderItem',
                'makeupPlanLine.demands.orderItem',
                'labelRequests.lines.prints.deliveries',
                'labelRequests.lines.packagings',
            ])->where('status', 'production_started')->get()
            : collect();

        if (! $isExecutiveBoardMember && $user->canPrintLabels()) {
            $productionLabelRequests = $activeProductionOrders
                ->flatMap(fn (ProductionOrder $order) => $order->labelRequests)
                ->values();
            $add(
                'Yêu cầu nhãn sản xuất chờ in',
                $productionLabelRequests->filter(fn ($labelRequest) => ProductionLabelWorkflow::requestNeedsPrinting($labelRequest))->count(),
                'production-labels.index',
            );
            $add(
                'Nhãn sản xuất chờ cấp phát',
                $productionLabelRequests->filter(fn ($labelRequest) => ProductionLabelWorkflow::requestNeedsDelivery($labelRequest))->count(),
                'production-labels.management',
            );
        }

        if ($user->canApproveSalesOrder()) {
            $add('Đơn hàng cần duyệt', Order::where('status', 'pending_sales_approval')->count(), 'sales-order-approvals.index');
        }

        if ($user->canApproveProductionPlan()) {
            $add('Kế hoạch sản xuất bù cần duyệt', ProductionMakeupPlan::where('status', 'pending_approval')->count(), 'production-makeup-plans.approvals');
            $add('Kế hoạch sản xuất cần duyệt', Order::where('status', 'pending_production_approval')->count(), 'production-planning.approvals');
        }

        if ($user->canApproveMonthlyPlan()) {
            $add('Kế hoạch tháng cần duyệt', ProductionMonthlyPlan::where('status', 'pending_approval')->count(), 'production-monthly-plans.approvals');
        }

        if ($user->canApproveBom()) {
            $add('Định mức (BOM) cần duyệt', ProductBom::where('status', 'pending_approval')->count(), 'boms.index');
        }

        if ($user->canApprovePurchaseOrder()) {
            $add('Đơn mua hàng cần duyệt', PurchaseOrder::where('status', 'pending')->count(), 'purchase-orders.index', ['status' => 'pending']);
        }

        if (! $isExecutiveBoardMember && $user->isQADepartment()) {
            $add('Lệnh sản xuất chờ QA gán số lô', ProductionOrder::awaitingBatchAssignment()->count(), 'qa.production-batch-assignments.index');
            $add('Lệnh sản xuất hoàn tất chờ phân bổ lô', ProductionOrder::where('status', 'completed')->where('pending_finished_quantity', '>', 0)->count(), 'qa.internal-lots.create');
            $add('Lô thành phẩm chờ QA ban hành', ProductionFinishedBatch::awaitingQaRelease()->count(), 'qa.production-batch-releases.index');
            $add('Lô NCC QC đạt chờ QA đối soát COA', SupplierBatch::where('status', 'pending_qa')
                ->where('qc_result', 'passed')
                ->whereNotNull('qc_report_file')
                ->where('coa_review_status', 'pending')
                ->whereNotNull('warehouse_recorded_at')
                ->whereNotNull('coa_file')
                ->count(), 'qa.coas.index');
            $rawMaterialNeedsQa = \App\Models\MaterialLot::where('status', 'qa_release_pending')
                ->where('material_type', 'raw_material')
                ->count();
            $add('Dược liệu thô QC đạt chờ QA đối soát và ban hành lô', $rawMaterialNeedsQa, 'qa.material-lots.index');
        }

        if (! $isExecutiveBoardMember && $user->isPlanningDepartment()) {
            $add('Nhu cầu chờ kế hoạch sản xuất bù', $this->salesOrderPlanner->unplannedMakeupOrderCount(), 'production-planning.index');
            $add('Đơn hàng chờ phân bổ xe giao hàng', Order::where('status', 'ready_to_ship')
                ->whereNotNull('qa_confirmed_at')
                ->whereNull('warehouse_confirmed_at')
                ->whereDoesntHave('deliveryAssignments', fn ($query) => $query->whereNull('shipped_at'))
                ->count(), 'delivery-planning.index');
        }

        if (! $isExecutiveBoardMember && $user->canConfirmDelivery()) {
            $add('Đơn hàng chờ xác nhận giao thành công', Order::where('status', 'completed')
                ->whereNull('delivery_confirmed_at')
                ->where('warehouse_confirmed_at', '>=', now()->subDays(60))
                ->count(), 'delivery-tracking.index');
            $add('Đơn hàng đang theo dõi, chờ khóa', Order::where('status', 'completed')
                ->whereNotNull('delivery_confirmed_at')
                ->whereNull('locked_at')
                ->count(), 'delivery-tracking.index', ['stage' => 'tracking']);
        }

        if (! $isExecutiveBoardMember && $user->isQCDepartment()) {
            $add('Lô NCC chờ QC kiểm nghiệm', SupplierBatch::where('status', 'pending_qa')
                ->whereNull('qc_result')
                ->whereNotNull('warehouse_recorded_at')
                ->whereNotNull('coa_file')
                ->whereNotNull('mfg_date')
                ->whereNotNull('exp_date')
                ->count(), 'qc.supplier-batches.index');
            foreach ([
                'raw_material' => 'Dược liệu thô',
                'ingredient' => 'Nguyên liệu',
                'accessory' => 'Phụ liệu',
                'excipient' => 'Tá dược',
                'packaging' => 'Bao bì',
            ] as $type => $label) {
                $waitingForQc = \App\Models\MaterialLot::whereIn('status', ['pending_qc_inspection', 'pending_reinspection'])
                    ->where('material_type', $type)
                    ->when($type === 'raw_material', fn ($query) => $query->whereNotNull('coa_file')->whereNotNull('batch_number')->whereNotNull('mfg_date')->whereNotNull('exp_date'))
                    ->count();
                $add("{$label} chờ QC xác định chất lượng", $waitingForQc, 'qc.material-lots.index', ['type' => $type]);
            }
        }

        if (! $isExecutiveBoardMember && $user->isQCDepartment()) {
            $add('Lô thành phẩm chờ QC ghi nhận PKN / duyệt phiếu', ProductionFinishedBatch::awaitingQcAction()->count(), 'qc.production-batches.index');
            $add('Hàng khách trả chờ QC kiểm tra', SalesOrderReturnItem::where('status', 'pending_inspection')->count(), 'warehouse.customer-returns');
        }

        if (! $isExecutiveBoardMember && $user->isWarehouseDepartment()) {
            $add('Lô NCC cần Kho nhập hoặc sửa hồ sơ', SupplierBatch::where('status', 'pending_qa')
                ->where(function ($query) {
                    $query->whereNull('warehouse_recorded_at')
                        ->orWhereNull('coa_file')
                        ->orWhere('coa_review_status', 'correction_required');
                })
                ->where(function ($query) {
                    $query->whereNull('qc_result')
                        ->orWhere('coa_review_status', 'correction_required');
                })
                ->count(), 'qa.coas.index');
            $add('Dược liệu thô chờ Kho nhập lô và COA', MaterialLot::where('material_type', 'raw_material')->where('status', 'pending_qa')->count(), 'warehouse.material-lots.coa');
            $add('Lô vật tư trong kho tạm chờ chuyển kiểm tra', MaterialLot::where('status', 'temporary_stored')->count(), 'material-lots.temporary-storage');
            $add('Phiếu trả nhà cung cấp chờ giao', SupplierReturnOrder::where('status', 'pending_dispatch')->count(), 'supplier-returns.index');
            $add(
                'Vật tư QC đạt chờ nhập kho',
                \App\Models\MaterialLot::where('status', 'qc_passed_pending_receipt')->count(),
                'warehouse.material-lots.ready',
            );
            $add('Đơn dược liệu thô cần xuất kho', Order::where('order_type', 'DLT')->where('status', 'pending_material_issue')->count(), 'warehouse.material-issues');
            $add('Lệnh sản xuất chờ Kho xuất nguyên liệu', ProductionOrder::readyForMaterialIssue()->count(), 'warehouse.production-issues');
            $add('Lệnh sản xuất chờ Kho xác nhận hoàn tất', ProductionOrder::where('status', 'production_reported')->count(), 'warehouse.production-issues');
            $add('Lô thành phẩm chờ Kho nhập', ProductionFinishedBatch::awaitingWarehouseReceipt()
                ->where(fn ($query) => $query->whereNull('production_order_id')->orWhereHas('productionOrder', fn ($order) => $order->where('status', 'completed')))
                ->count(), 'warehouse.production-batches');
            $add('Đơn hàng cần xác nhận tồn kho', Order::where('status', 'pending_warehouse_check')->whereNotNull('sales_approved_at')->count(), 'warehouse.sales-order-stock-checks');
            $add('Đơn hàng chờ Kho đóng hàng', Order::where('status', 'ready_to_ship')
                ->whereNotNull('qa_confirmed_at')
                ->whereNull('warehouse_confirmed_at')
                ->whereNull('warehouse_packed_at')
                ->count(), 'warehouse.sales-orders');
            $add('Đơn hàng chờ Kho xác nhận gửi', Order::where('status', 'ready_to_ship')
                ->whereNotNull('qa_confirmed_at')
                ->whereNull('warehouse_confirmed_at')
                ->whereNotNull('warehouse_packed_at')
                ->count(), 'warehouse.sales-orders');
            $add('Đơn mua chờ nhận hàng', PurchaseOrder::where('status', 'approved')->count(), 'warehouse.purchase-orders');
            $add('Đơn mua chờ nhập kho', PurchaseOrder::where('status', 'delivered')->count(), 'warehouse.purchase-orders');
        }

        if (! $isExecutiveBoardMember && $user->isProductionDepartment()) {
            $add('Lệnh sản xuất cần xác nhận bắt đầu', ProductionOrder::where('status', 'materials_issued')->count(), 'production-orders.index');
            $add(
                'Lệnh chờ Sản xuất xác nhận đóng gói nhãn',
                $activeProductionOrders->filter(fn (ProductionOrder $order) => ProductionLabelWorkflow::readyForPackaging($order))->count(),
                'production.packaging.index',
            );
            $add(
                'Lệnh sản xuất cần báo sản lượng',
                $activeProductionOrders->filter(fn (ProductionOrder $order) => ProductionLabelWorkflow::readyForOutputReport($order))->count(),
                'production.output-reports.index',
            );
        }

        return $items;
    }

}
