<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\FleetTrip;
use App\Models\FleetVehicle;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductBom;
use App\Models\ProductionFinishedBatch;
use App\Models\ProductionOrder;
use App\Models\PurchaseOrder;
use App\Models\SalesOrderLotAllocation;
use App\Models\SalesOrderReturn;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DeliveryWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_dispatch_can_select_an_active_company_vehicle_and_another_driver(): void
    {
        $planning = User::factory()->create(['role' => 'planning']);
        $warehouse = User::factory()->create(['role' => 'warehouse']);
        $defaultDriver = User::factory()->create(['position' => 'Lái Xe']);
        $otherDriver = User::factory()->create(['position' => 'Lái Xe']);
        $vehicle = FleetVehicle::create([
            'plate' => '29C-600', 'name' => 'Xe công ty', 'driver_id' => $defaultDriver->id, 'odometer_km' => 0,
        ]);
        $inactive = FleetVehicle::create([
            'plate' => '29C-601', 'name' => 'Xe ngừng chạy', 'driver_id' => $defaultDriver->id, 'odometer_km' => 0, 'active' => false,
        ]);
        [$order, $batch] = $this->packedOrder();

        $this->actingAs($planning)->get(route('delivery-planning.index'))
            ->assertOk()->assertSee('Chọn xe công ty')->assertSee($vehicle->plate)
            ->assertSee('data-driver-id="'.$defaultDriver->id.'"', false)
            ->assertDontSee($inactive->plate);
        $this->actingAs($planning)->post(route('delivery-planning.assign', $order), [
            'vehicle_id' => $vehicle->id, 'scheduled_date' => today()->toDateString(),
        ])->assertSessionHasErrors('driver_name');
        $this->actingAs($planning)->post(route('delivery-planning.assign', $order), [
            'vehicle_id' => $inactive->id, 'driver_id' => $otherDriver->id, 'scheduled_date' => today()->toDateString(),
        ])->assertSessionHasErrors('vehicle_id');
        $this->actingAs($planning)->post(route('delivery-planning.assign', $order), [
            'vehicle_id' => $vehicle->id, 'driver_id' => $otherDriver->id, 'scheduled_date' => today()->toDateString(),
        ])->assertSessionHas('success');

        $assignment = $order->deliveryAssignments()->sole();
        $this->assertSame($vehicle->plate, $assignment->vehicle_plate);
        $this->assertSame($otherDriver->id, $assignment->driver_id);
        $this->assertSame($defaultDriver->id, $vehicle->fresh()->driver_id);
        $this->actingAs($warehouse)->post(route('warehouse.sales-orders.ship', $order))->assertSessionHas('success');
        $this->assertEquals(6, $batch->fresh()->current_quantity);
    }

    public function test_dispatch_can_use_a_company_vehicle_with_an_external_driver(): void
    {
        $planning = User::factory()->create(['role' => 'planning']);
        $driver = User::factory()->create(['position' => 'Lái Xe']);
        $vehicle = FleetVehicle::create([
            'plate' => '29C-602', 'name' => 'Xe công ty', 'driver_id' => $driver->id, 'odometer_km' => 0,
        ]);
        [$order] = $this->packedOrder();

        $this->actingAs($planning)->post(route('delivery-planning.assign', $order), [
            'vehicle_id' => $vehicle->id, 'driver_name' => 'Lái xe thay thế', 'scheduled_date' => today()->toDateString(),
        ])->assertSessionHas('success');
        $assignment = $order->deliveryAssignments()->sole();
        $this->assertSame($vehicle->plate, $assignment->vehicle_plate);
        $this->assertNull($assignment->driver_id);
        $this->assertSame('Lái xe thay thế', $assignment->driver_name);
    }

    public function test_fleet_trip_is_usable_by_the_existing_warehouse_shipment_workflow(): void
    {
        $planning = User::factory()->create(['role' => 'planning']);
        $warehouse = User::factory()->create(['role' => 'warehouse']);
        $driver = User::factory()->create(['position' => 'Lái Xe']);
        $vehicle = FleetVehicle::create(['plate' => '29C-555', 'name' => 'Xe công ty', 'odometer_km' => 0]);
        [$order, $batch] = $this->packedOrder();

        $this->actingAs($planning)->post(route('fleet.trips.store'), [
            'vehicle_id' => $vehicle->id,
            'driver_id' => $driver->id,
            'starts_at' => now()->addDay()->toDateTimeString(),
            'ends_at' => now()->addDay()->addHour()->toDateTimeString(),
            'stops' => "Kho\nKhách",
            'order_ids' => [$order->id],
        ])->assertSessionHas('success');
        $this->actingAs($warehouse)->get(route('warehouse.sales-orders.confirm-form', $order))
            ->assertOk()->assertSee('29C-555');
        $this->actingAs($warehouse)->post(route('warehouse.sales-orders.ship', $order))->assertSessionHas('success');
        $this->assertEquals(6, $batch->fresh()->current_quantity);
        $this->assertNotNull(FleetTrip::sole()->assignments()->sole()->shipped_at);
        $this->actingAs($planning)->patch(route('fleet.trips.update', FleetTrip::sole()), ['status' => 'running'])->assertSessionHas('success');
    }

    public function test_original_dispatch_warns_about_a_fleet_trip_on_the_same_day(): void
    {
        $planning = User::factory()->create(['role' => 'planning']);
        $driver = User::factory()->create(['position' => 'Lái Xe']);
        $vehicle = FleetVehicle::create(['plate' => '29C-555', 'name' => 'Xe công ty', 'odometer_km' => 0]);
        [$order] = $this->packedOrder();
        $this->actingAs($planning)->post(route('fleet.trips.store'), [
            'vehicle_id' => $vehicle->id, 'driver_id' => $driver->id,
            'starts_at' => today()->addDay()->setTime(8, 0)->toDateTimeString(),
            'ends_at' => today()->addDay()->setTime(10, 0)->toDateTimeString(),
            'stops' => 'Kho đến khách',
        ])->assertSessionHas('success');
        $this->actingAs($planning)->post(route('delivery-planning.assign', $order), [
            'vehicle_plate' => $vehicle->plate,
            'driver_id' => $driver->id,
            'scheduled_date' => today()->addDay()->toDateString(),
        ])->assertSessionHas('success')->assertSessionHas('warning', fn ($warnings) => count($warnings) === 1);
        $this->assertSame(1, $order->deliveryAssignments()->count());
    }

    public function test_delivery_follows_packing_vehicle_assignment_shipment_and_sales_tracking(): void
    {
        $planning = User::factory()->create(['role' => 'planning']);
        $warehouse = User::factory()->create(['role' => 'warehouse']);
        $production = User::factory()->create(['role' => 'production']);
        $sales = User::factory()->create(['role' => 'sales']);
        [$order] = $this->packedOrder();
        $order->update(['production_packaged_at' => null]);
        $item = $order->items()->sole();

        $this->actingAs($planning)->get(route('delivery-planning.index'))->assertOk()->assertDontSee($order->order_code);
        $this->actingAs($planning)->post(route('delivery-planning.assign', $order), $this->vehiclePayload())->assertSessionHas('error');
        $this->actingAs($sales)->get(route('delivery-tracking.index'))->assertOk()->assertDontSee($order->order_code);
        $this->actingAs($production)->post(route('production.sales-orders.packing.confirm', $order), ['items' => [$item->id => 4]])->assertSessionHas('success');
        $this->actingAs($planning)->get(route('delivery-planning.index'))->assertOk()->assertSee($order->order_code);
        $this->actingAs($warehouse)->post(route('warehouse.sales-orders.ship', $order))->assertSessionHas('error');
        $this->actingAs($planning)->post(route('delivery-planning.assign', $order), $this->vehiclePayload())->assertSessionHas('success');
        $this->actingAs($planning)->post(route('delivery-planning.assign', $order), $this->vehiclePayload())->assertSessionHas('error');
        $this->actingAs($warehouse)->post(route('warehouse.sales-orders.ship', $order))->assertSessionHas('success');
        $this->actingAs($sales)->get(route('delivery-tracking.index'))->assertOk()->assertSee($order->order_code);
        $this->actingAs($sales)->post(route('delivery-tracking.lock', $order))->assertSessionHas('error');
        $this->actingAs($sales)->post(route('delivery-tracking.confirm', $order))->assertSessionHas('success');
        $this->actingAs($sales)->post(route('delivery-tracking.lock', $order))->assertSessionHas('success');
    }

    public function test_vehicle_assigned_before_current_packing_must_be_replaced(): void
    {
        $planning = User::factory()->create(['role' => 'planning']);
        $warehouse = User::factory()->create(['role' => 'warehouse']);
        [$order] = $this->packedOrder();
        $assignment = $this->assignVehicle($order);
        $assignment->forceFill(['created_at' => now()->subMinute()])->save();

        $this->actingAs($warehouse)->post(route('warehouse.sales-orders.ship', $order))->assertSessionHas('error');
        $this->actingAs($planning)->get(route('delivery-planning.index'))->assertOk()->assertSee('cần hủy và phân bổ lại');
        $this->actingAs($planning)->delete(route('delivery-planning.unassign', $assignment))->assertSessionHas('success');
        $this->actingAs($planning)->post(route('delivery-planning.assign', $order), $this->vehiclePayload())->assertSessionHas('success');
        $this->actingAs($warehouse)->post(route('warehouse.sales-orders.ship', $order))->assertSessionHas('success');
    }

    public function test_warehouse_cannot_ship_until_planning_assigns_a_vehicle(): void
    {
        $planning = User::factory()->create(['role' => 'planning']);
        $warehouse = User::factory()->create(['role' => 'warehouse']);
        [$order, $batch] = $this->packedOrder();

        $this->actingAs($warehouse)
            ->post(route('warehouse.sales-orders.ship', $order))
            ->assertSessionHas('error');
        $this->assertEquals(10, $batch->fresh()->current_quantity);
        $this->assertSame('ready_to_ship', $order->fresh()->status);

        $this->actingAs($warehouse)
            ->post(route('delivery-planning.assign', $order), $this->vehiclePayload())
            ->assertForbidden();

        $this->actingAs($planning)
            ->post(route('delivery-planning.assign', $order), $this->vehiclePayload())
            ->assertSessionHas('success');
        $this->actingAs($planning)
            ->get(route('delivery-planning.index'))
            ->assertOk()
            ->assertSee('29C-123.45');
        $this->actingAs($warehouse)
            ->get(route('warehouse.sales-orders.confirm-form', $order))
            ->assertOk()
            ->assertSee('29C-123.45');

        $this->actingAs($warehouse)
            ->post(route('warehouse.sales-orders.ship', $order))
            ->assertSessionHas('success');

        $this->assertEquals(6, $batch->fresh()->current_quantity);
        $this->assertSame('completed', $order->fresh()->status);
        $this->assertNotNull($order->deliveryAssignments()->sole()->shipped_at);
    }

    public function test_assignment_can_only_be_removed_before_shipment(): void
    {
        $planning = User::factory()->create(['role' => 'planning']);
        $warehouse = User::factory()->create(['role' => 'warehouse']);
        [$order] = $this->packedOrder();
        $assignment = $this->assignVehicle($order);

        $this->actingAs($warehouse)
            ->delete(route('delivery-planning.unassign', $assignment))
            ->assertForbidden();
        $this->actingAs($planning)
            ->delete(route('delivery-planning.unassign', $assignment))
            ->assertSessionHas('success');
        $this->assertSame(0, $order->deliveryAssignments()->count());

        $shipped = $this->assignVehicle($order);
        $shipped->update(['shipped_at' => now()]);
        $this->actingAs($planning)
            ->delete(route('delivery-planning.unassign', $shipped))
            ->assertSessionHas('error');
        $this->assertSame(1, $order->deliveryAssignments()->count());
    }

    public function test_sales_confirms_delivery_then_locks_order_and_warehouse_stops_receiving_returns(): void
    {
        $sales = User::factory()->create(['role' => 'sales']);
        $warehouse = User::factory()->create(['role' => 'warehouse']);
        [$order, , $allocation] = $this->shippedOrder();

        $this->actingAs($warehouse)
            ->post(route('delivery-tracking.confirm', $order))
            ->assertForbidden();

        $this->actingAs($sales)
            ->get(route('delivery-tracking.index'))
            ->assertOk()
            ->assertSee($order->order_code);
        $this->actingAs($sales)
            ->post(route('delivery-tracking.lock', $order))
            ->assertSessionHas('error');

        $this->actingAs($sales)
            ->post(route('delivery-tracking.confirm', $order))
            ->assertSessionHas('success');
        $this->assertNotNull($order->fresh()->delivery_confirmed_at);
        $this->actingAs($sales)
            ->post(route('delivery-tracking.confirm', $order))
            ->assertSessionHas('error');

        $this->actingAs($sales)
            ->post(route('delivery-tracking.lock', $order))
            ->assertSessionHas('success');
        $this->assertNotNull($order->fresh()->locked_at);

        $this->actingAs($warehouse)
            ->post(route('warehouse.customer-returns.receive', $order), [
                'items' => [$allocation->id => ['quantity' => 1]],
            ])
            ->assertSessionHas('error');
        $this->assertSame(0, SalesOrderReturn::count());
    }

    public function test_reported_delivery_issue_blocks_lock_until_warehouse_receives_the_return(): void
    {
        $sales = User::factory()->create(['role' => 'sales']);
        $warehouse = User::factory()->create(['role' => 'warehouse']);
        $qc = User::factory()->create(['role' => 'qc']);
        [$order, , $allocation] = $this->shippedOrder();
        $order->update(['delivery_confirmed_at' => now()]);

        $this->actingAs($sales)
            ->post(route('delivery-tracking.issue', $order), ['issue_note' => 'Bao bì rách'])
            ->assertSessionHas('success');
        $this->actingAs($warehouse)
            ->get(route('warehouse.customer-returns'))
            ->assertOk()
            ->assertSee('Bao bì rách');

        $this->actingAs($sales)
            ->post(route('delivery-tracking.lock', $order))
            ->assertSessionHas('error');

        $this->actingAs($warehouse)
            ->post(route('warehouse.customer-returns.receive', $order), [
                'items' => [$allocation->id => ['quantity' => 1]],
            ])
            ->assertSessionHas('success');
        $this->actingAs($sales)
            ->post(route('delivery-tracking.lock', $order))
            ->assertSessionHas('error');

        $this->actingAs($qc)
            ->patch(route('warehouse.customer-returns.inspect', SalesOrderReturn::sole()->items()->sole()), [
                'decision' => 'discard',
                'inspection_note' => 'Hủy hàng hỏng.',
            ])
            ->assertSessionHas('success');
        $this->actingAs($sales)
            ->post(route('delivery-tracking.lock', $order))
            ->assertSessionHas('success');
    }

    public function test_director_can_reject_a_production_plan_and_cancel_the_order(): void
    {
        $director = User::factory()->create(['role' => 'director']);
        [$order, $batch, $allocation] = $this->packedOrder();
        $item = $order->items()->sole();
        $bom = ProductBom::create([
            'product_id' => $item->product_id,
            'version' => 1,
            'output_quantity' => 5,
            'output_unit' => 'kg',
            'yield_rate' => 1,
            'is_active' => true,
        ]);
        $productionOrder = ProductionOrder::create([
            'production_code' => 'MO-CANCEL-1',
            'order_id' => $order->id,
            'order_item_id' => $item->id,
            'product_bom_id' => $bom->id,
            'product_id' => $item->product_id,
            'planned_quantity' => 2,
            'unit' => 'kg',
            'yield_rate' => 1,
            'status' => 'pending_director_approval',
        ]);
        $order->update(['status' => 'pending_production_approval']);

        $this->actingAs($director)
            ->post(route('production-planning.reject', $order), ['reason' => 'Không đủ năng lực', 'decision' => 'cancel'])
            ->assertSessionHas('success');

        $this->assertSame('cancelled', $order->fresh()->status);
        $this->assertSame('Không đủ năng lực', $order->fresh()->production_plan_rejection_reason);
        $this->assertSame('cancelled', $allocation->fresh()->status);
        $this->assertDatabaseMissing('production_orders', ['id' => $productionOrder->id]);
    }

    public function test_director_rejection_without_cancel_returns_the_plan_to_planning(): void
    {
        $director = User::factory()->create(['role' => 'director']);
        [$order, , $allocation] = $this->packedOrder();
        $order->update(['status' => 'pending_production_approval']);

        $this->actingAs($director)
            ->post(route('production-planning.reject', $order), ['reason' => 'Làm lại lệnh'])
            ->assertSessionHas('success');

        $this->assertSame('pending_planning', $order->fresh()->status);
        $this->assertSame('reserved', $allocation->fresh()->status);
    }

    public function test_purchase_order_approval_and_rejection_are_recorded(): void
    {
        $sales = User::factory()->create(['role' => 'sales']);
        $director = User::factory()->create(['role' => 'sales_director']);
        $supplier = Supplier::create(['name' => 'PO approval supplier', 'code' => 'PO-APPROVAL-1']);
        $purchaseOrder = PurchaseOrder::create([
            'po_number' => 'PO-APPROVAL-1',
            'supplier_id' => $supplier->id,
            'user_id' => $sales->id,
            'order_date' => today(),
            'status' => 'pending',
        ]);

        $this->actingAs($director)
            ->post(route('purchase-orders.reject', $purchaseOrder), ['rejection_reason' => 'Giá mua quá cao'])
            ->assertSessionHas('success');
        $purchaseOrder->refresh();
        $this->assertSame('rejected', $purchaseOrder->status);
        $this->assertSame('Giá mua quá cao', $purchaseOrder->rejection_reason);
        $this->assertSame($director->id, $purchaseOrder->rejected_by);
        $this->assertNotNull($purchaseOrder->rejected_at);
        $this->actingAs($sales)
            ->get(route('purchase-orders.show', $purchaseOrder))
            ->assertSee('Giá mua quá cao')
            ->assertSee($director->name);

        $this->actingAs($sales)->post(route('purchase-orders.submit', $purchaseOrder))->assertSessionHas('success');
        $this->assertNull($purchaseOrder->fresh()->rejection_reason);
        $this->assertNull($purchaseOrder->fresh()->rejected_by);

        $this->actingAs($director)
            ->post(route('purchase-orders.approve', $purchaseOrder))
            ->assertSessionHas('success');
        $purchaseOrder->refresh();
        $this->assertSame('approved', $purchaseOrder->status);
        $this->assertSame($director->id, $purchaseOrder->approved_by);
        $this->assertNotNull($purchaseOrder->approved_at);
    }

    private function vehiclePayload(): array
    {
        return [
            'vehicle_plate' => '29c-123.45',
            'driver_name' => 'Nguyễn Văn Lái',
            'driver_phone' => '0900000000',
            'scheduled_date' => today()->toDateString(),
        ];
    }

    private function packedOrder(): array
    {
        $customer = Customer::create(['code' => 'DELIVERY-CUSTOMER', 'name' => 'Delivery customer', 'type' => 'Retail']);
        $product = Product::create([
            'name' => 'Delivery product',
            'slug' => 'delivery-product',
            'sku' => 'DELIVERY-TEST',
            'unit' => 'kg',
            'classification' => 'VT',
        ]);
        $batch = ProductionFinishedBatch::create([
            'product_id' => $product->id,
            'batch_number' => 'DELIVERY-LOT-1',
            'planned_quantity' => 10,
            'initial_quantity' => 10,
            'current_quantity' => 10,
            'pending_warehouse_quantity' => 0,
            'unit' => 'kg',
            'status' => 'active',
            'qc_test_report_file' => 'qc-reports/delivery.pdf',
            'qc_result' => 'passed',
            'qc_approved_at' => now(),
            'qa_approved_at' => now(),
            'warehouse_received_at' => now(),
        ]);
        $order = Order::create([
            'order_code' => 'SO-DELIVERY-TEST',
            'customer_id' => $customer->id,
            'order_type' => 'VT',
            'order_date' => today(),
            'delivery_date' => today()->addDays(2),
            'province_city' => 'Hà Nội',
            'status' => 'ready_to_ship',
            'qa_confirmed_at' => now(),
            'production_packaged_at' => now(),
        ]);
        $item = $order->items()->create([
            'product_id' => $product->id,
            'quantity' => 4,
            'packed_quantity' => 4,
            'packaging_spec' => '1',
        ]);
        $allocation = SalesOrderLotAllocation::create([
            'order_item_id' => $item->id,
            'production_finished_batch_id' => $batch->id,
            'reserved_quantity' => 4,
            'status' => 'reserved',
        ]);

        return [$order, $batch, $allocation];
    }

    private function shippedOrder(): array
    {
        [$order, $batch, $allocation] = $this->packedOrder();
        $allocation->update(['shipped_quantity' => 4, 'status' => 'shipped']);
        $order->items()->sole()->update(['actual_quantity' => 4, 'packed_quantity' => 0]);
        $order->update([
            'status' => 'completed',
            'warehouse_packed_at' => null,
            'production_packaged_at' => null,
            'warehouse_confirmed_at' => now(),
        ]);

        return [$order, $batch, $allocation];
    }
}
