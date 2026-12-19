<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Department;
use App\Models\Order;
use App\Models\Ppcb;
use App\Models\Product;
use App\Models\ProductionFinishedBatch;
use App\Models\ProductionMakeupPlan;
use App\Models\ProductionMakeupPlanDemand;
use App\Models\ProductionMakeupPlanLine;
use App\Models\ProductionMonthlyPlan;
use App\Models\ProductionOrder;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductionMakeupPlanTest extends TestCase
{
    use RefreshDatabase;

    public function test_history_filters_makeup_and_monthly_plans_by_type_and_status(): void
    {
        $planner = User::factory()->create(['role' => 'production_planner']);
        ProductionMakeupPlan::create([
            'plan_code' => 'MPB-HISTORY',
            'status' => 'approved',
            'created_by' => $planner->id,
        ]);
        ProductionMonthlyPlan::create([
            'plan_month' => '2026-03-01',
            'status' => 'draft',
            'created_by' => $planner->id,
        ]);

        $this->actingAs($planner)->get(route('production-planning.history'))
            ->assertOk()
            ->assertSee('MPB-HISTORY')
            ->assertSee('03/2026')
            ->assertDontSee('Kế hoạch theo đơn hàng');

        $this->get(route('production-planning.history', ['plan_type' => 'makeup', 'status' => 'approved']))
            ->assertOk()
            ->assertSee('MPB-HISTORY')
            ->assertDontSee('03/2026')
            ->assertViewHas('monthlyPlans', null);

        $this->get(route('production-planning.history', ['plan_type' => 'monthly', 'status' => 'draft', 'month' => '2026-03']))
            ->assertOk()
            ->assertSee('03/2026')
            ->assertDontSee('MPB-HISTORY')
            ->assertViewHas('makeupPlans', null);

        $this->get(route('production-planning.history', ['plan_type' => 'invalid']))
            ->assertSessionHasErrors('plan_type');
    }

    public function test_planner_can_create_makeup_plan_with_an_additional_product_when_no_shortage_exists(): void
    {
        $planner = User::factory()->create(['role' => 'production_planner']);
        $defaultPpcb = Ppcb::create(['ma' => 'MAKEUP-DEFAULT', 'ten_ppcb' => 'Default processing method']);
        $selectedPpcb = Ppcb::create(['ma' => 'MAKEUP-SELECTED', 'ten_ppcb' => 'Selected processing method']);
        $product = Product::create([
            'name' => 'Supplementary production product',
            'slug' => 'supplementary-production-product',
            'sku' => 'MAKEUP-SUPPLEMENTARY',
            'unit' => 'kg',
            'classification' => 'DL',
            'ppcb_id' => $defaultPpcb->id,
        ]);

        $this->actingAs($planner)
            ->get(route('production-planning.index'))
            ->assertOk()
            ->assertSee($selectedPpcb->ten_ppcb)
            ->assertSee('data-extra-classification', false)
            ->assertSee("addButton.addEventListener('click'", false);

        $this->actingAs($planner)
            ->post(route('production-makeup-plans.store'), [
                'extra_lines' => [
                    ['product_id' => $product->id, 'ppcb_id' => $selectedPpcb->id, 'planned_quantity' => 3],
                ],
            ])
            ->assertRedirect(route('production-planning.index'));

        $plan = ProductionMakeupPlan::with('lines.demands')->sole();
        $this->assertSame('pending_approval', $plan->status);
        $this->assertCount(1, $plan->lines);
        $this->assertSame($product->id, $plan->lines->first()->product_id);
        $this->assertSame($selectedPpcb->id, $plan->lines->first()->ppcb_id);
        $this->assertEquals(3, $plan->lines->first()->planned_quantity);
        $this->assertCount(0, $plan->lines->first()->demands);
    }

    public function test_shortages_are_grouped_and_planned_quantities_link_to_earliest_due_orders(): void
    {
        $planner = User::factory()->create(['role' => 'production_planner']);
        $director = User::factory()->create(['role' => 'general_director']);
        $customer = Customer::create([
            'code' => 'MAKEUP-CUSTOMER',
            'name' => 'Makeup Plan Customer',
            'type' => 'Retail',
        ]);
        $shortProduct = Product::create([
            'name' => 'Shortage product',
            'slug' => 'makeup-shortage-product',
            'sku' => 'MAKEUP-SHORT',
            'unit' => 'kg',
            'classification' => 'DL',
        ]);
        $extraProduct = Product::create([
            'name' => 'Additional product',
            'slug' => 'makeup-additional-product',
            'sku' => 'MAKEUP-EXTRA',
            'unit' => 'kg',
            'classification' => 'DL',
        ]);
        $earlierOrder = $this->createBackorder($customer->id, $shortProduct->id, 'SO-MAKEUP-EARLY', 4, today()->addDays(2));
        $laterOrder = $this->createBackorder($customer->id, $shortProduct->id, 'SO-MAKEUP-LATE', 6, today()->addDays(5));

        $this->actingAs($planner)
            ->get(route('production-planning.index'))
            ->assertOk()
            ->assertSee($shortProduct->name)
            ->assertSee('10.0000')
            ->assertSee($earlierOrder->order_code)
            ->assertSee($laterOrder->order_code);

        $this->actingAs($planner)
            ->post(route('production-makeup-plans.store'), [
                'include_shortages' => [$shortProduct->id],
                'shortage_quantities' => [$shortProduct->id => 7],
                'extra_lines' => [
                    ['product_id' => $extraProduct->id, 'planned_quantity' => 2],
                ],
            ])
            ->assertRedirect(route('production-planning.index'));

        $plan = ProductionMakeupPlan::with('lines.demands')->sole();
        $this->assertSame('pending_approval', $plan->status);
        $this->assertEquals(7, $plan->lines->firstWhere('product_id', $shortProduct->id)->planned_quantity);
        $this->assertEquals(2, $plan->lines->firstWhere('product_id', $extraProduct->id)->planned_quantity);
        $demandRows = ProductionMakeupPlanDemand::with('orderItem.order')
            ->orderBy('id')
            ->get();
        $this->assertCount(2, $demandRows);
        $this->assertSame($earlierOrder->id, $demandRows[0]->orderItem->order_id);
        $this->assertEquals(4, $demandRows[0]->planned_quantity);
        $this->assertSame($laterOrder->id, $demandRows[1]->orderItem->order_id);
        $this->assertEquals(3, $demandRows[1]->planned_quantity);
        $this->assertSame(0, ProductionOrder::count());

        $this->actingAs($planner)
            ->get(route('production-planning.index'))
            ->assertOk()
            ->assertSee('3.0000')
            ->assertDontSee('10.0000');

        $this->actingAs($director)
            ->post(route('production-makeup-plans.approve', $plan))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame('approved', $plan->fresh()->status);
        $productionOrders = ProductionOrder::whereNotNull('production_makeup_plan_line_id')->get();
        $this->assertCount(2, $productionOrders);
        $this->assertSame(['released'], $productionOrders->pluck('status')->unique()->values()->all());
    }

    public function test_planning_notification_excludes_orders_covered_by_pending_or_approved_makeup_plans(): void
    {
        $planningDepartment = Department::firstOrCreate(['code' => 'KE-HOACH'], ['name' => 'Kế hoạch']);
        $planner = User::factory()->create(['department_id' => $planningDepartment->id]);
        $customer = Customer::create([
            'code' => 'MAKEUP-NOTIFY-CUSTOMER',
            'name' => 'Makeup Notification Customer',
            'type' => 'Retail',
        ]);
        $product = Product::create([
            'name' => 'Notification shortage product',
            'slug' => 'makeup-notification-shortage',
            'sku' => 'MAKEUP-NOTIFY',
            'unit' => 'kg',
            'classification' => 'DL',
        ]);
        $coveredOrder = $this->createBackorder($customer->id, $product->id, 'SO-MAKEUP-NOTIFY-COVERED', 4, today()->addDays(1));
        $uncoveredOrder = $this->createBackorder($customer->id, $product->id, 'SO-MAKEUP-NOTIFY-OPEN', 2, today()->addDays(2));

        $readPlanningNotificationCount = function () use ($planner): int {
            $items = collect($this->actingAs($planner)->getJson(route('notifications.summary'))->assertOk()->json('items'));

            return (int) ($items->firstWhere('label', 'Nhu cầu chờ kế hoạch sản xuất bù')['count'] ?? 0);
        };
        $this->assertSame(2, $readPlanningNotificationCount());

        $plan = ProductionMakeupPlan::create([
            'plan_code' => 'MPB-NOTIFY-TEST',
            'status' => 'pending_approval',
        ]);
        $line = ProductionMakeupPlanLine::create([
            'production_makeup_plan_id' => $plan->id,
            'product_id' => $product->id,
            'planned_quantity' => 4,
            'unit' => 'kg',
        ]);
        $line->demands()->create([
            'order_item_id' => $coveredOrder->items->first()->id,
            'planned_quantity' => 4,
        ]);

        $this->assertSame(1, $readPlanningNotificationCount());

        $plan->update(['status' => 'approved']);

        $this->assertSame(1, $readPlanningNotificationCount());
        $this->assertSame('pending_planning', $uncoveredOrder->fresh()->status);

        $secondPlan = ProductionMakeupPlan::create([
            'plan_code' => 'MPB-NOTIFY-SECOND',
            'status' => 'approved',
        ]);
        $secondLine = ProductionMakeupPlanLine::create([
            'production_makeup_plan_id' => $secondPlan->id,
            'product_id' => $product->id,
            'planned_quantity' => 2,
            'unit' => 'kg',
        ]);
        $secondLine->demands()->create([
            'order_item_id' => $uncoveredOrder->items->first()->id,
            'planned_quantity' => 2,
        ]);

        $this->assertSame(0, $readPlanningNotificationCount());
    }

    public function test_demand_reconciliation_counts_passed_output_even_after_an_earlier_batch_shipped(): void
    {
        $customer = Customer::create([
            'code' => 'MAKEUP-SHIP-CUSTOMER',
            'name' => 'Makeup Shipment Customer',
            'type' => 'Retail',
        ]);
        $product = Product::create([
            'name' => 'Shipped makeup product',
            'slug' => 'shipped-makeup-product',
            'sku' => 'MAKEUP-SHIPPED',
            'unit' => 'kg',
            'classification' => 'DL',
        ]);
        $plan = ProductionMakeupPlan::create([
            'plan_code' => 'MPB-SHIP-TEST',
            'status' => 'approved',
        ]);
        $line = ProductionMakeupPlanLine::create([
            'production_makeup_plan_id' => $plan->id,
            'product_id' => $product->id,
            'planned_quantity' => 8,
            'unit' => 'kg',
        ]);
        $earlierOrder = $this->createBackorder($customer->id, $product->id, 'SO-MAKEUP-SHIP-EARLY', 4, today()->addDays(1));
        $laterOrder = $this->createBackorder($customer->id, $product->id, 'SO-MAKEUP-SHIP-LATE', 4, today()->addDays(2));
        $line->demands()->createMany([
            ['order_item_id' => $earlierOrder->items->first()->id, 'planned_quantity' => 4, 'allocated_quantity' => 4],
            ['order_item_id' => $laterOrder->items->first()->id, 'planned_quantity' => 4, 'allocated_quantity' => 0],
        ]);
        $productionOrder = ProductionOrder::create([
            'production_code' => 'MO-MPB-SHIP-TEST',
            'production_makeup_plan_line_id' => $line->id,
            'product_id' => $product->id,
            'planned_quantity' => 8,
            'actual_quantity' => 8,
            'pending_finished_quantity' => 0,
            'unit' => 'kg',
            'yield_rate' => 1,
            'status' => 'completed',
        ]);
        ProductionFinishedBatch::create([
            'production_order_id' => $productionOrder->id,
            'product_id' => $product->id,
            'batch_number' => 'MAKEUP-SHIP-LOT-1',
            'planned_quantity' => 4,
            'initial_quantity' => 4,
            'current_quantity' => 0,
            'pending_warehouse_quantity' => 0,
            'unit' => 'kg',
            'status' => 'active',
            'qc_result' => 'passed',
            'qc_test_report_file' => 'qc-reports/makeup-ship-1.pdf',
            'qc_approved_at' => now(),
            'qa_approved_at' => now(),
            'warehouse_received_at' => now(),
        ]);
        ProductionFinishedBatch::create([
            'production_order_id' => $productionOrder->id,
            'product_id' => $product->id,
            'batch_number' => 'MAKEUP-SHIP-LOT-2',
            'planned_quantity' => 4,
            'initial_quantity' => 4,
            'current_quantity' => 4,
            'pending_warehouse_quantity' => 0,
            'unit' => 'kg',
            'status' => 'active',
            'qc_result' => 'passed',
            'qc_test_report_file' => 'qc-reports/makeup-ship-2.pdf',
            'qc_approved_at' => now(),
            'qa_approved_at' => now(),
            'warehouse_received_at' => now(),
        ]);

        $line->reconcileDemandWithQcOutput();

        $this->assertEquals(4, $line->demands()->where('order_item_id', $laterOrder->items->first()->id)->value('planned_quantity'));
    }

    private function createBackorder(int $customerId, int $productId, string $code, float $quantity, $deliveryDate): Order
    {
        $order = Order::create([
            'order_code' => $code,
            'customer_id' => $customerId,
            'order_type' => 'DL',
            'order_date' => today(),
            'delivery_date' => $deliveryDate,
            'province_city' => 'Hà Nội',
            'status' => 'pending_planning',
            'sales_approved_at' => now(),
        ]);
        $order->items()->create([
            'product_id' => $productId,
            'quantity' => $quantity,
            'packaging_spec' => '1',
        ]);

        return $order->load('items');
    }
}
