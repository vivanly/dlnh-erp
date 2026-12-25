<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Department;
use App\Models\Accessory;
use App\Models\Excipient;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptItem;
use App\Models\Ingredient;
use App\Models\MaterialLot;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PackagingMaterial;
use App\Models\Product;
use App\Models\ProductBom;
use App\Models\ProductionFinishedBatch;
use App\Models\ProductionOrder;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\RawMaterial;
use App\Models\SalesOrderChangeRequest;
use App\Models\SalesOrderLabelPrint;
use App\Models\SalesOrderLotAllocation;
use App\Models\SalesOrderReturn;
use App\Models\SalesOrderReturnItem;
use App\Models\SupplierBatch;
use App\Models\Supplier;
use App\Models\SupplierReturnOrder;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NotificationBellTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $deptCode, string $position = 'Nhân Viên Văn Phòng', string $role = 'staff'): User
    {
        $department = Department::firstOrCreate(['code' => $deptCode], ['name' => $deptCode]);

        return User::factory()->create([
            'department_id' => $department->id,
            'position' => $position,
            'role' => $role,
        ]);
    }

    private function order(string $status): void
    {
        Order::create([
            'order_code' => uniqid('DH'),
            'customer_id' => Customer::create(['code' => uniqid('KH'), 'name' => 'KH', 'type' => 'Retail'])->id,
            'order_type' => 'VT',
            'province_city' => 'Hà Nội',
            'order_date' => today(),
            'delivery_date' => today()->addDay(),
            'status' => $status,
            'sales_approved_at' => now(),
        ]);
    }

    private function labels(User $user): array
    {
        return collect($this->actingAs($user)->getJson(route('notifications.summary'))->assertOk()->json('items'))
            ->pluck('label')
            ->all();
    }

    public function test_each_role_only_sees_its_own_tasks(): void
    {
        $this->order('pending_sales_approval');
        $this->order('pending_planning');
        $this->order('pending_warehouse_check');

        $this->assertContains('Đơn hàng cần duyệt', $this->labels($this->user('HCNS', 'Tổng Giám Đốc')));

        $qaUser = $this->user('QA');
        $qa = $this->labels($qaUser);
        $this->assertNotContains('Đơn hàng cần chốt lô', $qa);
        $this->assertNotContains('Đơn hàng cần duyệt', $qa);
        $this->actingAs($qaUser)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee(route('qa.production-batch-releases.index'), false)
            ->assertDontSee('Cập nhật lô cho đơn hàng');
        $qcUser = $this->user('QC');
        $this->actingAs($qcUser)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee(route('qc.production-batches.index'), false)
            ->assertDontSee(route('qa.production-batch-releases.index'), false);
        $this->actingAs($qaUser)->get('/qa/order-batches')->assertNotFound();

        $this->assertContains('Đơn hàng cần xác nhận tồn kho', $this->labels($this->user('KHO')));
        $this->assertSame([], $this->labels($this->user('KE-TOAN')));
    }

    public function test_department_directors_only_receive_board_notifications(): void
    {
        $this->order('pending_sales_approval');
        $this->order('pending_planning');

        $director = $this->user('QA', 'Giám Đốc');
        $items = collect($this->actingAs($director)->getJson(route('notifications.summary'))->assertOk()->json('items'));
        $labels = $items->pluck('label')->all();

        $this->assertContains('Đơn hàng cần duyệt', $labels);
        $this->assertNotContains('Đơn hàng cần chốt lô', $labels);
    }

    public function test_pending_order_change_notifies_only_its_assigned_sales_approver(): void
    {
        $requester = $this->user('KINH-DOANH', role: 'sales_staff');
        $approver = $this->user('KINH-DOANH', role: 'sales_staff');
        $otherApprover = $this->user('THAU', 'Giám Đốc', 'bidding_director');
        $order = Order::create([
            'order_code' => 'SO-CHANGE-NOTIFY',
            'customer_id' => Customer::create(['code' => 'CHANGE-NOTIFY-CUSTOMER', 'name' => 'Customer', 'type' => 'Retail'])->id,
            'sales_approver_id' => $approver->id,
            'order_type' => 'VT',
            'province_city' => 'Hà Nội',
            'order_date' => today(),
            'delivery_date' => today()->addDay(),
            'status' => 'pending_warehouse_check',
            'sales_approved_at' => now(),
        ]);
        $changeRequest = SalesOrderChangeRequest::create([
            'order_id' => $order->id,
            'change_code' => 'SOC-CHANGE-NOTIFY',
            'request_type' => 'adjust',
            'status' => 'pending',
            'reason' => 'Cập nhật số lượng theo xác nhận khách hàng.',
            'original_snapshot' => ['items' => []],
            'proposed_snapshot' => ['items' => []],
            'requested_by' => $requester->id,
        ]);

        $items = collect($this->actingAs($approver)->getJson(route('notifications.summary'))->assertOk()->json('items'));
        $notice = $items->firstWhere('label', "Yêu cầu điều chỉnh đơn {$order->order_code}");

        $this->assertSame(1, $notice['count']);
        $this->assertSame(route('orders.show', $order), $notice['url']);
        $this->get($notice['url'])
            ->assertOk()
            ->assertSee($changeRequest->change_code)
            ->assertSee('Phê duyệt')
            ->assertSee('Từ chối');
        $this->assertNotContains(
            "Yêu cầu điều chỉnh đơn {$order->order_code}",
            $this->labels($otherApprover),
        );
    }

    public function test_guest_cannot_read_notifications(): void
    {
        $this->getJson(route('notifications.summary'))->assertUnauthorized();
    }

    public function test_purchase_notifications_follow_delivery_and_receipt_status(): void
    {
        $warehouse = $this->user('KHO');
        $supplier = Supplier::create(['code' => 'NOTIFY-PO-SUP', 'name' => 'Notification supplier']);
        $purchaseOrder = PurchaseOrder::create([
            'po_number' => 'PO-NOTIFY',
            'supplier_id' => $supplier->id,
            'user_id' => $warehouse->id,
            'order_date' => today(),
            'status' => 'approved',
            'subtotal' => 0,
            'tax_amount' => 0,
            'grand_total' => 0,
        ]);
        $this->actingAs($warehouse);

        $items = collect($this->getJson(route('notifications.summary'))->assertOk()->json('items'));
        $this->assertSame(1, $items->firstWhere('label', 'Đơn mua chờ nhận hàng')['count']);
        $this->assertNull($items->firstWhere('label', 'Đơn mua chờ tiếp nhận kho tạm'));

        $this->post(route('warehouse.purchase-orders.mark-delivered', $purchaseOrder))->assertSessionHas('success');
        $items = collect($this->getJson(route('notifications.summary'))->assertOk()->json('items'));
        $this->assertNull($items->firstWhere('label', 'Đơn mua chờ nhận hàng'));
        $notice = $items->firstWhere('label', 'Đơn mua chờ tiếp nhận kho tạm');
        $this->assertSame(1, $notice['count']);
        $this->assertSame(route('warehouse.purchase-orders'), $notice['url']);
        $this->get($notice['url'])->assertOk()->assertSee('PO-NOTIFY');

        $purchaseOrder->update(['status' => 'completed']);
        $this->assertNotContains('Đơn mua chờ tiếp nhận kho tạm', $this->labels($warehouse));
    }

    public function test_supplier_coa_notification_links_to_the_update_workflow(): void
    {
        $qa = $this->user('QA');
        $supplier = Supplier::create(['code' => 'NOTIFY-COA-SUP', 'name' => 'COA supplier']);
        $purchaseOrder = PurchaseOrder::create([
            'po_number' => 'PO-NOTIFY-COA',
            'supplier_id' => $supplier->id,
            'user_id' => $qa->id,
            'order_date' => today(),
            'status' => 'completed',
            'subtotal' => 0,
            'tax_amount' => 0,
            'grand_total' => 0,
        ]);
        $product = Product::create(['name' => 'COA product', 'slug' => 'coa-notify', 'sku' => 'COA-NOTIFY', 'unit' => 'kg', 'classification' => 'VT']);
        $purchaseItem = PurchaseOrderItem::create([
            'purchase_order_id' => $purchaseOrder->id, 'product_id' => $product->id,
            'quantity' => 1, 'unit' => 'kg', 'unit_price' => 0, 'total_price' => 0,
        ]);
        $receipt = GoodsReceipt::create([
            'purchase_order_id' => $purchaseOrder->id, 'receipt_code' => 'GR-NOTIFY-COA',
            'receipt_date' => today(), 'receiver_id' => $qa->id, 'qc_status' => 'pending',
        ]);
        $receiptItem = GoodsReceiptItem::create([
            'goods_receipt_id' => $receipt->id, 'purchase_order_item_id' => $purchaseItem->id,
            'herb_id' => $product->id, 'ordered_quantity' => 1, 'received_quantity' => 1,
        ]);
        $batch = SupplierBatch::create([
            'goods_receipt_item_id' => $receiptItem->id, 'product_id' => $product->id,
            'batch_number' => 'COA-NOTIFY-LOT', 'initial_quantity' => 1,
            'current_quantity' => 1, 'status' => 'pending_qa',
        ]);
        $qcNotice = 'Lô NCC chờ QC kiểm nghiệm';
        $qaNotice = 'Lô NCC QC đạt chờ QA đối soát COA';

        $this->actingAs($qa);
        $items = collect($this->getJson(route('notifications.summary'))->assertOk()->json('items'));
        $this->assertNull($items->firstWhere('label', $qaNotice));
        $this->get(route('qa.coas.index'))->assertOk()->assertSee(route('goods-receipts.show', $receipt));
        $this->get(route('goods-receipts.show', $receipt))->assertOk()->assertDontSee(route('supplier-batches.review-coa', $batch));

        $batch->update([
            'coa_file' => 'coas/test.pdf',
            'mfg_date' => today(),
            'exp_date' => today()->addYear(),
            'warehouse_recorded_at' => now(),
            'warehouse_recorded_by' => $qa->id,
        ]);
        $this->assertNotContains($qaNotice, $this->labels($qa));
        $qc = $this->user('QC');
        $this->assertContains($qcNotice, $this->labels($qc));
        $batch->update([
            'qc_result' => 'passed',
            'qc_report_number' => 'QC-COA-NOTIFY',
            'qc_date' => today(),
            'qc_report_file' => 'qc-reports/coa-notify.pdf',
        ]);
        $this->assertContains($qaNotice, $this->labels($qa));
        $this->assertNotContains($qcNotice, $this->labels($qc));
        $batch->update([
            'coa_review_status' => 'verified',
            'coa_reviewed_by' => $qa->id,
            'coa_reviewed_at' => now(),
            'status' => 'active',
        ]);
        $this->assertNotContains($qaNotice, $this->labels($qa));
    }

    public function test_raw_material_issue_notification_matches_warehouse_queue_type(): void
    {
        $this->order('pending_material_issue');
        $warehouse = $this->user('KHO');
        $this->assertNotContains('Đơn DLT chờ xuất kho', $this->labels($warehouse));

        Order::where('status', 'pending_material_issue')->update(['order_type' => 'DLT']);
        $items = collect($this->actingAs($warehouse)->getJson(route('notifications.summary'))->assertOk()->json('items'));
        $this->assertSame(1, $items->firstWhere('label', 'Đơn DLT chờ xuất kho')['count']);
    }

    public function test_customer_return_report_notifies_warehouse_until_it_is_received(): void
    {
        $this->order('completed');
        $order = Order::latest('id')->firstOrFail();
        SalesOrderReturn::create([
            'order_id' => $order->id,
            'reported_at' => now(),
            'status' => 'pending_warehouse_receipt',
            'note' => 'Customer reported returned goods',
        ]);
        $warehouse = $this->user('KHO');
        $notice = collect($this->actingAs($warehouse)->getJson(route('notifications.summary'))->assertOk()->json('items'))
            ->firstWhere('label', 'Hàng khách trả chờ Kho tiếp nhận');
        $this->assertSame(1, $notice['count']);
        $this->assertSame(route('warehouse.customer-returns'), $notice['url']);

        SalesOrderReturn::query()->update(['status' => 'pending_inspection']);
        $this->assertNotContains('Hàng khách trả chờ Kho tiếp nhận', $this->labels($warehouse));
    }

    public function test_customer_return_notifications_follow_qc_rework_and_warehouse_stages(): void
    {
        $customer = Customer::create(['code' => 'RETURN-STAGE-NOTIFY', 'name' => 'Return stage customer', 'type' => 'Retail']);
        $product = Product::create(['name' => 'Return stage product', 'slug' => 'return-stage-notify', 'sku' => 'RETURN-STAGE-NOTIFY', 'unit' => 'kg', 'classification' => 'VT']);
        $order = Order::create([
            'order_code' => 'RETURN-STAGE-NOTIFY', 'customer_id' => $customer->id, 'order_type' => 'VT',
            'order_date' => today(), 'delivery_date' => today(), 'province_city' => 'HN', 'status' => 'completed',
        ]);
        $orderItem = $order->items()->create(['product_id' => $product->id, 'quantity' => 5, 'actual_quantity' => 5, 'packaging_spec' => '1', 'finished_quantity' => 5]);
        $allocation = SalesOrderLotAllocation::create(['order_item_id' => $orderItem->id, 'reserved_quantity' => 5, 'shipped_quantity' => 5, 'status' => 'shipped']);
        $return = SalesOrderReturn::create(['order_id' => $order->id, 'reported_at' => now(), 'received_at' => now(), 'status' => 'awaiting_warehouse_disposition']);
        $returnItem = SalesOrderReturnItem::create([
            'sales_order_return_id' => $return->id, 'order_item_id' => $orderItem->id,
            'sales_order_lot_allocation_id' => $allocation->id, 'quantity' => 1, 'reported_quantity' => 1,
            'status' => 'qc_passed_pending_restock',
        ]);
        $warehouse = $this->user('KHO');
        $qc = $this->user('QC');
        $planning = $this->user('KE-HOACH');
        $production = $this->user('SAN-XUAT');
        $director = $this->user('RETURN-DIRECTOR', 'Giám Đốc', 'director');

        $warehouseNotices = collect($this->actingAs($warehouse)->getJson(route('notifications.summary'))->assertOk()->json('items'));
        $this->assertSame(1, $warehouseNotices->firstWhere('label', 'Hàng trả QC Đạt / NG chờ Kho xử lý')['count']);
        $this->assertSame(route('warehouse.customer-returns'), $warehouseNotices->firstWhere('label', 'Hàng trả QC Đạt / NG chờ Kho xử lý')['url']);

        $returnItem->update(['status' => 'rework_qc_passed_pending_packaging']);
        $this->assertContains('Hàng tái sản xuất QC đạt chờ đóng gói', $this->labels($production));
        $returnItem->update(['status' => 'rework_qc_failed_pending_plan']);
        $this->assertContains('Hàng tái sản xuất QC NG chờ Kế hoạch', $this->labels($planning));
        $returnItem->update(['status' => 'rework_packaged_pending_receipt']);
        $this->assertContains('Hàng tái sản xuất chờ Kho nhập thành phẩm', $this->labels($warehouse));

        $bom = ProductBom::create([
            'product_id' => $product->id, 'version' => 1, 'output_quantity' => 1,
            'output_unit' => 'kg', 'yield_rate' => 1, 'is_active' => false, 'status' => 'pending_approval',
        ]);
        $reworkOrder = ProductionOrder::create([
            'production_code' => 'MO-RETURN-NOTIFY', 'order_id' => $order->id, 'order_item_id' => $orderItem->id,
            'product_bom_id' => $bom->id, 'product_id' => $product->id, 'planned_quantity' => 1, 'unit' => 'kg', 'yield_rate' => 1,
            'status' => 'pending_director_approval',
        ]);
        $this->assertContains('Lệnh tái sản xuất hàng trả chờ duyệt', $this->labels($director));

        $returnItem->update(['status' => 'rework', 'rework_production_order_id' => $reworkOrder->id]);
        $reworkOrder->update(['status' => 'completed']);
        $this->assertContains('Lô tái sản xuất hàng trả chờ QC', $this->labels($qc));
    }

    public function test_partial_shipment_notifications_follow_sales_confirmation_and_locking(): void
    {
        $sales = $this->user('KINH-DOANH');
        $customer = Customer::create(['code' => 'PARTIAL-SHIP-NOTIFY', 'name' => 'Partial shipment customer', 'type' => 'Retail']);
        $product = Product::create(['name' => 'Partial shipment product', 'slug' => 'partial-ship-notify', 'sku' => 'PARTIAL-SHIP-NOTIFY', 'unit' => 'kg', 'classification' => 'VT']);
        $order = Order::create([
            'order_code' => 'PARTIAL-SHIP-NOTIFY', 'customer_id' => $customer->id, 'order_type' => 'VT',
            'order_date' => today(), 'delivery_date' => today(), 'province_city' => 'HN', 'status' => 'ready_to_ship',
        ]);
        $order->items()->create(['product_id' => $product->id, 'quantity' => 5, 'actual_quantity' => 2, 'packaging_spec' => '1', 'finished_quantity' => 5]);

        $items = collect($this->actingAs($sales)->getJson(route('notifications.summary'))->assertOk()->json('items'));
        $pending = $items->firstWhere('label', 'Đơn hàng chờ xác nhận giao thành công');
        $this->assertSame(1, $pending['count']);
        $this->assertSame(route('delivery-tracking.index'), $pending['url']);

        $order->update(['delivery_confirmed_at' => now()]);
        $items = collect($this->actingAs($sales)->getJson(route('notifications.summary'))->assertOk()->json('items'));
        $tracking = $items->firstWhere('label', 'Đơn hàng đang theo dõi, chờ khóa');
        $this->assertSame(1, $tracking['count']);
        $this->assertSame(route('delivery-tracking.index', ['stage' => 'tracking']), $tracking['url']);
        $order->update(['locked_at' => now()]);
        $this->assertNotContains('Đơn hàng đang theo dõi, chờ khóa', $this->labels($sales));
    }

    public function test_dlt_and_mix_dlt_label_notifications_reach_only_authorized_printers(): void
    {
        $customer = Customer::create(['code' => 'MIX-DLT-NOTIFY-CUST', 'name' => 'Customer', 'type' => 'Retail']);
        $rawMaterial = RawMaterial::create(['name' => 'Notification herb', 'sku' => 'MIX-NOTIFY-RAW', 'slug' => 'mix-notify-raw', 'unit' => 'kg']);
        $dltOrder = Order::create([
            'order_code' => 'DLT-LABEL-NOTIFY-001',
            'customer_id' => $customer->id,
            'order_type' => 'DLT',
            'order_date' => today(),
            'delivery_date' => today()->addDays(3),
            'province_city' => 'Hà Nội',
            'status' => 'ready_to_ship',
            'sales_approved_at' => now(),
            'require_label_printing' => true,
            'material_exported_at' => now(),
        ]);
        OrderItem::create([
            'order_id' => $dltOrder->id,
            'raw_material_id' => $rawMaterial->id,
            'quantity' => 1,
            'require_label_printing' => true,
            'required_label_count' => 1,
            'material_export_status' => 'exported',
            'material_exported_at' => now(),
            'label_print_status' => 'pending',
        ]);
        $order = Order::create([
            'order_code' => 'MIX-DLT-NOTIFY-001',
            'customer_id' => $customer->id,
            'order_type' => 'MIX',
            'order_date' => today(),
            'delivery_date' => today()->addDays(3),
            'province_city' => 'Hà Nội',
            'status' => 'pending_warehouse_check',
            'sales_approved_at' => now(),
        ]);
        $item = OrderItem::create([
            'order_id' => $order->id,
            'raw_material_id' => $rawMaterial->id,
            'quantity' => 2,
            'line_type' => 'DLT',
            'require_label_printing' => true,
            'required_label_count' => 2,
            'material_export_status' => 'pending',
            'label_print_status' => 'pending',
        ]);
        $warehouse = $this->user('KHO');
        $printer = User::factory()->create(['can_print_labels' => true]);
        $sales = User::factory()->create(['role' => 'sales', 'can_print_labels' => false]);

        $warehouseNotice = collect($this->actingAs($warehouse)->getJson(route('notifications.summary'))->assertOk()->json('items'))
            ->firstWhere('label', 'Dược liệu thô đơn MIX chờ xuất kho');
        $this->assertSame(1, $warehouseNotice['count']);
        $this->assertSame(route('warehouse.material-issues'), $warehouseNotice['url']);
        $this->assertSame(1, collect($this->actingAs($printer)->getJson(route('notifications.summary'))->assertOk()->json('items'))
            ->firstWhere('label', 'Đơn DLT / dòng DLT MIX chờ in và giao nhãn')['count']);
        $this->assertNotContains('Dược liệu thô đơn MIX chờ xuất kho', $this->labels($sales));
        $this->actingAs($sales)->get(route('manual-labels.create'))->assertForbidden();
        $this->actingAs($sales)->get(route('manual-labels.pending'))->assertForbidden();
        $this->actingAs($sales)->post(route('orders.mark-label-printed', $dltOrder))->assertForbidden();
        $this->actingAs($printer)->get(route('orders.show', $dltOrder))->assertOk()
            ->assertSee(route('manual-labels.create'), false);
        $this->actingAs($printer)->get(route('manual-labels.pending'))->assertOk()
            ->assertSee('DLT-LABEL-NOTIFY-001')
            ->assertSee('Notification herb')
            ->assertSee('0 / 1 đã in')
            ->assertSee('Số lượng nhãn cần in')
            ->assertSee('In nhãn (còn 1)');

        $item->update(['material_export_status' => 'exported']);
        $this->assertNotContains('Dược liệu thô đơn MIX chờ xuất kho', $this->labels($warehouse));
        $printerNotice = collect($this->actingAs($printer)->getJson(route('notifications.summary'))->assertOk()->json('items'))
            ->firstWhere('label', 'Đơn DLT / dòng DLT MIX chờ in và giao nhãn');
        $this->assertSame(2, $printerNotice['count']);
        $this->assertSame(route('manual-labels.pending'), $printerNotice['url']);
        $this->actingAs($printer)->get(route('manual-labels.pending'))->assertOk()
            ->assertSee('DLT-LABEL-NOTIFY-001')
            ->assertSee('MIX-DLT-NOTIFY-001')
            ->assertSee('Notification herb')
            ->assertSee('In nhãn (còn 2)')
            ->assertSee('QCĐG / khối lượng nhãn')
            ->assertSee('Tiêu chuẩn chất lượng')
            ->assertSee('Bảo quản');

        $this->actingAs($printer)->post(route('orders.mark-label-printed', $dltOrder))->assertSessionHas('error');
        $dltItem = $dltOrder->items()->firstOrFail();
        $pendingPrintRoute = route('manual-labels.pending.print', [$dltOrder, $dltItem]);
        $this->actingAs($printer)->post($pendingPrintRoute, [
            'labels' => [$dltItem->id => [
                'label_type' => 'dl_n',
                'batch' => 'DLT-LOT',
                'net_weight' => '0 kg',
                'copies_count' => 1,
            ]],
        ])->assertSessionHasErrors("labels.{$dltItem->id}.net_weight");
        $dltPrintResponse = $this->actingAs($printer)->post($pendingPrintRoute, [
            'labels' => [$dltItem->id => [
                'label_type' => 'dl_n',
                'batch' => 'DLT-LOT',
                'net_weight' => '500 g',
                'copies_count' => 1,
                'standard' => 'STD-DLT',
                'storage' => 'Bảo quản nơi khô ráo',
            ]],
        ]);
        $dltPrintResponse->assertOk()->assertSee('500 G')->assertSee('STD-DLT')->assertSee('Bảo quản nơi khô ráo');
        $dltPrint = \App\Models\ManualLabelPrint::where('order_id', $dltOrder->id)->firstOrFail();
        $this->assertSame('500 G', $dltPrint->net_weight);
        $this->assertSame('STD-DLT', $dltPrint->standard);
        $this->assertSame('Bảo quản nơi khô ráo', $dltPrint->storage);
        $this->actingAs($printer)->get(route('manual-labels.pending'))->assertOk()
            ->assertSee('1 / 1 đã in')
            ->assertSee('Ghi nhận / xem bàn giao');
        $this->actingAs($printer)->post(route('manual-labels.deliver', $dltPrint), [
            'quantity' => 1,
            'received_by' => 'Kho',
        ])->assertRedirect();
        $this->assertSame(1, collect($this->actingAs($printer)->getJson(route('notifications.summary'))->assertOk()->json('items'))
            ->firstWhere('label', 'Đơn DLT / dòng DLT MIX chờ in và giao nhãn')['count']);
        $mixPrintResponse = $this->actingAs($printer)->post(route('manual-labels.pending.print', [$order, $item]), [
            'labels' => [$item->id => [
                'label_type' => 'dl_n',
                'batch' => 'MIX-LOT',
                'net_weight' => '1 kg',
                'copies_count' => 2,
                'standard' => 'STD-MIX',
                'storage' => 'Bảo quản kín',
            ]],
        ]);
        $mixPrintResponse->assertOk();
        $mixPrint = \App\Models\ManualLabelPrint::where('order_id', $order->id)->firstOrFail();
        $this->actingAs($printer)->post(route('manual-labels.deliver', $mixPrint), [
            'quantity' => 2,
            'received_by' => 'Kho',
        ])->assertRedirect();
        $this->assertNotContains('Đơn DLT / dòng DLT MIX chờ in và giao nhãn', $this->labels($printer));
    }

    public function test_orders_waiting_for_labels_do_not_create_legacy_notifications(): void
    {
        $customer = Customer::create(['code' => 'LABEL-NOTIFY-CUST', 'name' => 'Label Notify Customer', 'type' => 'Retail']);
        $product = Product::create([
            'name' => 'Label notification herb',
            'slug' => 'label-notification-herb',
            'sku' => 'LABEL-NOTIFY-1',
            'unit' => 'kg',
            'classification' => 'VT',
        ]);
        $batch = SupplierBatch::create([
            'goods_receipt_item_id' => 1,
            'product_id' => $product->id,
            'batch_number' => 'LABEL-NOTIFY-LOT-1',
            'initial_quantity' => 2,
            'current_quantity' => 2,
            'mfg_date' => today()->subMonth(),
            'exp_date' => today()->addYear(),
            'status' => 'active',
        ]);
        $order = Order::create([
            'order_code' => 'SO-LABEL-NOTIFY-001',
            'customer_id' => $customer->id,
            'order_type' => 'VT',
            'order_date' => today(),
            'delivery_date' => today()->addDays(3),
            'province_city' => 'Hà Nội',
            'status' => 'ready_to_ship',
            'qa_confirmed_at' => now(),
        ]);
        $item = OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'quantity' => 2,
            'packaging_spec' => '1',
            'finished_quantity' => 2,
        ]);
        $allocation = SalesOrderLotAllocation::create([
            'order_item_id' => $item->id,
            'supplier_batch_id' => $batch->id,
            'reserved_quantity' => 1,
            'status' => 'reserved',
        ]);

        $authorizedUser = User::factory()->create(['can_print_labels' => true]);
        $unauthorizedUser = User::factory()->create(['can_print_labels' => false]);

        $authorizedItems = collect($this->actingAs($authorizedUser)->getJson(route('notifications.summary'))->assertOk()->json('items'));
        $this->assertNotContains('Đơn hàng cần in nhãn', $authorizedItems->pluck('label')->all());

        $unauthorizedItems = collect($this->actingAs($unauthorizedUser)->getJson(route('notifications.summary'))->assertOk()->json('items'));
        $this->assertNotContains('Đơn hàng cần in nhãn', $unauthorizedItems->pluck('label')->all());

        SalesOrderLabelPrint::create([
            'order_item_id' => $item->id,
            'sales_order_lot_allocation_id' => $allocation->id,
            'copies_count' => 2,
            'printed_by' => $authorizedUser->id,
        ]);
        $authorizedItems = collect($this->actingAs($authorizedUser)->getJson(route('notifications.summary'))->assertOk()->json('items'));
        $this->assertNotContains('Đơn hàng cần in nhãn', $authorizedItems->pluck('label')->all());

        $finishedBatch = ProductionFinishedBatch::create([
            'product_id' => $product->id,
            'batch_number' => 'LABEL-NOTIFY-LOT-2',
            'planned_quantity' => 1,
            'initial_quantity' => 1,
            'current_quantity' => 1,
            'unit' => 'kg',
            'status' => 'pending_sensory_inspection',
            'exp_date' => today()->addYear(),
        ]);
        $secondAllocation = SalesOrderLotAllocation::create([
            'order_item_id' => $item->id,
            'production_finished_batch_id' => $finishedBatch->id,
            'reserved_quantity' => 1,
            'status' => 'reserved',
        ]);

        $this->assertNotContains('Đơn hàng cần in nhãn', $this->labels($authorizedUser));
        $finishedBatch->update(['exp_date' => today()->subDay()]);
        $this->assertNotContains('Đơn hàng cần in nhãn', $this->labels($authorizedUser));
        $finishedBatch->update(['exp_date' => today()->addYear(), 'status' => 'rejected']);
        $this->assertNotContains('Đơn hàng cần in nhãn', $this->labels($authorizedUser));
        $finishedBatch->update(['status' => 'pending_qa']);
        $this->assertNotContains('Đơn hàng cần in nhãn', $this->labels($authorizedUser));

        SalesOrderLabelPrint::create([
            'order_item_id' => $item->id,
            'sales_order_lot_allocation_id' => $secondAllocation->id,
            'copies_count' => 1,
            'printed_by' => $authorizedUser->id,
        ]);
        $this->assertNotContains('Đơn hàng cần in nhãn', $this->labels($authorizedUser));
    }

    public function test_production_lot_notifications_match_available_work_at_each_stage(): void
    {
        $qaUser = $this->user('QA');
        $warehouseUser = $this->user('KHO');
        $qcUser = $this->user('QC');
        $product = Product::create([
            'name' => 'Notification finished product',
            'slug' => 'notification-finished-product',
            'sku' => 'NOTIFY-FIN',
            'unit' => 'kg',
            'classification' => 'VT',
        ]);
        $productionOrder = ProductionOrder::create([
            'production_code' => 'MO-NOTIFY-1',
            'product_id' => $product->id,
            'planned_quantity' => 20,
            'actual_quantity' => 20,
            'pending_finished_quantity' => 20,
            'unit' => 'kg',
            'yield_rate' => 1,
            'status' => 'completed',
        ]);
        $batch = ProductionFinishedBatch::create([
            'product_id' => $product->id,
            'batch_number' => 'NOTIFY-LOT-1',
            'planned_quantity' => 20,
            'initial_quantity' => 20,
            'current_quantity' => 0,
            'pending_warehouse_quantity' => 20,
            'unit' => 'kg',
            'status' => 'pending_qa',
        ]);

        $qaResponse = $this->actingAs($qaUser)->getJson(route('notifications.summary'))->assertOk();
        $this->assertContains('Lệnh sản xuất hoàn tất chờ phân bổ lô', collect($qaResponse->json('items'))->pluck('label')->all());
        $this->assertSame(route('qa.internal-lots.create'), collect($qaResponse->json('items'))->firstWhere('label', 'Lệnh sản xuất hoàn tất chờ phân bổ lô')['url']);
        $this->get(route('qa.internal-lots.create'))->assertOk()->assertSee('MO-NOTIFY-1');
        $productionOrder->update(['pending_finished_quantity' => 0]);
        $qaResponse = $this->actingAs($qaUser)->getJson(route('notifications.summary'))->assertOk();
        $this->assertNotContains('Lệnh sản xuất hoàn tất chờ phân bổ lô', collect($qaResponse->json('items'))->pluck('label')->all());

        $warehouseResponse = $this->actingAs($warehouseUser)->getJson(route('notifications.summary'))->assertOk();
        $this->assertContains('Lô thành phẩm chờ Kho nhập', collect($warehouseResponse->json('items'))->pluck('label')->all());

        $batch->update([
            'status' => 'active',
            'warehouse_received_at' => now(),
            'pending_warehouse_quantity' => 5,
        ]);
        $qcResponse = $this->actingAs($qcUser)->getJson(route('notifications.summary'))->assertOk();
        $this->assertContains('Lô thành phẩm chờ QC ghi nhận PKN / duyệt phiếu', collect($qcResponse->json('items'))->pluck('label')->all());

        $batch->update(['pending_warehouse_quantity' => 0]);
        $qcResponse = $this->actingAs($qcUser)->getJson(route('notifications.summary'))->assertOk();
        $this->assertContains('Lô thành phẩm chờ QC ghi nhận PKN / duyệt phiếu', collect($qcResponse->json('items'))->pluck('label')->all());

        $this->assertSame(0.0, (float) $productionOrder->fresh()->pending_finished_quantity);
    }

    public function test_production_notifications_follow_batch_assignment_issue_and_warehouse_confirmation(): void
    {
        $qa = $this->user('QA');
        $warehouse = $this->user('KHO');
        $production = $this->user('SAN-XUAT');
        $product = Product::create(['name' => 'Flow herb', 'slug' => 'notify-flow-herb', 'sku' => 'NOTIFY-FLOW', 'unit' => 'kg', 'classification' => 'VT']);
        $order = ProductionOrder::create([
            'production_code' => 'MO-NOTIFY-FLOW',
            'product_id' => $product->id,
            'planned_quantity' => 10,
            'unit' => 'kg',
            'yield_rate' => 1,
            'status' => 'released',
        ]);
        $qaItems = collect($this->actingAs($qa)->getJson(route('notifications.summary'))->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')->json('items'));
        $notice = $qaItems->firstWhere('label', 'Lệnh sản xuất chờ QA gán số lô');
        $this->assertSame(1, $notice['count']);
        $this->assertSame(route('qa.production-batch-assignments.index'), $notice['url']);
        $this->assertSame(array_sum($qaItems->pluck('count')->all()), $this->getJson(route('notifications.summary'))->json('total'));
        $this->get($notice['url'])->assertOk()->assertSee('MO-NOTIFY-FLOW');
        $this->assertNotContains('Lệnh sản xuất chờ Kho xuất nguyên liệu', $this->labels($warehouse));

        $this->actingAs($qa)->post(route('production-orders.assign-batch-number', $order), ['batch_number' => 'NOTIFY-FLOW-BATCH'])->assertSessionHas('success');
        $batch = ProductionFinishedBatch::where('production_order_id', $order->id)->sole();
        $this->assertNotContains('Lệnh sản xuất chờ QA gán số lô', $this->labels($qa));
        $items = collect($this->actingAs($warehouse)->getJson(route('notifications.summary'))->assertOk()->json('items'));
        $notice = $items->firstWhere('label', 'Lệnh sản xuất chờ Kho xuất nguyên liệu');
        $this->assertSame(1, $notice['count']);
        $this->assertSame(route('warehouse.production-issues'), $notice['url']);
        $this->get($notice['url'])->assertOk()->assertSee('MO-NOTIFY-FLOW')->assertSee('Xuất nguyên liệu');

        $order->update(['status' => 'materials_issued']);
        $this->assertNotContains('Lệnh sản xuất chờ Kho xuất nguyên liệu', $this->labels($warehouse));
        $this->assertContains('Lệnh sản xuất cần xác nhận bắt đầu', $this->labels($production));
        $order->update(['status' => 'production_started']);
        $productionItems = collect($this->actingAs($production)->getJson(route('notifications.summary'))->assertOk()->json('items'));
        $reportNotice = $productionItems->firstWhere('label', 'Lệnh sản xuất cần báo sản lượng');
        $this->assertSame(route('production.output-reports.index'), $reportNotice['url']);
        $this->get($reportNotice['url'])->assertOk()->assertSee('MO-NOTIFY-FLOW');

        $order->update(['status' => 'production_reported', 'actual_quantity' => 10]);
        $batch->update(['status' => 'pending_qa', 'initial_quantity' => 10, 'pending_warehouse_quantity' => 10]);
        $material = $order->materials()->create([
            'product_id' => $product->id,
            'required_quantity' => 2,
            'issued_quantity' => 2,
            'unit' => 'kg',
        ]);
        $material->lots()->create([
            'batch_number' => 'NOTIFY-RETURN-LOT',
            'allocated_quantity' => 2,
            'issued_quantity' => 2,
            'reported_returned_quantity' => 1,
        ]);
        $items = collect($this->actingAs($warehouse)->getJson(route('notifications.summary'))->assertOk()->json('items'));
        $notice = $items->firstWhere('label', 'Lệnh sản xuất cần lập phiếu nhập nguyên liệu trả');
        $this->assertSame(route('warehouse.production-issues'), $notice['url']);
        $this->get($notice['url'])->assertOk()->assertSee('MO-NOTIFY-FLOW')->assertSee('Lập phiếu nhập nguyên liệu trả');
        $this->assertNull($items->firstWhere('label', 'Lô thành phẩm chờ Kho nhập'));

        $order->update(['status' => 'completed']);
        $items = collect($this->actingAs($warehouse)->getJson(route('notifications.summary'))->assertOk()->json('items'));
        $this->assertNull($items->firstWhere('label', 'Lệnh sản xuất cần lập phiếu nhập nguyên liệu trả'));
        $notice = $items->firstWhere('label', 'Lô thành phẩm chờ Kho nhập');
        $this->assertSame(1, $notice['count']);
        $this->assertSame(route('warehouse.production-batches'), $notice['url']);
        $this->get($notice['url'])->assertOk()->assertSee('NOTIFY-FLOW-BATCH');

        $batch->update(['status' => 'active', 'warehouse_received_at' => now(), 'pending_warehouse_quantity' => 5]);
        $qc = $this->user('QC');
        $items = collect($this->actingAs($qc)->getJson(route('notifications.summary'))->assertOk()->json('items'));
        $notice = $items->firstWhere('label', 'Lô thành phẩm chờ QC ghi nhận PKN / duyệt phiếu');
        $this->assertSame(1, $notice['count']);
        $this->assertSame(route('qc.production-batches.index'), $notice['url']);
        $this->get($notice['url'])->assertOk()->assertSee('NOTIFY-FLOW-BATCH');
        $batch->update(['qc_result' => 'passed', 'qc_test_report_file' => 'reports/passed.pdf']);
        $this->assertContains('Lô thành phẩm chờ QC ghi nhận PKN / duyệt phiếu', $this->labels($qc));
        $batch->update(['qc_approved_at' => now()]);
        $this->assertNotContains('Lô thành phẩm chờ QC ghi nhận PKN / duyệt phiếu', $this->labels($qc));
        $qa = $this->user('QA');
        $qaItems = collect($this->actingAs($qa)->getJson(route('notifications.summary'))->assertOk()->json('items'));
        $qaNotice = $qaItems->firstWhere('label', 'Lô thành phẩm chờ QA ban hành');
        $this->assertSame(1, $qaNotice['count']);
        $this->assertSame(route('qa.production-batch-releases.index'), $qaNotice['url']);
        $this->get($qaNotice['url'])->assertOk()->assertSee('NOTIFY-FLOW-BATCH');
        $batch->update(['qa_approved_at' => now()]);
        $this->assertNotContains('Lô thành phẩm chờ QA ban hành', $this->labels($qa));
    }

    public function test_qc_notifications_cover_each_non_raw_material_type_separately(): void
    {
        $qc = $this->user('QC');
        $supplier = Supplier::create(['name' => 'QC materials supplier', 'code' => 'QC-MATERIALS']);
        $purchaseOrder = PurchaseOrder::create([
            'po_number' => 'PO-QC-MATERIALS',
            'supplier_id' => $supplier->id,
            'order_date' => today(),
            'status' => 'delivered',
            'user_id' => $qc->id,
        ]);
        $catalog = [
            'ingredient' => Ingredient::create(['sku' => 'QC-ING', 'name' => 'Nguyên liệu QC', 'slug' => 'qc-ing', 'unit' => 'Kg']),
            'accessory' => Accessory::create(['sku' => 'QC-ACC', 'name' => 'Phụ liệu QC', 'slug' => 'qc-acc', 'unit' => 'Kg']),
            'excipient' => Excipient::create(['sku' => 'QC-EXC', 'name' => 'Tá dược QC', 'slug' => 'qc-exc', 'unit' => 'Kg']),
            'packaging' => PackagingMaterial::create(['sku' => 'QC-PKG', 'name' => 'Bao bì QC', 'slug' => 'qc-pkg', 'unit' => 'Cái']),
        ];

        foreach ($catalog as $type => $item) {
            $purchaseItem = $purchaseOrder->items()->create([
                'material_type' => $type,
                'material_id' => $item->id,
                'quantity' => 1,
                'unit' => $item->unit,
                'unit_price' => 1,
                'total_price' => 1,
            ]);
            MaterialLot::create([
                'purchase_order_item_id' => $purchaseItem->id,
                'material_type' => $type,
                'material_id' => $item->id,
                'quantity' => 1,
                'unit' => $item->unit,
                'coa_file' => 'material-coas/' . $type . '.pdf',
                'status' => 'pending_sensory_inspection',
            ]);
        }

        $items = collect($this->actingAs($qc)->getJson(route('notifications.summary'))->assertOk()->json('items'));
        foreach ([
            'ingredient' => 'Nguyên liệu chờ QC cảm quan',
            'accessory' => 'Phụ liệu chờ QC cảm quan',
            'excipient' => 'Tá dược chờ QC cảm quan',
            'packaging' => 'Bao bì chờ QC cảm quan',
        ] as $type => $label) {
            $notice = $items->firstWhere('label', $label);
            $this->assertSame(1, $notice['count']);
            $this->assertSame(route('qc.material-lots.index', ['type' => $type]), $notice['url']);
        }
    }

    public function test_warehouse_notifications_distinguish_packing_from_confirming_shipment(): void
    {
        $warehouse = $this->user('KHO');
        $production = $this->user('SAN-XUAT');
        $customer = Customer::create(['code' => 'SHIP-NOTIFY', 'name' => 'Shipment customer', 'type' => 'Retail']);
        $order = Order::create([
            'order_code' => 'SHIP-NOTIFY-ORDER',
            'customer_id' => $customer->id,
            'order_type' => 'VT',
            'order_date' => today(),
            'delivery_date' => today(),
            'province_city' => 'Hà Nội',
            'status' => 'ready_to_ship',
            'qa_confirmed_at' => now(),
        ]);
        $items = collect($this->actingAs($warehouse)->getJson(route('notifications.summary'))->assertOk()->json('items'));
        $this->assertNull($items->firstWhere('label', 'Đơn hàng chờ Kho đóng hàng'));
        $this->assertNull($items->firstWhere('label', 'Đơn hàng chờ Kho xác nhận gửi'));
        $this->assertContains('Đơn hàng chờ Sản xuất đóng hàng theo đơn', $this->labels($production));

        $order->update(['production_packaged_at' => now()]);
        $items = collect($this->actingAs($warehouse)->getJson(route('notifications.summary'))->assertOk()->json('items'));
        $this->assertNull($items->firstWhere('label', 'Đơn hàng chờ Kho đóng hàng'));
        $this->assertNull($items->firstWhere('label', 'Đơn hàng chờ Kho xác nhận gửi'));
        $order->deliveryAssignments()->create([
            'vehicle_plate' => '29C-12345', 'driver_name' => 'Tài xế',
            'scheduled_date' => today(), 'assigned_by' => $warehouse->id,
        ]);
        $items = collect($this->actingAs($warehouse)->getJson(route('notifications.summary'))->assertOk()->json('items'));
        $notice = $items->firstWhere('label', 'Đơn hàng chờ Kho xác nhận gửi');
        $this->assertSame(1, $notice['count']);
        $this->assertSame(route('warehouse.sales-orders'), $notice['url']);
        $this->get($notice['url'])->assertOk()->assertSee('SHIP-NOTIFY-ORDER');
        $order->update(['status' => 'completed', 'warehouse_confirmed_at' => now()]);
        $this->assertNotContains('Đơn hàng chờ Kho xác nhận gửi', $this->labels($warehouse));
    }

    public function test_planning_and_warehouse_are_notified_only_when_their_step_is_ready(): void
    {
        $planning = $this->user('KE-HOACH');
        $warehouse = $this->user('KHO');
        $customer = Customer::create(['code' => 'VEHICLE-NOTICE', 'name' => 'Notice', 'type' => 'Retail']);
        $order = Order::create([
            'order_code' => 'VEHICLE-NOTICE', 'customer_id' => $customer->id, 'order_type' => 'VT',
            'order_date' => today(), 'delivery_date' => today(), 'province_city' => 'HN',
            'status' => 'ready_to_ship', 'qa_confirmed_at' => now(),
        ]);
        $label = 'Đơn hàng chờ phân bổ xe giao hàng';
        $this->assertNotContains($label, $this->labels($planning));
        $order->update(['production_packaged_at' => now()]);
        $this->assertContains($label, $this->labels($planning));
        $this->assertNotContains('Đơn hàng chờ Kho xác nhận gửi', $this->labels($warehouse));
        $order->deliveryAssignments()->create([
            'vehicle_plate' => '29C-12345', 'driver_name' => 'Tài xế',
            'scheduled_date' => today(), 'assigned_by' => $planning->id,
        ]);
        $this->assertNotContains($label, $this->labels($planning));
        $this->assertContains('Đơn hàng chờ Kho xác nhận gửi', $this->labels($warehouse));
    }

    public function test_temporary_storage_and_supplier_return_notifications_follow_warehouse_workflow(): void
    {
        $warehouse = $this->user('KHO');
        $other = $this->user('KE-TOAN');
        $supplier = Supplier::create(['code' => 'NOTICE-SUP', 'name' => 'Notice Supplier']);
        $purchaseOrder = PurchaseOrder::create([
            'po_number' => 'PO-TEMP-NOTICE', 'supplier_id' => $supplier->id,
            'user_id' => $warehouse->id, 'order_date' => today(), 'status' => 'completed',
        ]);
        $raw = RawMaterial::create(['sku' => 'NOTICE-RAW', 'name' => 'Notice Raw', 'slug' => 'notice-raw', 'unit' => 'kg']);
        $ingredient = Ingredient::create(['sku' => 'NOTICE-ING', 'name' => 'Notice Ingredient', 'slug' => 'notice-ingredient', 'unit' => 'kg']);
        $lots = collect(['raw_material' => $raw, 'ingredient' => $ingredient])->map(function ($material, $type) use ($purchaseOrder) {
            $item = $purchaseOrder->items()->create([
                'material_type' => $type, 'material_id' => $material->id,
                'quantity' => 1, 'unit' => 'kg', 'unit_price' => 1, 'total_price' => 1,
            ]);

            return MaterialLot::create([
                'purchase_order_item_id' => $item->id, 'material_type' => $type,
                'material_id' => $material->id, 'quantity' => 1, 'unit' => 'kg', 'status' => 'temporary_stored',
            ]);
        });
        $return = SupplierReturnOrder::create([
            'return_code' => 'RTN-NOTICE', 'supplier_id' => $supplier->id,
            'purchase_order_id' => $purchaseOrder->id, 'material_type' => 'raw_material',
            'material_id' => $raw->id, 'purchase_order_item_id' => $lots['raw_material']->purchase_order_item_id,
            'material_lot_id' => $lots['raw_material']->id, 'quantity' => 1, 'unit' => 'kg',
            'reason' => 'Không đạt', 'status' => 'pending_dispatch', 'resolution' => 'close', 'created_by' => $warehouse->id,
        ]);

        $items = collect($this->actingAs($warehouse)->getJson(route('notifications.summary'))->assertOk()->json('items'));
        $temporary = $items->firstWhere('label', 'Lô vật tư trong kho tạm chờ chuyển kiểm tra');
        $this->assertSame(2, $temporary['count']);
        $this->assertSame(route('material-lots.temporary-storage'), $temporary['url']);
        $this->get($temporary['url'])->assertOk()->assertSee('Notice Raw')->assertSee('Notice Ingredient');
        $this->get(route('material-lots.temporary-storage', ['search' => 'NOTICE-RAW']))
            ->assertOk()->assertSee('Notice Raw')->assertDontSee('Notice Ingredient');
        $this->get(route('material-lots.temporary-storage', ['search' => 'Notice Ingredient']))
            ->assertOk()->assertSee('NOTICE-ING')->assertDontSee('NOTICE-RAW');
        $this->get(route('material-lots.temporary-storage', ['search' => 'Notice Supplier']))
            ->assertOk()->assertSee('NOTICE-RAW')->assertSee('NOTICE-ING');
        $this->get(route('material-lots.temporary-storage', ['type' => 'ingredient', 'search' => 'Notice Supplier']))
            ->assertOk()->assertSee('NOTICE-ING')->assertDontSee('NOTICE-RAW');

        $notice = $items->firstWhere('label', 'Phiếu trả nhà cung cấp chờ giao');
        $this->assertSame(1, $notice['count']);
        $this->assertSame(route('supplier-returns.index'), $notice['url']);
        $this->get($notice['url'])->assertOk()->assertSee('RTN-NOTICE');
        $this->assertNotContains('Lô vật tư trong kho tạm chờ chuyển kiểm tra', $this->labels($other));
        $this->assertNotContains('Phiếu trả nhà cung cấp chờ giao', $this->labels($other));

        $this->actingAs($warehouse)->post(route('material-lots.move-from-temporary', $lots['raw_material']))->assertSessionHas('success');
        $this->assertSame('pending_sensory_inspection', $lots['raw_material']->fresh()->status);
        $items = collect($this->getJson(route('notifications.summary'))->assertOk()->json('items'));
        $this->assertSame(1, $items->firstWhere('label', 'Lô vật tư trong kho tạm chờ chuyển kiểm tra')['count']);
        $this->post(route('material-lots.move-from-temporary', $lots['ingredient']))->assertSessionHas('success');
        $this->assertSame('pending_sensory_inspection', $lots['ingredient']->fresh()->status);
        $this->post(route('supplier-returns.dispatch', $return))->assertSessionHas('success');
        $this->assertSame('dispatched', $return->fresh()->status);
        $this->assertNotContains('Lô vật tư trong kho tạm chờ chuyển kiểm tra', $this->labels($warehouse));
        $this->assertNotContains('Phiếu trả nhà cung cấp chờ giao', $this->labels($warehouse));
    }

    public function test_sales_order_packing_notifications_belong_to_production(): void
    {
        $warehouse = $this->user('KHO');
        $productionUser = $this->user('SAN-XUAT');
        $customer = Customer::create(['code' => 'NOTICE-PACK-CUSTOMER', 'name' => 'Packing customer', 'type' => 'Retail']);
        $product = Product::create(['name' => 'Packing product', 'slug' => 'notice-packing', 'sku' => 'NOTICE-PACK', 'unit' => 'kg', 'classification' => 'VT']);
        $order = Order::create([
            'order_code' => 'NOTICE-PACK-ORDER', 'customer_id' => $customer->id, 'order_type' => 'VT',
            'order_date' => today(), 'delivery_date' => today(), 'province_city' => 'Hà Nội',
            'status' => 'ready_to_ship', 'qa_confirmed_at' => now(),
        ]);
        $item = OrderItem::create([
            'order_id' => $order->id, 'product_id' => $product->id,
            'quantity' => 2, 'packaging_spec' => '1', 'finished_quantity' => 2,
        ]);
        $supplierBatch = SupplierBatch::create([
            'goods_receipt_item_id' => 1, 'product_id' => $product->id, 'batch_number' => 'NOTICE-SUP-BATCH',
            'initial_quantity' => 1, 'current_quantity' => 1, 'status' => 'active', 'exp_date' => today()->addYear(),
        ]);
        SalesOrderLotAllocation::create([
            'order_item_id' => $item->id, 'supplier_batch_id' => $supplierBatch->id,
            'reserved_quantity' => 1, 'status' => 'reserved',
        ]);

        $items = collect($this->actingAs($warehouse)->getJson(route('notifications.summary'))->assertOk()->json('items'));
        $this->assertNull($items->firstWhere('label', 'Đơn hàng chờ Kho đóng hàng'));
        $this->actingAs($warehouse)->get(route('warehouse.sales-orders'))->assertOk()
            ->assertSee('Chờ Sản xuất đóng hàng')
            ->assertDontSee('Đóng hàng</a>');
        $this->assertContains('Đơn hàng chờ Sản xuất đóng hàng theo đơn', $this->labels($productionUser));
        $this->actingAs($productionUser)->get(route('production.sales-orders.packing'))
            ->assertOk()->assertSee('NOTICE-PACK-ORDER');
        $order->update(['production_packaged_at' => now()]);
        $this->assertNotContains('Đơn hàng chờ Kho đóng hàng', $this->labels($warehouse));
        $order->update(['production_packaged_at' => null]);

        $production = ProductionOrder::create([
            'production_code' => 'NOTICE-PRODUCTION', 'product_id' => $product->id,
            'planned_quantity' => 1, 'unit' => 'kg', 'yield_rate' => 1, 'status' => 'materials_issued',
        ]);
        $batch = ProductionFinishedBatch::create([
            'production_order_id' => $production->id, 'product_id' => $product->id, 'batch_number' => 'NOTICE-FINISHED',
            'planned_quantity' => 1, 'initial_quantity' => 1, 'current_quantity' => 1,
            'unit' => 'kg', 'status' => 'pending_qa', 'exp_date' => today()->addYear(),
        ]);
        SalesOrderLotAllocation::create([
            'order_item_id' => $item->id, 'production_finished_batch_id' => $batch->id,
            'reserved_quantity' => 1, 'status' => 'reserved',
        ]);
        $this->assertContains('Đơn hàng chờ Sản xuất đóng hàng theo đơn', $this->labels($productionUser));
        $this->actingAs($warehouse)->get(route('warehouse.sales-orders'))->assertOk()
            ->assertSee('Chờ Sản xuất đóng hàng')
            ->assertDontSee('Đóng hàng</a>');
    }

    public function test_independent_lot_with_receipt_capacity_is_included_in_warehouse_notifications(): void
    {
        $warehouse = $this->user('KHO');
        $product = Product::create(['name' => 'Independent lot', 'slug' => 'independent-notice', 'sku' => 'INDEPENDENT-NOTICE', 'unit' => 'kg', 'classification' => 'VT']);
        $batch = ProductionFinishedBatch::create([
            'product_id' => $product->id,
            'batch_number' => 'INDEPENDENT-NOTIFY',
            'planned_quantity' => 10,
            'initial_quantity' => 0,
            'current_quantity' => 0,
            'pending_warehouse_quantity' => 0,
            'unit' => 'kg',
            'status' => 'pending_qa',
        ]);
        $items = collect($this->actingAs($warehouse)->getJson(route('notifications.summary'))->assertOk()->json('items'));
        $notice = $items->firstWhere('label', 'Lô thành phẩm chờ Kho nhập');
        $this->assertSame(1, $notice['count']);
        $this->get($notice['url'])->assertOk()->assertSee('INDEPENDENT-NOTIFY');
        $batch->update(['status' => 'closed']);
        $this->assertNotContains('Lô thành phẩm chờ Kho nhập', $this->labels($warehouse));
    }
}
