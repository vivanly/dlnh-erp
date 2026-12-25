<?php

namespace App\Services;

use App\Models\Order;
use App\Models\FleetVehicle;
use App\Models\MaterialLot;
use App\Models\OrderItem;
use App\Models\ProductBom;
use App\Models\ProductionFinishedBatch;
use App\Models\ProductionMonthlyPlan;
use App\Models\ProductionMakeupPlan;
use App\Models\ProductionOrder;
use App\Models\PurchaseOrder;
use App\Models\SalesOrderChangeRequest;
use App\Models\SalesOrderReturn;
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

        if ($user->canPrintLabels()) {
            $labelWorkflow = app(ManualLabelWorkflow::class);
            $standaloneDltLabels = Order::with('items')
                ->where('order_type', 'DLT')
                ->where('require_label_printing', true)
                ->whereNotNull('material_exported_at')
                ->where('status', 'ready_to_ship')
                ->whereNull('production_packaged_at')
                ->get()
                ->sum(fn (Order $order) => $order->items->filter(fn ($item) => ! $labelWorkflow->labelsDelivered($item))->count());
            $mixDltLabels = OrderItem::with('order')
                ->where('line_type', 'DLT')
                ->where('require_label_printing', true)
                ->where('material_export_status', 'exported')
                ->whereHas('order', fn ($query) => $query
                    ->where('order_type', 'MIX')
                    ->whereNotNull('sales_approved_at')
                    ->whereNotIn('status', ['cancelled', 'completed']))
                ->get()
                ->filter(fn (OrderItem $item) => ! $labelWorkflow->labelsDelivered($item))
                ->count();
            $add(
                'Đơn DLT / dòng DLT MIX chờ in và giao nhãn',
                $standaloneDltLabels + $mixDltLabels,
                'manual-labels.pending',
            );
        }

        if ($user->canApproveSalesOrder()) {
            $pendingSalesOrders = Order::where('status', 'pending_sales_approval');
            if (! $user->isITDepartment()) {
                $pendingSalesOrders->where(fn ($query) => $query
                    ->whereNull('sales_approver_id')
                    ->orWhere('sales_approver_id', $user->id));
            }
            $add('Đơn hàng cần duyệt', $pendingSalesOrders->count(), 'sales-order-approvals.index');
        }

        $pendingChangeRequests = SalesOrderChangeRequest::with('order')
            ->where('status', 'pending')
            ->whereHas('order', function ($query) use ($user) {
                if (! $user->isITDepartment()) {
                    $query->where(function ($query) use ($user) {
                        $query->where('sales_approver_id', $user->id);
                        if ($user->canApproveSalesOrder()) {
                            $query->orWhereNull('sales_approver_id');
                        }
                    });
                }
            })
            ->latest()
            ->get();

        foreach ($pendingChangeRequests as $changeRequest) {
            $order = $changeRequest->order;
            $changeType = $changeRequest->request_type === 'cancel' ? 'hủy' : 'điều chỉnh';
            $add(
                "Yêu cầu {$changeType} đơn {$order->order_code}",
                1,
                'orders.show',
                ['order' => $order],
            );
        }

        if ($user->canApproveProductionPlan()) {
            $add('Kế hoạch sản xuất bù cần duyệt', ProductionMakeupPlan::where('status', 'pending_approval')->count(), 'production-makeup-plans.approvals');
            $add('Kế hoạch sản xuất cần duyệt', Order::where('status', 'pending_production_approval')->count(), 'production-planning.approvals');
            $add('Lệnh tái sản xuất hàng trả chờ duyệt', ProductionOrder::where('status', 'pending_director_approval')
                ->where('production_code', 'like', 'MO-RETURN-%')->count(), 'production-planning.approvals');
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
        if ($user->canSubmitOrders()) {
            $add('Lô QC không đạt chờ Kinh doanh quyết định', MaterialLot::where('status', 'pending_purchase_decision')->count(), 'purchase-orders.index');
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
        }

        if (! $isExecutiveBoardMember && $user->isPlanningDepartment()) {
            $add('Xe sắp đến hạn hoặc quá hạn bảo dưỡng / đăng kiểm', FleetVehicle::dueForAttention()->count(), 'fleet.index');
            $add('Nhu cầu chờ kế hoạch sản xuất bù', $this->salesOrderPlanner->unplannedMakeupOrderCount(), 'production-planning.index');
            $add('Đơn hàng chờ phân bổ xe giao hàng', Order::awaitingShipment()
                ->packedForShipment()
                ->whereDoesntHave('deliveryAssignments', fn ($query) => $query->whereNull('shipped_at')
                    ->whereRaw('delivery_assignments.created_at >= COALESCE(orders.production_packaged_at, orders.warehouse_packed_at)'))
                ->count(), 'delivery-planning.index');
        }

        if (! $isExecutiveBoardMember && $user->canConfirmDelivery()) {
            $shippedOrders = fn ($query) => $query->where('status', 'completed')
                ->orWhere(fn ($partial) => $partial->where('status', 'ready_to_ship')
                    ->whereHas('items', fn ($items) => $items->where('actual_quantity', '>', 0)));
            $add('Đơn hàng chờ xác nhận giao thành công', Order::where($shippedOrders)
                ->whereNull('delivery_confirmed_at')
                ->where(fn ($query) => $query
                    ->where(fn ($complete) => $complete->where('status', 'completed')->where('warehouse_confirmed_at', '>=', now()->subDays(60)))
                    ->orWhere('status', 'ready_to_ship'))
                ->count(), 'delivery-tracking.index');
            $add('Đơn hàng đang theo dõi, chờ khóa', Order::where($shippedOrders)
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
                $waitingForQc = \App\Models\MaterialLot::where('status', 'pending_sensory_inspection')
                    ->where('material_type', $type)
                    ->count();
                $add("{$label} chờ QC cảm quan", $waitingForQc, 'qc.material-lots.index', ['type' => $type]);
                $waitingForLab = \App\Models\MaterialLot::where('status', 'pending_lab_inspection')
                    ->where('material_type', $type)
                    ->count();
                $add("{$label} chờ QC kiểm nghiệm", $waitingForLab, 'qc.material-lots.index', ['type' => $type, 'status' => 'pending_lab_inspection']);
            }
        }

        if (! $isExecutiveBoardMember && $user->isQCDepartment()) {
            $add('Lô thành phẩm chờ QC ghi nhận PKN / duyệt phiếu', ProductionFinishedBatch::awaitingQcAction()->count(), 'qc.production-batches.index');
            $add('Hàng khách trả chờ QC kiểm tra', SalesOrderReturnItem::where('status', 'pending_inspection')->count(), 'warehouse.customer-returns');
            $add('Lô tái sản xuất hàng trả chờ QC', SalesOrderReturnItem::where('status', 'rework')
                ->whereHas('reworkProductionOrder', fn ($query) => $query->where('status', 'completed'))
                ->count(), 'warehouse.customer-returns');
        }

        if (! $isExecutiveBoardMember && $user->isWarehouseDepartment()) {
            $add('Hàng khách trả chờ Kho tiếp nhận', SalesOrderReturn::where('status', 'pending_warehouse_receipt')->count(), 'warehouse.customer-returns');
            $add('Hàng trả QC Đạt / NG chờ Kho xử lý', SalesOrderReturnItem::whereIn('status', ['qc_passed_pending_restock', 'qc_failed_pending_disposal'])->count(), 'warehouse.customer-returns');
            $add('Hàng tái sản xuất chờ Kho nhập thành phẩm', SalesOrderReturnItem::where('status', 'rework_packaged_pending_receipt')->count(), 'warehouse.customer-returns');
            $add(
                'Dược liệu thô đơn MIX chờ xuất kho',
                OrderItem::where('line_type', 'DLT')
                    ->where('material_export_status', 'pending')
                    ->whereHas('order', fn ($query) => $query
                        ->where('order_type', 'MIX')
                        ->whereNotNull('sales_approved_at')
                        ->whereNotIn('status', ['cancelled', 'completed']))
                    ->count(),
                'warehouse.material-issues',
            );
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
            $add('Lô vật tư trong kho tạm chờ chuyển kiểm tra', MaterialLot::where('status', 'temporary_stored')->count(), 'material-lots.temporary-storage');
            $add('Lô QC không đạt chờ lập đơn trả NCC', MaterialLot::where('status', 'pending_supplier_return')
                ->whereRaw('material_lots.quantity > (SELECT COALESCE(SUM(supplier_return_orders.quantity), 0) FROM supplier_return_orders WHERE supplier_return_orders.material_lot_id = material_lots.id)')
                ->count(), 'supplier-returns.index');
            $add('Phiếu trả nhà cung cấp chờ giao', SupplierReturnOrder::where('status', 'pending_dispatch')->count(), 'supplier-returns.index');
            $add(
                'Vật tư QC đạt chờ Kho nhập',
                \App\Models\MaterialLot::where('status', 'qc_passed_pending_receipt')->count(),
                'warehouse.material-lots.ready',
            );
            $add('Đơn DLT chờ xuất kho', Order::where('order_type', 'DLT')->where('status', 'pending_material_issue')->count(), 'warehouse.material-issues');
            $add('Lệnh sản xuất chờ Kho xuất nguyên liệu', ProductionOrder::readyForMaterialIssue()->count(), 'warehouse.production-issues');
            $add('Lệnh sản xuất cần lập phiếu nhập nguyên liệu trả', ProductionOrder::where('status', 'production_reported')
                ->whereHas('materials.lots', fn ($query) => $query->where('reported_returned_quantity', '>', 0))
                ->count(), 'warehouse.production-issues');
            $add('Lô thành phẩm chờ Kho nhập', ProductionFinishedBatch::awaitingWarehouseReceipt()
                ->where(fn ($query) => $query->whereNull('production_order_id')->orWhereHas('productionOrder', fn ($order) => $order->where('status', 'completed')))
                ->count(), 'warehouse.production-batches');
            $add('Đơn hàng cần xác nhận tồn kho', Order::where('status', 'pending_warehouse_check')->whereNotNull('sales_approved_at')->count(), 'warehouse.sales-order-stock-checks');
            $add('Đơn hàng chờ Kho xác nhận gửi', Order::awaitingShipment()
                ->packedForShipment()
                ->whereHas('deliveryAssignments', fn ($query) => $query->whereNull('shipped_at')
                    ->whereRaw('delivery_assignments.created_at >= COALESCE(orders.production_packaged_at, orders.warehouse_packed_at)'))
                ->count(), 'warehouse.sales-orders');
            $add('Đơn mua chờ nhận hàng', PurchaseOrder::where('status', 'approved')->count(), 'warehouse.purchase-orders');
            $add('Đơn mua chờ tiếp nhận kho tạm', PurchaseOrder::where('status', 'delivered')->count(), 'warehouse.purchase-orders');
        }

        if (! $isExecutiveBoardMember && $user->isProductionDepartment()) {
            $add('Hàng tái sản xuất QC đạt chờ đóng gói', SalesOrderReturnItem::where('status', 'rework_qc_passed_pending_packaging')->count(), 'warehouse.customer-returns');
            $labelWorkflow = app(ManualLabelWorkflow::class);
            $standaloneDltPacking = Order::with('items')
                ->where('order_type', 'DLT')
                ->where('status', 'ready_to_ship')
                ->whereNotNull('material_exported_at')
                ->whereNull('production_packaged_at')
                ->get()
                ->filter(fn (Order $order) => $order->items->isNotEmpty()
                    && $order->items->every(fn ($item) => $labelWorkflow->labelsDelivered($item)))
                ->count();
            $add('Đơn hàng chờ Sản xuất đóng hàng theo đơn', Order::awaitingShipment()
                ->where('order_type', '!=', 'DLT')
                ->whereNull('production_packaged_at')
                ->whereNull('warehouse_packed_at')
                ->count()
                + $standaloneDltPacking, 'production.sales-orders.packing');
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

        if (! $isExecutiveBoardMember && $user->isPlanningDepartment()) {
            $add('Hàng tái sản xuất QC NG chờ Kế hoạch', SalesOrderReturnItem::where('status', 'rework_qc_failed_pending_plan')->count(), 'warehouse.customer-returns');
        }

        return $items;
    }

}
