<?php

namespace Tests\Feature;

use App\Models\Accessory;
use App\Models\Customer;
use App\Models\Excipient;
use App\Models\Ingredient;
use App\Models\MaterialStockMovement;
use App\Models\Order;
use App\Models\PackagingMaterial;
use App\Models\Product;
use App\Models\ProductionFinishedBatch;
use App\Models\RawMaterial;
use App\Models\SalesOrderLotAllocation;
use App\Models\SupplierBatch;
use App\Models\User;
use App\Models\WarehouseStockAdjustment;
use App\Services\InventoryLedger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WarehouseStockAdjustmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_adjustment_reduces_received_stock_and_can_be_cancelled_once(): void
    {
        $warehouse = User::factory()->create(['role' => 'warehouse']);
        $product = Product::create([
            'name' => 'Finished adjustment product',
            'slug' => 'finished-adjustment-product',
            'sku' => 'ADJ-FG-1',
            'unit' => 'Kg',
            'classification' => 'DL',
        ]);
        $supplierBatch = SupplierBatch::create([
            'goods_receipt_item_id' => 1,
            'product_id' => $product->id,
            'batch_number' => 'ADJ-SUP-LOT',
            'initial_quantity' => 10,
            'current_quantity' => 0,
            'status' => 'active',
        ]);
        app(InventoryLedger::class)->post($supplierBatch, 'RECEIVE_PURCHASE', 'in', 10, 'Kg');

        $finishedBatch = ProductionFinishedBatch::create([
            'product_id' => $product->id,
            'batch_number' => 'ADJ-FIN-LOT',
            'planned_quantity' => 5,
            'initial_quantity' => 5,
            'current_quantity' => 0,
            'pending_warehouse_quantity' => 0,
            'unit' => 'Kg',
            'status' => 'active',
            'warehouse_received_at' => now(),
        ]);
        app(InventoryLedger::class)->post($finishedBatch, 'RECEIVE_PRODUCTION', 'in', 5, 'Kg');

        $rawMaterial = RawMaterial::create([
            'sku' => 'ADJ-DLT',
            'name' => 'Dược liệu điều chỉnh',
            'slug' => 'duoc-lieu-dieu-chinh',
            'unit' => 'Kg',
        ]);
        MaterialStockMovement::create([
            'material_type' => 'raw_material',
            'material_id' => $rawMaterial->id,
            'movement_type' => 'RECEIVE_PURCHASE',
            'direction' => 'in',
            'quantity' => 8,
            'unit' => 'Kg',
            'batch_number' => 'DLT-ADJ-LOT',
        ]);
        $ingredient = Ingredient::create([
            'sku' => 'ADJ-NL',
            'name' => 'Nguyên liệu điều chỉnh',
            'slug' => 'nguyen-lieu-dieu-chinh',
            'unit' => 'Kg',
        ]);
        $accessory = Accessory::create([
            'sku' => 'ADJ-PL',
            'name' => 'Phụ liệu điều chỉnh',
            'slug' => 'phu-lieu-dieu-chinh',
            'unit' => 'Kg',
        ]);
        $excipient = Excipient::create([
            'sku' => 'ADJ-TD',
            'name' => 'Tá dược điều chỉnh',
            'slug' => 'ta-duoc-dieu-chinh',
            'unit' => 'Kg',
        ]);
        $packaging = PackagingMaterial::create([
            'sku' => 'ADJ-BB',
            'name' => 'Bao bì điều chỉnh',
            'slug' => 'bao-bi-dieu-chinh',
            'unit' => 'Cái',
        ]);
        MaterialStockMovement::create([
            'material_type' => 'ingredient',
            'material_id' => $ingredient->id,
            'movement_type' => 'RECEIVE_PURCHASE',
            'direction' => 'in',
            'quantity' => 6,
            'unit' => 'Kg',
        ]);
        foreach ([
            ['accessory', $accessory->id, 6, 'Kg'],
            ['excipient', $excipient->id, 4, 'Kg'],
            ['packaging', $packaging->id, 5, 'Cái'],
        ] as [$type, $itemId, $quantity, $unit]) {
            MaterialStockMovement::create([
                'material_type' => $type,
                'material_id' => $itemId,
                'movement_type' => 'RECEIVE_PURCHASE',
                'direction' => 'in',
                'quantity' => $quantity,
                'unit' => $unit,
            ]);
        }

        $response = $this->actingAs($warehouse)->get(route('warehouse.stock-adjustments.index'))->assertOk();
        $this->assertStringContainsString('DLT', $response->getContent());
        $this->assertStringContainsString('NL', $response->getContent());
        $this->assertStringContainsString('PL', $response->getContent());
        $this->assertStringContainsString('TD', $response->getContent());
        $this->assertStringContainsString('BB', $response->getContent());
        $this->assertStringContainsString('Thành phẩm', $response->getContent());
        $this->assertStringNotContainsString('product:pending:', $response->getContent());
        $this->assertStringNotContainsString('pending-material:', $response->getContent());

        $response = $this->actingAs($warehouse)->post(route('warehouse.stock-adjustments.store'), [
            'reason' => 'Hao hụt khi bảo quản',
            'items' => [
                ['stock_key' => 'product:supplier:' . $supplierBatch->id, 'quantity' => 2],
                ['stock_key' => 'product:finished:' . $finishedBatch->id, 'quantity' => 1],
                ['stock_key' => 'material:raw_material:' . $rawMaterial->id . ':batch:' . rtrim(strtr(base64_encode('DLT-ADJ-LOT'), '+/', '-_'), '='), 'quantity' => 1.5],
                ['stock_key' => 'material:ingredient:' . $ingredient->id . ':legacy:legacy', 'quantity' => 1],
                ['stock_key' => 'material:accessory:' . $accessory->id . ':legacy:legacy', 'quantity' => 1],
                ['stock_key' => 'material:excipient:' . $excipient->id . ':legacy:legacy', 'quantity' => 0.5],
                ['stock_key' => 'material:packaging:' . $packaging->id . ':legacy:legacy', 'quantity' => 1],
            ],
        ])->assertRedirect(route('warehouse.stock-adjustments.index'))->assertSessionHas('success');

        $this->assertSame(8.0, (float) $supplierBatch->fresh()->current_quantity);
        $this->assertSame(4.0, (float) $finishedBatch->fresh()->current_quantity);
        $this->assertSame(6.5, MaterialStockMovement::lotBalance('raw_material', $rawMaterial->id, 'DLT-ADJ-LOT'));
        $this->assertSame(5.0, MaterialStockMovement::balance('ingredient', $ingredient->id));
        $this->assertSame(5.0, MaterialStockMovement::balance('accessory', $accessory->id));
        $this->assertSame(3.5, MaterialStockMovement::balance('excipient', $excipient->id));
        $this->assertSame(4.0, MaterialStockMovement::balance('packaging', $packaging->id));
        $this->assertDatabaseCount('warehouse_stock_adjustments', 1);
        $this->assertDatabaseCount('warehouse_stock_adjustment_items', 7);
        $this->assertDatabaseHas('material_stock_movements', [
            'material_type' => 'raw_material',
            'movement_type' => 'STOCK_ADJUSTMENT',
            'direction' => 'out',
            'reference_type' => \App\Models\WarehouseStockAdjustmentItem::class,
        ]);
        $adjustment = WarehouseStockAdjustment::firstOrFail();
        $this->assertSame(7, $adjustment->items()->count());
        $this->actingAs($warehouse)->get(route('warehouse.stock-adjustments.print', $adjustment))
            ->assertOk()->assertSee($adjustment->adjustment_number)->assertSee('Dược liệu điều chỉnh')
            ->assertSee('DLT-ADJ-LOT')->assertSee('1,5000')->assertDontSee('PHIẾU ĐÃ HỦY');
        $this->actingAs($warehouse)->get(route('warehouse.stock-adjustments.index'))
            ->assertOk()->assertSee('Xác nhận hủy')->assertSee(route('warehouse.stock-adjustments.print', $adjustment));

        $this->actingAs($warehouse)->post(route('warehouse.stock-adjustments.cancel', $adjustment), [
            'cancellation_reason' => 'Lập nhầm phiếu, hoàn lại tồn',
        ])->assertRedirect(route('warehouse.stock-adjustments.index'))->assertSessionHas('success');

        $adjustment->refresh();
        $this->assertSame($warehouse->id, (int) $adjustment->cancelled_by);
        $this->assertSame('Lập nhầm phiếu, hoàn lại tồn', $adjustment->cancellation_reason);
        $this->assertNotNull($adjustment->cancelled_at);
        $this->actingAs($warehouse)->get(route('warehouse.stock-adjustments.print', $adjustment))
            ->assertOk()->assertSee('PHIẾU ĐÃ HỦY')->assertSee('Lập nhầm phiếu, hoàn lại tồn');
        $this->assertSame(10.0, (float) $supplierBatch->fresh()->current_quantity);
        $this->assertSame(5.0, (float) $finishedBatch->fresh()->current_quantity);
        $this->assertSame(8.0, MaterialStockMovement::lotBalance('raw_material', $rawMaterial->id, 'DLT-ADJ-LOT'));
        $this->assertSame(0.0, (float) MaterialStockMovement::lotBalances('raw_material', $rawMaterial->id, false)->firstWhere('batch', 'DLT-ADJ-LOT')->adjusted);
        $this->assertSame(6.0, MaterialStockMovement::balance('ingredient', $ingredient->id));
        $this->assertSame(6.0, MaterialStockMovement::balance('accessory', $accessory->id));
        $this->assertSame(4.0, MaterialStockMovement::balance('excipient', $excipient->id));
        $this->assertSame(5.0, MaterialStockMovement::balance('packaging', $packaging->id));
        $this->assertDatabaseCount('inventory_movements', 6);
        $this->assertSame(5, MaterialStockMovement::where('movement_type', 'STOCK_ADJUSTMENT_REVERSAL')->count());

        $this->actingAs($warehouse)->post(route('warehouse.stock-adjustments.cancel', $adjustment), [
            'cancellation_reason' => 'Thử hủy lần hai',
        ])->assertRedirect()->assertSessionHas('error', 'Phiếu này đã được hủy trước đó.');

        $this->assertSame(10.0, (float) $supplierBatch->fresh()->current_quantity);
        $this->assertSame(5, MaterialStockMovement::where('movement_type', 'STOCK_ADJUSTMENT_REVERSAL')->count());
    }

    public function test_adjustment_rejects_overdraw_and_rolls_back_the_whole_slip(): void
    {
        $warehouse = User::factory()->create(['role' => 'warehouse']);
        $product = Product::create([
            'name' => 'Atomic adjustment product',
            'slug' => 'atomic-adjustment-product',
            'sku' => 'ADJ-ATOMIC-1',
            'unit' => 'Kg',
            'classification' => 'DL',
        ]);
        $batch = SupplierBatch::create([
            'goods_receipt_item_id' => 1,
            'product_id' => $product->id,
            'batch_number' => 'ADJ-ATOMIC-LOT',
            'initial_quantity' => 5,
            'current_quantity' => 0,
            'status' => 'active',
        ]);
        app(InventoryLedger::class)->post($batch, 'RECEIVE_PURCHASE', 'in', 5, 'Kg');
        $secondBatch = SupplierBatch::create([
            'goods_receipt_item_id' => 2,
            'product_id' => $product->id,
            'batch_number' => 'ADJ-ATOMIC-LOT-2',
            'initial_quantity' => 2,
            'current_quantity' => 0,
            'status' => 'active',
        ]);
        app(InventoryLedger::class)->post($secondBatch, 'RECEIVE_PURCHASE', 'in', 2, 'Kg');

        $this->actingAs($warehouse)->post(route('warehouse.stock-adjustments.store'), [
            'reason' => 'Hao hụt',
            'items' => [
                ['stock_key' => 'product:supplier:' . $batch->id, 'quantity' => 1],
                ['stock_key' => 'product:supplier:' . $secondBatch->id, 'quantity' => 99],
            ],
        ])->assertRedirect()->assertSessionHas('error');

        $this->assertSame(5.0, (float) $batch->fresh()->current_quantity);
        $this->assertSame(2.0, (float) $secondBatch->fresh()->current_quantity);
        $this->assertSame(2, \App\Models\InventoryMovement::count());
        $this->assertDatabaseCount('warehouse_stock_adjustments', 0);
    }

    public function test_smallest_decimal_overdraw_is_rejected_for_product_and_material(): void
    {
        $warehouse = User::factory()->create(['role' => 'warehouse']);
        $product = Product::create([
            'name' => 'Decimal product', 'slug' => 'decimal-product', 'sku' => 'DECIMAL-PRODUCT',
            'unit' => 'Kg', 'classification' => 'DL',
        ]);
        $batch = SupplierBatch::create([
            'goods_receipt_item_id' => 1, 'product_id' => $product->id, 'batch_number' => 'DECIMAL-LOT',
            'initial_quantity' => 1, 'current_quantity' => 1, 'status' => 'active',
        ]);
        $raw = RawMaterial::create(['sku' => 'DECIMAL-RAW', 'name' => 'Decimal raw', 'slug' => 'decimal-raw', 'unit' => 'Kg']);
        MaterialStockMovement::create([
            'material_type' => 'raw_material', 'material_id' => $raw->id, 'movement_type' => 'RECEIVE_PURCHASE',
            'direction' => 'in', 'quantity' => 1, 'batch_number' => 'DECIMAL-RAW-LOT',
        ]);
        $rawKey = 'material:raw_material:' . $raw->id . ':batch:' . rtrim(strtr(base64_encode('DECIMAL-RAW-LOT'), '+/', '-_'), '=');

        foreach (['product:supplier:' . $batch->id, $rawKey] as $key) {
            $this->actingAs($warehouse)->post(route('warehouse.stock-adjustments.store'), [
                'reason' => 'Hao hụt', 'items' => [['stock_key' => $key, 'quantity' => 1.0001]],
            ])->assertSessionHas('error');
        }
        try {
            app(InventoryLedger::class)->post($batch, 'TEST_OUT', 'out', 1.0001, 'Kg');
            $this->fail('Ledger accepted an overdraw.');
        } catch (\DomainException $exception) {
            $this->assertStringContainsString('không đủ', $exception->getMessage());
        }
        $this->assertSame(1.0, (float) $batch->fresh()->current_quantity);
        $this->assertSame(1.0, MaterialStockMovement::lotBalance('raw_material', $raw->id, 'DECIMAL-RAW-LOT'));
        $this->assertDatabaseCount('warehouse_stock_adjustments', 0);

        $this->actingAs($warehouse)->post(route('warehouse.stock-adjustments.store'), [
            'reason' => 'Hao hụt nhỏ',
            'items' => [
                ['stock_key' => 'product:supplier:' . $batch->id, 'quantity' => 0.0001],
                ['stock_key' => $rawKey, 'quantity' => 0.0001],
            ],
        ])->assertSessionHas('success');
        $this->assertSame(0.9999, (float) $batch->fresh()->current_quantity);
        $this->assertSame(0.9999, MaterialStockMovement::lotBalance('raw_material', $raw->id, 'DECIMAL-RAW-LOT'));
    }

    public function test_loss_warns_all_orders_sharing_an_overreserved_lot_until_reversed(): void
    {
        $warehouse = User::factory()->create(['role' => 'warehouse']);
        $product = Product::create([
            'name' => 'Reserved product', 'slug' => 'reserved-product', 'sku' => 'RESERVED-PRODUCT',
            'unit' => 'Kg', 'classification' => 'DL',
        ]);
        $batch = SupplierBatch::create([
            'goods_receipt_item_id' => 1, 'product_id' => $product->id, 'batch_number' => 'RESERVED-LOT',
            'initial_quantity' => 10, 'current_quantity' => 10, 'status' => 'active',
        ]);
        $finishedBatch = ProductionFinishedBatch::create([
            'product_id' => $product->id, 'batch_number' => 'RESERVED-FINISHED',
            'initial_quantity' => 10, 'current_quantity' => 10, 'unit' => 'g', 'status' => 'active',
        ]);
        $customer = Customer::create(['code' => 'RESERVED-CUST', 'name' => 'Khách', 'type' => 'Retail']);
        $orders = collect([1, 2])->map(function ($number) use ($customer, $product, $batch, $finishedBatch) {
            $order = Order::create([
                'order_code' => 'RESERVED-ORDER-' . $number, 'customer_id' => $customer->id, 'order_type' => 'DL',
                'order_date' => today(), 'delivery_date' => today(), 'province_city' => 'HN',
                'status' => 'ready_to_ship', 'qa_confirmed_at' => now(),
            ]);
            $item = $order->items()->create(['product_id' => $product->id, 'quantity' => 8]);
            SalesOrderLotAllocation::create([
                'order_item_id' => $item->id, 'supplier_batch_id' => $batch->id,
                'reserved_quantity' => 4, 'shipped_quantity' => 0, 'status' => 'reserved',
            ]);
            SalesOrderLotAllocation::create([
                'order_item_id' => $item->id, 'production_finished_batch_id' => $finishedBatch->id,
                'reserved_quantity' => 4, 'shipped_quantity' => 0, 'status' => 'reserved',
            ]);

            return $order;
        });

        $this->actingAs($warehouse)->post(route('warehouse.stock-adjustments.store'), [
            'reason' => 'Hao hụt',
            'items' => [
                ['stock_key' => 'product:supplier:' . $batch->id, 'quantity' => 5],
                ['stock_key' => 'product:finished:' . $finishedBatch->id, 'quantity' => 5],
            ],
        ])->assertSessionHas('success');
        $this->assertSame(5.0, (float) $batch->fresh()->current_quantity);
        $this->assertSame(5.0, (float) $finishedBatch->fresh()->current_quantity);
        $this->assertSame(16.0, (float) SalesOrderLotAllocation::sum('reserved_quantity'));
        $this->actingAs($warehouse)->get(route('warehouse.stock-adjustments.index'))->assertOk()
            ->assertSee('RESERVED-ORDER-1')->assertSee('RESERVED-ORDER-2')
            ->assertSee('RESERVED-LOT')->assertSee('RESERVED-FINISHED')->assertSee('3,0000 Kg')->assertSee('3,0000 g');
        foreach ($orders as $order) {
            $this->actingAs($warehouse)->get(route('warehouse.sales-orders.confirm-form', $order))->assertOk()
                ->assertSee('Cảnh báo: đơn có lô đã điều chỉnh hao hụt')->assertSee('3,0000 Kg');
        }
        $adjustment = WarehouseStockAdjustment::firstOrFail();
        $this->actingAs($warehouse)->post(route('warehouse.stock-adjustments.cancel', $adjustment), [
            'cancellation_reason' => 'Lập nhầm',
        ])->assertSessionHas('success');
        $this->actingAs($warehouse)->get(route('warehouse.stock-adjustments.index'))->assertOk()
            ->assertDontSee('Cảnh báo: tồn lô sau điều chỉnh');
    }

    public function test_stock_overview_does_not_render_adjustment_loss_summary(): void
    {
        $warehouse = User::factory()->create(['role' => 'warehouse']);
        $rawMaterial = RawMaterial::create([
            'sku' => 'LOSS-RAW',
            'name' => 'Dược liệu hao hụt',
            'slug' => 'duoc-lieu-hao-hut',
            'unit' => 'Kg',
        ]);
        MaterialStockMovement::create([
            'material_type' => 'raw_material',
            'material_id' => $rawMaterial->id,
            'movement_type' => 'RECEIVE_PURCHASE',
            'direction' => 'in',
            'quantity' => 6,
            'unit' => 'Kg',
            'batch_number' => 'LOSS-LOT',
        ]);
        $stockKey = 'material:raw_material:' . $rawMaterial->id . ':batch:' . rtrim(strtr(base64_encode('LOSS-LOT'), '+/', '-_'), '=');

        foreach ([2, 1, 3] as $quantity) {
            $response = $this->actingAs($warehouse)->post(route('warehouse.stock-adjustments.store'), [
                'reason' => 'Hao hụt bảo quản',
                'items' => [['stock_key' => $stockKey, 'quantity' => $quantity]],
            ]);
            $response->assertSessionHasNoErrors();
            $this->assertNull(session('error'), session('error') ?? '');
            $response->assertRedirect(route('warehouse.stock-adjustments.index'))->assertSessionHas('success');
        }

        $this->actingAs($warehouse)->get(route('warehouse.stock', ['product' => 'không khớp']))
            ->assertOk()
            ->assertDontSee('Hao hụt theo phiếu điều chỉnh kho');
        $this->actingAs($warehouse)->get(route('warehouse.material-stock', ['type' => 'raw_material', 'search' => 'LOSS-RAW']))
            ->assertOk()
            ->assertSee('LOSS-LOT')
            ->assertSee('hao hụt 6.0000');

        $adjustment = WarehouseStockAdjustment::orderBy('id')->firstOrFail();
        $this->actingAs($warehouse)->post(route('warehouse.stock-adjustments.cancel', $adjustment), [
            'cancellation_reason' => 'Lập nhầm',
        ])->assertSessionHas('success');

        $this->actingAs($warehouse)->get(route('warehouse.stock'))
            ->assertOk()
            ->assertDontSee('Hao hụt theo phiếu điều chỉnh kho');
    }

    public function test_product_lot_rows_show_net_adjustment_loss_including_depleted_lots(): void
    {
        $warehouse = User::factory()->create(['role' => 'warehouse']);
        $product = Product::create([
            'name' => 'Lot loss product',
            'slug' => 'lot-loss-product',
            'sku' => 'LOT-LOSS',
            'unit' => 'Kg',
            'classification' => 'DL',
        ]);
        $supplier = SupplierBatch::create([
            'goods_receipt_item_id' => 1,
            'product_id' => $product->id,
            'batch_number' => 'LOSS-SUPPLIER',
            'initial_quantity' => 10,
            'current_quantity' => 10,
            'status' => 'active',
        ]);
        $finished = ProductionFinishedBatch::create([
            'product_id' => $product->id,
            'batch_number' => 'LOSS-FINISHED',
            'initial_quantity' => 5,
            'current_quantity' => 5,
            'unit' => 'Kg',
            'status' => 'active',
            'warehouse_received_at' => now(),
        ]);
        foreach ([
            ['product:supplier:' . $supplier->id, 2],
            ['product:supplier:' . $supplier->id, 1],
            ['product:finished:' . $finished->id, 5],
        ] as [$key, $quantity]) {
            $this->actingAs($warehouse)->post(route('warehouse.stock-adjustments.store'), [
                'reason' => 'Hao hụt bảo quản',
                'items' => [['stock_key' => $key, 'quantity' => $quantity]],
            ])->assertRedirect(route('warehouse.stock-adjustments.index'))->assertSessionHas('success');
        }

        $this->actingAs($warehouse)->get(route('warehouse.stock.product', $product))
            ->assertOk()
            ->assertSee('Hao hụt điều chỉnh')
            ->assertSee('3,0000 Kg')
            ->assertSee('5,0000 Kg')
            ->assertViewHas('stockRows', fn ($rows) => $rows->count() === 2
                && $rows->firstWhere('lot_code', 'LOSS-SUPPLIER')['adjusted_quantity'] === 3.0
                && $rows->firstWhere('lot_code', 'LOSS-FINISHED')['adjusted_quantity'] === 5.0
                && $rows->firstWhere('lot_code', 'LOSS-FINISHED')['quantity'] === 0.0);

        $firstAdjustment = WarehouseStockAdjustment::orderBy('id')->firstOrFail();
        $this->actingAs($warehouse)->post(route('warehouse.stock-adjustments.cancel', $firstAdjustment), [
            'cancellation_reason' => 'Lập nhầm',
        ])->assertSessionHas('success');

        $this->actingAs($warehouse)->get(route('warehouse.stock.product', $product))
            ->assertOk()
            ->assertSee('1,0000 Kg')
            ->assertViewHas('stockRows', fn ($rows) => $rows->firstWhere('lot_code', 'LOSS-SUPPLIER')['adjusted_quantity'] === 1.0
                && $rows->firstWhere('lot_code', 'LOSS-FINISHED')['adjusted_quantity'] === 5.0);

        $this->actingAs($warehouse)->get(route('warehouse.stock'))
            ->assertOk()
            ->assertSee('data-stock-product-details', false)
            ->assertSee('id="stock-product-details-dialog"', false)
            ->assertDontSee('Hao hụt theo phiếu điều chỉnh kho');
        $this->actingAs($warehouse)->get(route('warehouse.stock.product', ['product' => $product->id, 'modal' => 1]))
            ->assertOk()
            ->assertViewIs('warehouse.partials.stock-product-details')
            ->assertSee('LOSS-SUPPLIER')
            ->assertSee('data-product-lot-movements', false)
            ->assertSee('5,0000 Kg');

        $this->actingAs($warehouse)->get(route('warehouse.stock.lot-movements', [
            'product_id' => $product->id,
            'lot_type' => 'supplier',
            'lot_id' => $supplier->id,
        ]))
            ->assertOk()
            ->assertSee('Điều chỉnh hao hụt')
            ->assertSee('Hoàn tồn khi hủy phiếu');

        $this->actingAs($warehouse)->get(route('warehouse.stock.lot-movements', [
            'product_id' => $product->id,
            'lot_type' => 'internal',
            'lot_id' => $finished->id,
        ]))
            ->assertOk()
            ->assertSee('Điều chỉnh hao hụt')
            ->assertDontSee('Hoàn tồn khi hủy phiếu');
    }
}
