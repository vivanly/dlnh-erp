<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductionFinishedBatch;
use App\Models\ProductionLabelPrint;
use App\Models\ProductionLabelRequest;
use App\Models\ProductionOrder;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductionLabelWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_production_requests_prints_issues_and_confirms_exact_packaging_before_reporting_output(): void
    {
        $user = User::factory()->create(['role' => 'production', 'can_print_labels' => true]);
        [$productionOrder] = $this->makeProductionOrder('2 kg', 10);
        $this->actingAs($user);

        $this->get(route('production.output-reports.index'))
            ->assertOk()
            ->assertDontSee($productionOrder->production_code);
        $this->get(route('production.output-reports.show', $productionOrder))
            ->assertRedirect(route('production.work-orders.show', $productionOrder));
        $notices = collect($this->getJson(route('notifications.summary'))->assertOk()->json('items'));
        $this->assertNull($notices->firstWhere('label', 'Yêu cầu nhãn sản xuất chờ in'));
        $this->assertNull($notices->firstWhere('label', 'Nhãn sản xuất chờ cấp phát'));
        $this->assertNull($notices->firstWhere('label', 'Lệnh chờ Sản xuất xác nhận đóng gói nhãn'));
        $this->assertNull($notices->firstWhere('label', 'Lệnh sản xuất cần báo sản lượng'));

        $this->post(route('production-orders.label-requests.store', $productionOrder), [
            'lines' => [['pack_spec' => '2 kg', 'copies' => 5]],
        ])->assertRedirect()->assertSessionHas('success');

        $notices = collect($this->getJson(route('notifications.summary'))->assertOk()->json('items'));
        $printNotice = $notices->firstWhere('label', 'Yêu cầu nhãn sản xuất chờ in');
        $this->assertSame(route('production-labels.index'), $printNotice['url']);
        $this->assertNull($notices->firstWhere('label', 'Nhãn sản xuất chờ cấp phát'));
        $this->assertNull($notices->firstWhere('label', 'Lệnh chờ Sản xuất xác nhận đóng gói nhãn'));
        $this->assertNull($notices->firstWhere('label', 'Lệnh sản xuất cần báo sản lượng'));
        $this->get(route('production.packaging.index'))
            ->assertOk()
            ->assertSee($productionOrder->production_code)
            ->assertSee('Tiến độ đóng gói theo khối lượng')
            ->assertSee('Còn phải cấp')
            ->assertSee('0 nhãn đã cấp')
            ->assertSee('Chưa có nhãn đã cấp còn lại để đóng gói');

        $requestLine = ProductionLabelRequest::with('lines')->firstOrFail()->lines->first();
        $this->assertSame(5, $requestLine->labels_requested);
        $viewer = User::factory()->create(['role' => 'sales', 'can_print_labels' => false]);
        $this->actingAs($viewer)
            ->get(route('production-labels.index'))
            ->assertOk()
            ->assertSee($productionOrder->production_code)
            ->assertDontSee(route('production-labels.print', $requestLine), false);
        $this->actingAs($user);
        $this->get(route('production-labels.management', ['search' => $productionOrder->production_code]))
            ->assertOk()
            ->assertSee($productionOrder->production_code)
            ->assertSee('Tìm lệnh sản xuất, sản phẩm hoặc đơn bán');
        $this->get(route('production-labels.management', ['search' => 'NO-SUCH-WORK-ORDER']))
            ->assertOk()
            ->assertSee('Không tìm thấy yêu cầu phù hợp')
            ->assertDontSee($productionOrder->production_code);
        $this->get(route('production-labels.index'))
            ->assertOk()
            ->assertSee('Tìm lệnh sản xuất, sản phẩm hoặc đơn bán')
            ->assertSee('1 lệnh đang chờ in')
            ->assertSee('Tùy chọn in')
            ->assertSee('Tiêu chuẩn chất lượng')
            ->assertDontSee('In thông tin kiểm soát đóng gói')
            ->assertSee('Thêm watermark bản vẽ SVG')
            ->assertSee('QCĐG 2 KG')
            ->assertSee('MO-LABEL-WORKFLOW')
            ->assertSee('Herbal label product')
            ->assertDontSee('Lịch sử giao nhận')
            ->assertDontSee('Cấp nhãn cho sản xuất');
        $this->get(route('production-labels.index', ['search' => 'NO-SUCH-WORK-ORDER']))
            ->assertOk()
            ->assertSee('Không tìm thấy lệnh chờ in phù hợp')
            ->assertDontSee($productionOrder->production_code);
        $this->get(route('production-labels.management'))
            ->assertOk()
            ->assertSee('Quản lý nhãn sản xuất')
            ->assertSee('QCĐG 2 KG')
            ->assertDontSee('name="copies_count"');

        $this->post(route('production-labels.print', $requestLine), ['copies_count' => 6])
            ->assertRedirect()->assertSessionHas('error');
        $this->post(route('production-labels.print', $requestLine), [
            'copies_count' => 5,
            'standard' => 'TCCS',
            'storage' => 'Để nơi khô ráo',
            'watermark' => 1,
        ])->assertOk()->assertViewHas('watermark', true);
        $print = ProductionLabelPrint::firstOrFail();
        $this->assertSame(5, $print->copies_count);
        $this->assertSame('TCCS', $print->label_data['standard']);
        $this->assertSame('Để nơi khô ráo', $print->label_data['storage']);
        $this->assertTrue($print->label_data['watermark']);
        $notices = collect($this->getJson(route('notifications.summary'))->assertOk()->json('items'));
        $this->assertNull($notices->firstWhere('label', 'Yêu cầu nhãn sản xuất chờ in'));
        $deliveryNotice = $notices->firstWhere('label', 'Nhãn sản xuất chờ cấp phát');
        $this->assertSame(route('production-labels.management'), $deliveryNotice['url']);
        $this->get(route('production-labels.management'))
            ->assertOk()
            ->assertSee('Cấp nhãn cho sản xuất')
            ->assertSee('Lần in #');
        $this->actingAs($viewer)
            ->get(route('production-labels.management'))
            ->assertOk()
            ->assertSee($productionOrder->production_code)
            ->assertDontSee(route('production-labels.deliver', $print), false)
            ->assertDontSee('name="quantity"', false);
        $this->actingAs($user);

        $this->post(route('production-labels.deliver', $print), [
            'kind' => 'out',
            'quantity' => 6,
        ])->assertRedirect()->assertSessionHas('error');
        $this->post(route('production-labels.deliver', $print), [
            'kind' => 'out',
            'quantity' => 4,
            'received_by' => 'Sản xuất',
        ])->assertRedirect()->assertSessionHas('success');
        $this->get(route('production.packaging.index'))
            ->assertOk()
            ->assertSee('4 nhãn đã cấp');

        $this->post(route('production.packaging.confirm', $productionOrder), [
            'counts' => [$requestLine->id => 2],
        ])->assertRedirect()->assertSessionHas('success');
        $this->assertEquals(2.0, (float) $requestLine->fresh()->packagings()->sum('quantity'));

        $this->post(route('production.packaging.confirm', $productionOrder), [
            'counts' => [$requestLine->id => 5],
        ])->assertRedirect()->assertSessionHas('error');
        $this->post(route('production-labels.deliver', $print), [
            'kind' => 'out',
            'quantity' => 1,
        ])->assertRedirect()->assertSessionHas('success');

        $notices = collect($this->getJson(route('notifications.summary'))->assertOk()->json('items'));
        $this->assertNull($notices->firstWhere('label', 'Yêu cầu nhãn sản xuất chờ in'));
        $this->assertNull($notices->firstWhere('label', 'Nhãn sản xuất chờ cấp phát'));
        $packagingNotice = $notices->firstWhere('label', 'Lệnh chờ Sản xuất xác nhận đóng gói nhãn');
        $this->assertSame(1, $packagingNotice['count']);
        $this->assertSame(route('production.packaging.index'), $packagingNotice['url']);
        $this->assertNull($notices->firstWhere('label', 'Lệnh sản xuất cần báo sản lượng'));
        $this->get(route('production.packaging.index'))
            ->assertOk()
            ->assertSee('<details', false)
            ->assertSee('<summary', false)
            ->assertSee($productionOrder->production_code)
            ->assertSee('QCĐG 2 KG')
            ->assertSee('Đóng gói đợt này')
            ->assertSee('Có thể đóng gói')
            ->assertDontSee('Xác nhận thêm')
            ->assertSee('Ghi nhận đóng gói')
            ->assertSee('Còn phải cấp')
            ->assertSee('4,00 / 10,00 kg · 40%')
            ->assertSee(route('production.packaging.confirm', $productionOrder), false);
        $this->get(route('production-labels.index'))
            ->assertOk()
            ->assertSee('Không có yêu cầu chờ in')
            ->assertDontSee('Lần in #');
        $this->get(route('production-labels.management'))
            ->assertOk()
            ->assertSee('Lần in #')
            ->assertSee('Lịch sử giao nhận');
        $this->post(route('production.packaging.confirm', $productionOrder), [
            'counts' => [$requestLine->id => 5],
        ])->assertRedirect()->assertSessionHas('error');
        $this->post(route('production.packaging.confirm', $productionOrder), [
            'counts' => [$requestLine->id => 3],
        ])->assertRedirect()->assertSessionHas('success');
        $this->get(route('production.packaging.index'))
            ->assertOk()
            ->assertDontSee($productionOrder->production_code);

        $notices = collect($this->getJson(route('notifications.summary'))->assertOk()->json('items'));
        $this->assertNull($notices->firstWhere('label', 'Lệnh chờ Sản xuất xác nhận đóng gói nhãn'));
        $this->assertSame(1, $notices->firstWhere('label', 'Lệnh sản xuất cần báo sản lượng')['count']);
        $this->get(route('production.output-reports.index'))
            ->assertOk()
            ->assertSee($productionOrder->production_code);
        $this->get(route('production.output-reports.show', $productionOrder))
            ->assertOk()
            ->assertSee('Xác nhận sản lượng');

        $qa = User::factory()->create(['role' => 'qa']);
        $this->actingAs($qa)
            ->get(route('production.output-reports.index'))
            ->assertOk()
            ->assertSee($productionOrder->production_code);
        $this->get(route('production.output-reports.show', $productionOrder))
            ->assertOk()
            ->assertSee('Tình trạng nhãn trước khi báo sản lượng')
            ->assertSee('Chỉ bộ phận Sản xuất mới có thể gửi xác nhận sản lượng.')
            ->assertDontSee('name="actual_quantity"', false);
        $this->post(route('production-orders.report-output', $productionOrder), [
            'actual_quantity' => 10,
        ])->assertForbidden();

        $this->actingAs($user);
        $this->post(route('production-orders.report-output', $productionOrder), [
            'actual_quantity' => 10,
        ])->assertRedirect()->assertSessionMissing('error');

        $this->assertDatabaseHas('production_orders', [
            'id' => $productionOrder->id,
            'status' => 'completed',
            'packaging_loss_quantity' => 0,
        ]);
    }

    public function test_reported_output_must_match_packaged_weight_or_record_the_exact_loss(): void
    {
        $user = User::factory()->create(['role' => 'production', 'can_print_labels' => true]);
        [$productionOrder] = $this->makeProductionOrder('2 kg', 10);
        $this->actingAs($user);

        $this->post(route('production-orders.label-requests.store', $productionOrder), [
            'lines' => [['pack_spec' => '2 kg', 'copies' => 4]],
        ])->assertRedirect();
        $line = ProductionLabelRequest::with('lines')->firstOrFail()->lines->first();
        $this->post(route('production-labels.print', $line), ['copies_count' => 4])->assertOk();
        $print = ProductionLabelPrint::firstOrFail();
        $this->post(route('production-labels.deliver', $print), ['kind' => 'out', 'quantity' => 4])->assertRedirect();
        $this->post(route('production-orders.label-packaging.confirm', $productionOrder), [
            'counts' => [$line->id => 4],
        ])->assertRedirect();

        $this->post(route('production-orders.report-output', $productionOrder), [
            'actual_quantity' => 10,
        ])->assertRedirect()->assertSessionHas('error');
        $this->assertSame('production_started', $productionOrder->fresh()->status);

        $this->post(route('production-orders.report-output', $productionOrder), [
            'actual_quantity' => 10,
            'packaging_loss_quantity' => 2,
            'packaging_loss_reason' => 'Hao hụt khi đóng gói',
        ])->assertRedirect()->assertSessionMissing('error');
        $this->assertDatabaseHas('production_orders', [
            'id' => $productionOrder->id,
            'packaging_loss_quantity' => 2,
            'packaging_loss_reason' => 'Hao hụt khi đóng gói',
        ]);
    }

    public function test_label_request_cannot_exceed_the_production_batch_weight(): void
    {
        $user = User::factory()->create(['role' => 'production', 'can_print_labels' => true]);
        [$productionOrder] = $this->makeProductionOrder('2 kg', 10);

        $this->actingAs($user)
            ->post(route('production-orders.label-requests.store', $productionOrder), [
                'lines' => [['pack_spec' => '2 kg', 'copies' => 6]],
            ])
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertDatabaseCount('production_label_requests', 0);
    }

    public function test_custom_packaging_spec_is_allowed_and_label_product_stays_bound_to_the_work_order(): void
    {
        $user = User::factory()->create(['role' => 'production', 'can_print_labels' => true]);
        [$productionOrder, $product] = $this->makeProductionOrder('2 kg', 10);

        $this->actingAs($user)
            ->get(route('production.work-orders.show', $productionOrder))
            ->assertOk()
            ->assertSee('Mã sản phẩm theo lệnh:')
            ->assertSee($product->sku);

        $this->actingAs($user)
            ->post(route('production-orders.label-requests.store', $productionOrder), [
                'lines' => [['pack_spec' => '500 g', 'copies' => 4]],
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $line = ProductionLabelRequest::with('lines')->firstOrFail()->lines->first();
        $this->assertSame('500 G', $line->pack_spec);
        $product->update(['classification' => 'VT']);
        $this->get(route('production-labels.index'))
            ->assertOk()
            ->assertSee('Hiển thị tên vị thuốc cổ truyền');
        $this->post(route('production-labels.print', $line), [
            'copies_count' => 4,
            'traditional_medicine_name' => 1,
        ])->assertOk();

        $print = ProductionLabelPrint::firstOrFail();
        $this->assertSame($product->name, $print->label_data['product']);
        $this->assertSame('500 G', $print->label_data['weight']);
        $this->assertTrue($print->label_data['traditional_medicine_name']);
    }

    private function makeProductionOrder(string $packSpec, float $quantity): array
    {
        $customer = Customer::create([
            'code' => 'LABEL-WORKFLOW',
            'name' => 'Label workflow customer',
            'type' => 'Retail',
        ]);
        $product = Product::create([
            'name' => 'Herbal label product',
            'slug' => 'herbal-label-product',
            'sku' => 'LABEL-WORKFLOW',
            'unit' => 'kg',
            'classification' => 'DL',
            'origin' => 'Việt Nam',
        ]);
        $order = Order::create([
            'order_code' => 'SO-LABEL-WORKFLOW',
            'customer_id' => $customer->id,
            'order_type' => 'DL',
            'order_date' => today(),
            'delivery_date' => today()->addDays(5),
            'province_city' => 'Hà Nội',
            'status' => 'processing',
        ]);
        $item = OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'quantity' => $quantity,
            'packaging_spec' => $packSpec,
        ]);
        $productionOrder = ProductionOrder::create([
            'production_code' => 'MO-LABEL-WORKFLOW',
            'order_id' => $order->id,
            'order_item_id' => $item->id,
            'product_id' => $product->id,
            'planned_quantity' => $quantity,
            'provisional_batch_number' => 'LABEL-WORKFLOW-LOT',
            'unit' => 'kg',
            'yield_rate' => 1,
            'status' => 'production_started',
            'production_started_at' => now(),
        ]);
        ProductionFinishedBatch::create([
            'production_order_id' => $productionOrder->id,
            'product_id' => $product->id,
            'batch_number' => 'LABEL-WORKFLOW-LOT',
            'provisional_batch_number' => 'LABEL-WORKFLOW-LOT',
            'planned_quantity' => $quantity,
            'initial_quantity' => 0,
            'current_quantity' => 0,
            'pending_warehouse_quantity' => 0,
            'unit' => 'kg',
            'status' => 'planned',
        ]);

        return [$productionOrder, $product];
    }
}
