<?php

namespace Tests\Feature;

use App\Models\Accessory;
use App\Models\Customer;
use App\Models\Department;
use App\Models\Excipient;
use App\Models\Ingredient;
use App\Models\ManualLabelPrint;
use App\Models\Order;
use App\Models\PackagingMaterial;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\RawMaterial;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RawMaterialCatalogTest extends TestCase
{
    use RefreshDatabase;

    private function itUser(): User
    {
        $department = Department::firstOrCreate(['code' => 'IT'], ['name' => 'IT']);

        return User::factory()->create(['department_id' => $department->id, 'role' => 'it']);
    }

    private function salesApprover(string $role = 'sales_director'): User
    {
        return User::factory()->create(['role' => $role]);
    }

    public function test_purchase_order_print_includes_catalog_items_and_stored_totals(): void
    {
        $user = $this->itUser();
        $supplier = Supplier::create(['name' => 'Nhà cung cấp dược liệu', 'code' => 'PRINT-SUP']);
        $material = RawMaterial::create(['sku' => 'PRINT-RAW', 'name' => 'Hoàng kỳ', 'slug' => 'print-raw', 'unit' => 'kg']);
        $order = PurchaseOrder::create([
            'po_number' => 'PO-PRINT', 'supplier_id' => $supplier->id, 'user_id' => $user->id,
            'order_date' => '2026-01-03', 'status' => 'draft', 'subtotal' => 25,
            'tax_rate' => 5, 'tax_amount' => 1.25, 'grand_total' => 26.25,
        ]);
        $order->items()->create(['material_type' => 'DLT', 'material_id' => $material->id, 'quantity' => 2.5, 'unit' => 'kg', 'unit_price' => 10, 'total_price' => 25]);
        $order->items()->create(['material_type' => 'DLT', 'material_id' => $material->id, 'quantity' => 1000, 'unit' => 'kg', 'unit_price' => 10, 'total_price' => 10000]);

        $this->get(route('purchase-orders.print', $order))->assertRedirect(route('login'));
        $this->actingAs($user)->get(route('purchase-orders.print', $order))
            ->assertOk()->assertSee('ĐƠN MUA Dược liệu thô')->assertSee('PO-PRINT')->assertSee('Nhà cung cấp dược liệu')
            ->assertSee('Số 34-35 Lô E Baza Long Vĩ')->assertSee('duoclieuninhhiep.com')
            ->assertSee('Hoàng kỳ')->assertSee('PRINT-RAW')->assertSee('2,50')->assertSee('1.000,00')->assertSee('26,25')->assertDontSee('Trạng thái');
        $this->get(route('purchase-orders.show', $order))
            ->assertOk()->assertSee(route('purchase-orders.print', $order))
            ->assertSee('10,00 đ')->assertSee('25,00 đ');
        $accessory = Accessory::create(['sku' => 'PRINT-ACC', 'name' => 'Phụ liệu in', 'slug' => 'print-acc', 'unit' => 'kg']);
        $order->items()->create(['material_type' => 'PL', 'material_id' => $accessory->id, 'quantity' => 1, 'unit' => 'kg', 'unit_price' => 1, 'total_price' => 1]);
        $this->get(route('purchase-orders.print', $order))->assertOk()->assertSee('ĐƠN MUA Dược liệu thô / Phụ liệu');
        $ingredient = Ingredient::create(['sku' => 'PRINT-ING', 'name' => 'Nguyên liệu in', 'slug' => 'print-ing', 'unit' => 'kg']);
        $order->items()->create(['material_type' => 'NL', 'material_id' => $ingredient->id, 'quantity' => 1, 'unit' => 'kg', 'unit_price' => 1, 'total_price' => 1]);
        $this->get(route('purchase-orders.print', $order))->assertOk()->assertSee('ĐƠN MUA Dược liệu thô / Phụ liệu / Nguyên liệu');
    }

    public function test_sales_order_print_supports_raw_material_and_product_without_prices_or_status(): void
    {
        $user = $this->itUser();
        $customer = Customer::create(['code' => 'PRINT-CUS', 'name' => 'Khách hàng dược liệu', 'type' => 'Retail']);
        $raw = RawMaterial::create(['sku' => 'PRINT-RAW-SALE', 'name' => 'Raw sale', 'slug' => 'print-raw-sale', 'unit' => 'kg']);
        $product = Product::create(['sku' => 'PRINT-PRODUCT', 'name' => 'Finished sale', 'slug' => 'print-product', 'unit' => 'kg', 'classification' => 'VT']);
        $order = Order::create([
            'order_code' => 'SO-PRINT', 'customer_id' => $customer->id, 'order_type' => 'DLT',
            'order_date' => '2026-01-03', 'delivery_date' => '2026-01-05', 'province_city' => 'HN', 'status' => 'draft',
        ]);
        $order->items()->create(['raw_material_id' => $raw->id, 'quantity' => 2.5]);
        $order->items()->create(['product_id' => $product->id, 'quantity' => 3]);

        $this->get(route('orders.print', $order))->assertRedirect(route('login'));
        $this->actingAs($user)->get(route('orders.print', $order))
            ->assertOk()->assertSee('ĐƠN BÁN HÀNG Dược liệu thô')->assertSee('SO-PRINT')->assertSee('Khách hàng dược liệu')
            ->assertSee('Lô E4 CCN Đa nghề Đông Thọ')->assertSee('duoclieuninhhiep@gmail.com')
            ->assertSee('PRINT-RAW-SALE')->assertSee('PRINT-PRODUCT')->assertSee('2,50')->assertSee('3,00')
            ->assertDontSee('Đơn giá')->assertDontSee('Thành tiền')->assertDontSee('Trạng thái');
        $this->get(route('orders.show', $order))->assertSee(route('orders.print', $order));
        $order->update(['order_type' => 'VTCT']);
        $this->get(route('orders.print', $order))->assertOk()->assertSee('ĐƠN BÁN HÀNG Vị thuốc cổ truyền');
    }

    public function test_it_can_create_separate_ingredient_and_accessory_catalogs(): void
    {
        $user = $this->itUser();

        $this->actingAs($user)->post(route('raw-materials.store'), [
            'sku' => 'DLT001', 'name' => 'Dược liệu A', 'unit' => 'Kg',
        ])->assertSessionHasNoErrors();
        $this->actingAs($user)->post(route('ingredients.store'), [
            'sku' => 'NL001', 'name' => 'Nguyên liệu A', 'unit' => 'Kg',
        ])->assertSessionHasNoErrors();
        $this->actingAs($user)->post(route('accessories.store'), [
            'sku' => 'PL001', 'name' => 'Phụ liệu A', 'unit' => 'Cái',
        ])->assertSessionHasNoErrors();
        $this->actingAs($user)->post(route('excipients.store'), [
            'sku' => 'TD001', 'name' => 'Tá dược A', 'unit' => 'Kg',
        ])->assertSessionHasNoErrors();
        $this->actingAs($user)->post(route('packaging.store'), [
            'sku' => 'BB001', 'name' => 'Bao bì A', 'unit' => 'Cái',
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('raw_materials', ['sku' => 'DLT001']);
        $this->assertDatabaseHas('ingredients', ['sku' => 'NL001']);
        $this->assertDatabaseHas('accessories', ['sku' => 'PL001']);
        $this->assertDatabaseHas('excipients', ['sku' => 'TD001']);
        $this->assertDatabaseHas('packaging_materials', ['sku' => 'BB001']);
        $this->actingAs($user)->get(route('raw-materials.index'))->assertOk();
        $this->actingAs($user)->get(route('ingredients.index'))->assertOk();
        $this->actingAs($user)->get(route('accessories.index'))->assertOk();
        $this->actingAs($user)->get(route('excipients.index'))->assertOk();
        $this->actingAs($user)->get(route('packaging.index'))->assertOk();
    }

    public function test_non_qa_user_cannot_manage_catalog(): void
    {
        $user = User::factory()->create(['role' => 'staff']);

        $this->actingAs($user)->post(route('raw-materials.store'), [
            'sku' => 'NL002', 'name' => 'X', 'unit' => 'Kg',
        ])->assertForbidden();
    }

    public function test_purchase_order_modal_preserves_validation_and_creates_order(): void
    {
        $user = $this->itUser();
        $supplier = Supplier::create(['name' => 'Modal supplier', 'code' => 'MODAL-SUP']);
        $material = RawMaterial::create(['sku' => 'MODAL-DLT', 'name' => 'Modal material', 'slug' => 'modal-dlt', 'unit' => 'Kg']);
        $payload = [
            '_modal_create' => '1',
            'po_number' => 'PO-MODAL-1',
            'supplier_id' => $supplier->id,
            'order_date' => today()->toDateString(),
            'item_type' => 'raw_material',
            'tax_rate' => 5,
            'items' => [['item_id' => $material->id, 'quantity' => 0, 'unit_price' => 10]],
        ];

        $this->actingAs($user)->get(route('purchase-orders.index'))->assertOk()
            ->assertSee('data-open-order-create', false)->assertSee('data-order-create-frame', false);
        $this->get(route('purchase-orders.create', ['modal' => 1]))->assertOk()
            ->assertSee('erp-order-create-saved')->assertSee('data-order-create-cancel', false);
        $this->get(route('purchase-orders.create'))->assertOk()->assertDontSee('erp-order-create-saved');

        $this->postJson(route('purchase-orders.store'), $payload)->assertUnprocessable()
            ->assertJsonValidationErrors('items.0.quantity');
        $this->assertDatabaseMissing('purchase_orders', ['po_number' => 'PO-MODAL-1']);

        $payload['items'][0]['quantity'] = 5;
        $this->postJson(route('purchase-orders.store'), $payload)->assertCreated()->assertJsonStructure(['message']);
        $purchaseOrder = PurchaseOrder::where('po_number', 'PO-MODAL-1')->firstOrFail();
        $this->assertDatabaseHas('purchase_order_items', [
            'purchase_order_id' => $purchaseOrder->id, 'material_id' => $material->id, 'material_type' => 'DLT', 'quantity' => 5,
        ]);
    }

    public function test_purchase_order_uses_entered_vat_rate_when_created_and_edited(): void
    {
        $user = $this->itUser();
        $supplier = Supplier::create(['name' => 'VAT supplier', 'code' => 'VAT-SUP']);
        $material = RawMaterial::create(['sku' => 'VAT-DLT', 'name' => 'VAT material', 'slug' => 'vat-dlt', 'unit' => 'Kg']);
        $payload = [
            'po_number' => 'PO-VAT-1',
            'supplier_id' => $supplier->id,
            'order_date' => today()->toDateString(),
            'item_type' => 'raw_material',
            'tax_rate' => 5,
            'tax_amount' => 99999,
            'items' => [['item_id' => $material->id, 'quantity' => 2, 'unit_price' => 100]],
        ];

        $this->actingAs($user)->post(route('purchase-orders.store'), $payload)->assertSessionHasNoErrors();
        $order = PurchaseOrder::where('po_number', 'PO-VAT-1')->firstOrFail();
        $this->assertDatabaseHas('purchase_orders', [
            'id' => $order->id, 'tax_rate' => 5, 'subtotal' => 200, 'tax_amount' => 10, 'grand_total' => 210,
        ]);
        $this->get(route('purchase-orders.edit', $order))->assertOk()->assertSee('name="tax_rate"', false);

        $payload['tax_rate'] = 10;
        $this->put(route('purchase-orders.update', $order), $payload)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('purchase_orders', [
            'id' => $order->id, 'tax_rate' => 10, 'subtotal' => 200, 'tax_amount' => 20, 'grand_total' => 220,
        ]);
        $this->get(route('purchase-orders.show', $order))->assertOk()->assertSee('10%');

        $payload['tax_rate'] = 101;
        $this->put(route('purchase-orders.update', $order), $payload)->assertSessionHasErrors('tax_rate');
        $this->assertDatabaseHas('purchase_orders', [
            'id' => $order->id, 'tax_rate' => 10, 'tax_amount' => 20, 'grand_total' => 220,
        ]);

        $payload['tax_rate'] = 0;
        $this->put(route('purchase-orders.update', $order), $payload)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('purchase_orders', [
            'id' => $order->id, 'tax_rate' => 0, 'tax_amount' => 0, 'grand_total' => 200,
        ]);

        $payload['tax_rate'] = 5.5;
        $payload['items'][0]['unit_price'] = 0;
        $this->put(route('purchase-orders.update', $order), $payload)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('purchase_orders', [
            'id' => $order->id, 'tax_rate' => 5.5, 'subtotal' => 0, 'tax_amount' => 0, 'grand_total' => 0,
        ]);
    }

    public function test_purchase_order_requires_a_valid_vat_rate(): void
    {
        $user = $this->itUser();
        $supplier = Supplier::create(['name' => 'VAT validation supplier', 'code' => 'VAT-VALID']);
        $material = RawMaterial::create(['sku' => 'VAT-VALID', 'name' => 'VAT material', 'slug' => 'vat-valid', 'unit' => 'Kg']);
        $payload = [
            'po_number' => 'PO-VAT-INVALID',
            'supplier_id' => $supplier->id,
            'order_date' => today()->toDateString(),
            'item_type' => 'raw_material',
            'items' => [['item_id' => $material->id, 'quantity' => 1, 'unit_price' => 100]],
        ];

        $this->actingAs($user)->postJson(route('purchase-orders.store'), $payload)
            ->assertUnprocessable()->assertJsonValidationErrors('tax_rate');
        foreach ([-1, 101, 5.123] as $rate) {
            $this->postJson(route('purchase-orders.store'), array_merge($payload, ['tax_rate' => $rate]))
                ->assertUnprocessable()->assertJsonValidationErrors('tax_rate');
        }
        $this->assertDatabaseMissing('purchase_orders', ['po_number' => 'PO-VAT-INVALID']);
    }

    public function test_sales_order_modal_preserves_validation_and_creates_order(): void
    {
        $user = $this->itUser();
        $salesApprover = $this->salesApprover();
        $customer = Customer::create(['code' => 'MODAL-CUST', 'name' => 'Modal customer', 'type' => 'Retail', 'is_active' => true]);
        $product = Product::create(['name' => 'Modal product', 'slug' => 'modal-product', 'sku' => 'MODAL-DL', 'unit' => 'Kg', 'classification' => 'DL']);
        $orderCode = 'DL' . today()->format('ym') . '0001';
        $payload = [
            '_modal_create' => '1',
            'order_code' => $orderCode,
            'customer_id' => $customer->id,
            'order_type' => 'DL',
            'sales_approver_id' => $salesApprover->id,
            'order_date' => today()->toDateString(),
            'delivery_date' => today()->addDay()->toDateString(),
            'province_city' => 'Hà Nội',
            'items' => [['item_id' => $product->id, 'quantity' => 0]],
        ];

        $this->actingAs($user)->get(route('orders.index'))->assertOk()
            ->assertSee('data-open-order-create', false)->assertSee('data-order-create-frame', false);
        $this->get(route('orders.create', ['modal' => 1]))->assertOk()
            ->assertSee('erp-order-create-saved')->assertSee('data-order-create-cancel', false);
        $this->get(route('orders.create'))->assertOk()->assertDontSee('erp-order-create-saved');

        $this->postJson(route('orders.store'), $payload)->assertUnprocessable()
            ->assertJsonValidationErrors('items.0.quantity');
        $this->assertDatabaseMissing('orders', ['order_code' => $orderCode]);

        $payload['items'][0]['quantity'] = 5;
        $this->postJson(route('orders.store'), $payload)->assertCreated()->assertJsonStructure(['message']);
        $order = Order::where('order_code', $orderCode)->firstOrFail();
        $this->assertDatabaseHas('order_items', ['order_id' => $order->id, 'product_id' => $product->id, 'quantity' => 5]);
    }

    public function test_order_modal_creation_still_requires_permission(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'staff']));

        $this->postJson(route('purchase-orders.store'), ['_modal_create' => '1'])->assertForbidden();
        $this->postJson(route('orders.store'), ['_modal_create' => '1'])->assertForbidden();
    }

    public function test_purchase_order_supports_each_purchase_catalog_type(): void
    {
        $user = $this->itUser();
        $supplier = Supplier::create(['name' => 'NCC', 'code' => 'NCC1']);
        $raw = RawMaterial::create(['sku' => 'DLT010', 'name' => 'DLT', 'slug' => 'dlt-010', 'unit' => 'Kg']);
        $ingredient = Ingredient::create(['sku' => 'NL010', 'name' => 'NL', 'slug' => 'nl-010', 'unit' => 'Kg']);
        $acc = Accessory::create(['sku' => 'PL010', 'name' => 'PL', 'slug' => 'pl', 'unit' => 'Cái']);
        $excipient = Excipient::create(['sku' => 'TD010', 'name' => 'TD', 'slug' => 'td', 'unit' => 'Kg']);
        $packaging = PackagingMaterial::create(['sku' => 'BB010', 'name' => 'BB', 'slug' => 'bb', 'unit' => 'Cái']);
        $product = Product::create(['name' => 'SP', 'slug' => 'sp', 'sku' => 'SP010', 'unit' => 'Kg']);

        $this->actingAs($user)->post(route('purchase-orders.store'), [
            'po_number' => 'PO-SP-1', 'supplier_id' => $supplier->id, 'order_date' => today()->toDateString(),
            'items' => [['item_type' => 'product', 'item_id' => $product->id, 'quantity' => 1, 'unit_price' => 50]],
        ])->assertSessionHasErrors('items.0.item_type');
        $this->assertDatabaseMissing('purchase_orders', ['po_number' => 'PO-SP-1']);

        $this->actingAs($user)->post(route('purchase-orders.store'), [
            'po_number' => 'PO-TYPE-1', 'supplier_id' => $supplier->id, 'order_date' => today()->toDateString(), 'item_type' => 'accessory', 'tax_rate' => 5,
            'items' => [['item_id' => $acc->id, 'quantity' => 3, 'unit_price' => 10]],
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('purchase_order_items', ['material_type' => 'PL', 'material_id' => $acc->id, 'quantity' => 3]);
        $this->actingAs($user)->post(route('purchase-orders.store'), [
            'po_number' => 'PO-INGREDIENT-1', 'supplier_id' => $supplier->id, 'order_date' => today()->toDateString(), 'item_type' => 'ingredient', 'tax_rate' => 5,
            'items' => [['item_id' => $ingredient->id, 'quantity' => 4, 'unit_price' => 10]],
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('purchase_order_items', ['material_type' => 'NL', 'material_id' => $ingredient->id, 'quantity' => 4]);
        $this->actingAs($user)->get(route('api.purchase-items.search', ['type' => 'NL', 'q' => 'NL010']))
            ->assertOk()->assertJsonFragment(['id' => $ingredient->id, 'sku' => 'NL010']);
        $this->actingAs($user)->get(route('api.purchase-items.search', ['type' => 'PL', 'q' => 'PL010']))
            ->assertOk()->assertJsonFragment(['id' => $acc->id, 'sku' => 'PL010']);
        $this->actingAs($user)->post(route('purchase-orders.store'), [
            'po_number' => 'PO-EXCIPIENT-1', 'supplier_id' => $supplier->id, 'order_date' => today()->toDateString(), 'item_type' => 'excipient', 'tax_rate' => 5,
            'items' => [['item_id' => $excipient->id, 'quantity' => 5, 'unit_price' => 10]],
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('purchase_order_items', ['material_type' => 'TD', 'material_id' => $excipient->id]);
        $this->actingAs($user)->post(route('purchase-orders.store'), [
            'po_number' => 'PO-PACKAGING-1', 'supplier_id' => $supplier->id, 'order_date' => today()->toDateString(), 'item_type' => 'packaging', 'tax_rate' => 5,
            'items' => [['item_id' => $packaging->id, 'quantity' => 6, 'unit_price' => 10]],
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('purchase_order_items', ['material_type' => 'BB', 'material_id' => $packaging->id]);

        $this->actingAs($user)
            ->get(route('api.purchase-items.search', ['type' => 'BB', 'q' => 'BB010']))
            ->assertOk()
            ->assertJsonFragment(['id' => $packaging->id, 'sku' => 'BB010']);

        $this->actingAs($user)->get(route('purchase-orders.create'))
            ->assertOk()
            ->assertSee('NL · Nguyên Liệu')
            ->assertSee('Tá Dược')
            ->assertSee('Bao Bì');
        $this->actingAs($user)->post(route('purchase-orders.store'), [
            'po_number' => 'PO-MIX-1',
            'tax_rate' => 5,
            'supplier_id' => $supplier->id,
            'order_date' => today()->toDateString(),
            'items' => [
                ['item_type' => 'DLT', 'item_id' => $raw->id, 'quantity' => 5, 'unit_price' => 100],
                ['item_type' => 'PL', 'item_id' => $acc->id, 'quantity' => 2, 'unit_price' => 10],
            ],
        ])->assertSessionHasNoErrors();

        $po = PurchaseOrder::where('po_number', 'PO-MIX-1')->firstOrFail();
        $this->assertDatabaseHas('purchase_order_items', ['purchase_order_id' => $po->id, 'material_type' => 'DLT', 'material_id' => $raw->id, 'product_id' => null]);
        $this->assertDatabaseHas('purchase_order_items', ['purchase_order_id' => $po->id, 'material_type' => 'PL', 'material_id' => $acc->id]);

        $this->actingAs($user)->get(route('purchase-orders.show', $po))->assertOk()->assertSee('DLT010');

        $this->actingAs($user)->delete(route('raw-materials.destroy', $raw))->assertSessionHas('error');
        $this->assertDatabaseHas('raw_materials', ['id' => $raw->id]);
    }

    public function test_sales_product_suggestions_follow_selected_order_type(): void
    {
        $user = $this->itUser();
        $businessApprover = $this->salesApprover();
        $this->salesApprover('bidding_director');
        Product::create(['name' => 'DL product', 'slug' => 'dl-product', 'sku' => 'DL012', 'unit' => 'Kg', 'classification' => 'DL']);
        $processedHerb = Product::create(['name' => 'DS product', 'slug' => 'ds-product', 'sku' => 'DS012', 'unit' => 'Kg', 'classification' => 'DLSC']);

        $this->actingAs($user)
            ->get(route('api.products.search', ['order_type' => 'DLSC', 'q' => '012']))
            ->assertOk()
            ->assertJsonFragment(['sku' => 'DS012'])
            ->assertJsonMissing(['sku' => 'DL012']);

        $this->actingAs($user)->get(route('orders.create'))
            ->assertOk()
            ->assertSee('DLSC · Dược Liệu Sơ Chế')
            ->assertSee('DLVTCT · Dược liệu + Vị thuốc cổ truyền')
            ->assertSee('A Đại (Giám Đốc Điều Hành)')
            ->assertSee('A Thọ (Giám Đốc Chuyên Môn)')
            ->assertSee('Vị Thuốc');

        $customer = Customer::create(['code' => 'CUST-DS', 'name' => 'DS customer', 'type' => 'Retail', 'is_active' => true]);
        $orderCode = 'DLSC' . today()->format('ym') . '0001';
        $this->actingAs($user)->post(route('orders.store'), [
            'order_code' => $orderCode,
            'customer_id' => $customer->id,
            'order_type' => 'DLSC',
            'sales_approver_id' => $businessApprover->id,
            'order_date' => today()->toDateString(),
            'delivery_date' => today()->addDay()->toDateString(),
            'province_city' => 'Hà Nội',
            'items' => [['item_id' => $processedHerb->id, 'quantity' => 1]],
        ])->assertRedirect(route('orders.index'));
        $this->assertDatabaseHas('orders', ['order_code' => $orderCode, 'order_type' => 'DLSC']);
        $this->assertDatabaseHas('order_items', ['product_id' => $processedHerb->id, 'raw_material_id' => null]);
    }

    public function test_sales_codes_filter_each_product_category_and_generate_matching_prefixes(): void
    {
        $user = $this->itUser();
        $products = [];
        foreach (Product::CLASSIFICATIONS as $code => $label) {
            $products[$code] = Product::create([
                'name' => $label,
                'slug' => 'catalog-' . strtolower($code),
                'sku' => 'CAT-' . $code,
                'unit' => 'Kg',
                'classification' => $code,
            ]);
        }

        foreach ($products as $code => $product) {
            $response = $this->actingAs($user)
                ->get(route('api.products.search', ['order_type' => $code, 'q' => 'CAT-']));
            $response->assertOk()->assertJsonCount(1)->assertJsonFragment(['sku' => $product->sku]);
        }

        $orderDate = today()->toDateString();
        foreach (\App\Models\Order::TYPE_CODES as $code) {
            $response = $this->actingAs($user)
                ->get(route('orders.suggested-code', ['order_type' => $code, 'order_date' => $orderDate]));
            $response->assertOk();
            $this->assertStringStartsWith($code . today()->format('ym'), $response->json('code'));
        }
    }

    public function test_type_code_migration_updates_catalogs_orders_and_print_history(): void
    {
        $user = $this->itUser();
        $supplier = Supplier::create(['name' => 'NCC', 'code' => 'NCC-CODE']);
        $customer = Customer::create(['code' => 'CUST-CODE', 'name' => 'Khách hàng', 'type' => 'Retail']);
        $product = Product::create(['name' => 'Vị thuốc', 'slug' => 'vi-thuoc-code', 'sku' => 'VT-CODE', 'classification' => 'DL']);
        DB::table('products')->where('id', $product->id)->update(['classification' => 'Vị Thuốc Cổ Truyền']);
        $order = Order::create([
            'order_code' => 'VT26010001',
            'customer_id' => $customer->id,
            'order_type' => 'VT',
            'order_date' => today(),
            'delivery_date' => today()->addDay(),
            'province_city' => 'Hà Nội',
            'status' => 'draft',
        ]);
        ManualLabelPrint::create([
            'label_type' => 'vt',
            'product_name' => 'Vị thuốc',
            'batch' => 'LOT-CODE',
            'copies_count' => 1,
            'order_code' => $order->order_code,
            'qr_content' => 'https://example.test/orders/' . $order->order_code,
        ]);
        $purchaseOrder = PurchaseOrder::create([
            'po_number' => 'PO-CODE',
            'supplier_id' => $supplier->id,
            'user_id' => $user->id,
            'order_date' => today(),
            'status' => 'draft',
        ]);
        $raw = RawMaterial::create(['sku' => 'DLT-CODE', 'name' => 'Thô', 'slug' => 'tho-code', 'unit' => 'Kg']);
        $item = $purchaseOrder->items()->create([
            'material_type' => 'raw_material',
            'material_id' => $raw->id,
            'quantity' => 1,
            'unit' => 'Kg',
            'unit_price' => 1,
            'total_price' => 1,
        ]);

        $migration = require database_path('legacy-migrations/2026_11_16_000000_standardize_item_and_order_type_codes.php');
        $migration->up();

        $this->assertDatabaseHas('products', ['id' => $product->id, 'classification' => 'VTCT']);
        $this->assertDatabaseHas('orders', ['id' => $order->id, 'order_type' => 'VTCT', 'order_code' => 'VTCT26010001']);
        $this->assertDatabaseHas('manual_label_prints', [
            'order_code' => 'VTCT26010001',
            'qr_content' => 'https://example.test/orders/VTCT26010001',
        ]);
        $this->assertDatabaseHas('purchase_order_items', ['id' => $item->id, 'material_type' => 'DLT']);
    }

    public function test_catalogs_can_export_and_import_excel(): void
    {
        $user = $this->itUser();
        foreach ([
            'raw-materials' => \App\Models\RawMaterial::class,
            'ingredients' => Ingredient::class,
            'accessories' => \App\Models\Accessory::class,
            'excipients' => Excipient::class,
            'packaging' => PackagingMaterial::class,
        ] as $prefix => $model) {
            $this->actingAs($user)->get(route($prefix . '.import.form'))->assertOk();
            $this->actingAs($user)->get(route($prefix . '.export'))->assertOk();

            $csv = "ma_hang_sku,ten_hang_hoa,dvt,phan_loai\nIMP-" . $prefix . ",Hang nhap," . "Kg,NL\n,thieu ma,Kg,NL\n";
            $file = \Illuminate\Http\UploadedFile::fake()->createWithContent('import.csv', $csv);
            $this->actingAs($user)->post(route($prefix . '.import'), ['file' => $file])->assertRedirect();
            $this->assertDatabaseHas((new $model)->getTable(), ['sku' => 'IMP-' . $prefix, 'name' => 'Hang nhap']);
        }
    }}
