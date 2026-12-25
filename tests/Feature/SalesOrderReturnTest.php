<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\InventoryMovement;
use App\Models\MaterialStockMovement;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductBom;
use App\Models\ProductionOrder;
use App\Models\ProductionFinishedBatch;
use App\Models\SalesOrderLotAllocation;
use App\Models\SalesOrderReturn;
use App\Models\SalesOrderReturnItem;
use App\Models\SupplierBatch;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class SalesOrderReturnTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_return_is_quarantined_then_qc_can_restock_only_the_source_lot(): void
    {
        $warehouse = User::factory()->create(['role' => 'warehouse']);
        $qc = User::factory()->create(['role' => 'qc']);
        [$order, $item, $batch, $allocation] = $this->shippedSupplierItem();

        $returnItem = $this->reportSupplierReturn($order, $allocation, 2, 'damaged', 'Bao bì móp');
        $this->assertSame('pending_warehouse_receipt', $returnItem->status);
        $this->assertSame(0.0, (float) $returnItem->quantity);
        $this->actingAs($warehouse)->post(route('warehouse.customer-returns.receive', $returnItem->salesOrderReturn), [
            'items' => [$returnItem->id => ['quantity' => 2]], 'note' => 'Đã đối chiếu thực nhận 2.',
        ])->assertSessionHas('success');
        $returnItem->refresh();
        $this->assertSame('pending_inspection', $returnItem->status);
        $this->assertSame($batch->id, $returnItem->supplier_batch_id);
        $this->assertSame(0.0, (float) $batch->fresh()->current_quantity);
        $this->assertSame(0, InventoryMovement::count());
        $this->actingAs($qc)
            ->get(route('warehouse.customer-returns'))
            ->assertOk()
            ->assertSee('Chờ QC kiểm tra');

        $this->actingAs($qc)
            ->patch(route('warehouse.customer-returns.inspect', $returnItem), [
                'decision' => 'restock',
                'inspection_note' => 'QC đạt, nhập lại đúng lô.',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame('qc_passed_pending_restock', $returnItem->fresh()->status);
        $this->assertSame('awaiting_warehouse_disposition', SalesOrderReturn::sole()->status);
        $this->assertSame(0.0, (float) $batch->fresh()->current_quantity);
        $this->assertSame(0, InventoryMovement::count());

        $this->actingAs($warehouse)->post(route('warehouse.customer-returns.warehouse-disposition', $returnItem), [
            'note' => 'Đã đối chiếu hàng thực nhận, nhập lại lô nguồn.',
        ])->assertSessionHas('success');

        $this->assertSame('restocked', $returnItem->fresh()->status);
        $this->assertSame('processed', SalesOrderReturn::sole()->status);
        $this->assertSame(2.0, (float) $batch->fresh()->current_quantity);
        $this->assertSame('CUSTOMER_RETURN', InventoryMovement::sole()->movement_type);
        $this->assertSame($item->id, $returnItem->fresh()->order_item_id);
        $this->assertSame('NHT-'.now()->format('ymd').'-'.str_pad((string) $returnItem->id, 6, '0', STR_PAD_LEFT), $returnItem->fresh()->warehouseDisposition->document_number);
    }

    public function test_old_unlocked_order_can_be_returned_and_report_quantity_is_capped_by_shipped_quantity(): void
    {
        [$order, , , $allocation] = $this->shippedSupplierItem();
        $order->update(['warehouse_confirmed_at' => now()->subDays(31)]);

        $this->reportSupplierReturn($order, $allocation, 1);
        $this->assertSame(1, SalesOrderReturn::count());
        $order->returns()->delete();

        $this->actingAs(User::factory()->create(['role' => 'sales']))
            ->post(route('delivery-tracking.customer-returns.report', $order), ['items' => [
                $allocation->id => ['quantity' => 6, 'return_type' => 'damaged', 'reason' => 'Vượt lượng đã giao'],
            ]])->assertSessionHas('error');
        $this->assertSame(0, SalesOrderReturn::count());
    }

    public function test_qc_discard_requires_a_warehouse_disposal_document_without_adding_good_stock(): void
    {
        $warehouse = User::factory()->create(['role' => 'warehouse']);
        $qc = User::factory()->create(['role' => 'qc']);
        [, , $batch, $allocation] = $this->shippedSupplierItem();
        $order = $allocation->orderItem->order;

        $returnItem = $this->reportSupplierReturn($order, $allocation, 2, 'quality_defect', 'QC kiểm tra thấy lỗi');
        $this->actingAs($warehouse)->post(route('warehouse.customer-returns.receive', $returnItem->salesOrderReturn), [
            'items' => [$returnItem->id => ['quantity' => 2]], 'note' => 'Đã nhận đúng 2 kg',
        ])->assertSessionHas('success');
        $returnItem->refresh();
        $this->actingAs($qc)->patch(route('warehouse.customer-returns.inspect', $returnItem), [
            'decision' => 'discard', 'inspection_note' => 'QC NG, không đủ điều kiện sử dụng.',
        ])->assertSessionHas('success');

        $this->assertSame('qc_failed_pending_disposal', $returnItem->fresh()->status);
        $this->assertSame(0.0, (float) $batch->fresh()->current_quantity);
        $this->actingAs($warehouse)->post(route('warehouse.customer-returns.warehouse-disposition', $returnItem), [
            'note' => 'Đã lập biên bản hủy hàng khách trả.',
        ])->assertSessionHas('success');

        $disposition = $returnItem->fresh()->warehouseDisposition;
        $this->assertSame('discard', $disposition->disposition);
        $this->assertStringStartsWith('HHT-', $disposition->document_number);
        $this->assertSame(2.0, (float) $disposition->quantity);
        $this->assertSame(0.0, (float) $batch->fresh()->current_quantity);
        $this->assertSame(0, InventoryMovement::count());
    }

    public function test_qc_rework_decision_creates_an_approval_gated_replacement_order(): void
    {
        $warehouse = User::factory()->create(['role' => 'warehouse']);
        $qc = User::factory()->create(['role' => 'qc']);
        [$order, $item, , $allocation] = $this->shippedSupplierItem();
        ProductBom::create([
            'product_id' => $item->product_id,
            'version' => 1,
            'output_quantity' => 5,
            'output_unit' => 'kg',
            'yield_rate' => 1,
            'is_active' => true,
        ]);
        ProductionOrder::create([
            'production_code' => 'MO-RETURN-ORIGINAL',
            'order_id' => $order->id,
            'order_item_id' => $item->id,
            'product_bom_id' => ProductBom::where('product_id', $item->product_id)->value('id'),
            'product_id' => $item->product_id,
            'planned_quantity' => 5,
            'actual_quantity' => 5,
            'unit' => 'kg',
            'yield_rate' => 1,
            'status' => 'completed',
        ]);
        $returnItem = $this->reportSupplierReturn($order, $allocation, 2, 'quality_defect', 'Cần tái sản xuất');
        $this->actingAs($warehouse)->post(route('warehouse.customer-returns.receive', $returnItem->salesOrderReturn), [
            'items' => [$returnItem->id => ['quantity' => 2]], 'note' => 'Đã nhận 2 kg',
        ])->assertSessionHas('success');
        $returnItem->refresh();

        $this->actingAs($qc)
            ->patch(route('warehouse.customer-returns.inspect', $returnItem), [
                'decision' => 'rework',
                'inspection_note' => 'Cần tái sản xuất để thay thế.',
            ])
            ->assertSessionHas('success');

        $productionOrder = ProductionOrder::where('status', 'pending_director_approval')->sole();
        $this->assertSame('pending_director_approval', $productionOrder->status);
        $this->assertSame($order->id, $productionOrder->order_id);
        $this->assertSame($item->id, $productionOrder->order_item_id);
        $this->assertSame($productionOrder->id, $returnItem->fresh()->rework_production_order_id);
        $this->assertSame('completed', $order->fresh()->status);
        $this->assertSame(5.0, (float) $item->fresh()->actual_quantity);

        $director = User::factory()->create(['role' => 'general_director']);
        $this->actingAs($director)
            ->post(route('production-planning.customer-return-rework.approve', $productionOrder))
            ->assertSessionHas('success');
        $this->assertSame('released', $productionOrder->fresh()->status);
        $this->assertSame('completed', $order->fresh()->status);

        $qa = User::factory()->create(['role' => 'qa']);
        $this->actingAs($qa)
            ->post(route('production-orders.assign-batch-number', $productionOrder), [
                'batch_number' => 'RETURN-REWORK-LOT',
            ])
            ->assertSessionHas('success');
        $reworkBatch = ProductionFinishedBatch::where('production_order_id', $productionOrder->id)->sole();
        $this->assertSame($productionOrder->id, $reworkBatch->production_order_id);
        $reworkBatch->update([
            'planned_quantity' => 2, 'initial_quantity' => 2, 'pending_warehouse_quantity' => 2,
            'status' => 'pending_qa', 'warehouse_received_at' => null,
        ]);
        $productionOrder->update(['status' => 'completed', 'actual_quantity' => 2, 'pending_finished_quantity' => 2]);
        $this->actingAs($qc)->post(route('warehouse.customer-returns.rework-qc', $returnItem), [
            'qc_result' => 'passed', 'qc_test_report' => 'PKN-RETURN-001', 'qc_date' => today()->toDateString(),
            'qc_test_report_file' => UploadedFile::fake()->create('return-qc.pdf', 20, 'application/pdf'),
            'qc_note' => 'Lô tái sản xuất đạt QC.',
        ])->assertSessionHas('success');
        $this->assertSame('rework_qc_passed_pending_packaging', $returnItem->fresh()->status);
        $this->assertSame(0, InventoryMovement::count());

        $production = User::factory()->create(['role' => 'production']);
        $this->actingAs($production)->post(route('warehouse.customer-returns.rework-packaging', $returnItem), [
            'packaged_quantity' => 2, 'packaging_note' => 'Đã đóng gói đủ 2 kg.',
        ])->assertSessionHas('success');
        $this->assertSame('rework_packaged_pending_receipt', $returnItem->fresh()->status);

        $this->actingAs($warehouse)->get(route('warehouse.production-batches'))
            ->assertOk()->assertSee($reworkBatch->batch_number);
        $this->actingAs($warehouse)->post(route('warehouse.production-batches.receive', $reworkBatch), [
            'received_quantity' => 2, 'production_order_id' => $productionOrder->id,
        ])->assertSessionHas('success');
        $this->assertSame('reworked_received', $returnItem->fresh()->status);
        $this->assertSame(2.0, (float) $reworkBatch->fresh()->current_quantity);
        $this->assertSame('RECEIVE_PRODUCTION', InventoryMovement::where('production_finished_batch_id', $reworkBatch->id)->sole()->movement_type);
    }

    public function test_warehouse_can_receive_standalone_and_mix_dlt_returns_by_shipped_supplier_lot(): void
    {
        $warehouse = User::factory()->create(['role' => 'warehouse']);
        $qc = User::factory()->create(['role' => 'qc']);
        [$dltOrder, $dltItem, $dltRaw] = $this->shippedDltItem('DLT', 'DLT-RETURN-ORDER');
        [$mixOrder, $mixItem] = $this->shippedDltItem('MIX', 'MIX-DLT-RETURN-ORDER');

        $this->actingAs($warehouse)->get(route('warehouse.customer-returns'))
            ->assertOk()
            ->assertDontSee($dltOrder->order_code)
            ->assertDontSee($mixOrder->order_code);

        $dltReturn = $this->reportDltReturn($dltOrder, $dltItem, 'DLT-RETURN-LOT', 2);
        $this->actingAs($warehouse)->post(route('warehouse.customer-returns.receive', $dltReturn->salesOrderReturn), [
            'items' => [$dltReturn->id => ['quantity' => 2]], 'note' => 'Đã nhận 2 kg',
        ])->assertSessionHas('success');
        $dltReturn = SalesOrderReturnItem::where('order_item_id', $dltItem->id)->sole();
        $this->assertSame('DLT-RETURN-LOT', $dltReturn->raw_material_batch);
        $this->assertNull($dltReturn->sales_order_lot_allocation_id);
        $this->assertSame(0.0, MaterialStockMovement::lotBalance('raw_material', $dltRaw->id, 'DLT-RETURN-LOT'));

        $this->actingAs(User::factory()->create(['role' => 'sales']))
            ->post(route('delivery-tracking.customer-returns.report', $dltOrder), ['items' => [
                'dlt_'.$dltItem->id.'_'.bin2hex('DLT-RETURN-LOT') => ['quantity' => 2, 'return_type' => 'other', 'reason' => 'Báo trùng vượt lượng đã giao'],
            ]])->assertSessionHas('error');
        $this->assertSame(1, SalesOrderReturnItem::where('order_item_id', $dltItem->id)->count());

        $mixReturn = $this->reportDltReturn($mixOrder, $mixItem, 'DLT-RETURN-LOT', 1);
        $this->actingAs($warehouse)->post(route('warehouse.customer-returns.receive', $mixReturn->salesOrderReturn), [
            'items' => [$mixReturn->id => ['quantity' => 1]], 'note' => 'Đã nhận 1 kg',
        ])->assertSessionHas('success');
        $mixReturn = SalesOrderReturnItem::where('order_item_id', $mixItem->id)->sole();
        $this->assertSame('DLT-RETURN-LOT', $mixReturn->raw_material_batch);

        $this->actingAs($qc)->patch(route('warehouse.customer-returns.inspect', $dltReturn), [
            'decision' => 'restock', 'inspection_note' => 'QC đạt, nhập lại đúng lô NCC.',
        ])->assertSessionHas('success');
        $this->assertSame(0.0, MaterialStockMovement::lotBalance('raw_material', $dltRaw->id, 'DLT-RETURN-LOT'));
        $this->actingAs($warehouse)->post(route('warehouse.customer-returns.warehouse-disposition', $dltReturn), [
            'note' => 'Kho xác nhận nhập đúng lô NCC.',
        ])->assertSessionHas('success');
        $this->assertSame(2.0, MaterialStockMovement::lotBalance('raw_material', $dltRaw->id, 'DLT-RETURN-LOT'));
        $this->assertSame(2.0, MaterialStockMovement::lotBalances('raw_material', $dltRaw->id, false)->firstWhere('batch', 'DLT-RETURN-LOT')->customer_returned);
        $returnMovement = MaterialStockMovement::where('movement_type', 'CUSTOMER_RETURN')->where('sales_order_return_item_id', $dltReturn->id)->sole();
        $this->assertStringContainsString($dltOrder->order_code, $returnMovement->note);
        $this->actingAs($warehouse)->get(route('warehouse.material-stock.lot-movements', [
            'type' => 'raw_material', 'item_id' => $dltRaw->id, 'batch_number' => 'DLT-RETURN-LOT', 'legacy' => 1,
        ]))->assertOk()->assertSee('Phiếu trả #'.$dltReturn->sales_order_return_id)->assertSee($dltOrder->order_code);
        $this->assertSame('restocked', $dltReturn->fresh()->status);
    }

    private function reportSupplierReturn(Order $order, SalesOrderLotAllocation $allocation, float $quantity, string $type = 'damaged', string $reason = 'Bao bì bị hư'): SalesOrderReturnItem
    {
        $sales = User::factory()->create(['role' => 'sales']);
        $this->actingAs($sales)->post(route('delivery-tracking.customer-returns.report', $order), ['items' => [
            $allocation->id => ['quantity' => $quantity, 'return_type' => $type, 'reason' => $reason],
        ]])->assertSessionHas('success');

        return SalesOrderReturn::latest('id')->firstOrFail()->items()->sole();
    }

    private function reportDltReturn(Order $order, OrderItem $item, string $batch, float $quantity): SalesOrderReturnItem
    {
        $sales = User::factory()->create(['role' => 'sales']);
        $key = 'dlt_'.$item->id.'_'.bin2hex($batch);
        $this->actingAs($sales)->post(route('delivery-tracking.customer-returns.report', $order), ['items' => [
            $key => ['quantity' => $quantity, 'return_type' => 'quality_defect', 'reason' => 'Hàng không đạt chất lượng'],
        ]])->assertSessionHas('success');

        return SalesOrderReturn::latest('id')->firstOrFail()->items()->sole();
    }

    private function shippedSupplierItem(): array
    {
        $customer = Customer::create([
            'code' => 'RETURN-CUSTOMER',
            'name' => 'Return customer',
            'type' => 'Retail',
        ]);
        $product = Product::create([
            'name' => 'Return product',
            'slug' => 'return-product',
            'sku' => 'RETURN-TEST',
            'unit' => 'kg',
            'classification' => 'DL',
        ]);
        $order = Order::create([
            'order_code' => 'DL'.today()->format('ym').'9998',
            'customer_id' => $customer->id,
            'order_type' => 'DL',
            'order_date' => today(),
            'delivery_date' => today(),
            'province_city' => 'Hà Nội',
            'status' => 'completed',
            'warehouse_confirmed_at' => now(),
            'qa_confirmed_at' => now(),
        ]);
        $item = OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'quantity' => 5,
            'actual_quantity' => 5,
            'packaging_spec' => '1',
            'finished_quantity' => 5,
        ]);
        $batch = SupplierBatch::create([
            'goods_receipt_item_id' => 1,
            'product_id' => $product->id,
            'batch_number' => 'RETURN-SUPPLIER-LOT',
            'initial_quantity' => 5,
            'current_quantity' => 0,
            'status' => 'active',
            'coa_file' => 'coa.pdf',
        ]);
        $allocation = SalesOrderLotAllocation::create([
            'order_item_id' => $item->id,
            'supplier_batch_id' => $batch->id,
            'reserved_quantity' => 5,
            'shipped_quantity' => 5,
            'status' => 'shipped',
        ]);

        return [$order, $item, $batch, $allocation];
    }

    private function shippedDltItem(string $orderType, string $orderCode): array
    {
        $customer = Customer::create([
            'code' => $orderCode.'-CUSTOMER', 'name' => $orderCode.' customer', 'type' => 'Retail',
        ]);
        $raw = \App\Models\RawMaterial::create([
            'name' => $orderCode.' raw herb', 'slug' => strtolower($orderCode).'-raw', 'sku' => $orderCode.'-RAW', 'unit' => 'kg',
        ]);
        $order = Order::create([
            'order_code' => $orderCode,
            'customer_id' => $customer->id,
            'order_type' => $orderType,
            'order_date' => today(),
            'delivery_date' => today(),
            'province_city' => 'Hà Nội',
            'status' => 'completed',
            'warehouse_confirmed_at' => now(),
            'sales_approved_at' => $orderType === 'MIX' ? now() : null,
        ]);
        $item = $order->items()->create([
            'line_type' => $orderType === 'MIX' ? 'DLT' : null,
            'raw_material_id' => $raw->id,
            'quantity' => 3,
            'actual_quantity' => 3,
            'material_export_status' => 'exported',
        ]);
        MaterialStockMovement::create([
            'material_type' => 'raw_material', 'material_id' => $raw->id, 'movement_type' => 'RECEIVE_PURCHASE',
            'direction' => 'in', 'quantity' => 3, 'unit' => 'kg', 'batch_number' => 'DLT-RETURN-LOT',
            'exp_date' => today()->addYear(),
        ]);
        MaterialStockMovement::create([
            'material_type' => 'raw_material', 'material_id' => $raw->id, 'movement_type' => 'ISSUE_SALE',
            'direction' => 'out', 'quantity' => 3, 'unit' => 'kg', 'batch_number' => 'DLT-RETURN-LOT',
            'order_item_id' => $item->id,
        ]);

        return [$order, $item, $raw];
    }
}
