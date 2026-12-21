<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\InventoryMovement;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductBom;
use App\Models\ProductBomItem;
use App\Models\ProductionBatchCodeHistory;
use App\Models\ProductionBatchInput;
use App\Models\ProductionFinishedBatch;
use App\Models\ProductionLabelPrint;
use App\Models\ProductionLabelRequest;
use App\Models\ProductionOrder;
use App\Models\SalesOrderLotAllocation;
use App\Models\ProductionOrderMaterial;
use App\Models\SupplierBatch;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProductionWarehouseFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_production_issue_slip_records_each_supplier_lot_once(): void
    {
        $user = User::factory()->create(['role' => 'warehouse']);
        $finished = Product::create(['name' => 'Finished', 'slug' => 'slip-finished', 'sku' => 'SLIP-FIN', 'unit' => 'kg', 'classification' => 'VT']);
        $raw = Product::create(['name' => 'Raw', 'slug' => 'slip-raw', 'sku' => 'SLIP-RAW', 'unit' => 'kg', 'classification' => 'DL']);
        $order = ProductionOrder::create([
            'production_code' => 'MO-SLIP', 'product_id' => $finished->id, 'planned_quantity' => 3,
            'unit' => 'kg', 'yield_rate' => 1, 'status' => 'released', 'provisional_batch_number' => 'FIN-SLIP',
        ]);
        ProductionFinishedBatch::create([
            'production_order_id' => $order->id, 'product_id' => $finished->id, 'batch_number' => 'FIN-SLIP',
            'planned_quantity' => 3, 'initial_quantity' => 0, 'current_quantity' => 0,
            'pending_warehouse_quantity' => 0, 'unit' => 'kg', 'status' => 'planned',
        ]);
        $batch = SupplierBatch::create([
            'goods_receipt_item_id' => 1, 'product_id' => $raw->id, 'batch_number' => 'RAW-SLIP',
            'initial_quantity' => 5, 'current_quantity' => 5, 'status' => 'active',
        ]);

        $this->actingAs($user)->post(route('production-orders.issue-materials', $order), [
            'lots' => [$batch->id => 3],
        ])->assertSessionHas('success');
        $issue = $order->stockIssues()->with('items')->sole();
        $this->assertSame('RAW-SLIP', $issue->items->sole()->lot_label);
        $this->assertEquals(3, $issue->items->sole()->quantity);
        $this->get(route('warehouse.stock-issues.print', $issue))
            ->assertOk()->assertSee('MO-SLIP')->assertSee('SLIP-RAW')->assertSee('RAW-SLIP');
        $this->get(route('warehouse.stock-issues.index'))
            ->assertOk()->assertSee($issue->document_number)->assertSee(route('warehouse.stock-issues.print', $issue));
        $this->get(route('warehouse.production-issues.show', $order))
            ->assertOk()->assertSee(route('warehouse.stock-issues.print', $issue));
    }

    public function test_production_order_search_matches_material_products_and_lots_can_be_searched_by_product(): void
    {
        $warehouseUser = User::factory()->create(['role' => 'warehouse']);
        $finishedProduct = Product::create([
            'name' => 'Searchable finished product',
            'slug' => 'searchable-finished-product',
            'sku' => 'SEARCH-FIN',
            'unit' => 'kg',
            'classification' => 'VT',
        ]);
        $rawProduct = Product::create([
            'name' => 'Searchable raw material',
            'slug' => 'searchable-raw-material',
            'sku' => 'SEARCH-RAW',
            'unit' => 'kg',
            'classification' => 'DL',
        ]);
        $otherProduct = Product::create([
            'name' => 'Other raw material',
            'slug' => 'other-raw-material',
            'sku' => 'OTHER-RAW',
            'unit' => 'kg',
            'classification' => 'DL',
        ]);
        $productionOrder = ProductionOrder::create([
            'production_code' => 'MO-SEARCH-MATERIAL',
            'product_id' => $finishedProduct->id,
            'planned_quantity' => 5,
            'unit' => 'kg',
            'yield_rate' => 1,
            'status' => 'released',
        ]);
        ProductionOrder::create([
            'production_code' => 'MO-OTHER-PRODUCTION-ORDER',
            'product_id' => $otherProduct->id,
            'planned_quantity' => 5,
            'unit' => 'kg',
            'yield_rate' => 1,
            'status' => 'released',
        ]);
        ProductionOrderMaterial::create([
            'production_order_id' => $productionOrder->id,
            'product_id' => $rawProduct->id,
            'required_quantity' => 3,
            'issued_quantity' => 0,
            'unit' => 'kg',
        ]);
        SupplierBatch::create([
            'goods_receipt_item_id' => 1,
            'product_id' => $rawProduct->id,
            'batch_number' => 'SEARCH-RAW-LOT-1',
            'initial_quantity' => 10,
            'current_quantity' => 10,
            'status' => 'active',
        ]);
        SupplierBatch::create([
            'goods_receipt_item_id' => 1,
            'product_id' => $otherProduct->id,
            'batch_number' => 'OTHER-RAW-LOT-1',
            'initial_quantity' => 10,
            'current_quantity' => 10,
            'status' => 'active',
        ]);

        $this->actingAs($warehouseUser)
            ->get(route('production-orders.index', ['search' => 'Searchable raw material']))
            ->assertOk()
            ->assertSee('MO-SEARCH-MATERIAL')
            ->assertSee($finishedProduct->name)
            ->assertDontSee('MO-OTHER-PRODUCTION-ORDER');

        $this->get(route('production-orders.show', $productionOrder))
            ->assertOk();
    }

    public function test_warehouse_records_actual_issue_and_finished_receipt_quantities_once(): void
    {
        Storage::fake('local');
        $warehouseUser = User::factory()->create(['role' => 'warehouse']);
        $productionUser = User::factory()->create(['role' => 'production', 'can_print_labels' => true]);
        $qaUser = User::factory()->create(['role' => 'qa']);
        $qcUser = User::factory()->create(['role' => 'qc']);
        $customer = Customer::create(['code' => 'PROD-WH-CUST', 'name' => 'Production Warehouse Customer', 'type' => 'Retail']);
        $finishedProduct = Product::create([
            'name' => 'Production warehouse finished product',
            'slug' => 'production-warehouse-finished-product',
            'sku' => 'PROD-WH-FIN',
            'unit' => 'kg',
            'classification' => 'VT',
        ]);
        $rawProduct = Product::create([
            'name' => 'Production warehouse raw material',
            'slug' => 'production-warehouse-raw-material',
            'sku' => 'PROD-WH-RAW',
            'unit' => 'kg',
            'classification' => 'DL',
        ]);
        $order = Order::create([
            'order_code' => 'SO-PROD-WH-TEST',
            'customer_id' => $customer->id,
            'order_type' => 'VT',
            'order_date' => today(),
            'delivery_date' => today()->addDays(5),
            'province_city' => 'Hà Nội',
            'status' => 'waiting_production',
        ]);
        $orderItem = OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $finishedProduct->id,
            'quantity' => 8,
            'packaging_spec' => '1',
            'finished_quantity' => 8,
        ]);
        $productionOrder = ProductionOrder::create([
            'production_code' => 'MO-PROD-WH-TEST',
            'order_id' => $order->id,
            'order_item_id' => $orderItem->id,
            'product_id' => $finishedProduct->id,
            'planned_quantity' => 8,
            'provisional_batch_number' => 'PROD-WH-FIN-LOT-1',
            'unit' => 'kg',
            'yield_rate' => 1,
            'status' => 'released',
        ]);
        ProductionFinishedBatch::create([
            'production_order_id' => $productionOrder->id,
            'product_id' => $finishedProduct->id,
            'batch_number' => 'PROD-WH-FIN-LOT-1',
            'provisional_batch_number' => 'PROD-WH-FIN-LOT-1',
            'planned_quantity' => 8,
            'initial_quantity' => 0,
            'current_quantity' => 0,
            'pending_warehouse_quantity' => 0,
            'unit' => 'kg',
            'status' => 'planned',
        ]);
        SalesOrderLotAllocation::create([
            'order_item_id' => $orderItem->id,
            'production_finished_batch_id' => ProductionFinishedBatch::where('production_order_id', $productionOrder->id)->value('id'),
            'reserved_quantity' => 8,
            'status' => 'reserved',
        ]);
        $order->update(['qa_confirmed_at' => now()]);
        $firstRawBatch = SupplierBatch::create([
            'goods_receipt_item_id' => 1,
            'product_id' => $rawProduct->id,
            'batch_number' => 'PROD-WH-RAW-1',
            'initial_quantity' => 5,
            'current_quantity' => 5,
            'status' => 'active',
        ]);
        $secondRawBatch = SupplierBatch::create([
            'goods_receipt_item_id' => 1,
            'product_id' => $rawProduct->id,
            'batch_number' => 'PROD-WH-RAW-2',
            'initial_quantity' => 20,
            'current_quantity' => 20,
            'status' => 'active',
        ]);
        $this->actingAs($warehouseUser)
            ->get(route('production-orders.show', $productionOrder))
            ->assertOk();

        $this->actingAs($qaUser)
            ->get(route('production-orders.show', $productionOrder))
            ->assertOk()
            ->assertDontSee('PROD-WH-RAW-1')
            ->assertDontSee('internal:');

        $issueData = ['lots' => [
            $firstRawBatch->id => '5.0000',
            $secondRawBatch->id => '7.0000',
        ]];
        $issueResponse = $this->actingAs($warehouseUser)
            ->post(route('production-orders.issue-materials', $productionOrder), $issueData)
            ->assertRedirect();
        $this->assertFalse($issueResponse->getSession()->has('error'));

        $material = ProductionOrderMaterial::where('production_order_id', $productionOrder->id)->where('product_id', $rawProduct->id)->sole();
        $firstAllocation = $material->lots()->where('supplier_batch_id', $firstRawBatch->id)->sole();
        $secondAllocation = $material->lots()->where('supplier_batch_id', $secondRawBatch->id)->sole();
        $this->assertEquals(0, $firstRawBatch->fresh()->current_quantity);
        $this->assertEquals(13, $secondRawBatch->fresh()->current_quantity);
        $this->assertEquals(5, $firstAllocation->fresh()->issued_quantity);
        $this->assertEquals(7, $secondAllocation->fresh()->issued_quantity);
        $this->assertEquals(12, $material->fresh()->issued_quantity);
        $this->assertEquals(12, InventoryMovement::where('movement_type', 'EXPORT_PRODUCTION')->sum('quantity'));

        $this->actingAs($warehouseUser)
            ->post(route('production-orders.issue-materials', $productionOrder), $issueData)
            ->assertRedirect();
        $this->assertEquals(12, InventoryMovement::where('movement_type', 'EXPORT_PRODUCTION')->sum('quantity'));

        $this->actingAs($warehouseUser)
            ->post(route('production-orders.report-output', $productionOrder), ['actual_quantity' => 8])
            ->assertForbidden();

        $this->actingAs($productionUser)
            ->get(route('production.work-orders.show', $productionOrder))
            ->assertOk()
            ->assertSee('Bắt đầu sản xuất');
        $this->actingAs($productionUser)
            ->post(route('production-orders.start-production', $productionOrder))
            ->assertRedirect();
        $this->actingAs($productionUser)
            ->get(route('production.work-orders.show', $productionOrder))
            ->assertOk()
            ->assertSee(route('production.output-reports.show', $productionOrder), false)
            ->assertSee('Xác nhận hoàn thành sản lượng');
        $this->actingAs($productionUser)
            ->get(route('production.output-reports.index'))
            ->assertOk()
            ->assertSee(route('production.output-reports.show', $productionOrder), false);
        $this->actingAs($productionUser)
            ->get(route('production.output-reports.show', $productionOrder))
            ->assertOk()
            ->assertSee('reported_returned_materials['.$firstAllocation->id.']', false);

        $this->actingAs($productionUser)
            ->post(route('production-orders.label-requests.store', $productionOrder), [
                'lines' => [['pack_spec' => '1 KG', 'copies' => 8]],
            ])
            ->assertRedirect()
            ->assertSessionHas('success');
        $labelLine = ProductionLabelRequest::with('lines')->firstOrFail()->lines->first();
        $this->actingAs($productionUser)
            ->post(route('production-labels.print', $labelLine), ['copies_count' => 8])
            ->assertOk();
        $print = ProductionLabelPrint::firstOrFail();
        $this->actingAs($productionUser)
            ->post(route('production-labels.deliver', $print), ['kind' => 'out', 'quantity' => 8])
            ->assertSessionHas('success');
        $this->actingAs($productionUser)
            ->post(route('production-orders.label-packaging.confirm', $productionOrder), [
                'counts' => [$labelLine->id => 8],
            ])
            ->assertSessionHas('success');

        $this->actingAs($productionUser)
            ->post(route('production-orders.start-production', $productionOrder))
            ->assertSessionHas('error');

        $this->actingAs($productionUser)
            ->post(route('production-orders.report-output', $productionOrder), [
                'actual_quantity' => '8.0000',
                'reported_returned_materials' => [$firstAllocation->id => '0.6789', $secondAllocation->id => '0'],
                'mfg_date' => today()->toDateString(),
            ])
            ->assertRedirect(route('production.output-reports.index'));

        $this->assertSame('production_reported', $productionOrder->fresh()->status);
        $this->actingAs($productionUser)
            ->post(route('production-orders.confirm-completion', $productionOrder), [])
            ->assertForbidden();
        $this->actingAs($warehouseUser)
            ->post(route('production-orders.confirm-completion', $productionOrder), [
                'returned_materials' => [$firstAllocation->id => '0.6789', $secondAllocation->id => '0'],
            ])
            ->assertRedirect(route('warehouse.production-batches'));

        $finishedBatches = ProductionFinishedBatch::orderBy('id')->get();
        $finishedBatch = $finishedBatches->first();
        $this->assertCount(1, $finishedBatches);
        $this->assertEquals(8, $finishedBatch->planned_quantity);
        $this->assertEquals(8, $finishedBatch->initial_quantity);
        $this->assertEquals(8, $finishedBatch->pending_warehouse_quantity);
        $this->assertEquals(0, $productionOrder->fresh()->pending_finished_quantity);
        $this->assertSame(0, InventoryMovement::where('movement_type', 'RECEIVE_PRODUCTION')->count());
        $this->assertEquals(11.3211, ProductionBatchInput::sum('consumed_quantity'));
        $this->assertEquals(11.3211, $material->fresh()->consumed_quantity);
        $this->assertSame('completed', $productionOrder->fresh()->status);

        $this->actingAs($warehouseUser)
            ->get(route('warehouse.production-batches'))
            ->assertOk()
            ->assertSee('Chờ QC · chưa được phân bổ');
        foreach ($finishedBatches as $batch) {
            $pendingQuantity = (float) $batch->pending_warehouse_quantity;
            $firstReceipt = $pendingQuantity / 2;
            $this->actingAs($warehouseUser)
                ->post(route('warehouse.production-batches.receive', $batch), ['received_quantity' => $firstReceipt, 'production_order_id' => $productionOrder->id])
                ->assertRedirect()
                ->assertSessionHas('success');
            $this->assertEquals($firstReceipt, $batch->fresh()->current_quantity);
            $this->assertEquals($pendingQuantity - $firstReceipt, $batch->fresh()->pending_warehouse_quantity);
            $remainingQuantity = $pendingQuantity - $firstReceipt;

            $this->actingAs($warehouseUser)
                ->post(route('warehouse.production-batches.receive', $batch), ['received_quantity' => $remainingQuantity + 0.0001, 'production_order_id' => $productionOrder->id])
                ->assertRedirect()
                ->assertSessionHas('error');
            $this->assertEquals($firstReceipt, $batch->fresh()->current_quantity);
            $this->assertEquals($remainingQuantity, $batch->fresh()->pending_warehouse_quantity);

            $this->actingAs($warehouseUser)
                ->post(route('warehouse.production-batches.receive', $batch), ['received_quantity' => $remainingQuantity, 'production_order_id' => $productionOrder->id])
                ->assertRedirect()
                ->assertSessionHas('success');
        }
        $finishedBatches = ProductionFinishedBatch::orderBy('id')->get();
        $finishedBatch = $finishedBatches->first();
        $this->assertCount(1, $finishedBatches);
        $this->assertEquals(8, $finishedBatch->current_quantity);
        $this->assertEquals(0, $finishedBatch->pending_warehouse_quantity);
        $this->assertEquals(8, InventoryMovement::where('movement_type', 'RECEIVE_PRODUCTION')->sum('quantity'));

        $this->assertSame('waiting_finished_goods_receipt', $order->fresh()->status);

        $this->actingAs($warehouseUser)
            ->post(route('warehouse.sales-orders.confirm', $order), ['items' => [$orderItem->id => 8]])
            ->assertRedirect(route('warehouse.sales-orders'));

        $this->actingAs($warehouseUser)
            ->get(route('traceability.index', ['search' => $finishedBatch->batch_number]))
            ->assertOk()
            ->assertSee('Lô nguyên liệu NCC cấu thành lô thành phẩm')
            ->assertSee('PROD-WH-RAW-1')
            ->assertSee('11.3211')
            ->assertSee('MO-PROD-WH-TEST');

        $this->assertSame('waiting_finished_goods_receipt', $order->fresh()->status);
        $this->assertSame(1, $orderItem->lotAllocations()->where('status', 'reserved')->count());

        $qcQueueBatch = ProductionFinishedBatch::where('batch_number', 'PROD-WH-FIN-LOT-1')->sole();
        $this->assertSame('active', $qcQueueBatch->status);
        $this->assertNotNull($qcQueueBatch->warehouse_received_at);
        $this->assertNull($qcQueueBatch->qc_test_report_file);
        $this->actingAs($qcUser)
            ->get(route('qc.production-batches.index', ['search' => 'PROD-WH-FIN-LOT-1']))
            ->assertOk()
            ->assertSee('PROD-WH-FIN-LOT-1')
            ->assertSee('name="qc_test_report_file"', false);

        $this->actingAs($qcUser)
            ->post(route('qc.production-batches.record', $finishedBatches->first()), [
                'qc_test_report' => 'PKN-PROD-1',
                'qc_date' => today()->toDateString(),
                'qc_result' => 'passed',
                'mfg_date' => today()->toDateString(),
                'exp_date' => today()->addYear()->toDateString(),
            ])
            ->assertSessionHasErrors('qc_test_report_file');

        foreach ($finishedBatches as $index => $batch) {
            $this->actingAs($qcUser)
                ->post(route('qc.production-batches.record', $batch), [
                    'qc_test_report' => 'PKN-PROD-'.($index + 1),
                    'qc_date' => today()->toDateString(),
                    'qc_result' => 'passed',
                    'qc_test_report_file' => UploadedFile::fake()->create('pkn-'.($index + 1).'.pdf', 32, 'application/pdf'),
                    'mfg_date' => today()->toDateString(),
                    'exp_date' => today()->addYear()->toDateString(),
                ])
                ->assertRedirect();
            $this->actingAs($qcUser)
                ->post(route('qc.production-batches.approve', $batch))
                ->assertRedirect()
                ->assertSessionHas('success');
        }

        $this->assertSame('ready_to_ship', $order->fresh()->status);
        $this->assertSame('active', $finishedBatch->fresh()->status);
        $this->assertNotEmpty($finishedBatch->fresh()->qc_test_report_file);
        Storage::disk('local')->assertExists($finishedBatch->fresh()->qc_test_report_file);
        $this->assertSame('PROD-WH-FIN-LOT-1', $finishedBatch->fresh()->batch_number);
        $this->assertSame('PROD-WH-FIN-LOT-1', $finishedBatch->fresh()->provisional_batch_number);
        $this->assertSame(0, ProductionBatchCodeHistory::count());

        $this->actingAs($qaUser)
            ->get(route('traceability.index', ['search' => 'PROD-WH-FIN-LOT-1']))
            ->assertOk()
            ->assertSee('PROD-WH-FIN-LOT-1')
            ->assertDontSee('Lịch sử mã lô')
            ->assertSee('Phiếu kiểm nghiệm QC')
            ->assertSee('Xem / tải tệp PKN')
            ->assertSee(route('private-documents.production-qc-report', $finishedBatch), false)
            ->assertDontSee(asset('storage/' . $finishedBatch->fresh()->qc_test_report_file), false);

        $this->actingAs($qaUser)
            ->get(route('private-documents.production-qc-report', $finishedBatch))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Cache-Control', 'no-store, private');

        $this->assertEquals(8, $finishedBatch->fresh()->current_quantity);
        $this->assertEquals(0, $finishedBatch->fresh()->pending_warehouse_quantity);

        $closeCandidate = ProductionFinishedBatch::create([
            'production_order_id' => $productionOrder->id,
            'product_id' => $finishedProduct->id,
            'batch_number' => 'PROD-WH-FIN-LOT-CLOSE',
            'initial_quantity' => 1,
            'current_quantity' => 0,
            'pending_warehouse_quantity' => 0,
            'qc_test_report' => 'PKN-CLOSE-TEST',
            'qc_test_report_file' => 'qc/close-lot.pdf',
            'qc_result' => 'passed',
            'unit' => 'kg',
            'status' => 'active',
        ]);
        $reservedLot = $orderItem->lotAllocations()->create([
            'production_finished_batch_id' => $closeCandidate->id,
            'reserved_quantity' => 1,
            'shipped_quantity' => 0,
            'status' => 'reserved',
        ]);

        $this->actingAs($qaUser)
            ->patch(route('qa.internal-lots.close', $closeCandidate))
            ->assertRedirect()
            ->assertSessionHas('error');
        $this->assertSame('active', $closeCandidate->fresh()->status);

        $reservedLot->update(['shipped_quantity' => 1]);
        $this->actingAs($qaUser)
            ->get(route('qa.internal-lots.index'))
            ->assertOk()
            ->assertSee('Gợi ý chốt lô đã hết')
            ->assertSee('PROD-WH-FIN-LOT-CLOSE');
        $this->actingAs($qaUser)
            ->patch(route('qa.internal-lots.close', $closeCandidate))
            ->assertRedirect()
            ->assertSessionHas('success');
        $this->assertSame('closed', $closeCandidate->fresh()->status);
    }
}
