<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Department;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\RawMaterial;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MixOrderWorkflowIntegrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withMiddleware(\Illuminate\Session\Middleware\StartSession::class);
    }

    private function orderPayload(array $items): array
    {
        $department = Department::firstOrCreate(['code' => 'KINH-DOANH'], ['name' => 'Kinh doanh']);
        $approver = User::factory()->create(['department_id' => $department->id, 'position' => 'Giám Đốc']);
        $customer = Customer::create(['name' => 'Customer', 'code' => 'TEST-CUSTOMER', 'type' => 'Retail', 'is_active' => true]);
        $this->actingAs(User::factory()->create(['role' => 'it']));

        return [
            'order_code' => 'MIX'.today()->format('ym').'0001',
            'order_type' => 'MIX',
            'customer_id' => $customer->id,
            'sales_approver_id' => $approver->id,
            'order_date' => today()->toDateString(),
            'delivery_date' => today()->addDay()->toDateString(),
            'province_city' => 'Hà Nội',
            'items' => $items,
        ];
    }

    public function test_mix_creation_checks_product_classification_and_clears_dlt_ppcb(): void
    {
        $raw = RawMaterial::create(['name' => 'Raw', 'sku' => 'RAW', 'slug' => 'raw', 'unit' => 'kg']);
        $product = Product::create(['name' => 'Traditional', 'sku' => 'TRAD', 'slug' => 'trad', 'unit' => 'kg', 'classification' => 'VTCT']);
        $ppcb = \App\Models\Ppcb::create(['ma' => 'PKG', 'ten_ppcb' => 'Package']);
        $payload = $this->orderPayload([
            ['line_type' => 'DLT', 'item_id' => $raw->id, 'quantity' => 1, 'ppcb_id' => $ppcb->id, 'require_label_printing' => true],
            ['line_type' => 'VTCT', 'item_id' => $product->id, 'quantity' => 2, 'ppcb_id' => $ppcb->id, 'require_label_printing' => true],
        ]);

        $this->post(route('orders.store'), $payload)->assertSessionHasNoErrors()->assertRedirect(route('orders.index'));
        $order = Order::with('items')->where('order_code', $payload['order_code'])->firstOrFail();
        $this->assertNull($order->items[0]->ppcb_id);
        $this->assertTrue($order->items[0]->require_label_printing);
        $this->assertSame($ppcb->id, $order->items[1]->ppcb_id);
        $this->assertFalse($order->items[1]->require_label_printing);
        $this->assertFalse($order->isMixOrderComplete());
    }

    public function test_mix_rejects_product_with_wrong_classification(): void
    {
        $product = Product::create(['name' => 'Traditional', 'sku' => 'TRAD', 'slug' => 'trad', 'unit' => 'kg', 'classification' => 'VTCT']);
        $payload = $this->orderPayload([['line_type' => 'DLSC', 'item_id' => $product->id, 'quantity' => 1]]);

        $this->post(route('orders.store'), $payload)->assertSessionHasErrors('items.0.item_id');
        $this->assertDatabaseCount('orders', 0);
    }

    public function test_mix_draft_edit_preserves_line_types_and_rejects_mismatched_products(): void
    {
        $raw = RawMaterial::create(['name' => 'Raw', 'sku' => 'RAW', 'slug' => 'raw', 'unit' => 'kg']);
        $product = Product::create(['name' => 'Traditional', 'sku' => 'TRAD', 'slug' => 'trad', 'unit' => 'kg', 'classification' => 'VTCT']);
        $ppcb = \App\Models\Ppcb::create(['ma' => 'PKG', 'ten_ppcb' => 'Package']);
        $payload = $this->orderPayload([
            ['line_type' => 'DLT', 'item_id' => $raw->id, 'quantity' => 1, 'require_label_printing' => true],
        ]);
        $this->post(route('orders.store'), $payload)->assertSessionHasNoErrors();
        $order = Order::with('items')->where('order_code', $payload['order_code'])->firstOrFail();
        $item = $order->items->first();

        $this->get(route('orders.edit', $order))->assertOk()->assertSee('Raw')->assertSee('In nhãn');
        $payload['items'] = [
            ['id' => $item->id, 'line_type' => 'DLT', 'item_id' => $raw->id, 'quantity' => 2, 'ppcb_id' => $ppcb->id],
            ['line_type' => 'VTCT', 'item_id' => $product->id, 'quantity' => 3, 'ppcb_id' => $ppcb->id],
        ];
        $this->put(route('orders.update', $order), $payload)
            ->assertSessionHasNoErrors()->assertRedirect(route('orders.show', $order));

        $this->assertDatabaseHas('order_items', [
            'id' => $item->id, 'order_id' => $order->id, 'line_type' => 'DLT',
            'raw_material_id' => $raw->id, 'quantity' => 2, 'require_label_printing' => false, 'ppcb_id' => null,
        ]);
        $this->assertDatabaseHas('order_items', ['order_id' => $order->id, 'line_type' => 'VTCT', 'product_id' => $product->id, 'ppcb_id' => $ppcb->id]);
        $payload['items'][1]['line_type'] = 'DLSC';
        $this->put(route('orders.update', $order), $payload)->assertSessionHasErrors('items.1.item_id');
        $this->assertDatabaseHas('order_items', ['order_id' => $order->id, 'line_type' => 'VTCT', 'product_id' => $product->id]);
        $this->assertSame('MIX', $order->fresh()->order_type);
    }

    public function test_sales_cannot_edit_pending_mix_order_but_can_edit_a_rejected_mix_order(): void
    {
        $raw = RawMaterial::create(['name' => 'Raw pending', 'sku' => 'RAW-PENDING', 'slug' => 'raw-pending', 'unit' => 'kg']);
        $payload = $this->orderPayload([
            ['line_type' => 'DLT', 'item_id' => $raw->id, 'quantity' => 1],
        ]);
        $this->post(route('orders.store'), $payload)->assertSessionHasNoErrors();
        $order = Order::with('items')->where('order_code', $payload['order_code'])->firstOrFail();
        $order->update(['status' => 'pending_sales_approval']);
        $sales = User::factory()->create(['role' => 'sales']);
        $this->actingAs($sales)->get(route('orders.show', $order))->assertOk()->assertDontSee(route('orders.edit', $order));
        $this->actingAs($sales)->get(route('orders.edit', $order))->assertForbidden();

        $payload['items'] = [[
            'id' => $order->items->sole()->id,
            'line_type' => 'DLT',
            'item_id' => $raw->id,
            'quantity' => 3,
        ]];
        $this->actingAs($sales)->put(route('orders.update', $order), $payload)
            ->assertRedirect(route('orders.show', $order))->assertSessionHas('error');
        $this->assertSame('pending_sales_approval', $order->fresh()->status);
        $this->assertSame(1.0, (float) $order->items()->sole()->quantity);

        $order->update(['status' => 'sales_rejected']);
        $this->actingAs($sales)->get(route('orders.show', $order))->assertOk()->assertSee(route('orders.edit', $order));
        $this->actingAs($sales)->get(route('orders.edit', $order))->assertOk()->assertSee('Raw pending');
        $this->actingAs($sales)->put(route('orders.update', $order), $payload)
            ->assertSessionHasNoErrors()->assertRedirect(route('orders.show', $order));
        $this->assertSame('sales_rejected', $order->fresh()->status);
        $this->assertSame(3.0, (float) $order->items()->sole()->quantity);
    }

    public function test_mix_approval_routes_raw_only_order_without_product_stock_check(): void
    {
        $raw = RawMaterial::create(['name' => 'Raw', 'sku' => 'RAW', 'slug' => 'raw', 'unit' => 'kg']);
        $payload = $this->orderPayload([
            ['line_type' => 'DLT', 'item_id' => $raw->id, 'quantity' => 1],
        ]);
        $this->post(route('orders.store'), $payload)->assertSessionHasNoErrors();
        $order = Order::where('order_code', $payload['order_code'])->firstOrFail();
        $order->update(['status' => 'pending_sales_approval']);
        $this->actingAs(User::findOrFail($payload['sales_approver_id']));

        $this->post(route('orders.approve-sales', $order))->assertSessionHas('success');
        $this->assertSame('ready_to_ship', $order->fresh()->status);
        $this->assertNotNull($order->fresh()->sales_approved_at);
    }

    public function test_mixed_raw_material_is_excluded_from_product_stock_check_and_makeup_planning(): void
    {
        $raw = RawMaterial::create(['name' => 'Raw material only', 'sku' => 'RAW', 'slug' => 'raw', 'unit' => 'kg']);
        $product = Product::create(['name' => 'Traditional product', 'sku' => 'TRAD', 'slug' => 'trad', 'unit' => 'kg', 'classification' => 'VTCT']);
        $payload = $this->orderPayload([
            ['line_type' => 'DLT', 'item_id' => $raw->id, 'quantity' => 1],
            ['line_type' => 'VTCT', 'item_id' => $product->id, 'quantity' => 2],
        ]);
        $this->post(route('orders.store'), $payload)->assertSessionHasNoErrors();
        $order = Order::with('items')->where('order_code', $payload['order_code'])->firstOrFail();
        $order->update(['status' => 'pending_warehouse_check', 'sales_approved_at' => now()]);
        $productItem = $order->items->firstWhere('line_type', 'VTCT');

        $this->get(route('warehouse.sales-order-stock-checks'))
            ->assertOk()->assertSee('Traditional product')->assertDontSee('Raw material only');
        $this->post(route('warehouse.sales-order-stock-checks.confirm', $order), [
            'confirmed_quantities' => [$productItem->id => 0],
        ])->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertSame('pending_planning', $order->fresh()->status);
        $this->get(route('production-planning.index'))
            ->assertOk()->assertSee('Traditional product')->assertDontSee('Raw material only');

        $productItem->update(['actual_quantity' => 2]);
        $this->assertSame(0, app(\App\Services\SalesOrderPlanner::class)->unplannedMakeupOrderCount());

        $this->expectException(\DomainException::class);
        app(\App\Services\SalesOrderPlanner::class)->plan(
            $order->fresh(),
            auth()->id(),
            [],
            [$order->items->firstWhere('line_type', 'DLT')->id],
        );
    }

    public function test_standalone_product_order_still_enters_makeup_planning_when_short(): void
    {
        $product = Product::create(['name' => 'Traditional product', 'sku' => 'TRAD', 'slug' => 'trad', 'unit' => 'kg', 'classification' => 'VTCT']);
        $payload = $this->orderPayload([['item_id' => $product->id, 'quantity' => 2]]);
        $payload['order_type'] = 'VTCT';
        $payload['order_code'] = 'VTCT'.today()->format('ym').'0001';
        $this->post(route('orders.store'), $payload)->assertSessionHasNoErrors();
        $order = Order::with('items')->where('order_code', $payload['order_code'])->firstOrFail();
        $order->update(['status' => 'pending_warehouse_check', 'sales_approved_at' => now()]);

        $this->post(route('warehouse.sales-order-stock-checks.confirm', $order), [
            'confirmed_quantities' => [$order->items->first()->id => 0],
        ])->assertSessionHas('success');
        $this->assertSame('pending_planning', $order->fresh()->status);
        $this->get(route('production-planning.index'))->assertOk()->assertSee('Traditional product');
    }

    public function test_mix_raw_material_issue_reserves_stock_per_line_and_enforces_label_order(): void
    {
        $raw = RawMaterial::create(['name' => 'Raw', 'sku' => 'RAW', 'slug' => 'raw', 'unit' => 'kg']);
        $payload = $this->orderPayload([
            ['line_type' => 'DLT', 'item_id' => $raw->id, 'quantity' => 2, 'require_label_printing' => true],
            ['line_type' => 'DLT', 'item_id' => $raw->id, 'quantity' => 3],
        ]);
        \App\Models\MaterialStockMovement::create([
            'material_type' => 'raw_material', 'material_id' => $raw->id, 'direction' => 'in',
            'movement_type' => 'RECEIVE_PURCHASE', 'quantity' => 4, 'unit' => 'kg',
            'batch_number' => 'LOT-1', 'exp_date' => today()->addYear(),
        ]);
        $this->post(route('orders.store'), $payload)->assertSessionHasNoErrors();
        $order = Order::with('items')->where('order_code', $payload['order_code'])->firstOrFail();
        $order->update(['status' => 'pending_warehouse_check', 'sales_approved_at' => now()]);
        [$first, $second] = $order->items->all();

        $this->post(route('orders.mark-label-printed', $order), ['item_id' => $first->id])->assertSessionHas('error');
        $this->get(route('warehouse.material-issues'))->assertOk()->assertSee($order->order_code);
        $this->post(route('warehouse.material-issues.issue', $order), [
            'item_id' => $first->id,
            'required_label_count' => 2,
        ])
            ->assertSessionHas('success');
        $this->assertSame('exported', $first->fresh()->material_export_status);
        $this->assertSame('pending', $first->fresh()->label_print_status);
        $this->assertSame(4.0, \App\Models\MaterialStockMovement::balance('raw_material', $raw->id));
        $this->assertSame(2.0, (float) \App\Models\MaterialStockMovement::saleableRawMaterialLots($raw->id)->sum('balance'));
        $this->post(route('warehouse.material-issues.issue', $order), ['item_id' => $second->id])
            ->assertSessionHas('error');
        $this->assertSame('pending', $second->fresh()->material_export_status);
        $it = auth()->user();
        $this->actingAs(User::factory()->create(['role' => 'sales', 'can_print_labels' => false]))
            ->post(route('orders.mark-label-printed', $order), ['item_id' => $first->id])->assertForbidden();
        $this->actingAs($it);
        $this->post(route('orders.mark-label-printed', $order), ['item_id' => $first->id])->assertSessionHas('error');
        $this->post(route('manual-labels.store'), [
            'label_type' => 'dl_n',
            'product_name' => $raw->name,
            'batch' => 'LOT-1',
            'net_weight' => '1 kg',
            'copies_count' => 2,
            'sales_order_id' => $order->id,
            'order_item_id' => $first->id,
        ])->assertOk();
        $this->assertSame('printed', $first->fresh()->label_print_status);
        $this->post(route('manual-labels.store'), [
            'label_type' => 'dl_n',
            'product_name' => $raw->name,
            'batch' => 'LOT-1',
            'net_weight' => '1 kg',
            'copies_count' => 1,
            'sales_order_id' => $order->id,
            'order_item_id' => $first->id,
        ])->assertSessionHasErrors('copies_count');
        $this->post(route('orders.mark-label-printed', $order), ['item_id' => $first->id])->assertSessionHas('success');
        $this->assertSame('printed', $first->fresh()->label_print_status);
    }

    public function test_standalone_dlt_export_label_handoff_and_production_packaging_are_separate_stages(): void
    {
        $customer = Customer::create(['name' => 'DLT Customer', 'code' => 'DLT-CUSTOMER', 'type' => 'Retail']);
        $raw = RawMaterial::create([
            'name' => 'Raw herb', 'sku' => 'DLT-RAW', 'slug' => 'dlt-raw', 'unit' => 'kg',
            'scientific_name' => 'Herba rawensis', 'part_used' => 'Rễ', 'origin' => 'Việt Nam',
        ]);
        \App\Models\MaterialStockMovement::create([
            'material_type' => 'raw_material',
            'material_id' => $raw->id,
            'direction' => 'in',
            'movement_type' => 'RECEIVE_PURCHASE',
            'quantity' => 3,
            'unit' => 'kg',
            'batch_number' => 'DLT-LOT',
            'mfg_date' => '2026-01-01',
            'exp_date' => '2027-01-01',
        ]);
        $order = Order::create([
            'order_code' => 'DLT-WORKFLOW-001',
            'customer_id' => $customer->id,
            'order_type' => 'DLT',
            'order_date' => today(),
            'delivery_date' => today()->addDays(3),
            'province_city' => 'Hà Nội',
            'status' => 'pending_material_issue',
            'sales_approved_at' => now(),
            'require_label_printing' => true,
        ]);
        $item = $order->items()->create([
            'raw_material_id' => $raw->id,
            'quantity' => 3,
            'require_label_printing' => true,
            'material_export_status' => 'pending',
            'label_print_status' => 'pending',
        ]);
        $it = User::factory()->create(['role' => 'it']);
        $this->actingAs($it);

        $this->post(route('warehouse.material-issues.issue', $order), [])->assertSessionHas('success');
        $this->assertSame('ready_to_ship', $order->fresh()->status);
        $this->assertNull($order->fresh()->warehouse_packed_at);
        $this->assertSame(0.0, (float) $item->fresh()->packed_quantity);
        $this->post(route('production.sales-orders.packing.confirm', $order))->assertSessionHasErrors('items');

        $this->get(route('manual-labels.pending'))->assertOk()
            ->assertSee('QCĐG / khối lượng nhãn')
            ->assertSee('Số lượng nhãn cần in')
            ->assertSee('Tiêu chuẩn chất lượng')
            ->assertSee('Bảo quản')
            ->assertSee('Nội dung mã QR')
            ->assertSee('Tên khoa học')
            ->assertSee('Bộ phận dùng')
            ->assertSee('NSX (dd/mm/yyyy)')
            ->assertSee('HSD (dd/mm/yyyy)')
            ->assertSee('Nguồn gốc')
            ->assertSee('SĐK / SCB / Số GPNK')
            ->assertSee('Herba rawensis')
            ->assertSee('In nhãn và chốt số lượng');
        $printResponse = $this->post(route('manual-labels.pending.print', [$order, $item]), [
            'labels' => [$item->id => [
                'label_type' => 'dl_n',
                'batch' => 'DLT-LOT',
                'scientific_name' => 'Herba rawensis',
                'mfg_date' => '01/01/2026',
                'part_used' => 'Rễ',
                'exp_date' => '01/01/2027',
                'origin' => 'Việt Nam',
                'net_weight' => '1 kg',
                'copies_count' => 2,
                'registration' => 'SCB-123',
                'standard' => 'TCCS',
                'storage' => 'Nơi khô, thoáng',
                'qr_content' => 'https://example.test/lot/dlt-1',
            ]],
        ]);
        $printResponse->assertOk();
        $print = \App\Models\ManualLabelPrint::where('order_item_id', $item->id)->firstOrFail();
        $this->assertSame(2, (int) $item->fresh()->required_label_count);
        $this->assertSame('Herba rawensis', $print->scientific_name);
        $this->assertSame('01/01/2026', $print->mfg_date);
        $this->assertSame('Rễ', $print->part_used);
        $this->assertSame('01/01/2027', $print->exp_date);
        $this->assertSame('Việt Nam', $print->origin);
        $this->assertSame('SCB-123', $print->registration);
        $this->assertSame('TCCS', $print->standard);
        $this->assertSame('Nơi khô, thoáng', $print->storage);
        $this->assertSame('https://example.test/lot/dlt-1', $print->qr_content);
        $this->post(route('manual-labels.deliver', $print), ['quantity' => 1, 'received_by' => 'Sản xuất'])->assertRedirect();
        $this->post(route('production.sales-orders.packing.confirm', $order))->assertSessionHasErrors('items');
        $this->post(route('manual-labels.deliver', $print), ['quantity' => 1, 'received_by' => 'Sản xuất'])->assertRedirect();

        $this->post(route('production.sales-orders.packing.confirm', $order), ['items' => [$item->id => 3]])->assertSessionHas('success');
        $order->refresh();
        $item->refresh();
        $this->assertNotNull($order->production_packaged_at);
        $this->assertNull($order->warehouse_packed_at);
        $this->assertSame(3.0, (float) $item->packed_quantity);
        $this->assertSame('packed', $item->production_packing_status);
        $this->post(route('manual-labels.deliver', $print), [
            'kind' => 'return',
            'quantity' => 1,
            'received_by' => 'Kho',
        ])->assertSessionHasErrors('quantity');

        $this->post(route('delivery-planning.assign', $order), [
            'vehicle_plate' => '29C-55555',
            'driver_name' => 'Driver',
            'scheduled_date' => today()->toDateString(),
        ])->assertSessionHas('success');
    }

    public function test_cancelling_mix_order_releases_raw_material_reservation(): void
    {
        $raw = RawMaterial::create(['name' => 'Raw', 'sku' => 'RAW', 'slug' => 'raw', 'unit' => 'kg']);
        $product = Product::create(['name' => 'Traditional', 'sku' => 'TRAD', 'slug' => 'trad', 'unit' => 'kg', 'classification' => 'VTCT']);
        \App\Models\MaterialStockMovement::create([
            'material_type' => 'raw_material', 'material_id' => $raw->id, 'direction' => 'in',
            'movement_type' => 'RECEIVE_PURCHASE', 'quantity' => 4, 'unit' => 'kg', 'batch_number' => 'LOT-1',
        ]);
        $payload = $this->orderPayload([
            ['line_type' => 'DLT', 'item_id' => $raw->id, 'quantity' => 2],
            ['line_type' => 'VTCT', 'item_id' => $product->id, 'quantity' => 1],
        ]);
        $this->post(route('orders.store'), $payload)->assertSessionHasNoErrors();
        $order = Order::with('items')->where('order_code', $payload['order_code'])->firstOrFail();
        $it = auth()->user();
        $this->post(route('orders.submit-sales', $order))->assertSessionHas('success');
        $approver = User::findOrFail($payload['sales_approver_id']);
        $this->actingAs($approver)->post(route('orders.approve-sales', $order))->assertSessionHas('success');
        $this->actingAs($it)->post(route('warehouse.material-issues.issue', $order), [
            'item_id' => $order->items->firstWhere('line_type', 'DLT')->id,
        ])->assertSessionHas('success');
        $this->assertSame(2.0, (float) \App\Models\MaterialStockMovement::saleableRawMaterialLots($raw->id)->sum('balance'));

        $this->post(route('orders.change-request.store', $order), [
            'request_type' => 'cancel', 'reason' => 'Khách hàng yêu cầu hủy đơn',
        ])->assertSessionHas('success');
        $change = $order->changeRequests()->firstOrFail();
        $this->actingAs($approver)->post(route('orders.change-request.approve', $change))->assertSessionHas('success');
        $this->assertSame('cancelled', $order->fresh()->status);
        $this->assertSame(4.0, (float) \App\Models\MaterialStockMovement::saleableRawMaterialLots($raw->id)->sum('balance'));
        $this->assertSame(4.0, \App\Models\MaterialStockMovement::balance('raw_material', $raw->id));
    }

    public function test_mix_raw_lines_pack_independently_and_ship_only_when_all_ready(): void
    {
        $raw = RawMaterial::create(['name' => 'Raw', 'sku' => 'RAW', 'slug' => 'raw', 'unit' => 'kg']);
        $payload = $this->orderPayload([
            ['line_type' => 'DLT', 'item_id' => $raw->id, 'quantity' => 2, 'require_label_printing' => true],
            ['line_type' => 'DLT', 'item_id' => $raw->id, 'quantity' => 3],
        ]);
        \App\Models\MaterialStockMovement::create([
            'material_type' => 'raw_material', 'material_id' => $raw->id, 'direction' => 'in',
            'movement_type' => 'RECEIVE_PURCHASE', 'quantity' => 6, 'unit' => 'kg',
            'batch_number' => 'LOT-1', 'exp_date' => today()->addYear(),
        ]);
        $this->post(route('orders.store'), $payload)->assertSessionHasNoErrors();
        $order = Order::with('items')->where('order_code', $payload['order_code'])->firstOrFail();
        $it = auth()->user();
        $this->post(route('orders.submit-sales', $order))->assertSessionHas('success');
        $this->actingAs(User::findOrFail($payload['sales_approver_id']))
            ->post(route('orders.approve-sales', $order))->assertSessionHas('success');
        $this->actingAs($it);
        $this->assertSame('ready_to_ship', $order->fresh()->status);
        [$labelled, $plain] = $order->items->all();
        $this->post(route('warehouse.material-issues.issue', $order), [
            'item_id' => $labelled->id,
            'required_label_count' => 2,
        ])->assertSessionHas('success');
        $this->post(route('warehouse.material-issues.issue', $order), ['item_id' => $plain->id])->assertSessionHas('success');
        $this->assertSame('skipped', $plain->fresh()->label_print_status);
        $this->get(route('production.sales-orders.packing'))->assertOk()->assertSee($order->order_code);
        $this->post(route('production.sales-orders.packing.confirm', $order), ['item_id' => $labelled->id])
            ->assertSessionHasErrors('items');
        $this->post(route('production.sales-orders.packing.confirm', $order), ['item_id' => $plain->id])
            ->assertSessionHas('success');
        $this->assertNull($order->fresh()->production_packaged_at);
        $assignment = ['vehicle_plate' => '29C-12345', 'driver_name' => 'Driver', 'scheduled_date' => today()->toDateString()];
        $this->post(route('delivery-planning.assign', $order), $assignment)->assertSessionHas('error');
        $this->post(route('orders.mark-label-printed', $order), ['item_id' => $labelled->id])->assertSessionHas('error');
        $this->post(route('manual-labels.store'), [
            'label_type' => 'dl_n',
            'product_name' => $raw->name,
            'batch' => 'LOT-1',
            'net_weight' => '1 kg',
            'copies_count' => 2,
            'sales_order_id' => $order->id,
            'order_item_id' => $labelled->id,
        ])->assertOk();
        $labelPrint = \App\Models\ManualLabelPrint::where('order_item_id', $labelled->id)->firstOrFail();
        $this->post(route('manual-labels.deliver', $labelPrint), ['quantity' => 1, 'received_by' => 'Kho'])->assertRedirect();
        $this->post(route('production.sales-orders.packing.confirm', $order), ['item_id' => $labelled->id])
            ->assertSessionHasErrors('items');
        $this->post(route('manual-labels.deliver', $labelPrint), ['quantity' => 1, 'received_by' => 'Kho'])->assertRedirect();
        $this->post(route('production.sales-orders.packing.confirm', $order), ['item_id' => $labelled->id])
            ->assertSessionHas('success');
        $this->post(route('production.sales-orders.packing.confirm', $order), ['finalize' => 1])->assertSessionHas('success');
        $this->assertTrue($order->fresh()->isMixOrderComplete());
        $this->assertNotNull($order->fresh()->production_packaged_at);
        $this->post(route('delivery-planning.assign', $order), $assignment)->assertSessionHas('success');
        $this->post(route('warehouse.sales-orders.ship', $order))->assertSessionHas('success');
        $this->assertSame('completed', $order->fresh()->status);
        $this->assertSame(1.0, \App\Models\MaterialStockMovement::balance('raw_material', $raw->id));
        $this->assertSame(5.0, (float) \App\Models\MaterialStockMovement::where('movement_type', 'ISSUE_SALE')->sum('quantity'));
    }

    public function test_mix_dlt_line_can_ship_while_another_dlt_line_waits_for_next_trip(): void
    {
        $warehouse = User::factory()->create(['role' => 'it']);
        $planning = User::factory()->create(['role' => 'planning']);
        $customer = Customer::create(['name' => 'Partial MIX customer', 'code' => 'MIX-PARTIAL-DLT', 'type' => 'Retail']);
        $rawA = RawMaterial::create(['name' => 'Raw A', 'sku' => 'MIX-RAW-A', 'slug' => 'mix-raw-a', 'unit' => 'kg']);
        $rawB = RawMaterial::create(['name' => 'Raw B', 'sku' => 'MIX-RAW-B', 'slug' => 'mix-raw-b', 'unit' => 'kg']);
        foreach ([[$rawA, 'MIX-LOT-A', 2], [$rawB, 'MIX-LOT-B', 3]] as [$raw, $batch, $quantity]) {
            \App\Models\MaterialStockMovement::create([
                'material_type' => 'raw_material', 'material_id' => $raw->id, 'direction' => 'in',
                'movement_type' => 'RECEIVE_PURCHASE', 'quantity' => $quantity, 'unit' => 'kg', 'batch_number' => $batch,
                'exp_date' => today()->addYear(),
            ]);
        }
        $order = Order::create([
            'order_code' => 'MIX-PARTIAL-DLT-001', 'customer_id' => $customer->id, 'order_type' => 'MIX',
            'order_date' => today(), 'delivery_date' => today(), 'province_city' => 'HN',
            'status' => 'ready_to_ship', 'sales_approved_at' => now(),
        ]);
        $first = $order->items()->create([
            'line_type' => 'DLT', 'raw_material_id' => $rawA->id, 'quantity' => 2,
            'material_export_status' => 'exported', 'raw_material_packed_lots' => [['batch' => 'MIX-LOT-A', 'quantity' => 2]],
        ]);
        $second = $order->items()->create([
            'line_type' => 'DLT', 'raw_material_id' => $rawB->id, 'quantity' => 3,
            'material_export_status' => 'exported', 'raw_material_packed_lots' => [['batch' => 'MIX-LOT-B', 'quantity' => 3]],
        ]);

        $this->actingAs($warehouse)->post(route('production.sales-orders.packing.confirm', $order), [
            'item_id' => $first->id, 'packed_quantity' => 2,
        ])->assertSessionHas('success');
        $this->post(route('production.sales-orders.packing.confirm', $order), ['finalize' => 1])->assertSessionHas('success');
        $this->actingAs($planning)->post(route('delivery-planning.assign', $order), [
            'vehicle_plate' => '29C-33331', 'driver_name' => 'Driver', 'scheduled_date' => today()->toDateString(),
        ])->assertSessionHas('success');
        $this->actingAs($warehouse)->post(route('warehouse.sales-orders.ship', $order))->assertSessionHas('success');
        $this->assertSame('ready_to_ship', $order->fresh()->status);
        $this->assertSame(2.0, (float) $first->fresh()->actual_quantity);
        $this->assertSame(0.0, (float) $second->fresh()->actual_quantity);

        $this->actingAs($warehouse)->post(route('production.sales-orders.packing.confirm', $order), [
            'item_id' => $second->id, 'packed_quantity' => 3,
        ])->assertSessionHas('success');
        $this->post(route('production.sales-orders.packing.confirm', $order), ['finalize' => 1])->assertSessionHas('success');
        $this->actingAs($planning)->post(route('delivery-planning.assign', $order), [
            'vehicle_plate' => '29C-33332', 'driver_name' => 'Driver', 'scheduled_date' => today()->toDateString(),
        ])->assertSessionHas('success');
        $this->actingAs($warehouse)->post(route('warehouse.sales-orders.ship', $order))->assertSessionHas('success');
        $this->assertSame('completed', $order->fresh()->status);
        $this->assertSame(3.0, (float) $second->fresh()->actual_quantity);
        $this->assertSame(0.0, (float) $first->fresh()->packed_quantity);
        $this->assertSame(5.0, (float) \App\Models\MaterialStockMovement::where('movement_type', 'ISSUE_SALE')->sum('quantity'));
    }

    public function test_partial_mix_dlt_shipment_reserves_only_the_unshipped_lot_balance(): void
    {
        $customer = Customer::create(['name' => 'Partial raw customer', 'code' => 'MIX-RAW-REMAINDER', 'type' => 'Retail']);
        $raw = RawMaterial::create(['name' => 'Partial raw', 'sku' => 'MIX-RAW-REMAINDER', 'slug' => 'mix-raw-remainder', 'unit' => 'kg']);
        \App\Models\MaterialStockMovement::create([
            'material_type' => 'raw_material', 'material_id' => $raw->id, 'movement_type' => 'RECEIVE_PURCHASE',
            'direction' => 'in', 'quantity' => 5, 'unit' => 'kg', 'batch_number' => 'MIX-REMAINDER-LOT',
        ]);
        \App\Models\MaterialStockMovement::create([
            'material_type' => 'raw_material', 'material_id' => $raw->id, 'movement_type' => 'ISSUE_SALE',
            'direction' => 'out', 'quantity' => 2, 'unit' => 'kg', 'batch_number' => 'MIX-REMAINDER-LOT',
        ]);
        $order = Order::create([
            'order_code' => 'MIX-RAW-REMAINDER-001', 'customer_id' => $customer->id, 'order_type' => 'MIX',
            'order_date' => today(), 'delivery_date' => today(), 'province_city' => 'HN',
            'status' => 'ready_to_ship', 'sales_approved_at' => now(),
        ]);
        $order->items()->create([
            'line_type' => 'DLT', 'raw_material_id' => $raw->id, 'quantity' => 5, 'actual_quantity' => 2,
            'material_export_status' => 'exported', 'raw_material_packed_lots' => [['batch' => 'MIX-REMAINDER-LOT', 'quantity' => 3]],
        ]);

        $availableLots = \App\Models\MaterialStockMovement::availableRawMaterialLots($raw->id);

        $this->assertSame(0.0, (float) $availableLots->sum('balance'));

        $order->items()->firstOrFail()->update([
            'raw_material_packed_lots' => [['batch' => 'MIX-REMAINDER-LOT', 'quantity' => 5]],
        ]);
        $legacyAvailableLots = \App\Models\MaterialStockMovement::availableRawMaterialLots($raw->id);
        $this->assertSame(0.0, (float) $legacyAvailableLots->sum('balance'));
    }

    public function test_mixed_raw_and_finished_product_follow_separate_warehouse_paths(): void
    {
        $raw = RawMaterial::create(['name' => 'Raw', 'sku' => 'RAW', 'slug' => 'raw', 'unit' => 'kg']);
        $product = Product::create(['name' => 'Traditional', 'sku' => 'TRAD', 'slug' => 'trad', 'unit' => 'kg', 'classification' => 'VTCT']);
        $dlsc = Product::create(['name' => 'Processed', 'sku' => 'PROC', 'slug' => 'proc', 'unit' => 'kg', 'classification' => 'DLSC']);
        $tpcn = Product::create(['name' => 'Supplement', 'sku' => 'SUPP', 'slug' => 'supp', 'unit' => 'kg', 'classification' => 'TPCN']);
        $batch = \App\Models\ProductionFinishedBatch::create([
            'product_id' => $product->id, 'batch_number' => 'FINISHED-1', 'planned_quantity' => 4,
            'initial_quantity' => 4, 'current_quantity' => 4, 'unit' => 'kg', 'status' => 'active',
            'warehouse_received_at' => now(), 'qc_result' => 'passed', 'qc_test_report_file' => 'report.pdf',
            'qc_approved_at' => now(), 'qa_approved_at' => now(), 'exp_date' => today()->addYear(),
        ]);
        $extraBatches = collect([$dlsc, $tpcn])->mapWithKeys(fn ($item) => [$item->id => \App\Models\ProductionFinishedBatch::create([
            'product_id' => $item->id, 'batch_number' => 'FINISHED-'.$item->sku, 'planned_quantity' => 4,
            'initial_quantity' => 4, 'current_quantity' => 4, 'unit' => 'kg', 'status' => 'active',
            'warehouse_received_at' => now(), 'qc_result' => 'passed', 'qc_test_report_file' => 'report.pdf',
            'qc_approved_at' => now(), 'qa_approved_at' => now(), 'exp_date' => today()->addYear(),
        ])]);
        \App\Models\MaterialStockMovement::create([
            'material_type' => 'raw_material', 'material_id' => $raw->id, 'direction' => 'in',
            'movement_type' => 'RECEIVE_PURCHASE', 'quantity' => 4, 'unit' => 'kg',
            'batch_number' => 'RAW-1', 'exp_date' => today()->addYear(),
        ]);
        $payload = $this->orderPayload([
            ['line_type' => 'DLT', 'item_id' => $raw->id, 'quantity' => 2],
            ['line_type' => 'VTCT', 'item_id' => $product->id, 'quantity' => 3],
            ['line_type' => 'DLSC', 'item_id' => $dlsc->id, 'quantity' => 1],
            ['line_type' => 'TPCN', 'item_id' => $tpcn->id, 'quantity' => 1],
        ]);
        $this->post(route('orders.store'), $payload)->assertSessionHasNoErrors();
        $order = Order::with('items')->where('order_code', $payload['order_code'])->firstOrFail();
        $it = auth()->user();
        $this->post(route('orders.submit-sales', $order))->assertSessionHas('success');
        $this->actingAs(User::findOrFail($payload['sales_approver_id']))
            ->post(route('orders.approve-sales', $order))->assertSessionHas('success');
        $this->actingAs($it);
        $this->assertSame('pending_warehouse_check', $order->fresh()->status);
        $rawItem = $order->items->firstWhere('line_type', 'DLT');
        $productItem = $order->items->firstWhere('line_type', 'VTCT');
        $dlscItem = $order->items->firstWhere('line_type', 'DLSC');
        $tpcnItem = $order->items->firstWhere('line_type', 'TPCN');

        $this->post(route('warehouse.material-issues.issue', $order), ['item_id' => $rawItem->id])->assertSessionHas('success');
        $this->post(route('production.sales-orders.packing.confirm', $order), ['item_id' => $rawItem->id])->assertSessionHas('success');
        $this->post(route('warehouse.sales-order-stock-checks.confirm', $order), [
            'confirmed_quantities' => [$productItem->id => 3, $dlscItem->id => 1, $tpcnItem->id => 1],
            'lot_quantities' => [
                $productItem->id => ['production_finished_batch_id' => [$batch->id => 3]],
                $dlscItem->id => ['production_finished_batch_id' => [$extraBatches[$dlsc->id]->id => 1]],
                $tpcnItem->id => ['production_finished_batch_id' => [$extraBatches[$tpcn->id]->id => 1]],
            ],
        ])->assertSessionHas('success');
        $this->post(route('production.sales-orders.packing.confirm', $order), ['item_id' => $productItem->id])->assertSessionHas('success');
        $this->assertFalse($order->fresh()->isMixOrderComplete());
        $this->post(route('production.sales-orders.packing.confirm', $order), ['item_id' => $dlscItem->id])->assertSessionHas('success');
        $this->post(route('production.sales-orders.packing.confirm', $order), ['item_id' => $tpcnItem->id])->assertSessionHas('success');
        $this->assertTrue($order->fresh()->isMixOrderComplete());
        $this->post(route('production.sales-orders.packing.confirm', $order), ['finalize' => 1])->assertSessionHas('success');
        $this->post(route('delivery-planning.assign', $order), [
            'vehicle_plate' => '29C-12345', 'driver_name' => 'Driver', 'scheduled_date' => today()->toDateString(),
        ])->assertSessionHas('success');
        $this->post(route('warehouse.sales-orders.ship', $order))->assertSessionHas('success');
        $this->assertSame('completed', $order->fresh()->status);
        $this->assertSame(2.0, \App\Models\MaterialStockMovement::balance('raw_material', $raw->id));
        $this->assertEquals(1, $batch->fresh()->current_quantity);
        $this->assertEquals(3, $extraBatches[$dlsc->id]->fresh()->current_quantity);
        $this->assertEquals(3, $extraBatches[$tpcn->id]->fresh()->current_quantity);
    }
}
