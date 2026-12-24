<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\InventoryMovement;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductBom;
use App\Models\ProductBomItem;
use App\Models\ProductionFinishedBatch;
use App\Models\ProductionMaterialLot;
use App\Models\ProductionOrder;
use App\Models\SalesOrderLotAllocation;
use App\Models\SupplierBatch;
use App\Models\User;
use App\Services\SalesOrderPlanner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SalesOrderPlannerTest extends TestCase
{
    use RefreshDatabase;

    public function test_warehouse_cannot_allocate_finished_lot_until_qa_has_released_it(): void
    {
        $warehouseUser = User::factory()->create(['role' => 'warehouse']);
        $qcUser = User::factory()->create(['role' => 'qc']);
        $qaUser = User::factory()->create(['role' => 'qa']);
        $customer = Customer::create([
            'code' => 'CUST-QC-ALLOC-GATE',
            'name' => 'QC allocation gate customer',
            'type' => 'Retail',
        ]);
        $product = Product::create([
            'name' => 'QC allocation gate product',
            'slug' => 'qc-allocation-gate-product',
            'sku' => 'QC-ALLOC-GATE',
            'unit' => 'kg',
            'classification' => 'VT',
        ]);
        $order = Order::create([
            'order_code' => 'SO-QC-ALLOC-GATE',
            'customer_id' => $customer->id,
            'order_type' => 'VT',
            'order_date' => today(),
            'delivery_date' => today()->addDays(2),
            'province_city' => 'Hà Nội',
            'status' => 'pending_warehouse_check',
            'sales_approved_at' => now(),
        ]);
        $order->items()->create([
            'product_id' => $product->id,
            'quantity' => 5,
            'packaging_spec' => '1',
            'finished_quantity' => 5,
        ]);
        $batch = ProductionFinishedBatch::create([
            'product_id' => $product->id,
            'batch_number' => 'QC-ALLOC-GATE-LOT',
            'planned_quantity' => 5,
            'initial_quantity' => 5,
            'current_quantity' => 5,
            'pending_warehouse_quantity' => 0,
            'unit' => 'kg',
            'status' => 'active',
            'warehouse_received_at' => now(),
            'qc_result' => 'passed',
            'qc_test_report_file' => 'qc-reports/qc-alloc-gate.pdf',
        ]);

        $this->actingAs($warehouseUser)
            ->get(route('warehouse.sales-order-stock-checks'))
            ->assertOk()
            ->assertSee($order->order_code)
            ->assertDontSee($batch->batch_number)
            ->assertSee('Thiếu tồn');
        $batch->update([
            'qc_approved_at' => now(),
            'qc_approved_by' => $qcUser->id,
        ]);

        $this->actingAs($warehouseUser)
            ->get(route('warehouse.sales-order-stock-checks'))
            ->assertOk()
            ->assertDontSee($batch->batch_number)
            ->assertSee('Thiếu tồn');
        $this->actingAs($qaUser)
            ->post(route('qa.production-batches.release', $batch))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->actingAs($warehouseUser)
            ->get(route('warehouse.sales-order-stock-checks'))
            ->assertOk()
            ->assertSee($batch->batch_number);
    }

    public function test_warehouse_selects_fefo_stock_and_skips_qa_lot_selection(): void
    {
        $salesUser = User::factory()->create(['role' => 'sales']);
        $salesDirector = User::factory()->create(['role' => 'sales_director']);
        $warehouseUser = User::factory()->create(['role' => 'warehouse']);
        $qaUser = User::factory()->create(['role' => 'qa']);
        $customer = Customer::create([
            'code' => 'CUST-WAIT-QA',
            'name' => 'Wait QA Customer',
            'type' => 'Retail',
        ]);
        $product = Product::create([
            'name' => 'Wait QA product',
            'slug' => 'wait-qa-product',
            'sku' => 'WAIT-QA-TEST',
            'unit' => 'kg',
            'classification' => 'DLSC',
        ]);
        $batch = ProductionFinishedBatch::create([
            'product_id' => $product->id,
            'batch_number' => 'WAIT-WH-STOCK-LOT',
            'planned_quantity' => 6,
            'initial_quantity' => 6,
            'current_quantity' => 6,
            'exp_date' => today()->addMonths(6),
            'unit' => 'kg',
            'status' => 'active',
            'warehouse_received_at' => now(),
            'qc_result' => 'passed',
            'qc_test_report_file' => 'qc-reports/wait-wh-stock-lot.pdf',
            'qc_approved_at' => now(),
            'qa_approved_at' => now(),
        ]);

        $this->actingAs($salesUser)
            ->post(route('orders.store'), [
                'order_code' => 'DLSC'.today()->format('ym').'0001',
                'customer_id' => $customer->id,
                'order_type' => 'DLSC',
                'sales_approver_id' => $salesDirector->id,
                'order_date' => today()->toDateString(),
                'delivery_date' => today()->addDays(3)->toDateString(),
                'province_city' => 'Hà Nội',
                'items' => [[
                    'product_id' => $product->id,
                    'quantity' => 5,
                    'packaging_spec' => '1',
                    'finished_quantity' => 5,
                ]],
            ])
            ->assertRedirect(route('orders.index'));

        $order = Order::with('items')->sole();
        $this->assertSame('draft', $order->status);
        $this->actingAs($salesUser)
            ->post(route('orders.submit-sales', $order))
            ->assertRedirect();
        $order->refresh();
        $this->assertSame('pending_sales_approval', $order->status);
        $this->assertNull($order->qa_confirmed_at);
        $this->assertNull($order->sales_approved_at);
        $this->assertSame(0, ProductionOrder::count());
        $this->assertSame(0, SalesOrderLotAllocation::count());
        $this->assertSame(0, InventoryMovement::count());

        $this->actingAs($qaUser)
            ->get('/qa/order-batches')
            ->assertNotFound();

        $this->actingAs($warehouseUser)
            ->get(route('warehouse.sales-order-stock-checks'))
            ->assertOk()
            ->assertDontSee($order->order_code);

        $this->actingAs($salesUser)
            ->post(route('orders.approve-sales', $order))
            ->assertForbidden();

        $this->actingAs($salesDirector)
            ->get(route('sales-order-approvals.index'))
            ->assertOk()
            ->assertSee($order->order_code)
            ->assertSee($product->name);

        $this->actingAs($salesDirector)
            ->post(route('orders.reject-sales', $order), ['reason' => 'Cần xác nhận lại số lượng'])
            ->assertRedirect();
        $this->assertSame('sales_rejected', $order->fresh()->status);
        $this->assertSame('Cần xác nhận lại số lượng', $order->fresh()->sales_rejection_reason);

        $this->actingAs($salesUser)
            ->put(route('orders.update', $order), [
                'order_code' => $order->order_code,
                'customer_id' => $customer->id,
                'order_type' => 'DL',
                'sales_approver_id' => $salesDirector->id,
                'order_date' => today()->toDateString(),
                'delivery_date' => today()->addDays(3)->toDateString(),
                'province_city' => 'Hà Nội',
                'contact_person' => null,
                'notes' => null,
                'status' => 'pending_warehouse_check',
                'items' => [[
                    'id' => $order->items->first()->id,
                    'product_id' => $product->id,
                    'quantity' => 5,
                    'packaging_spec' => '1',
                    'finished_quantity' => 5,
                    'ppcb_id' => null,
                    'notes' => null,
                ]],
            ])
            ->assertRedirect(route('sales-order-approvals.index'));
        $this->actingAs($salesUser)
            ->post(route('orders.submit-sales', $order))
            ->assertRedirect();
        $this->assertSame('pending_sales_approval', $order->fresh()->status);
        $this->assertNull($order->fresh()->sales_rejection_reason);

        $this->actingAs($salesDirector)
            ->post(route('orders.approve-sales', $order))
            ->assertRedirect();

        $this->assertSame('pending_warehouse_check', $order->fresh()->status);
        $this->assertNotNull($order->fresh()->sales_approved_at);
        $this->assertSame($salesDirector->id, $order->fresh()->sales_approved_by);

        $this->actingAs($warehouseUser)
            ->get(route('warehouse.sales-order-stock-checks'))
            ->assertOk()
            ->assertSee($order->order_code)
            ->assertSee('6,00');

        $this->actingAs($warehouseUser)
            ->post(route('warehouse.sales-order-stock-checks.confirm', $order), [
                'confirmed_quantities' => [
                    $order->items->first()->id => 5,
                ],
                'lot_quantities' => [
                    $order->items->first()->id => [
                    'production_finished_batch_id' => [$batch->id => 5],
                    ],
                ],
            ])
            ->assertRedirect(route('warehouse.sales-order-stock-checks'));

        $this->assertSame('ready_to_ship', $order->fresh()->status);
        $this->assertNotNull($order->fresh()->qa_confirmed_at);
        $this->assertNotNull($order->fresh()->warehouse_stock_checked_at);
        $this->assertSame($warehouseUser->id, $order->fresh()->warehouse_stock_checked_by);
        $this->assertEquals(6, $order->items->first()->fresh()->warehouse_stock_available_quantity);
        $this->assertEquals(5, $order->items->first()->fresh()->warehouse_stock_confirmed_quantity);
        $this->assertEquals(6, $batch->fresh()->current_quantity);
        $this->assertSame(1, SalesOrderLotAllocation::count());
        $this->assertEquals(5, SalesOrderLotAllocation::sole()->reserved_quantity);
        $this->assertSame(0, InventoryMovement::count());

        $this->actingAs($qaUser)
            ->get('/qa/order-batches')
            ->assertNotFound();
    }

    public function test_smallest_reservation_shortage_is_not_treated_as_fully_available(): void
    {
        $warehouse = User::factory()->create(['role' => 'warehouse']);
        $customer = Customer::create(['code' => 'MIN-SHORT-CUST', 'name' => 'Khách', 'type' => 'Retail']);
        $product = Product::create([
            'name' => 'Sản phẩm kiểm tra', 'slug' => 'min-short-product', 'sku' => 'MIN-SHORT',
            'unit' => 'kg', 'classification' => 'DL',
        ]);
        $batch = SupplierBatch::create([
            'goods_receipt_item_id' => 1, 'product_id' => $product->id, 'batch_number' => 'MIN-SHORT-LOT',
            'initial_quantity' => 1, 'current_quantity' => 1, 'exp_date' => today()->addDay(),
            'coa_file' => 'coas/min-short.pdf', 'status' => 'active',
        ]);
        $order = Order::create([
            'order_code' => 'MIN-SHORT-ORDER', 'customer_id' => $customer->id, 'order_type' => 'DL',
            'order_date' => today(), 'delivery_date' => today(), 'province_city' => 'HN',
            'status' => 'pending_warehouse_check', 'sales_approved_at' => now(),
        ]);
        $item = $order->items()->create(['product_id' => $product->id, 'quantity' => 1]);
        $payload = fn ($quantity) => [
            'confirmed_quantities' => [$item->id => $quantity],
            'lot_quantities' => [$item->id => ['supplier_batch_id' => [$batch->id => $quantity]]],
        ];

        $this->actingAs($warehouse)->post(route('warehouse.sales-order-stock-checks.confirm', $order), $payload(1.0001))
            ->assertSessionHas('error');
        $this->assertSame(0, SalesOrderLotAllocation::count());
        $this->actingAs($warehouse)->post(route('warehouse.sales-order-stock-checks.confirm', $order), $payload(0.9999))
            ->assertSessionHas('success');
        $this->assertSame('pending_planning', $order->fresh()->status);
        $this->assertSame(0.9999, (float) SalesOrderLotAllocation::firstOrFail()->reserved_quantity);
    }

    public function test_warehouse_partial_fefo_confirmation_sends_shortage_to_planning(): void
    {
        $warehouseUser = User::factory()->create(['name' => 'Kho xác nhận', 'role' => 'warehouse']);
        $qaUser = User::factory()->create(['role' => 'qa']);
        $customer = Customer::create([
            'code' => 'CUST-STOCK-SHORTAGE',
            'name' => 'Stock shortage customer',
            'type' => 'Retail',
        ]);
        $product = Product::create([
            'name' => 'Stock shortage product',
            'slug' => 'stock-shortage-product',
            'sku' => 'STOCK-SHORTAGE-TEST',
            'unit' => 'kg',
            'classification' => 'DL',
        ]);
        $batch = SupplierBatch::create([
            'goods_receipt_item_id' => 1,
            'product_id' => $product->id,
            'batch_number' => 'STOCK-SHORTAGE-LOT',
            'initial_quantity' => 3,
            'current_quantity' => 3,
            'exp_date' => today()->addMonths(3),
            'coa_file' => 'coas/stock-shortage-lot.pdf',
            'status' => 'active',
        ]);
        $newerBatch = SupplierBatch::create([
            'goods_receipt_item_id' => 2,
            'product_id' => $product->id,
            'batch_number' => 'STOCK-SHORTAGE-LOT-2',
            'initial_quantity' => 7,
            'current_quantity' => 7,
            'exp_date' => today()->addMonths(8),
            'coa_file' => 'coas/stock-shortage-lot-2.pdf',
            'status' => 'active',
        ]);
        $order = Order::create([
            'order_code' => 'SO-STOCK-SHORTAGE-TEST',
            'customer_id' => $customer->id,
            'order_type' => 'DL',
            'order_date' => today(),
            'delivery_date' => today()->addDays(3),
            'province_city' => 'Hà Nội',
            'status' => 'pending_warehouse_check',
            'sales_approved_at' => now(),
        ]);
        $item = $order->items()->create([
            'product_id' => $product->id,
            'quantity' => 20,
            'packaging_spec' => '1',
        ]);
        $this->actingAs($warehouseUser)
            ->get(route('warehouse.sales-order-stock-checks'))
            ->assertOk()
            ->assertSee('10,00')
            ->assertSee('Thiếu');

        $this->actingAs($warehouseUser)
            ->post(route('warehouse.sales-order-stock-checks.confirm', $order), [
                'confirmed_quantities' => [$item->id => 7],
                'lot_quantities' => [
                    $item->id => [
                        'supplier_batch_id' => [
                            $batch->id => 3,
                            $newerBatch->id => 4,
                        ],
                    ],
                ],
            ])
            ->assertRedirect(route('warehouse.sales-order-stock-checks'));

        $order->refresh();
        $item->refresh();
        $this->assertSame('pending_planning', $order->status);
        $this->assertSame($warehouseUser->id, $order->warehouse_stock_checked_by);
        $this->assertNotNull($order->warehouse_stock_checked_at);
        $this->assertEquals(10, $item->warehouse_stock_available_quantity);
        $this->assertEquals(7, $item->warehouse_stock_confirmed_quantity);
        $allocations = SalesOrderLotAllocation::orderBy('id')->get();
        $this->assertCount(2, $allocations);
        $this->assertSame($batch->id, $allocations[0]->supplier_batch_id);
        $this->assertEquals(3, $allocations[0]->reserved_quantity);
        $this->assertSame($newerBatch->id, $allocations[1]->supplier_batch_id);
        $this->assertEquals(4, $allocations[1]->reserved_quantity);

        $this->actingAs($warehouseUser)
            ->get(route('orders.show', $order))
            ->assertOk()
            ->assertSee('Thiếu 13,00')
            ->assertSee('Kho xác nhận 7,00 / cần 20,00')
            ->assertSee('Tồn hệ thống lúc kiểm: 10,00')
            ->assertSee('Kho xác nhận');

        $planningUser = User::factory()->create(['role' => 'production_planner']);
        $this->actingAs($planningUser)
            ->get(route('production-planning.index'))
            ->assertOk()
            ->assertSee($order->order_code)
            ->assertSee('13,00');

        $this->assertSame('pending_planning', $order->fresh()->status);
        $this->assertSame(0, ProductionOrder::count());
    }

    public function test_selecting_a_non_fefo_lot_requires_a_reason(): void
    {
        $warehouseUser = User::factory()->create(['role' => 'warehouse']);
        $customer = Customer::create([
            'code' => 'CUST-FEFO-OVERRIDE',
            'name' => 'FEFO override customer',
            'type' => 'Retail',
        ]);
        $product = Product::create([
            'name' => 'FEFO override product',
            'slug' => 'fefo-override-product',
            'sku' => 'FEFO-OVERRIDE-TEST',
            'unit' => 'kg',
            'classification' => 'DL',
        ]);
        $earlyExpiryBatch = SupplierBatch::create([
            'goods_receipt_item_id' => 1,
            'product_id' => $product->id,
            'batch_number' => 'FEFO-EARLY',
            'initial_quantity' => 2,
            'current_quantity' => 2,
            'exp_date' => today()->addMonths(2),
            'coa_file' => 'coas/fefo-early.pdf',
            'status' => 'active',
        ]);
        $laterExpiryBatch = SupplierBatch::create([
            'goods_receipt_item_id' => 2,
            'product_id' => $product->id,
            'batch_number' => 'FEFO-LATER',
            'initial_quantity' => 4,
            'current_quantity' => 4,
            'exp_date' => today()->addMonths(8),
            'coa_file' => 'coas/fefo-later.pdf',
            'status' => 'active',
        ]);
        $earlierOrder = Order::create([
            'order_code' => 'SO-FEFO-PRIORITY-EARLY',
            'customer_id' => $customer->id,
            'order_type' => 'DL',
            'order_date' => today(),
            'delivery_date' => today()->addDays(1),
            'province_city' => 'Hà Nội',
            'status' => 'pending_warehouse_check',
            'sales_approved_at' => now(),
        ]);
        $earlierOrder->items()->create([
            'product_id' => $product->id,
            'quantity' => 5,
            'packaging_spec' => '1',
        ]);
        $order = Order::create([
            'order_code' => 'SO-FEFO-OVERRIDE-TEST',
            'customer_id' => $customer->id,
            'order_type' => 'DL',
            'order_date' => today(),
            'delivery_date' => today()->addDays(3),
            'province_city' => 'Hà Nội',
            'status' => 'pending_warehouse_check',
            'sales_approved_at' => now(),
        ]);
        $item = $order->items()->create([
            'product_id' => $product->id,
            'quantity' => 3,
            'packaging_spec' => '1',
        ]);

        $this->actingAs($warehouseUser)
            ->post(route('warehouse.sales-order-stock-checks.confirm', $order), [
                'confirmed_quantities' => [$item->id => 2],
                'lot_quantities' => [
                    $item->id => ['supplier_batch_id' => [$laterExpiryBatch->id => 2]],
                ],
            ])
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertSame(0, SalesOrderLotAllocation::count());

        $this->actingAs($warehouseUser)
            ->post(route('warehouse.sales-order-stock-checks.confirm', $order), [
                'confirmed_quantities' => [$item->id => 2],
                'lot_quantities' => [
                    $item->id => ['supplier_batch_id' => [$laterExpiryBatch->id => 2]],
                ],
                'fefo_override_reasons' => [$item->id => 'Đơn gấp, cần giữ lô gần hạn cho đơn giao trước'],
            ])
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertSame(0, SalesOrderLotAllocation::count());

        $this->actingAs($warehouseUser)
            ->post(route('warehouse.sales-order-stock-checks.confirm', $order), [
                'confirmed_quantities' => [$item->id => 2],
                'lot_quantities' => [
                    $item->id => ['supplier_batch_id' => [$laterExpiryBatch->id => 2]],
                ],
                'fefo_override_reasons' => [$item->id => 'Đơn gấp, cần giữ lô gần hạn cho đơn giao trước'],
                'order_priority_override_reasons' => [$item->id => 'Đơn này đã cam kết giao trước theo xác nhận khách hàng'],
            ])
            ->assertRedirect(route('warehouse.sales-order-stock-checks'));

        $allocation = SalesOrderLotAllocation::sole();
        $this->assertSame($laterExpiryBatch->id, $allocation->supplier_batch_id);
        $this->assertSame('Đơn gấp, cần giữ lô gần hạn cho đơn giao trước', $allocation->fefo_override_reason);
        $this->assertSame('Đơn này đã cam kết giao trước theo xác nhận khách hàng', $allocation->order_priority_override_reason);
        $this->assertFalse(SalesOrderLotAllocation::where('supplier_batch_id', $earlyExpiryBatch->id)->exists());

        $this->actingAs($warehouseUser)
            ->get(route('orders.show', $order))
            ->assertOk()
            ->assertSee('Ngoại lệ FEFO: Đơn gấp, cần giữ lô gần hạn cho đơn giao trước')
            ->assertSee('Ưu tiên đơn giao muộn hơn: Đơn này đã cam kết giao trước theo xác nhận khách hàng');
    }

    public function test_shortage_creates_bom_material_demand_without_decrementing_inventory(): void
    {
        $customer = Customer::create([
            'code' => 'CUST-PLAN-1',
            'name' => 'Planner Test Customer',
            'type' => 'Retail',
        ]);
        $finishedProduct = Product::create([
            'name' => 'Hoài Sơn thái lát',
            'slug' => 'hoai-son-thai-lat-planner-test',
            'sku' => 'HS-PLANNER-TEST',
            'unit' => 'kg',
            'classification' => 'VT',
        ]);
        $rawProduct = Product::create([
            'name' => 'Củ mài',
            'slug' => 'cu-mai-planner-test',
            'sku' => 'CM-PLANNER-TEST',
            'unit' => 'kg',
            'classification' => 'DL',
        ]);
        $order = Order::create([
            'order_code' => 'SO-PLANNER-TEST',
            'customer_id' => $customer->id,
            'order_type' => 'VT',
            'order_date' => today(),
            'delivery_date' => today()->addDays(7),
            'province_city' => 'Hà Nội',
            'status' => 'pending_planning',
            'qa_confirmed_at' => now(),
        ]);
        $orderItem = OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $finishedProduct->id,
            'quantity' => 100,
            'packaging_spec' => '1',
            'finished_quantity' => 100,
        ]);
        $bom = ProductBom::create([
            'product_id' => $finishedProduct->id,
            'version' => 1,
            'output_quantity' => 100,
            'output_unit' => 'kg',
            'yield_rate' => 0.834,
            'is_active' => true,
        ]);
        ProductBomItem::create([
            'product_bom_id' => $bom->id,
            'component_product_id' => $rawProduct->id,
            'quantity' => 100,
            'unit' => 'kg',
        ]);
        $planningUser = User::factory()->create(['role' => 'production_planner']);
        $this->actingAs($planningUser)
            ->get(route('production-planning.index'))
            ->assertOk()
            ->assertSee('Nhu cầu')
            ->assertSee($finishedProduct->name)
            ->assertSee('Tổng còn thiếu chưa có kế hoạch')
            ->assertSee('100,00')
            ->assertSee('Sản lượng kế hoạch bù');

        $hasProductionShortage = app(SalesOrderPlanner::class)->plan($order, null, [$orderItem->id => 150]);

        $this->assertTrue($hasProductionShortage);
        $this->assertSame('pending_production_approval', $order->fresh()->status);

        $productionOrder = ProductionOrder::with('materials')->sole();
        $this->assertSame('pending_director_approval', $productionOrder->status);
        $this->assertNull($productionOrder->provisional_batch_number);
        $this->assertEquals(150, $productionOrder->planned_quantity);
        $this->assertNull($productionOrder->product_bom_id);
        $this->assertSame(0, $productionOrder->materials->count());
        $this->assertSame(0, InventoryMovement::count());
        $this->assertSame(0, $productionOrder->finishedBatches()->count());

        $warehouseUser = User::factory()->create(['role' => 'warehouse']);
        $this->actingAs($warehouseUser)
            ->post(route('production-orders.issue-materials', $productionOrder), ['lots' => [1 => 100]])
            ->assertSessionHas('error');

        $director = User::factory()->create(['role' => 'general_director']);
        $this->actingAs($director)
            ->get(route('production-planning.approvals'))
            ->assertOk()
            ->assertSee($order->order_code)
            ->assertSee($productionOrder->production_code);

        $this->actingAs($director)
            ->post(route('production-planning.approve', $order))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame('waiting_production', $order->fresh()->status);
        $this->assertSame($director->id, $order->fresh()->production_plan_approved_by);
        $this->assertNotNull($order->fresh()->production_plan_approved_at);
        $this->assertSame('released', $productionOrder->fresh()->status);
        $this->assertSame(0, ProductionFinishedBatch::count());
        $this->assertSame(0, ProductionMaterialLot::count());
    }

    public function test_sufficient_lot_stock_is_reserved_without_decrementing_physical_quantity(): void
    {
        $customer = Customer::create([
            'code' => 'CUST-RESERVE-1',
            'name' => 'Reservation Test Customer',
            'type' => 'Retail',
        ]);
        $product = Product::create([
            'name' => 'Dược liệu có sẵn',
            'slug' => 'duoc-lieu-co-san-reserve-test',
            'sku' => 'DL-RESERVE-TEST',
            'unit' => 'kg',
            'classification' => 'DL',
        ]);
        $batch = SupplierBatch::create([
            'goods_receipt_item_id' => 1,
            'product_id' => $product->id,
            'batch_number' => 'LOT-RESERVE-TEST',
            'initial_quantity' => 15,
            'current_quantity' => 15,
            'status' => 'active',
        ]);
        $order = Order::create([
            'order_code' => 'SO-RESERVE-TEST',
            'customer_id' => $customer->id,
            'order_type' => 'DL',
            'order_date' => today(),
            'delivery_date' => today()->addDays(5),
            'province_city' => 'Hà Nội',
            'status' => 'pending_planning',
            'qa_confirmed_at' => now(),
        ]);
        $item = $order->items()->create([
            'product_id' => $product->id,
            'quantity' => 10,
            'packaging_spec' => '1',
            'finished_quantity' => 10,
        ]);
        $item->lotAllocations()->create([
            'supplier_batch_id' => $batch->id,
            'reserved_quantity' => 10,
            'status' => 'reserved',
        ]);

        $hasProductionShortage = app(SalesOrderPlanner::class)->plan($order, null);

        $this->assertFalse($hasProductionShortage);
        $this->assertSame('ready_to_ship', $order->fresh()->status);
        $this->assertEquals(15, $batch->fresh()->current_quantity);
        $this->assertEquals(10, SalesOrderLotAllocation::sole()->reserved_quantity);
        $this->assertSame(0, InventoryMovement::count());
    }
}
