<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Customer;
use App\Models\Product;
use App\Models\RawMaterial;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MixOrderTest extends TestCase
{
    use RefreshDatabase;

    private $user;
    private $customer;
    private $salesApprover;

    protected function setUp(): void
    {
        parent::setUp();

        // Create a sales user
        $this->user = User::factory()->create(['role' => 'sales_staff']);
        $this->user->department_id = 1; // Assuming department 1 is sales

        // Create sales approver
        $this->salesApprover = User::factory()->create(['role' => 'sales_director']);
        $this->salesApprover->department_id = 1;

        // Create customer
        $this->customer = Customer::factory()->create(['is_active' => true]);

        $this->actingAs($this->user);
    }

    public function testMixOrderCreationWithMultipleLineTypes()
    {
        // Create test materials/products
        $dltMaterial = RawMaterial::factory()->create(['name' => 'DLT Material', 'type' => 'DLT']);
        $dlscProduct = Product::factory()->create(['name' => 'DLSC Product', 'product_type' => 'DLSC']);
        $vtctProduct = Product::factory()->create(['name' => 'VTCT Product', 'product_type' => 'VTCT']);
        $tpcnProduct = Product::factory()->create(['name' => 'TPCN Product', 'product_type' => 'TPCN']);

        $response = $this->post(route('orders.store'), [
            'order_code' => 'MIX20261223001',
            'customer_id' => $this->customer->id,
            'order_type' => 'MIX',
            'sales_approver_id' => $this->salesApprover->id,
            'order_date' => now()->toDateString(),
            'delivery_date' => now()->addDays(5)->toDateString(),
            'province_city' => 'Hà Nội',
            'contact_person' => 'John Doe',
            'notes' => 'Test MIX order',
            'items' => [
                [
                    'line_type' => 'DLT',
                    'item_id' => $dltMaterial->id,
                    'quantity' => 10,
                    'packaging_spec' => '0.5',
                    'require_label_printing' => true,
                ],
                [
                    'line_type' => 'DLSC',
                    'item_id' => $dlscProduct->id,
                    'quantity' => 20,
                    'packaging_spec' => '1',
                    'ppcb_id' => null,
                ],
                [
                    'line_type' => 'VTCT',
                    'item_id' => $vtctProduct->id,
                    'quantity' => 30,
                    'packaging_spec' => '1.5',
                    'ppcb_id' => null,
                ],
                [
                    'line_type' => 'TPCN',
                    'item_id' => $tpcnProduct->id,
                    'quantity' => 5,
                    'packaging_spec' => '0.1',
                    'ppcb_id' => null,
                ],
            ],
        ]);

        $response->assertRedirect(route('orders.index'));

        // Verify order was created
        $order = Order::where('order_code', 'MIX20261223001')->first();
        $this->assertNotNull($order);
        $this->assertEquals('MIX', $order->order_type);
        $this->assertEquals('draft', $order->status);

        // Verify items were created with correct line_types
        $this->assertEquals(4, $order->items()->count());

        $dltItem = $order->items()->where('line_type', 'DLT')->first();
        $this->assertNotNull($dltItem);
        $this->assertEquals($dltMaterial->id, $dltItem->raw_material_id);
        $this->assertTrue($dltItem->require_label_printing);
        $this->assertNull($dltItem->ppcb_id);

        $dlscItem = $order->items()->where('line_type', 'DLSC')->first();
        $this->assertNotNull($dlscItem);
        $this->assertEquals($dlscProduct->id, $dlscItem->product_id);

        $vtctItem = $order->items()->where('line_type', 'VTCT')->first();
        $this->assertNotNull($vtctItem);
        $this->assertEquals($vtctProduct->id, $vtctItem->product_id);

        $tpcnItem = $order->items()->where('line_type', 'TPCN')->first();
        $this->assertNotNull($tpcnItem);
        $this->assertEquals($tpcnProduct->id, $tpcnItem->product_id);
    }

    public function testDltLineCannotHavePpcb()
    {
        $dltMaterial = RawMaterial::factory()->create(['name' => 'DLT Material', 'type' => 'DLT']);

        $response = $this->post(route('orders.store'), [
            'order_code' => 'MIX20261223002',
            'customer_id' => $this->customer->id,
            'order_type' => 'MIX',
            'sales_approver_id' => $this->salesApprover->id,
            'order_date' => now()->toDateString(),
            'delivery_date' => now()->addDays(5)->toDateString(),
            'province_city' => 'Hà Nội',
            'items' => [
                [
                    'line_type' => 'DLT',
                    'item_id' => $dltMaterial->id,
                    'quantity' => 10,
                    'ppcb_id' => 1, // This should fail
                ],
            ],
        ]);

        $response->assertSessionHasErrors(); // Validation should fail
    }

    public function testOrderItemLineTypeHelpers()
    {
        $dltMaterial = RawMaterial::factory()->create(['name' => 'DLT Material', 'type' => 'DLT']);
        $order = Order::create([
            'order_code' => 'MIX20261223003',
            'customer_id' => $this->customer->id,
            'order_type' => 'MIX',
            'sales_channel' => 'business',
            'sales_approver_id' => $this->salesApprover->id,
            'order_date' => now()->toDateString(),
            'delivery_date' => now()->addDays(5)->toDateString(),
            'province_city' => 'Hà Nội',
            'status' => 'draft',
        ]);

        $item = $order->items()->create([
            'raw_material_id' => $dltMaterial->id,
            'line_type' => 'DLT',
            'quantity' => 10,
            'require_label_printing' => true,
        ]);

        // Test helper methods
        $this->assertTrue($item->isDlt());
        $this->assertFalse($item->isDlsc());
        $this->assertFalse($item->isVtct());
        $this->assertFalse($item->isTpcn());
        $this->assertFalse($item->requiresPpcb());
        $this->assertEquals('DLT', $item->getEffectiveLineType());
    }

    public function testMixOrderProcessingStatus()
    {
        $dltMaterial = RawMaterial::factory()->create(['name' => 'DLT Material', 'type' => 'DLT']);
        $dlscProduct = Product::factory()->create(['name' => 'DLSC Product', 'product_type' => 'DLSC']);

        $order = Order::create([
            'order_code' => 'MIX20261223004',
            'customer_id' => $this->customer->id,
            'order_type' => 'MIX',
            'sales_channel' => 'business',
            'sales_approver_id' => $this->salesApprover->id,
            'order_date' => now()->toDateString(),
            'delivery_date' => now()->addDays(5)->toDateString(),
            'province_city' => 'Hà Nội',
            'status' => 'draft',
        ]);

        $dltItem = $order->items()->create([
            'raw_material_id' => $dltMaterial->id,
            'line_type' => 'DLT',
            'quantity' => 10,
            'require_label_printing' => true,
        ]);

        $dlscItem = $order->items()->create([
            'product_id' => $dlscProduct->id,
            'line_type' => 'DLSC',
            'quantity' => 20,
        ]);

        // Initially, neither should be complete
        $this->assertFalse($dltItem->isMixProcessingComplete());
        $this->assertFalse($dlscItem->isMixProcessingComplete());

        // Mark DLT as exported
        $dltItem->update(['material_export_status' => 'exported']);
        $this->assertFalse($dltItem->isMixProcessingComplete()); // Still need label print

        // Mark DLT label as printed
        $dltItem->update(['label_print_status' => 'printed']);
        $this->assertFalse($dltItem->isMixProcessingComplete()); // Still need packing

        // Mark DLT as packed
        $dltItem->update(['production_packing_status' => 'packed']);
        $this->assertTrue($dltItem->isMixProcessingComplete()); // Now complete

        // Mark DLSC as exported and packed
        $dlscItem->update([
            'material_export_status' => 'exported',
            'production_packing_status' => 'packed'
        ]);
        $this->assertTrue($dlscItem->isMixProcessingComplete());

        // Check if order is complete
        $this->assertTrue($order->isMixOrderComplete());
    }

    public function testNonMixOrdersStillWork()
    {
        $product = Product::factory()->create();

        $response = $this->post(route('orders.store'), [
            'order_code' => 'DL20261223001',
            'customer_id' => $this->customer->id,
            'order_type' => 'DL',
            'sales_approver_id' => $this->salesApprover->id,
            'order_date' => now()->toDateString(),
            'delivery_date' => now()->addDays(5)->toDateString(),
            'province_city' => 'Hà Nội',
            'require_label_printing' => false,
            'items' => [
                [
                    'item_id' => $product->id,
                    'quantity' => 10,
                    'packaging_spec' => '1',
                ],
            ],
        ]);

        $response->assertRedirect(route('orders.index'));

        $order = Order::where('order_code', 'DL20261223001')->first();
        $this->assertNotNull($order);
        $this->assertEquals('DL', $order->order_type);
        $this->assertEquals(1, $order->items()->count());

        $item = $order->items()->first();
        // Non-MIX order items should not have line_type set
        $this->assertNull($item->line_type);
        // For DL order, getEffectiveLineType should return the order type
        $this->assertIn($item->getEffectiveLineType(), ['DL', 'DLT']);
    }
}
