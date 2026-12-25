<?php

use App\Http\Controllers\ProfileController;
use App\Http\Controllers\PrivateDocumentController;
use App\Http\Controllers\DepartmentController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ProductRegulatoryDocumentController;
use App\Http\Controllers\ProductQualityStandardController;
use App\Http\Controllers\ProductStorageMethodController;
use App\Http\Controllers\PpcbController;
use App\Http\Controllers\SupplierController;
use App\Http\Controllers\PurchaseOrderController; 
use App\Http\Controllers\GoodsReceiptController; 
use App\Http\Controllers\SupplierBatchController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\OrderItemController;
use App\Http\Controllers\WarehouseController;
use App\Http\Controllers\WarehouseStockAdjustmentController;
use App\Http\Controllers\SalesOrderReturnController;
use App\Http\Controllers\DeliveryController;
use App\Http\Controllers\FleetController;
use App\Http\Controllers\BomController;
use App\Http\Controllers\ProductionController;
use App\Http\Controllers\ProductionLabelController;
use App\Http\Controllers\ProductionMonthlyPlanController;
use App\Http\Controllers\ProductionMakeupPlanController;
use App\Http\Controllers\TraceabilityController;
use App\Http\Controllers\TraceabilityManagementController;
use App\Http\Controllers\LabelPermissionController;
use App\Models\Department; 
use App\Models\User;
use App\Models\Order;
use App\Models\PurchaseOrder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

Route::get('/', function () {
    return auth()->check()
        ? redirect()->route('dashboard')
        : response()->view('auth.login');
});

Route::get('/dashboard', function () {
    $totalDepartments = Department::count();
    $totalUsers = User::count();
    $workingUsers = User::where('status', 'working')->orWhereNull('status')->count();
    $currentUser = auth()->user();
    $isIT = $currentUser->isITDepartment();
    $isSales = $currentUser->isSalesDepartment();
    $isWarehouse = $currentUser->isWarehouseDepartment();
    $isPlanning = $currentUser->isPlanningDepartment();
    $isProduction = $currentUser->isProductionDepartment();
    $isQA = $currentUser->isQADepartment();
    $isQC = $currentUser->isQCDepartment();
    $showDirectorAnalytics = $currentUser->isDirector() || $currentUser->isGeneralDirector();

    $analyticsPeriod = request()->query('period', 'month');
    if (! in_array($analyticsPeriod, ['month', 'quarter', 'year'], true)) {
        $analyticsPeriod = 'month';
    }
    $analyticsYear = max(2000, min(now()->year + 1, (int) request()->query('year', now()->year)));
    $analyticsMonth = max(1, min(12, (int) request()->query('month', now()->month)));
    $analyticsQuarter = max(1, min(4, (int) request()->query('quarter', (int) ceil(now()->month / 3))));
    $analyticsStart = match ($analyticsPeriod) {
        'quarter' => Carbon::create($analyticsYear, (($analyticsQuarter - 1) * 3) + 1, 1)->startOfDay(),
        'year' => Carbon::create($analyticsYear, 1, 1)->startOfDay(),
        default => Carbon::create($analyticsYear, $analyticsMonth, 1)->startOfDay(),
    };
    $analyticsEnd = match ($analyticsPeriod) {
        'quarter' => $analyticsStart->copy()->addMonths(3)->subSecond(),
        'year' => $analyticsStart->copy()->addYear()->subSecond(),
        default => $analyticsStart->copy()->addMonth()->subSecond(),
    };
    $bucketFormat = $analyticsPeriod === 'month' ? 'Y-m-d' : 'Y-m';
    $bucketLabelFormat = $analyticsPeriod === 'month' ? 'd' : 'm/Y';
    $analyticsBuckets = collect();
    $bucketCursor = $analyticsStart->copy();
    while ($bucketCursor <= $analyticsEnd) {
        $analyticsBuckets->push([
            'key' => $bucketCursor->format($bucketFormat),
            'label' => $bucketCursor->format($bucketLabelFormat),
        ]);
        $analyticsPeriod === 'month' ? $bucketCursor->addDay() : $bucketCursor->addMonth();
    }
    $loadOrderTrend = function ($model, string $dateColumn, ?string $approvedAtColumn, array $approvedStatuses, array $excludedStatuses = []) use ($showDirectorAnalytics, $analyticsStart, $analyticsEnd, $analyticsPeriod) {
        if (! $showDirectorAnalytics) {
            return collect();
        }

        return $model::query()
            ->when($approvedAtColumn, fn ($query) => $query->whereNotNull($approvedAtColumn))
            ->when($approvedStatuses, fn ($query) => $query->whereIn('status', $approvedStatuses))
            ->when($excludedStatuses, fn ($query) => $query->whereNotIn('status', $excludedStatuses))
            ->whereBetween($dateColumn, [$analyticsStart->toDateString(), $analyticsEnd->toDateString()])
            ->selectRaw("DATE({$dateColumn}) as bucket, COUNT(*) as total")
            ->groupBy('bucket')
            ->get()
            ->groupBy(fn ($row) => $analyticsPeriod === 'month'
                ? $row->bucket
                : Carbon::parse($row->bucket)->format('Y-m'))
            ->map(fn ($rows) => $rows->sum('total'));
    };
    $purchaseOrdersByBucket = $loadOrderTrend(PurchaseOrder::class, 'expected_delivery_date', null, ['approved', 'delivered', 'completed']);
    $salesOrdersByBucket = $loadOrderTrend(Order::class, 'delivery_date', 'sales_approved_at', [], ['cancelled', 'canceled']);
    $purchaseOrderTrend = $analyticsBuckets->map(fn ($bucket) => $bucket + ['count' => (int) $purchaseOrdersByBucket->get($bucket['key'], 0)]);
    $salesOrderTrend = $analyticsBuckets->map(fn ($bucket) => $bucket + ['count' => (int) $salesOrdersByBucket->get($bucket['key'], 0)]);
    $purchaseOrderCount = $purchaseOrderTrend->sum('count');
    $salesOrderCount = $salesOrderTrend->sum('count');

    return view('dashboard', compact(
        'totalDepartments',
        'totalUsers',
        'workingUsers',
        'isIT',
        'isSales',
        'isWarehouse',
        'isPlanning',
        'isProduction',
        'isQA',
        'isQC',
        'showDirectorAnalytics',
        'analyticsPeriod',
        'analyticsYear',
        'analyticsMonth',
        'analyticsQuarter',
        'analyticsStart',
        'analyticsEnd',
        'purchaseOrderCount',
        'salesOrderCount',
        'purchaseOrderTrend',
        'salesOrderTrend',
    ));
})->middleware(['auth', 'verified'])->name('dashboard');

Route::middleware('auth')->group(function () {
    Route::get('/huong-dan', function () {
        return view('guide.index', [
            'guideHtml' => Str::markdown(File::get(base_path('docs/user-guide.md'))),
        ]);
    })->name('guide.index');
    Route::get('/permissions/label-printing', [LabelPermissionController::class, 'index'])->name('permissions.label-printing.index');
    Route::put('/permissions/label-printing', [LabelPermissionController::class, 'update'])->name('permissions.label-printing.update');
    Route::get('/notifications/summary', [\App\Http\Controllers\NotificationController::class, 'summary'])->name('notifications.summary');
    Route::get('/documents/supplier-batches/{supplierBatch}/coa', [PrivateDocumentController::class, 'supplierCoa'])
        ->name('private-documents.supplier-coa');
    Route::get('/documents/supplier-batches/{supplierBatch}/qc-report', [PrivateDocumentController::class, 'supplierBatchQcReport'])
        ->name('private-documents.supplier-batch-qc-report');
    Route::get('/documents/production-batches/{productionFinishedBatch}/qc-report', [PrivateDocumentController::class, 'productionQualityReport'])
        ->name('private-documents.production-qc-report');

    // Hồ sơ nhân viên / Profile
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::get('/profile/avatar', [ProfileController::class, 'avatar'])->name('profile.avatar');
    Route::post('/profile/avatar', [ProfileController::class, 'updateAvatar'])->name('profile.avatar.update');
    Route::delete('/profile/avatar', [ProfileController::class, 'destroyAvatar'])->name('profile.avatar.destroy');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    // Trang đổi mật khẩu riêng biệt
    Route::get('/profile/password', function () {
        return view('profile.change-password');
    })->name('password.edit');

    // Quản lý Phòng ban
    Route::get('/departments/export', [DepartmentController::class, 'export'])->name('departments.export');
    Route::get('/departments/import', [DepartmentController::class, 'importForm'])->name('departments.import.form');
    Route::post('/departments/import', [DepartmentController::class, 'import'])->name('departments.import');
    Route::resource('departments', DepartmentController::class)->except(['show']);

    // Quản lý Nhân viên
    Route::get('/users/export', [UserController::class, 'export'])->name('users.export');
    Route::get('/users/import', [UserController::class, 'importForm'])->name('users.import.form');
    Route::post('/users/import', [UserController::class, 'import'])->name('users.import');
    Route::resource('users', UserController::class)->except(['show']);

    // Quản lý PPCB
    Route::get('/ppcb/export', [PpcbController::class, 'export'])->name('ppcb.export');
    Route::get('/ppcb/import', [PpcbController::class, 'importForm'])->name('ppcb.import.form');
    Route::post('/ppcb/import', [PpcbController::class, 'import'])->name('ppcb.import');
    Route::resource('ppcb', PpcbController::class)->except(['show']);

    // Quản lý định mức nguyên liệu sản xuất
    Route::get('/boms', [BomController::class, 'index'])->name('boms.index');
    Route::get('/boms/mrp', [BomController::class, 'plan'])->name('boms.plan');
    Route::get('/boms/create', [BomController::class, 'create'])->name('boms.create');
    Route::post('/boms', [BomController::class, 'store'])->name('boms.store');
    Route::post('/boms/{productBom}/approve', [BomController::class, 'approve'])->name('boms.approve');
    Route::post('/boms/{productBom}/reject', [BomController::class, 'reject'])->name('boms.reject');

    Route::get('/production-planning/approvals', [OrderController::class, 'productionApprovalQueue'])->name('production-planning.approvals');
    Route::post('/production-planning/approvals/{order}/approve', [OrderController::class, 'approveProductionPlan'])->name('production-planning.approve');
    Route::post('/production-planning/customer-return-rework/{productionOrder}/approve', [OrderController::class, 'approveCustomerReturnRework'])->name('production-planning.customer-return-rework.approve');
    Route::post('/production-planning/approvals/{order}/reject', [OrderController::class, 'rejectProductionPlan'])->name('production-planning.reject');
    Route::get('/production-monthly-plans', [ProductionMonthlyPlanController::class, 'index'])->name('production-monthly-plans.index');
    Route::post('/production-monthly-plans', [ProductionMonthlyPlanController::class, 'store'])->name('production-monthly-plans.store');
    Route::get('/production-monthly-plans/{plan}/edit', [ProductionMonthlyPlanController::class, 'edit'])->name('production-monthly-plans.edit');
    Route::put('/production-monthly-plans/{plan}', [ProductionMonthlyPlanController::class, 'update'])->name('production-monthly-plans.update');
    Route::post('/production-monthly-plans/{plan}/submit', [ProductionMonthlyPlanController::class, 'submit'])->name('production-monthly-plans.submit');
    Route::get('/production-monthly-plans/approvals', [ProductionMonthlyPlanController::class, 'approvals'])->name('production-monthly-plans.approvals');
    Route::post('/production-monthly-plans/{plan}/approve', [ProductionMonthlyPlanController::class, 'approve'])->name('production-monthly-plans.approve');
    Route::post('/production-monthly-plans/{plan}/reject', [ProductionMonthlyPlanController::class, 'reject'])->name('production-monthly-plans.reject');
    Route::get('/production-makeup-plans/approvals', [ProductionMakeupPlanController::class, 'approvals'])->name('production-makeup-plans.approvals');
    Route::post('/production-makeup-plans/{plan}/approve', [ProductionMakeupPlanController::class, 'approve'])->name('production-makeup-plans.approve');
    Route::post('/production-makeup-plans/{plan}/reject', [ProductionMakeupPlanController::class, 'reject'])->name('production-makeup-plans.reject');

    // Lệnh sản xuất: QA chỉ định lô, Kho xuất nguyên liệu và nhận thành phẩm
    Route::get('/production-orders', [ProductionController::class, 'index'])->name('production-orders.index');
    Route::get('/qa/internal-lots', [ProductionController::class, 'internalLotsIndex'])->name('qa.internal-lots.index');
    Route::get('/qa/internal-lots/create', [ProductionController::class, 'createInternalLot'])->name('qa.internal-lots.create');
    Route::post('/qa/internal-lots', [ProductionController::class, 'storeInternalLot'])->name('qa.internal-lots.store');
    Route::post('/qa/internal-lots/{productionFinishedBatch}/allocate-production-order', [ProductionController::class, 'allocateProductionOrderToLot'])->name('qa.internal-lots.allocate-production-order');
    Route::get('/qa/internal-lots/{productionFinishedBatch}/edit', [ProductionController::class, 'editInternalLot'])->name('qa.internal-lots.edit');
    Route::put('/qa/internal-lots/{productionFinishedBatch}', [ProductionController::class, 'updateInternalLot'])->name('qa.internal-lots.update');
    Route::delete('/qa/internal-lots/{productionFinishedBatch}', [ProductionController::class, 'destroyInternalLot'])->name('qa.internal-lots.destroy');
    Route::patch('/qa/internal-lots/{productionFinishedBatch}/close', [ProductionController::class, 'closeFinishedBatch'])->name('qa.internal-lots.close');
    Route::get('/qc/production-batches', [ProductionController::class, 'qaFinishedBatches'])->name('qc.production-batches.index');
    Route::get('/qa/production-batch-releases', [ProductionController::class, 'finishedBatchesAwaitingQaRelease'])->name('qa.production-batch-releases.index');
    Route::post('/qa/production-batches/{productionFinishedBatch}/release', [ProductionController::class, 'releaseFinishedBatch'])->name('qa.production-batches.release');
    Route::get('/qa/production-batch-assignments', [ProductionController::class, 'batchAssignmentQueue'])->name('qa.production-batch-assignments.index');
    Route::get('/qa/production-batch-assignments/{productionOrder}', [ProductionController::class, 'show'])->name('qa.production-batch-assignments.show');
    Route::post('/qc/production-batches/{productionFinishedBatch}/result', [ProductionController::class, 'recordFinishedBatchQcResult'])->name('qc.production-batches.record');
    Route::post('/qc/production-batches/{productionFinishedBatch}/approve', [ProductionController::class, 'approveFinishedBatchQc'])->name('qc.production-batches.approve');
    Route::get('/production/packaging', [ProductionLabelController::class, 'packagingQueue'])->name('production.packaging.index');
    Route::post('/production/packaging/{productionOrder}/confirm', [ProductionLabelController::class, 'confirmPackaging'])->name('production.packaging.confirm');
    Route::get('/production/sales-orders/packing', [ProductionController::class, 'salesOrderPackingQueue'])->name('production.sales-orders.packing');
    Route::post('/production/sales-orders/{order}/packing', [ProductionController::class, 'confirmSalesOrderPacking'])->name('production.sales-orders.packing.confirm');
    Route::get('/production/output-reports', [ProductionController::class, 'outputReports'])->name('production.output-reports.index');
    Route::get('/production/output-reports/{productionOrder}', [ProductionController::class, 'showOutputReport'])->name('production.output-reports.show');
    Route::get('/production-orders/{productionOrder}', [ProductionController::class, 'show'])->name('production-orders.show');
    Route::get('/production/work-orders/{productionOrder}', [ProductionController::class, 'show'])->name('production.work-orders.show');
    Route::get('/warehouse/production-issues/{productionOrder}', [ProductionController::class, 'show'])->name('warehouse.production-issues.show');
    Route::post('/production-orders/{productionOrder}/issue-materials', [ProductionController::class, 'issueMaterials'])->name('production-orders.issue-materials');
    Route::post('/production-orders/{productionOrder}/start-production', [ProductionController::class, 'startProduction'])->name('production-orders.start-production');
    Route::get('/production-orders/{productionOrder}/label-requests/create', [ProductionLabelController::class, 'create'])->name('production-orders.label-requests.create');
    Route::post('/production-orders/{productionOrder}/label-requests', [ProductionLabelController::class, 'request'])->name('production-orders.label-requests.store');
    Route::post('/production-orders/{productionOrder}/label-packaging', [ProductionLabelController::class, 'confirmPackaging'])->name('production-orders.label-packaging.confirm');
    Route::get('/production-labels/management', [ProductionLabelController::class, 'management'])->name('production-labels.management');
    Route::get('/production-labels', [ProductionLabelController::class, 'index'])->name('production-labels.index');
    Route::post('/production-label-requests/{line}/print', [ProductionLabelController::class, 'print'])->name('production-labels.print');
    Route::post('/production-label-prints/{print}/deliver', [ProductionLabelController::class, 'deliver'])->name('production-labels.deliver');
    Route::post('/production-orders/{productionOrder}/assign-batch-number', [ProductionController::class, 'assignBatchNumber'])->name('production-orders.assign-batch-number');
    Route::post('/production-orders/{productionOrder}/report-output', [ProductionController::class, 'reportProductionOutput'])->name('production-orders.report-output');
    Route::post('/production-orders/{productionOrder}/confirm-completion', [ProductionController::class, 'confirmProductionCompletion'])->name('production-orders.confirm-completion');

    // Truy vết lô nguyên liệu / thành phẩm / giao hàng
    Route::get('/traceability', [TraceabilityController::class, 'index'])->name('traceability.index');
    Route::get('/traceability/manage', [TraceabilityManagementController::class, 'index'])->name('traceability.management.index');
    Route::put('/traceability/settings/base-url', [TraceabilityManagementController::class, 'updateBaseUrl'])->name('traceability.management.base-url.update');
    Route::delete('/traceability/settings/base-url', [TraceabilityManagementController::class, 'deleteBaseUrl'])->name('traceability.management.base-url.delete');
    Route::put('/traceability/lots/{type}/{batch}/code', [TraceabilityManagementController::class, 'updateLotCode'])->name('traceability.management.lot-code.update');
    Route::delete('/traceability/lots/{type}/{batch}/code', [TraceabilityManagementController::class, 'deleteLotCode'])->name('traceability.management.lot-code.delete');

    // Quản lý Nhà cung cấp
    Route::patch('/suppliers/{supplier}/status', [SupplierController::class, 'toggleStatus'])->name('suppliers.status.toggle');
    Route::resource('suppliers', SupplierController::class)->except(['show', 'destroy']);

    // Quản lý Sản phẩm dược liệu (Import & Resource)
    Route::get('/products/export', [ProductController::class, 'export'])->name('products.export');
    Route::get('/products/import', [ProductController::class, 'importForm'])->name('products.import.form');
    Route::post('/products/import', [ProductController::class, 'import'])->name('products.import');
    Route::resource('products', ProductController::class)->except(['show']);
    foreach ([
        'raw-materials' => \App\Http\Controllers\RawMaterialController::class,
        'ingredients' => \App\Http\Controllers\IngredientController::class,
        'accessories' => \App\Http\Controllers\AccessoryController::class,
        'excipients' => \App\Http\Controllers\ExcipientController::class,
        'packaging' => \App\Http\Controllers\PackagingMaterialController::class,
    ] as $catalogPrefix => $catalogController) {
        Route::get("/{$catalogPrefix}/export", [$catalogController, 'export'])->name("{$catalogPrefix}.export");
        Route::get("/{$catalogPrefix}/import", [$catalogController, 'importForm'])->name("{$catalogPrefix}.import.form");
        Route::post("/{$catalogPrefix}/import", [$catalogController, 'import'])->name("{$catalogPrefix}.import");
    }
    Route::resource('raw-materials', \App\Http\Controllers\RawMaterialController::class)->except(['show']);
    Route::resource('ingredients', \App\Http\Controllers\IngredientController::class)->except(['show']);
    Route::resource('accessories', \App\Http\Controllers\AccessoryController::class)->except(['show']);
    Route::resource('excipients', \App\Http\Controllers\ExcipientController::class)->except(['show']);
    Route::resource('packaging', \App\Http\Controllers\PackagingMaterialController::class)->except(['show']);
    Route::get('/api/raw-materials/search', [\App\Http\Controllers\RawMaterialController::class, 'searchAjax'])->name('api.raw-materials.search');
    Route::get('/api/ingredients/search', [\App\Http\Controllers\IngredientController::class, 'searchAjax'])->name('api.ingredients.search');
    Route::get('/api/accessories/search', [\App\Http\Controllers\AccessoryController::class, 'searchAjax'])->name('api.accessories.search');
    Route::get('/api/excipients/search', [\App\Http\Controllers\ExcipientController::class, 'searchAjax'])->name('api.excipients.search');
    Route::get('/api/packaging/search', [\App\Http\Controllers\PackagingMaterialController::class, 'searchAjax'])->name('api.packaging.search');
    Route::resource('product-regulatory-documents', ProductRegulatoryDocumentController::class)->except(['show']);
    Route::resource('product-quality-standards', ProductQualityStandardController::class)->except(['show']);
    Route::resource('product-storage-methods', ProductStorageMethodController::class)->except(['show']);

    // ==========================================
    // MODULE: QUẢN LÝ ĐƠN MUA HÀNG (PURCHASE ORDERS)
    // ==========================================
    Route::get('/purchase-orders', [PurchaseOrderController::class, 'index'])->name('purchase-orders.index');
    Route::get('/purchase-orders/create', [PurchaseOrderController::class, 'create'])->name('purchase-orders.create');
    Route::post('/purchase-orders', [PurchaseOrderController::class, 'store'])->name('purchase-orders.store');
    Route::get('/purchase-orders/{purchaseOrder}/edit', [PurchaseOrderController::class, 'edit'])->name('purchase-orders.edit');
    Route::put('/purchase-orders/{purchaseOrder}', [PurchaseOrderController::class, 'update'])->name('purchase-orders.update');
    Route::delete('/purchase-orders/{purchaseOrder}', [PurchaseOrderController::class, 'destroy'])->name('purchase-orders.destroy');
    Route::get('/purchase-orders/{purchaseOrder}/print', [PurchaseOrderController::class, 'print'])->name('purchase-orders.print');
    Route::get('/purchase-orders/{purchaseOrder}', [PurchaseOrderController::class, 'show'])->name('purchase-orders.show');
    
    // Luồng quy trình duyệt & giao hàng PO
    Route::post('/purchase-orders/{purchaseOrder}/submit', [PurchaseOrderController::class, 'submit'])->name('purchase-orders.submit');
    Route::post('/purchase-orders/{purchaseOrder}/approve', [PurchaseOrderController::class, 'approve'])->name('purchase-orders.approve');
    Route::post('/purchase-orders/{purchaseOrder}/reject', [PurchaseOrderController::class, 'reject'])->name('purchase-orders.reject');
    Route::post('/purchase-orders/{purchaseOrder}/quality-issues/{materialLot}', [PurchaseOrderController::class, 'resolveQualityIssue'])->name('purchase-orders.quality-issues.resolve');

    // ==========================================
    // MODULE: QUẢN LÝ NHẬN HÀNG & KIỂM ĐỊNH QC (GOODS RECEIPTS)
    // ==========================================
    Route::get('/goods-receipts', [GoodsReceiptController::class, 'index'])->name('goods-receipts.index');
    Route::get('/goods-receipts/create/{purchaseOrder}', [GoodsReceiptController::class, 'create'])->name('goods-receipts.create');
    Route::post('/goods-receipts/store/{purchaseOrder}', [GoodsReceiptController::class, 'store'])->name('goods-receipts.store');
    Route::get('/goods-receipts/{goodsReceipt}', [GoodsReceiptController::class, 'show'])->name('goods-receipts.show');
    Route::get('/goods-receipts/{goodsReceipt}/print', [GoodsReceiptController::class, 'print'])->name('goods-receipts.print');

    // ==========================================
    // MODULE: XÁC NHẬN KHO
    // ==========================================
    Route::get('/warehouse/purchase-orders', [WarehouseController::class, 'purchaseOrders'])->name('warehouse.purchase-orders');
    Route::post('/warehouse/purchase-orders/{purchaseOrder}/mark-delivered', [WarehouseController::class, 'markPurchaseOrderDelivered'])->name('warehouse.purchase-orders.mark-delivered');
    Route::get('/warehouse/material-stock', [WarehouseController::class, 'materialStock'])->name('warehouse.material-stock');
    Route::get('/warehouse/material-stock/lot-movements', [WarehouseController::class, 'materialStockLotMovements'])->name('warehouse.material-stock.lot-movements');
    Route::get('/warehouse/stock-adjustments', [WarehouseStockAdjustmentController::class, 'index'])->name('warehouse.stock-adjustments.index');
    Route::get('/warehouse/stock-adjustments/{adjustment}/print', [WarehouseStockAdjustmentController::class, 'print'])->name('warehouse.stock-adjustments.print');
    Route::get('/warehouse/stock-issues', [WarehouseController::class, 'stockIssues'])->name('warehouse.stock-issues.index');
    Route::get('/warehouse/stock-issues/{issue}/print', [WarehouseController::class, 'printStockIssue'])->name('warehouse.stock-issues.print');
    Route::get('/warehouse/production-stock-receipts', [WarehouseController::class, 'productionStockReceipts'])->name('warehouse.production-stock-receipts.index');
    Route::get('/warehouse/production-stock-receipts/{receipt}/print', [WarehouseController::class, 'printProductionStockReceipt'])->name('warehouse.production-stock-receipts.print');
    Route::post('/warehouse/stock-adjustments', [WarehouseStockAdjustmentController::class, 'store'])->name('warehouse.stock-adjustments.store');
    Route::post('/warehouse/stock-adjustments/{adjustment}/cancel', [WarehouseStockAdjustmentController::class, 'cancel'])->name('warehouse.stock-adjustments.cancel');
    Route::get('/warehouse/material-lots/ready-for-receipt', [\App\Http\Controllers\MaterialLotController::class, 'readyForStockReceipt'])->name('warehouse.material-lots.ready');
    Route::post('/warehouse/purchase-orders/{purchaseOrder}/material-stock-receipts', [\App\Http\Controllers\MaterialLotController::class, 'postSelectedStockReceipt'])->name('material-lots.stock-receipt.selected');
    Route::post('/warehouse/material-lots/{materialLot}/post-stock-receipt', [\App\Http\Controllers\MaterialLotController::class, 'postStockReceipt'])->name('material-lots.stock-receipt.post');
    Route::get('/warehouse/production-issues', [WarehouseController::class, 'productionIssues'])->name('warehouse.production-issues');
    Route::get('/warehouse/material-issues', [WarehouseController::class, 'materialIssues'])->name('warehouse.material-issues');
    Route::post('/warehouse/material-issues/{order}/issue', [WarehouseController::class, 'issueMaterialOrder'])->name('warehouse.material-issues.issue');
    Route::post('/warehouse/material-issues/{order}/reopen-packing', [WarehouseController::class, 'reopenMaterialOrderPacking'])->name('warehouse.material-issues.reopen-packing');
    Route::get('/purchase-orders/{purchaseOrder}/material-receipt', [\App\Http\Controllers\MaterialReceiptController::class, 'create'])->name('material-receipts.create');
    Route::post('/purchase-orders/{purchaseOrder}/material-receipt', [\App\Http\Controllers\MaterialReceiptController::class, 'store'])->name('material-receipts.store');
    Route::get('/warehouse/material-receipts/{materialReceipt}', [\App\Http\Controllers\MaterialReceiptController::class, 'show'])->name('material-receipts.show');
    Route::get('/warehouse/stock', [WarehouseController::class, 'stockOverview'])->name('warehouse.stock');
    Route::get('/warehouse/stock/lot-movements', [WarehouseController::class, 'stockProductLotMovements'])->name('warehouse.stock.lot-movements');
    Route::get('/warehouse/stock/{product}', [WarehouseController::class, 'showStockProduct'])->name('warehouse.stock.product');
    Route::get('/manual-labels/pending', [\App\Http\Controllers\ManualLabelController::class, 'pending'])->name('manual-labels.pending');
    Route::post('/manual-labels/pending/{order}/{orderItem}/print', [\App\Http\Controllers\ManualLabelController::class, 'printPending'])
        ->name('manual-labels.pending.print');
    Route::get('/manual-labels', [\App\Http\Controllers\ManualLabelController::class, 'create'])->name('manual-labels.create');
    Route::post('/manual-labels', [\App\Http\Controllers\ManualLabelController::class, 'store'])->name('manual-labels.store');
    Route::get('/manual-labels/history', [\App\Http\Controllers\ManualLabelController::class, 'history'])->name('manual-labels.history');
    Route::post('/manual-labels/{manualLabel}/reprint', [\App\Http\Controllers\ManualLabelController::class, 'reprint'])->name('manual-labels.reprint');
    Route::post('/manual-labels/{manualLabel}/deliver', [\App\Http\Controllers\ManualLabelController::class, 'deliver'])->name('manual-labels.deliver');
    Route::delete('/manual-labels/{manualLabel}', [\App\Http\Controllers\ManualLabelController::class, 'destroy'])->name('manual-labels.destroy');
    Route::get('/manual-label-orders', [\App\Http\Controllers\ManualLabelOrderController::class, 'index'])->name('manual-labels.orders');
    Route::get('/manual-label-orders/print', [\App\Http\Controllers\ManualLabelBatchController::class, 'create'])->name('manual-labels.batch.create');
    Route::post('/manual-label-orders/print', [\App\Http\Controllers\ManualLabelBatchController::class, 'store'])->name('manual-labels.batch.store');
    Route::get('/manual-label-orders/import', [\App\Http\Controllers\ManualLabelOrderController::class, 'importForm'])->name('manual-labels.orders.import.form');
    Route::post('/manual-label-orders/import', [\App\Http\Controllers\ManualLabelOrderController::class, 'import'])->name('manual-labels.orders.import');
    Route::get('/manual-label-orders/export', [\App\Http\Controllers\ManualLabelOrderController::class, 'export'])->name('manual-labels.orders.export');
Route::get('/manual-label-orders/create', [\App\Http\Controllers\ManualLabelOrderController::class, 'create'])->name('manual-labels.orders.create');
Route::post('/manual-label-orders', [\App\Http\Controllers\ManualLabelOrderController::class, 'store'])->name('manual-labels.orders.store');
Route::get('/manual-label-orders/{order}/edit', [\App\Http\Controllers\ManualLabelOrderController::class, 'edit'])->name('manual-labels.orders.edit');
Route::put('/manual-label-orders/{order}', [\App\Http\Controllers\ManualLabelOrderController::class, 'update'])->name('manual-labels.orders.update');
Route::delete('/manual-label-orders/{order}', [\App\Http\Controllers\ManualLabelOrderController::class, 'destroy'])->name('manual-labels.orders.destroy');
Route::get('/manual-label-products', [\App\Http\Controllers\ManualLabelProductController::class, 'index'])->name('manual-labels.products');
Route::get('/manual-label-products/import', [\App\Http\Controllers\ManualLabelProductController::class, 'importForm'])->name('manual-labels.products.import.form');
Route::post('/manual-label-products/import', [\App\Http\Controllers\ManualLabelProductController::class, 'import'])->name('manual-labels.products.import');
Route::get('/manual-label-products/create', [\App\Http\Controllers\ManualLabelProductController::class, 'create'])->name('manual-labels.products.create');
Route::post('/manual-label-products', [\App\Http\Controllers\ManualLabelProductController::class, 'store'])->name('manual-labels.products.store');
Route::get('/manual-label-products/{product}/edit', [\App\Http\Controllers\ManualLabelProductController::class, 'edit'])->name('manual-labels.products.edit');
Route::put('/manual-label-products/{product}', [\App\Http\Controllers\ManualLabelProductController::class, 'update'])->name('manual-labels.products.update');
Route::delete('/manual-label-products/{product}', [\App\Http\Controllers\ManualLabelProductController::class, 'destroy'])->name('manual-labels.products.destroy');
    Route::get('/manual-label-sources/search', [\App\Http\Controllers\ManualLabelSourceController::class, 'search'])->name('manual-labels.sources.search');
    Route::get('/warehouse/sales-order-stock-checks', [WarehouseController::class, 'salesOrderStockChecks'])->name('warehouse.sales-order-stock-checks');
    Route::post('/warehouse/sales-order-stock-checks/{order}/confirm', [WarehouseController::class, 'confirmSalesOrderStockCheck'])->name('warehouse.sales-order-stock-checks.confirm');
    Route::get('/warehouse/production-batches', [WarehouseController::class, 'productionBatchReceipts'])->name('warehouse.production-batches');
    Route::post('/warehouse/production-batches/{productionFinishedBatch}/receive', [WarehouseController::class, 'receiveProductionBatch'])->name('warehouse.production-batches.receive');
    Route::get('/warehouse/sales-orders', [WarehouseController::class, 'salesOrders'])->name('warehouse.sales-orders');
    Route::get('/warehouse/delivered-sales-orders', [WarehouseController::class, 'deliveredSalesOrders'])->name('warehouse.delivered-sales-orders');
    Route::get('/warehouse/sales-orders/{order}/confirm', [WarehouseController::class, 'showSalesOrder'])->name('warehouse.sales-orders.confirm-form');
    Route::post('/warehouse/sales-orders/{order}/ship', [WarehouseController::class, 'confirmSalesOrderShipment'])->name('warehouse.sales-orders.ship');
    Route::get('/warehouse/customer-returns', [SalesOrderReturnController::class, 'index'])->name('warehouse.customer-returns');
    Route::post('/delivery-tracking/{order}/customer-returns', [SalesOrderReturnController::class, 'report'])->name('delivery-tracking.customer-returns.report');
    Route::post('/warehouse/customer-returns/{salesOrderReturn}/receive', [SalesOrderReturnController::class, 'receive'])->name('warehouse.customer-returns.receive');
    Route::patch('/warehouse/customer-returns/items/{salesOrderReturnItem}/inspect', [SalesOrderReturnController::class, 'inspect'])->name('warehouse.customer-returns.inspect');
    Route::post('/warehouse/customer-returns/items/{salesOrderReturnItem}/warehouse-disposition', [SalesOrderReturnController::class, 'warehouseDisposition'])->name('warehouse.customer-returns.warehouse-disposition');
    Route::post('/warehouse/customer-returns/items/{salesOrderReturnItem}/rework-qc', [SalesOrderReturnController::class, 'recordReworkQc'])->name('warehouse.customer-returns.rework-qc');
    Route::post('/warehouse/customer-returns/items/{salesOrderReturnItem}/rework-packaging', [SalesOrderReturnController::class, 'confirmReworkPackaging'])->name('warehouse.customer-returns.rework-packaging');
    Route::post('/warehouse/customer-returns/items/{salesOrderReturnItem}/rework-again', [SalesOrderReturnController::class, 'planReworkAgain'])->name('warehouse.customer-returns.rework-again');

    // ==========================================
    // MODULE: QA & LÔ HÀNG NHÀ CUNG CẤP (SUPPLIER BATCHES & COA)
    // ==========================================
    Route::get('/qc/supplier-batches', [SupplierBatchController::class, 'index'])->name('qc.supplier-batches.index');
    Route::get('/qa/coas', [SupplierBatchController::class, 'coasIndex'])->name('qa.coas.index');
    Route::get('/qc/material-lots', [\App\Http\Controllers\MaterialLotController::class, 'qcIndex'])->name('qc.material-lots.index');
    Route::get('/warehouse/material-lots/temporary-storage', [\App\Http\Controllers\MaterialLotController::class, 'temporaryStorage'])->name('material-lots.temporary-storage');
    Route::get('/qc/material-lot-inspections/{inspection}/report', [\App\Http\Controllers\MaterialLotController::class, 'inspectionReport'])->name('material-lots.inspection-report');
    Route::post('/warehouse/material-lots/{materialLot}/move-from-temporary', [\App\Http\Controllers\MaterialLotController::class, 'moveFromTemporaryStorage'])->name('material-lots.move-from-temporary');
    Route::post('/warehouse/material-lots/move-selected-from-temporary', [\App\Http\Controllers\MaterialLotController::class, 'moveSelectedFromTemporaryStorage'])->name('material-lots.move-selected-from-temporary');
    Route::post('/qc/material-lots/{materialLot}/sensory-inspection', [\App\Http\Controllers\MaterialLotController::class, 'recordSensoryInspection'])->name('material-lots.sensory-inspect');
    Route::post('/qc/material-lots/{materialLot}/laboratory-inspection', [\App\Http\Controllers\MaterialLotController::class, 'recordLaboratoryInspection'])->name('material-lots.lab-inspect');
    Route::get('/warehouse/material-lots/{materialLot}/stock-receipt', [\App\Http\Controllers\MaterialLotController::class, 'stockReceipt'])->name('material-lots.stock-receipt');
    
    Route::patch('/supplier-batches/{supplierBatch}/receipt-details', [SupplierBatchController::class, 'updateReceiptDetails'])
        ->name('supplier-batches.update-receipt-details');
    Route::post('/supplier-batches/{supplierBatch}/review-coa', [SupplierBatchController::class, 'reviewCoa'])
        ->name('supplier-batches.review-coa');
    Route::post('/qc/supplier-batches/{supplierBatch}/result', [SupplierBatchController::class, 'recordQcResult'])
        ->name('supplier-batches.record-qc');
    Route::get('/supplier-returns', [\App\Http\Controllers\SupplierReturnController::class, 'index'])->name('supplier-returns.index');
    Route::post('/supplier-returns/items/{purchaseOrderItem}', [\App\Http\Controllers\SupplierReturnController::class, 'store'])->name('supplier-returns.store');
    Route::post('/supplier-returns/{supplierReturnOrder}/dispatch', [\App\Http\Controllers\SupplierReturnController::class, 'dispatch'])->name('supplier-returns.dispatch');
    Route::post('/supplier-returns/{supplierReturnOrder}/resolution', [\App\Http\Controllers\SupplierReturnController::class, 'resolve'])->name('supplier-returns.resolve');
    Route::resource('supplier-batches', SupplierBatchController::class)->except(['index']);

    // ==========================================
    // MODULE: QUẢN LÝ KHÁCH HÀNG (CUSTOMERS)
    // ==========================================
    Route::patch('/customers/{customer}/status', [CustomerController::class, 'toggleStatus'])->name('customers.status.toggle');
    Route::resource('customers', CustomerController::class)->except(['show', 'destroy']);

    // ==========================================
    // MODULE: QUẢN LÝ ĐƠN HÀNG (SALES ORDERS) & CHI TIẾT VỊ THUỐC
    // ==========================================
    Route::get('/sales-order-approvals', [OrderController::class, 'salesApprovalQueue'])->name('sales-order-approvals.index');
    Route::post('/orders/{order}/submit-sales', [OrderController::class, 'submitSalesOrder'])->name('orders.submit-sales');
    Route::post('/orders/{order}/approve-sales', [OrderController::class, 'approveSalesOrder'])->name('orders.approve-sales');
    Route::post('/orders/{order}/reject-sales', [OrderController::class, 'rejectSalesOrder'])->name('orders.reject-sales');
    Route::post('/orders/{order}/mark-label-printed', [OrderController::class, 'markLabelPrinted'])->name('orders.mark-label-printed');
    Route::post('/orders/{order}/change-request', [OrderController::class, 'requestSalesOrderChange'])->name('orders.change-request.store');
    Route::post('/sales-order-change-requests/{changeRequest}/approve', [OrderController::class, 'approveSalesOrderChange'])->name('orders.change-request.approve');
    Route::post('/sales-order-change-requests/{changeRequest}/reject', [OrderController::class, 'rejectSalesOrderChange'])->name('orders.change-request.reject');
    Route::get('/production-planning', [ProductionMakeupPlanController::class, 'index'])->name('production-planning.index');
    Route::post('/production-makeup-plans', [ProductionMakeupPlanController::class, 'store'])->name('production-makeup-plans.store');
    Route::get('/production-planning/history', [OrderController::class, 'productionPlanningHistory'])->name('production-planning.history');
    Route::get('/orders/suggested-code', [OrderController::class, 'suggestedCode'])->name('orders.suggested-code');
    Route::get('/orders/{order}/print', [OrderController::class, 'print'])->name('orders.print');

    // Kế hoạch phân bổ xe giao hàng; Kinh doanh/Thầu xác nhận giao, theo dõi và khóa đơn
    Route::get('/delivery-planning', [DeliveryController::class, 'planning'])->name('delivery-planning.index');
    Route::post('/delivery-planning/orders/{order}/assign', [DeliveryController::class, 'assign'])->name('delivery-planning.assign');
    Route::delete('/delivery-planning/assignments/{assignment}', [DeliveryController::class, 'unassign'])->name('delivery-planning.unassign');
    Route::get('/fleet', [FleetController::class, 'index'])->name('fleet.index');
    Route::post('/fleet/vehicles', [FleetController::class, 'storeVehicle'])->name('fleet.vehicles.store');
    Route::put('/fleet/vehicles/{vehicle}', [FleetController::class, 'updateVehicle'])->name('fleet.vehicles.update');
    Route::post('/fleet/trips', [FleetController::class, 'storeTrip'])->name('fleet.trips.store');
    Route::patch('/fleet/trips/{trip}', [FleetController::class, 'updateTrip'])->name('fleet.trips.update');
    Route::post('/fleet/services', [FleetController::class, 'storeService'])->name('fleet.services.store');
    Route::patch('/fleet/services/{service}', [FleetController::class, 'updateService'])->name('fleet.services.update');
    Route::post('/fleet/fuel', [FleetController::class, 'storeFuel'])->name('fleet.fuel.store');
    Route::put('/fleet/fuel/{entry}', [FleetController::class, 'updateFuel'])->name('fleet.fuel.update');
    Route::get('/delivery-tracking', [DeliveryController::class, 'tracking'])->name('delivery-tracking.index');
    Route::post('/delivery-tracking/orders/{order}/confirm', [DeliveryController::class, 'confirmDelivered'])->name('delivery-tracking.confirm');
    Route::post('/delivery-tracking/orders/{order}/confirm-items', [DeliveryController::class, 'confirmItemOutcomes'])->name('delivery-tracking.confirm-items');
    Route::post('/delivery-tracking/orders/{order}/confirm-redelivery', [DeliveryController::class, 'confirmRedelivery'])->name('delivery-tracking.confirm-redelivery');
    Route::post('/delivery-tracking/orders/{order}/issue', [DeliveryController::class, 'reportIssue'])->name('delivery-tracking.issue');
    Route::post('/delivery-tracking/orders/{order}/lock', [DeliveryController::class, 'lock'])->name('delivery-tracking.lock');
    Route::resource('orders', OrderController::class);
    Route::post('/orders/{order}/items', [OrderItemController::class, 'store'])->name('order-items.store');
    Route::delete('/order-items/{item}', [OrderItemController::class, 'destroy'])->name('order-items.destroy');
    
    // ==========================================
    // KHU VỰC API / AJAX SEARCH DÙNG CHUNG CHO TOÀN BỘ HỆ THỐNG
    // ==========================================
    Route::get('/api/suppliers/search', [suppliercontroller::class, 'searchAjax'])->name('api.suppliers.search');
    Route::get('/api/purchase-items/search', [\App\Http\Controllers\PurchaseOrderController::class, 'searchItems'])->name('api.purchase-items.search');
    Route::get('/api/products/search', [ProductController::class, 'searchAjax'])->name('api.products.search');
    Route::get('/api/ppcb/search', [PpcbController::class, 'searchAjax'])->name('api.ppcb.search');
    Route::get('/api/customers/search', [CustomerController::class, 'searchAjax'])->name('api.customers.search');
    Route::get('/api/supplier-batches/search', [SupplierBatchController::class, 'searchAjax'])->name('api.supplier-batches.search');

});

require __DIR__.'/auth.php';
