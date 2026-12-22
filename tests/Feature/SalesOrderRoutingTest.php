<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Department;
use App\Models\Order;
use App\Models\Product;
use App\Models\SupplierBatch;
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

    public function test_combined_orders_search_both_catalogs_and_route_approval_to_the_selected_director(): void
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

        $orderCode = 'DLVTCT'.today()->format('ym').'0001';
        $this->post(route('orders.store'), [
            'order_code' => $orderCode,
            'customer_id' => $customer->id,
            'order_type' => 'DLVTCT',
            'sales_approver_id' => $tenderDirector->id,
            'order_date' => today()->toDateString(),
            'delivery_date' => today()->addDay()->toDateString(),
            'province_city' => 'Hà Nội',
            'items' => [
                ['item_id' => $herb->id, 'quantity' => 1],
                ['item_id' => $traditionalMedicine->id, 'quantity' => 2],
            ],
        ])->assertRedirect(route('orders.index'));

        $this->postJson(route('orders.store'), [
            'order_code' => 'DLVTCT'.today()->format('ym').'0002',
            'customer_id' => $customer->id,
            'order_type' => 'DLVTCT',
            'sales_approver_id' => $tenderDirector->id,
            'order_date' => today()->toDateString(),
            'delivery_date' => today()->addDay()->toDateString(),
            'province_city' => 'Hà Nội',
            'items' => [['item_id' => $medicine->id, 'quantity' => 1]],
        ])->assertUnprocessable()->assertJsonValidationErrors('items');

        $order = Order::with('items')->where('order_code', $orderCode)->firstOrFail();
        $this->assertSame('tender', $order->sales_channel);
        $this->assertSame($tenderDirector->id, $order->sales_approver_id);
        $this->assertCount(2, $order->items);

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
            ->assertDontSee($orderCode);
        $this->post(route('orders.approve-sales', $order))->assertForbidden();

        $this->actingAs($tenderDirector)
            ->post(route('orders.approve-sales', $order))
            ->assertRedirect();
        $this->assertSame('pending_warehouse_check', $order->fresh()->status);

        SupplierBatch::create([
            'goods_receipt_item_id' => 1,
            'product_id' => $herb->id,
            'batch_number' => 'MIX-DL-SUPPLIER-LOT',
            'initial_quantity' => 10,
            'current_quantity' => 10,
            'exp_date' => today()->addMonths(6),
            'coa_file' => 'coas/mix-dl-supplier.pdf',
            'status' => 'active',
        ]);
        SupplierBatch::create([
            'goods_receipt_item_id' => 2,
            'product_id' => $traditionalMedicine->id,
            'batch_number' => 'MIX-VTCT-SUPPLIER-LOT',
            'initial_quantity' => 10,
            'current_quantity' => 10,
            'exp_date' => today()->addMonths(6),
            'coa_file' => 'coas/mix-vtct-supplier.pdf',
            'status' => 'active',
        ]);
        $this->actingAs(User::factory()->create(['role' => 'warehouse']))
            ->get(route('warehouse.sales-order-stock-checks'))
            ->assertOk()
            ->assertSee('MIX-DL-SUPPLIER-LOT')
            ->assertDontSee('MIX-VTCT-SUPPLIER-LOT');
    }
}
