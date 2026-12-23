<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\FleetFuelEntry;
use App\Models\FleetService;
use App\Models\FleetTrip;
use App\Models\FleetVehicle;
use App\Models\Order;
use App\Models\User;
use App\Services\NotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FleetManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_permissions_and_legacy_history_are_preserved(): void
    {
        $planning = User::factory()->create(['role' => 'planning']);
        $director = User::factory()->create(['role' => 'director']);
        $warehouse = User::factory()->create(['role' => 'warehouse']);
        $order = $this->order('LEGACY');
        $assignment = $order->deliveryAssignments()->create([
            'vehicle_plate' => '29C-OLD',
            'driver_name' => 'Tài xế cũ',
            'scheduled_date' => today(),
            'assigned_by' => $planning->id,
        ]);

        $this->actingAs($planning)->get(route('fleet.index', ['tab' => 'legacy']))->assertOk()
            ->assertSee('29C-OLD')->assertSee($order->order_code);
        $this->actingAs($director)->get(route('fleet.index', ['tab' => 'legacy']))->assertOk()->assertSee('29C-OLD');
        $this->actingAs($director)->post(route('fleet.vehicles.store'), [])->assertForbidden();
        $this->actingAs($warehouse)->get(route('fleet.index'))
            ->assertOk()
            ->assertDontSee(route('fleet.vehicles.store'), false);
        $this->assertNull($assignment->fresh()->fleet_trip_id);
    }

    public function test_each_fleet_section_is_shown_separately_and_preserves_the_vehicle_filter(): void
    {
        $planning = User::factory()->create(['role' => 'planning']);
        $vehicle = FleetVehicle::create(['plate' => '29C-123', 'name' => 'Xe 1', 'odometer_km' => 0]);
        $sections = ['vehicles', 'trips', 'legacy', 'services', 'fuel'];

        foreach ($sections as $section) {
            $response = $this->actingAs($planning)->get(route('fleet.index', ['tab' => $section, 'vehicle_id' => $vehicle->id]))
                ->assertOk()->assertSee('<section id="'.$section.'"', false);
            foreach (array_diff($sections, [$section]) as $other) {
                $response->assertDontSee('<section id="'.$other.'"', false);
            }
            $response->assertSee(route('fleet.index', ['tab' => 'fuel', 'vehicle_id' => $vehicle->id]));
            if ($section !== 'vehicles') {
                $response->assertSee('<input type="hidden" name="tab" value="'.$section.'">', false)
                    ->assertSee(route('fleet.index', ['tab' => $section]));
            }
        }

        $this->actingAs($planning)->get(route('fleet.index'))
            ->assertOk()->assertSee('<section id="vehicles"', false)->assertDontSee('<section id="trips"', false);
    }

    public function test_trip_assigns_multiple_packed_orders_and_requires_warehouse_shipment_before_start(): void
    {
        $planning = User::factory()->create(['role' => 'planning']);
        $driver = User::factory()->create(['position' => 'Lái Xe']);
        $vehicle = FleetVehicle::create(['plate' => '29C-111', 'name' => 'Xe 1', 'odometer_km' => 100]);
        $first = $this->order('ONE');
        $second = $this->order('TWO');
        $payload = [
            'vehicle_id' => $vehicle->id,
            'driver_id' => $driver->id,
            'starts_at' => now()->addDay()->setTime(8, 0)->format('Y-m-d\TH:i'),
            'ends_at' => now()->addDay()->setTime(12, 0)->format('Y-m-d\TH:i'),
            'stops' => "Kho\nĐiểm A\nĐiểm B",
            'order_ids' => [$first->id, $second->id],
        ];
        $this->actingAs($planning)
            ->from(route('fleet.index', ['tab' => 'trips', 'vehicle_id' => $vehicle->id]))
            ->post(route('fleet.trips.store'), $payload)
            ->assertRedirect(route('fleet.index', ['tab' => 'trips', 'vehicle_id' => $vehicle->id]))
            ->assertSessionHas('success');
        $trip = FleetTrip::sole();
        $this->assertCount(2, $trip->assignments);
        $this->assertTrue($first->deliveryAssignments()->sole()->belongsToCurrentPacking($first));
        $this->actingAs($planning)->patch(route('fleet.trips.update', $trip), ['status' => 'running'])->assertSessionHas('error');
        $this->actingAs($planning)->post(route('fleet.trips.store'), $payload)->assertSessionHas('error');
        $this->assertSame(1, FleetTrip::count());
        $trip->assignments()->update(['shipped_at' => now()]);
        $this->actingAs($planning)->patch(route('fleet.trips.update', $trip), ['status' => 'cancelled'])->assertSessionHas('error');
        $this->actingAs($planning)->patch(route('fleet.trips.update', $trip), ['status' => 'running'])->assertSessionHas('success');
        $this->actingAs($planning)->patch(route('fleet.trips.update', $trip), ['status' => 'completed'])->assertSessionHas('success');
        $this->assertSame('completed', $trip->fresh()->status);
    }

    public function test_cancelling_unshipped_trip_releases_its_orders(): void
    {
        $planning = User::factory()->create(['role' => 'planning']);
        $driver = User::factory()->create(['position' => 'Lái Xe']);
        $vehicle = FleetVehicle::create(['plate' => '29C-222', 'name' => 'Xe 2', 'odometer_km' => 0]);
        $order = $this->order('CANCEL');
        $this->actingAs($planning)->post(route('fleet.trips.store'), [
            'vehicle_id' => $vehicle->id, 'driver_id' => $driver->id,
            'starts_at' => now()->addDay()->toDateTimeString(),
            'ends_at' => now()->addDay()->addHour()->toDateTimeString(),
            'stops' => 'Kho đến khách', 'order_ids' => [$order->id],
        ])->assertSessionHas('success');
        $this->actingAs($planning)->patch(route('fleet.trips.update', FleetTrip::sole()), ['status' => 'cancelled'])->assertSessionHas('success');
        $this->assertSame(0, $order->deliveryAssignments()->count());
        $this->assertSame('cancelled', FleetTrip::sole()->status);
    }

    public function test_conflicts_are_warned_but_saved_for_trips_and_service(): void
    {
        $planning = User::factory()->create(['role' => 'planning']);
        $driver = User::factory()->create(['position' => 'Lái Xe']);
        $vehicle = FleetVehicle::create(['plate' => '29C-333', 'name' => 'Xe 3', 'odometer_km' => 0]);
        $starts = now()->addDay()->setTime(8, 0)->format('Y-m-d\TH:i');
        $ends = now()->addDay()->setTime(10, 0)->format('Y-m-d\TH:i');
        $this->actingAs($planning)->post(route('fleet.trips.store'), [
            'vehicle_id' => $vehicle->id, 'driver_id' => $driver->id, 'starts_at' => $starts, 'ends_at' => $ends, 'stops' => 'Kho đến khách',
        ])->assertSessionHas('success');
        $this->actingAs($planning)->post(route('fleet.services.store'), [
            'vehicle_id' => $vehicle->id, 'type' => 'inspection', 'starts_at' => $starts, 'ends_at' => $ends, 'description' => 'Đăng kiểm',
        ])->assertSessionHas('success')->assertSessionHas('warning', fn ($warnings) => count($warnings) === 1);
        $this->actingAs($planning)->post(route('fleet.trips.store'), [
            'vehicle_id' => $vehicle->id, 'driver_id' => $driver->id, 'starts_at' => $starts, 'ends_at' => $ends, 'stops' => 'Tuyến khác',
        ])->assertSessionHas('warning', fn ($warnings) => count($warnings) === 2);
        $this->assertSame(2, FleetTrip::count());
        $this->assertSame(1, FleetService::count());
    }

    public function test_legacy_dispatch_same_day_warns_without_altering_history(): void
    {
        $planning = User::factory()->create(['role' => 'planning']);
        $driver = User::factory()->create(['position' => 'Lái Xe']);
        $vehicle = FleetVehicle::create(['plate' => '29C-OLD', 'name' => 'Xe cũ', 'odometer_km' => 0]);
        $order = $this->order('LEGACY-WARN');
        $legacy = $order->deliveryAssignments()->create([
            'vehicle_plate' => $vehicle->plate, 'driver_id' => $driver->id,
            'scheduled_date' => today()->addDay(), 'assigned_by' => $planning->id,
        ]);
        $this->actingAs($planning)->post(route('fleet.services.store'), [
            'vehicle_id' => $vehicle->id, 'type' => 'fuel',
            'starts_at' => today()->addDay()->setTime(8, 0)->toDateTimeString(),
            'ends_at' => today()->addDay()->setTime(9, 0)->toDateTimeString(),
            'description' => 'Đổ dầu',
        ])->assertSessionHas('warning', fn ($warnings) => count($warnings) === 1 && str_contains($warnings[0], 'cùng ngày'));
        $this->actingAs($planning)->patch(route('fleet.services.update', FleetService::sole()), ['status' => 'completed'])
            ->assertSessionHas('success');
        $this->assertEquals(0, FleetService::sole()->cost);
        $this->assertNull($legacy->fresh()->fleet_trip_id);
    }

    public function test_fuel_service_costs_and_reminder_thresholds(): void
    {
        $planning = User::factory()->create(['role' => 'planning']);
        $vehicle = FleetVehicle::create([
            'plate' => '29C-444', 'name' => 'Xe 4', 'odometer_km' => 10000,
            'inspection_due_date' => today()->addDays(10),
            'maintenance_due_date' => today()->addDays(11),
            'maintenance_due_km' => 11000,
        ]);
        FleetVehicle::create([
            'plate' => '29C-445', 'name' => 'Xe chưa đến hạn', 'odometer_km' => 10000,
            'inspection_due_date' => today()->addDays(11),
            'maintenance_due_date' => today()->addDays(11),
            'maintenance_due_km' => 11001,
        ]);
        $this->assertCount(2, $vehicle->reminders());
        $this->assertSame(1, FleetVehicle::dueForAttention()->count());
        $notices = collect(app(NotificationService::class)->forUser($planning));
        $this->assertTrue($notices->contains(fn ($notice) => $notice['url'] === route('fleet.index') && $notice['count'] === 1));
        $this->actingAs($planning)->post(route('fleet.fuel.store'), [
            'vehicle_id' => $vehicle->id, 'filled_on' => today()->toDateString(),
            'odometer_km' => 10200, 'litres' => 10.5, 'unit_price' => 20000,
        ])->assertSessionHas('success');
        $this->assertEquals(210000, FleetFuelEntry::sole()->total_cost);
        $this->assertSame(10200, (int) $vehicle->fresh()->odometer_km);
        $service = FleetService::create([
            'vehicle_id' => $vehicle->id, 'type' => 'maintenance', 'starts_at' => now(),
            'ends_at' => now()->addHour(), 'description' => 'Thay dầu', 'created_by' => $planning->id,
        ]);
        $this->actingAs($planning)->patch(route('fleet.services.update', $service), [
            'status' => 'completed', 'cost' => 300000, 'odometer_km' => 10300,
        ])->assertSessionHas('success');
        $this->assertSame(10300, (int) $vehicle->fresh()->odometer_km);
        $this->actingAs($planning)->get(route('fleet.index', ['tab' => 'fuel']))->assertOk()->assertSee('510.000,00');
        $fuel = FleetFuelEntry::sole();
        $this->actingAs($planning)->put(route('fleet.fuel.update', $fuel), [
            'vehicle_id' => $vehicle->id, 'filled_on' => today()->toDateString(),
            'odometer_km' => 10100, 'litres' => 10, 'unit_price' => 20000,
        ])->assertSessionHas('success');
        $this->assertEquals(200000, $fuel->fresh()->total_cost);
        $this->actingAs($planning)->put(route('fleet.vehicles.update', $vehicle), [
            'plate' => $vehicle->plate, 'name' => $vehicle->name, 'odometer_km' => 10200, 'active' => 1,
        ])->assertSessionHasErrors('odometer_km');
        $this->assertSame(10300, (int) $vehicle->fresh()->odometer_km);
        $this->actingAs($planning)->post(route('fleet.fuel.store'), [
            'vehicle_id' => $vehicle->id, 'filled_on' => today()->toDateString(),
            'odometer_km' => 10300, 'litres' => '10.1234', 'unit_price' => 20000,
        ])->assertSessionHasErrors('litres');
        $this->actingAs($planning)->post(route('fleet.fuel.store'), [
            'vehicle_id' => $vehicle->id, 'filled_on' => today()->toDateString(),
            'odometer_km' => 10300, 'litres' => '0.125', 'unit_price' => '0.12',
        ])->assertSessionHas('success');
        $this->assertEquals('0.02', FleetFuelEntry::latest('id')->firstOrFail()->total_cost);
    }

    private function order(string $suffix): Order
    {
        $customer = Customer::create(['code' => 'FLEET-'.$suffix, 'name' => 'Khách '.$suffix, 'type' => 'Retail']);

        return Order::create([
            'order_code' => 'SO-FLEET-'.$suffix, 'customer_id' => $customer->id, 'order_type' => 'VT',
            'order_date' => today(), 'delivery_date' => today()->addDay(), 'province_city' => 'Hà Nội',
            'status' => 'ready_to_ship', 'qa_confirmed_at' => now(), 'warehouse_packed_at' => now(),
        ]);
    }
}
