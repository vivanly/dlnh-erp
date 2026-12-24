<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Department;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SalesOrderRoutingTest extends TestCase
{
    use RefreshDatabase;

    private function director(string $departmentCode): User
    {
        $department = Department::firstOrCreate(
            ['code' => $departmentCode],
            ['name' => $departmentCode === 'THAU' ? 'Thầu' : 'Kinh doanh'],
        );

        return User::factory()->create([
            'department_id' => $department->id,
            'position' => 'Giám Đốc',
            'role' => 'staff',
        ]);
    }

    public function test_legacy_combined_search_and_current_order_route_approval_to_the_selected_director(): void
    {
        $creator = User::factory()->create(['role' => 'it']);
        $businessDirector = $this->director('KINH-DOANH');
        $tenderDirector = $this->director('THAU');
        $herb = Product::create([
            'name' => 'DL mixed product',
            'slug' => 'dl-mixed-product',
            'sku' => 'MIX-DL',
            'unit' => 'kg',
            'classification' => 'DL',
        ]);
        $traditionalMedicine = Product::create([
            'name' => 'VTCT mixed product',
            'slug' => 'vtct-mixed-product',
            'sku' => 'MIX-VTCT',
            'unit' => 'kg',
            'classification' => 'VTCT',
        ]);
        $processedHerb = Product::create([
            'name' => 'DLSC mixed product',
            'slug' => 'dlsc-mixed-product',
            'sku' => 'MIX-DLSC',
            'unit' => 'kg',
            'classification' => 'DLSC',
        ]);
        $medicine = Product::create([
            'name' => 'VT mixed product',
            'slug' => 'vt-mixed-product',
            'sku' => 'MIX-VT',
            'unit' => 'kg',
            'classification' => 'VT',
        ]);
        $customer = Customer::create([
            'code' => 'MIXED-ORDER-CUSTOMER',
            'name' => 'Mixed order customer',
            'type' => 'Retail',
            'is_active' => true,
        ]);

        $this->actingAs($creator)
            ->get(route('api.products.search', ['order_type' => 'DLVTCT', 'q' => 'MIX-']))
            ->assertOk()
            ->assertJsonCount(2)
            ->assertJsonFragment(['sku' => $herb->sku])
            ->assertJsonFragment(['sku' => $traditionalMedicine->sku])
            ->assertJsonMissing(['sku' => $medicine->sku]);

        $this->get(route('api.products.search', ['order_type' => 'DLVT', 'q' => 'MIX-']))
            ->assertOk()
            ->assertJsonCount(2)
            ->assertJsonFragment(['sku' => $herb->sku])
            ->assertJsonFragment(['sku' => $medicine->sku])
            ->assertJsonMissing(['sku' => $traditionalMedicine->sku]);

        for ($index = 1; $index <= 22; $index++) {
            Product::create([
                'name' => sprintf('A DL overflow %02d', $index),
                'slug' => sprintf('dl-overflow-%02d', $index),
                'sku' => sprintf('MIX-OVERFLOW-%02d', $index),
                'unit' => 'kg',
                'classification' => 'DL',
            ]);
        }

        $this->get(route('api.products.search', ['order_type' => 'DLVTCT', 'q' => 'MIX-']))
            ->assertOk()
            ->assertJsonCount(20)
            ->assertJsonFragment(['sku' => $traditionalMedicine->sku]);
        $this->get(route('api.products.search', ['order_type' => 'DLVT', 'q' => 'MIX-']))
            ->assertOk()
            ->assertJsonCount(20)
            ->assertJsonFragment(['sku' => $medicine->sku]);

        $orderCode = 'DLSC'.today()->format('ym').'0001';
        $this->post(route('orders.store'), [
            'order_code' => $orderCode,
            'customer_id' => $customer->id,
            'order_type' => 'DLSC',
            'sales_approver_id' => $tenderDirector->id,
            'order_date' => today()->toDateString(),
            'delivery_date' => today()->addDay()->toDateString(),
            'province_city' => 'Hà Nội',
            'items' => [['item_id' => $processedHerb->id, 'quantity' => 1]],
        ])->assertRedirect(route('orders.index'));

        $this->post(route('orders.store'), [
            'order_code' => 'DLSC'.today()->format('ym').'0002',
            'customer_id' => $customer->id,
            'order_type' => 'DLSC',
            'sales_approver_id' => $tenderDirector->id,
            'order_date' => today()->toDateString(),
            'delivery_date' => today()->addDay()->toDateString(),
            'province_city' => 'Hà Nội',
            'items' => [['item_id' => $medicine->id, 'quantity' => 1]],
        ])->assertSessionHasErrors('items');

        $order = Order::with('items')->where('order_code', $orderCode)->firstOrFail();
        $this->assertSame('tender', $order->sales_channel);
        $this->assertSame($tenderDirector->id, $order->sales_approver_id);
        $this->assertCount(1, $order->items);

        $this->post(route('orders.submit-sales', $order))->assertRedirect();
        $tenderNotices = collect($this->actingAs($tenderDirector)->getJson(route('notifications.summary'))->assertOk()->json('items'));
        $businessNotices = collect($this->actingAs($businessDirector)->getJson(route('notifications.summary'))->assertOk()->json('items'));
        $this->assertSame(1, $tenderNotices->firstWhere('label', 'Đơn hàng cần duyệt')['count']);
        $this->assertNull($businessNotices->firstWhere('label', 'Đơn hàng cần duyệt'));

        $this->actingAs($tenderDirector)
            ->get(route('sales-order-approvals.index'))
            ->assertOk()
            ->assertSee($orderCode)
            ->assertSee('Đơn Thầu');
        $this->actingAs($businessDirector)
            ->get(route('sales-order-approvals.index'))
            ->assertOk()
            ->assertSee($orderCode);
        $this->post(route('orders.approve-sales', $order))->assertForbidden();

        $this->actingAs($tenderDirector)
            ->post(route('orders.approve-sales', $order))
            ->assertRedirect();
        $this->assertSame('pending_warehouse_check', $order->fresh()->status);

    }
}
