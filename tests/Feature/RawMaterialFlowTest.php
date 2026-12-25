<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Accessory;
use App\Models\CatalogItem;
use App\Models\Department;
use App\Models\Excipient;
use App\Models\Ingredient;
use App\Models\MaterialLot;
use App\Models\MaterialReceipt;
use App\Models\MaterialStockMovement;
use App\Models\Order;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\PackagingMaterial;
use App\Models\RawMaterial;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RawMaterialFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withMiddleware(\Illuminate\Session\Middleware\StartSession::class);
    }

    private function itUser(): User
    {
        $department = Department::firstOrCreate(['code' => 'IT'], ['name' => 'IT']);

        return User::factory()->create(['department_id' => $department->id, 'role' => 'it']);
    }

    private function salesApprover(): User
    {
        return User::factory()->create(['role' => 'sales_director']);
    }

    private function assignAndShipRawOrder(User $warehouse, Order $order): void
    {
        $planning = User::factory()->create(['role' => 'planning']);
        $items = $order->fresh('items')->items->mapWithKeys(fn ($item) => [$item->id => (float) $item->quantity - (float) $item->actual_quantity])->all();
        $this->actingAs($warehouse)->post(route('production.sales-orders.packing.confirm', $order), ['items' => $items])
            ->assertSessionHas('success');
        $this->actingAs($planning)->post(route('delivery-planning.assign', $order), [
            'vehicle_plate' => '29C-12345', 'driver_name' => 'Tài xế', 'scheduled_date' => today()->toDateString(),
        ])->assertSessionHas('success');
        $this->actingAs($warehouse)->post(route('warehouse.sales-orders.ship', $order))->assertSessionHas('success');
    }

    private function qcPassAndStock(User $user, MaterialLot $lot, string $reportNumber): void
    {
        if ($lot->status === 'temporary_stored') {
            $this->actingAs($user)->post(route('material-lots.move-from-temporary', $lot))->assertSessionHas('success');
            $lot->refresh();
        }
        if ($lot->status === 'pending_sensory_inspection') {
            $this->sensoryInspect($user, $lot);
            $lot->refresh();
        }
        if ($lot->status === 'pending_lab_inspection') {
            $this->laboratoryInspect($user, $lot, $lot->material_type === 'raw_material' ? 'passed' : 'not_required', null, $reportNumber);
            $lot->refresh();
        }
        $this->actingAs($user)->post(route('material-lots.stock-receipt.post', $lot))->assertSessionHas('success');
    }

    private function sensoryInspect(User $user, MaterialLot $lot, string $result = 'passed', ?float $failedQuantity = null): void
    {
        $payload = [
            'sensory_result' => $result,
            'sensory_findings' => $result === 'failed' ? 'Cảm quan không đạt' : 'Cảm quan đạt',
            'qc_note' => $result === 'failed' ? 'Không đạt cảm quan' : 'Cảm quan đạt',
        ];
        if ($result === 'failed') {
            $payload['failed_quantity'] = $failedQuantity ?? (float) $lot->quantity;
        }

        $this->actingAs($user)->post(route('material-lots.sensory-inspect', $lot), $payload)->assertSessionHas('success');
    }

    private function laboratoryInspect(
        User $user,
        MaterialLot $lot,
        string $result = 'not_required',
        ?float $failedQuantity = null,
        string $reportNumber = 'PKN-RAW-001'
    ): void {
        \Illuminate\Support\Facades\Storage::fake('local');
        $payload = [
            'lab_result' => $result,
            'lab_findings' => $result === 'failed' ? 'Chỉ tiêu thử nghiệm không đạt' : 'Kết quả kiểm nghiệm',
            'qc_note' => $result === 'failed' ? 'Không đạt kiểm nghiệm' : 'QC hoàn tất',
        ];
        if (in_array($result, ['passed', 'failed'], true)) {
            $payload += [
                'qc_test_report' => $reportNumber !== '' ? $reportNumber : 'PKN-RAW-001',
                'qc_date' => today()->toDateString(),
                'qc_test_report_file' => \Illuminate\Http\UploadedFile::fake()->create('qc-report.pdf', 10, 'application/pdf'),
            ];
        }
        if ($result === 'failed') {
            $payload['failed_quantity'] = $failedQuantity ?? (float) $lot->quantity;
        }

        $this->actingAs($user)->post(route('material-lots.lab-inspect', $lot), $payload)->assertSessionHas('success');
    }

    private function receiptPayload(array $items): array
    {
        foreach ($items as $itemId => &$data) {
            $item = PurchaseOrderItem::find($itemId);
            if (! $item || CatalogItem::normalizeType($item->material_type) !== 'raw_material'
                || (float) ($data['received_quantity'] ?? 0) <= 0 || isset($data['lots'])) {
                continue;
            }
            $data['lots'] = [[
                'quantity' => $data['received_quantity'],
                'batch_number' => 'TEST-' . $itemId . '-' . (MaterialReceipt::count() + 1),
                'mfg_date' => today()->subMonth()->toDateString(),
                'exp_date' => today()->addYear()->toDateString(),
            ]];
        }
        unset($data);

        return ['items' => $items];
    }

    private function partiallyFailedPurchase(User $user, string $suffix): array
    {
        $supplier = Supplier::create(['name' => 'NCC '.$suffix, 'code' => 'S-'.$suffix]);
        $raw = RawMaterial::create(['sku' => 'RM-'.$suffix, 'name' => 'Dược liệu '.$suffix, 'slug' => 'rm-'.strtolower($suffix), 'unit' => 'Kg']);
        $order = PurchaseOrder::create(['po_number' => 'PO-'.$suffix, 'supplier_id' => $supplier->id, 'order_date' => today(), 'status' => 'delivered', 'user_id' => $user->id]);
        $item = $order->items()->create(['material_type' => 'DLT', 'material_id' => $raw->id, 'quantity' => 200, 'unit' => 'Kg', 'unit_price' => 1, 'total_price' => 200]);
        $this->actingAs($user)->post(route('material-receipts.store', $order), $this->receiptPayload([
            $item->id => ['received_quantity' => 200, 'returned_quantity' => 0],
        ]))->assertSessionHas('success');
        $lot = MaterialLot::where('purchase_order_item_id', $item->id)->sole();

        return [$order, $item, $lot, $raw];
    }

    private function temporaryStorageLots(User $user, int $count): array
    {
        $supplier = Supplier::create(['name' => 'NCC bulk QC', 'code' => 'NCC-BULK-QC']);
        $raw = RawMaterial::create(['sku' => 'RM-BULK-QC', 'name' => 'Dược liệu bulk QC', 'slug' => 'rm-bulk-qc', 'unit' => 'Kg']);
        $purchaseOrder = PurchaseOrder::create([
            'po_number' => 'PO-BULK-QC',
            'supplier_id' => $supplier->id,
            'order_date' => today(),
            'status' => 'delivered',
            'user_id' => $user->id,
        ]);
        $item = $purchaseOrder->items()->create([
            'material_type' => 'raw_material',
            'material_id' => $raw->id,
            'quantity' => $count,
            'unit_price' => 1,
            'total_price' => $count,
            'unit' => 'Kg',
        ]);

        return collect(range(1, $count))->map(fn () => MaterialLot::create([
            'purchase_order_item_id' => $item->id,
            'material_type' => 'raw_material',
            'material_id' => $raw->id,
            'quantity' => 1,
            'unit' => 'Kg',
            'status' => 'temporary_stored',
        ]))->all();
    }

    public function test_warehouse_bulk_move_sends_only_selected_temporary_lots_to_qc(): void
    {
        $warehouse = User::factory()->create(['role' => 'warehouse_manager']);
        $viewer = User::factory()->create(['role' => 'production']);
        $lots = $this->temporaryStorageLots($warehouse, 3);

        $this->actingAs($warehouse)->get(route('material-lots.temporary-storage'))
            ->assertOk()
            ->assertSee('Đẩy các lô đã chọn sang QC')
            ->assertSee('name="lot_ids[]"', false);
        $this->actingAs($viewer)->get(route('material-lots.temporary-storage'))
            ->assertOk()
            ->assertSee('KHO TẠM')
            ->assertDontSee('name="lot_ids[]"', false)
            ->assertDontSee(route('material-lots.move-from-temporary', $lots[0]), false);

        $this->actingAs($warehouse)->post(route('material-lots.move-selected-from-temporary'), [
            'lot_ids' => [$lots[0]->id, $lots[2]->id],
        ])->assertSessionHas('success', 'Đã chuyển 2 lô đã chọn sang QC kiểm tra.');

        $this->assertSame('pending_sensory_inspection', $lots[0]->fresh()->status);
        $this->assertSame('temporary_stored', $lots[1]->fresh()->status);
        $this->assertSame('pending_sensory_inspection', $lots[2]->fresh()->status);
    }

    public function test_warehouse_bulk_move_rejects_stale_selection_without_partial_updates(): void
    {
        $warehouse = User::factory()->create(['role' => 'warehouse_manager']);
        $lots = $this->temporaryStorageLots($warehouse, 2);
        $lots[1]->update(['status' => 'pending_sensory_inspection']);

        $this->actingAs($warehouse)->post(route('material-lots.move-selected-from-temporary'), [
            'lot_ids' => [$lots[0]->id, $lots[1]->id],
        ])->assertSessionHas('error', 'Một hoặc nhiều lô đã không còn ở kho tạm. Không có lô nào được chuyển.');

        $this->assertSame('temporary_stored', $lots[0]->fresh()->status);
        $this->assertSame('pending_sensory_inspection', $lots[1]->fresh()->status);
    }

    public function test_non_warehouse_users_cannot_bulk_move_temporary_lots(): void
    {
        $warehouse = User::factory()->create(['role' => 'warehouse_manager']);
        $lot = $this->temporaryStorageLots($warehouse, 1)[0];
        $qcDepartment = Department::firstOrCreate(['code' => 'QC'], ['name' => 'QC']);
        $qcUser = User::factory()->create(['department_id' => $qcDepartment->id, 'role' => 'qc']);

        $this->actingAs($qcUser)->post(route('material-lots.move-selected-from-temporary'), [
            'lot_ids' => [$lot->id],
        ])->assertForbidden();

        $this->assertSame('temporary_stored', $lot->fresh()->status);
    }

    public function test_qc_partial_failure_requires_sales_decision_then_replacement_runs_through_qc_and_stock(): void
    {
        $user = $this->itUser();
        [$order, $item, $lot, $raw] = $this->partiallyFailedPurchase($user, 'REPLACE');
        $this->assertSame('processing', $order->fresh()->status);
        $this->sensoryInspect($user, $lot, 'failed', 150);
        $this->assertSame('pending_purchase_decision', $lot->fresh()->status);
        $this->assertSame('sensory_inspection', $lot->fresh()->qc_failure_stage);
        $this->assertSame(0, $lot->fresh()->inspections()->where('inspection_stage', 'laboratory_inspection')->count());
        $this->assertSame(0.0, MaterialStockMovement::balance('raw_material', $raw->id));
        $this->actingAs($user)->get(route('purchase-orders.show', $order))->assertOk()->assertSee('Không đạt 150,00');
        $this->actingAs($user)->post(route('supplier-returns.store', $item), [
            'material_lot_id' => $lot->id, 'quantity' => 150, 'reason' => 'Không đạt',
        ])->assertSessionHas('error');

        $this->actingAs($user)->post(route('purchase-orders.quality-issues.resolve', [$order, $lot]), ['decision' => 'replace'])->assertSessionHas('success');
        $this->actingAs($user)->get(route('purchase-orders.index', ['search' => $order->po_number]))->assertOk()->assertSee('Chờ giao bổ sung');
        $this->actingAs($user)->get(route('purchase-orders.show', $order))->assertOk()->assertSee('Chờ giao bổ sung');
        $passed = MaterialLot::where('parent_lot_id', $lot->id)->sole();
        $this->assertSame('pending_lab_inspection', $passed->status);
        $this->assertSame(50.0, (float) $passed->quantity);
        $this->assertSame(150.0, (float) $lot->fresh()->quantity);
        $this->assertDatabaseHas('material_lot_inspections', [
            'material_lot_id' => $passed->id, 'inspection_stage' => 'sensory_inspection', 'result' => 'passed',
        ]);
        $this->assertSame(200.0, $item->fresh()->processedQuantity());
        $this->laboratoryInspect($user, $passed);
        $this->assertSame('qc_passed_pending_receipt', $passed->fresh()->status);
        $this->actingAs($user)->post(route('material-lots.stock-receipt.post', $passed))->assertSessionHas('success');
        $this->assertSame('processing', $order->fresh()->status);

        $this->actingAs($user)->post(route('supplier-returns.store', $item), [
            'material_lot_id' => $lot->id, 'quantity' => 150, 'reason' => 'Không đạt',
        ])->assertSessionHas('success');
        $return = \App\Models\SupplierReturnOrder::sole();
        $this->assertSame('replace', $return->resolution);
        $this->assertSame(200.0, $item->fresh()->processedQuantity());
        $this->actingAs($user)->post(route('supplier-returns.dispatch', $return))->assertSessionHas('success');
        $this->assertSame(50.0, $item->fresh()->processedQuantity());
        $this->assertSame('approved', $order->fresh()->status);
        $this->actingAs($user)->get(route('warehouse.purchase-orders', ['search' => $order->po_number]))->assertOk()->assertSee('Chờ giao bổ sung');
        $this->actingAs($user)->post(route('warehouse.purchase-orders.mark-delivered', $order))->assertSessionHas('success');
        $this->actingAs($user)->get(route('warehouse.purchase-orders', ['search' => $order->po_number]))->assertOk()->assertSee('Đợt bổ sung đã đến');
        $this->actingAs($user)->post(route('material-receipts.store', $order), $this->receiptPayload([
            $item->id => ['received_quantity' => 150, 'returned_quantity' => 0],
        ]))->assertSessionHas('success');
        $replacement = MaterialLot::where('purchase_order_item_id', $item->id)->where('status', 'pending_sensory_inspection')->sole();
        $this->actingAs($user)->get(route('purchase-orders.index', ['search' => $order->po_number]))->assertOk()->assertDontSee('Chờ giao bổ sung');
        $this->qcPassAndStock($user, $replacement, 'REPLACEMENT-150');
        $this->assertSame(200.0, MaterialStockMovement::balance('raw_material', $raw->id));
        $this->assertSame('completed', $order->fresh()->status);
        $this->actingAs($user)->get(route('purchase-orders.show', $order))
            ->assertOk()->assertSee('Có hàng lỗi trả nhà cung cấp')
            ->assertSee($return->return_code)->assertSee('Đã giao trả NCC')
            ->assertSee($passed->fresh()->stockReceipt->receipt_code)
            ->assertSee(MaterialReceipt::where('purchase_order_id', $order->id)->firstOrFail()->receipt_code);
    }

    public function test_sales_can_return_entire_partially_failed_lot_without_receiving_passed_quantity(): void
    {
        $user = $this->itUser();
        [$order, $item, $lot, $raw] = $this->partiallyFailedPurchase($user, 'CLOSE');
        $this->sensoryInspect($user, $lot, 'failed', 150);
        $this->actingAs($user)->post(route('purchase-orders.quality-issues.resolve', [$order, $lot]), ['decision' => 'close'])->assertSessionHas('success');
        $this->assertSame(200.0, (float) $lot->fresh()->quantity);
        $this->assertSame(0, MaterialLot::where('parent_lot_id', $lot->id)->count());
        $this->actingAs($user)->post(route('supplier-returns.store', $item), [
            'material_lot_id' => $lot->id, 'quantity' => 80, 'reason' => 'Trả đợt đầu',
        ])->assertSessionHas('success');
        $return = \App\Models\SupplierReturnOrder::sole();
        $this->assertSame('close', $return->resolution);
        $this->assertSame('processing', $order->fresh()->status);
        $this->actingAs($user)->post(route('supplier-returns.dispatch', $return))->assertSessionHas('success');
        $this->assertSame('processing', $order->fresh()->status);
        $this->actingAs($user)->post(route('supplier-returns.store', $item), [
            'material_lot_id' => $lot->id, 'quantity' => 120, 'reason' => 'Trả đợt còn lại',
        ])->assertSessionHas('success');
        $second = \App\Models\SupplierReturnOrder::orderByDesc('id')->firstOrFail();
        $this->actingAs($user)->post(route('supplier-returns.dispatch', $second))->assertSessionHas('success');
        $this->assertSame('returned_supplier', $lot->fresh()->status);
        $this->assertSame('completed', $order->fresh()->status);
        $this->assertSame(0.0, MaterialStockMovement::balance('raw_material', $raw->id));
    }

    public function test_sensory_rejects_invalid_failure_quantities_and_sales_cannot_resolve(): void
    {
        $user = $this->itUser();
        [$order, $item, $lot] = $this->partiallyFailedPurchase($user, 'INVALID');
        $this->actingAs($user)->post(route('material-lots.sensory-inspect', $lot), [
            'sensory_result' => 'failed', 'failed_quantity' => 250, 'qc_note' => 'Không đạt',
        ])->assertSessionHas('error');
        $this->assertSame('pending_sensory_inspection', $lot->fresh()->status);
        $warehouse = User::factory()->create(['role' => 'warehouse']);
        $this->actingAs($warehouse)->post(route('purchase-orders.quality-issues.resolve', [$order, $lot]), ['decision' => 'close'])->assertForbidden();
    }

    public function test_separate_return_shipments_can_have_different_resolutions(): void
    {
        $user = $this->itUser();
        [$order, $item, $lot] = $this->partiallyFailedPurchase($user, 'CHOICES');
        $this->sensoryInspect($user, $lot, 'failed', 150);
        $this->actingAs($user)->post(route('purchase-orders.quality-issues.resolve', [$order, $lot]), ['decision' => 'replace'])->assertSessionHas('success');
        foreach ([50, 100] as $quantity) {
            $this->actingAs($user)->post(route('supplier-returns.store', $item), [
                'material_lot_id' => $lot->id, 'quantity' => $quantity, 'reason' => 'Không đạt',
            ])->assertSessionHas('success');
        }
        [$closed, $replacement] = \App\Models\SupplierReturnOrder::orderBy('id')->get()->all();
        $this->actingAs($user)->post(route('supplier-returns.resolve', $closed), ['resolution' => 'close'])->assertSessionHas('success');
        $this->actingAs($user)->post(route('supplier-returns.dispatch', $closed))->assertSessionHas('success');
        $this->actingAs($user)->post(route('supplier-returns.resolve', $closed), ['resolution' => 'replace'])->assertSessionHas('error');
        $this->actingAs($user)->post(route('supplier-returns.dispatch', $replacement))->assertSessionHas('success');
        $this->assertSame(100.0, $item->fresh()->processedQuantity());
        $this->assertSame('approved', $order->fresh()->status);
    }

    public function test_cannot_complete_when_part_of_original_order_has_not_arrived(): void
    {
        $user = $this->itUser();
        [$order, $item, $lot] = $this->partiallyFailedPurchase($user, 'SHORT');
        $item->update(['quantity' => 300]);
        $this->sensoryInspect($user, $lot, 'failed');
        $this->actingAs($user)->post(route('purchase-orders.quality-issues.resolve', [$order, $lot]), ['decision' => 'close'])->assertSessionHas('success');
        $this->actingAs($user)->post(route('supplier-returns.store', $item), [
            'material_lot_id' => $lot->id, 'quantity' => 200, 'reason' => 'Trả cả lô',
        ])->assertSessionHas('success');
        $this->actingAs($user)->post(route('supplier-returns.dispatch', \App\Models\SupplierReturnOrder::sole()))->assertSessionHas('success');
        $this->assertSame('approved', $order->fresh()->status);
        $this->assertSame(200.0, $item->fresh()->processedQuantity());
        $this->actingAs($user)->get(route('warehouse.purchase-orders', ['search' => $order->po_number]))->assertOk()->assertSee('Chờ giao bổ sung');
    }

    public function test_mixed_purchase_order_receives_materials_into_stock_and_completes(): void
    {
        $user = $this->itUser();
        $supplier = Supplier::create(['name' => 'NCC', 'code' => 'NCC9']);
        $raw = RawMaterial::create(['sku' => 'DLT100', 'name' => 'DLT', 'slug' => 'dlt-100', 'unit' => 'Kg']);

        $this->actingAs($user)->post(route('purchase-orders.store'), [
            'po_number' => 'PO-NL-1', 'supplier_id' => $supplier->id, 'order_date' => today()->toDateString(), 'tax_rate' => 5,
            'items' => [['item_type' => 'raw_material', 'item_id' => $raw->id, 'quantity' => 10, 'unit_price' => 5]],
        ])->assertSessionHasNoErrors();
        $po = PurchaseOrder::where('po_number', 'PO-NL-1')->firstOrFail();
        $po->update(['status' => 'delivered']);
        $itemId = $po->items()->firstOrFail()->id;

        $this->actingAs($user)->get(route('purchase-orders.index', ['search' => $po->po_number]))->assertOk()->assertDontSee('Chờ giao bổ sung')->assertDontSee('Đợt bổ sung đã đến');
        $this->actingAs($user)->get(route('warehouse.purchase-orders'))
            ->assertOk()
            ->assertSee('Lập phiếu nhập kho tạm')
            ->assertSee('data-inline-form data-inline-form-modal', false)
            ->assertDontSee('Nhập kho nguyên liệu');
        $this->actingAs($user)->get(route('material-receipts.create', $po))
            ->assertOk()
            ->assertSee('Lập phiếu nhập kho tạm')
            ->assertSee('QC kiểm tra cảm quan')
            ->assertDontSee('preliminary_qa_by', false)
            ->assertDontSee('preliminary_qc_by', false);
        $receiptResponse = $this->actingAs($user)->post(route('material-receipts.store', $po), $this->receiptPayload([
            $itemId => ['received_quantity' => 8, 'returned_quantity' => 2],
        ]))->assertSessionHasNoErrors();
        $receipt = MaterialReceipt::firstOrFail();
        $receiptResponse->assertRedirect(route('material-receipts.show', $receipt));
        $this->actingAs($user)->get(route('material-receipts.show', $receipt))
            ->assertOk()
            ->assertSee($receipt->receipt_code);
        $viewer = User::factory()->create(['role' => 'production']);
        $this->actingAs($viewer)->get(route('material-receipts.show', $receipt))
            ->assertOk()->assertSee('In phiếu');

        $this->assertSame('approved', $po->fresh()->status);
        $this->assertSame(8.0, $po->items()->firstOrFail()->processedQuantity());
        $this->assertDatabaseHas('material_stock_movements', [
            'purchase_order_item_id' => $itemId,
            'movement_type' => MaterialStockMovement::REJECT_PURCHASE_REPLACE,
            'direction' => 'none',
            'quantity' => 2,
        ]);
        $this->actingAs($user)->get(route('warehouse.purchase-orders', ['search' => $po->po_number]))->assertOk()->assertSee('Chờ giao bổ sung');
        $this->actingAs($user)->post(route('material-receipts.store', $po), $this->receiptPayload([
            $itemId => ['received_quantity' => 8, 'returned_quantity' => 2],
        ]))->assertSessionHas('error');
        $this->assertSame(1, MaterialReceipt::count());

        $this->assertSame(0.0, MaterialStockMovement::balance('raw_material', $raw->id));
        $lot = MaterialLot::firstOrFail();
        $this->qcPassAndStock($user, $lot, 'L1');
        $this->actingAs($viewer)->get(route('material-lots.stock-receipt', $lot->fresh()))
            ->assertOk()->assertSee('In phiếu');
        $this->actingAs($viewer)->get(route('qc.material-lots.index', ['type' => 'raw_material', 'status' => 'active']))
            ->assertOk()
            ->assertSee(route('material-receipts.show', $receipt), false)
            ->assertSee(route('material-lots.stock-receipt', $lot), false);
        $report = $lot->inspections()->whereNotNull('report_file')->firstOrFail();
        $this->actingAs($viewer)->get(route('material-lots.inspection-report', $report))->assertOk();
        $this->assertSame(8.0, MaterialStockMovement::balance('raw_material', $raw->id));
        $this->assertSame('approved', $po->fresh()->status);
        $this->actingAs($user)->post(route('warehouse.purchase-orders.mark-delivered', $po))->assertSessionHas('success');
        $this->actingAs($user)->post(route('material-receipts.store', $po), $this->receiptPayload([
            $itemId => ['received_quantity' => 3, 'returned_quantity' => 0],
        ]))->assertSessionHas('error');
        $this->actingAs($user)->post(route('material-receipts.store', $po), $this->receiptPayload([
            $itemId => ['received_quantity' => 2, 'returned_quantity' => 0],
        ]))->assertSessionHas('success');
        $replacement = MaterialLot::where('purchase_order_item_id', $itemId)->where('status', 'pending_sensory_inspection')->sole();
        $this->qcPassAndStock($user, $replacement, 'L2');
        $this->assertSame(10.0, MaterialStockMovement::balance('raw_material', $raw->id));
        $this->assertSame('completed', $po->fresh()->status);
        $this->actingAs($user)->get(route('warehouse.material-stock'))->assertOk()->assertSee('DLT100');
        $this->actingAs($user)->get(route('purchase-orders.show', $po))->assertOk()->assertSee('2,00');
    }

    public function test_repeated_full_refusals_remain_due_and_legacy_refusals_keep_their_original_meaning(): void
    {
        $user = $this->itUser();
        $supplier = Supplier::create(['name' => 'NCC refusal', 'code' => 'NCC-REFUSAL']);
        $accessory = Accessory::create(['sku' => 'ACC-REFUSAL', 'name' => 'Phụ liệu', 'slug' => 'acc-refusal', 'unit' => 'Kg']);
        $order = PurchaseOrder::create(['po_number' => 'PO-REFUSAL', 'supplier_id' => $supplier->id, 'order_date' => today(), 'status' => 'delivered', 'user_id' => $user->id]);
        $item = $order->items()->create(['material_type' => 'accessory', 'material_id' => $accessory->id, 'quantity' => 10, 'unit' => 'Kg', 'unit_price' => 1, 'total_price' => 10]);

        foreach ([1, 2] as $delivery) {
            $response = $this->actingAs($user)->post(route('material-receipts.store', $order), $this->receiptPayload([
                $item->id => ['received_quantity' => 0, 'returned_quantity' => 10],
            ]))->assertSessionHas('success');
            $this->assertSame('approved', $order->fresh()->status);
            $this->assertSame(0.0, $item->fresh()->processedQuantity());
            $this->assertSame(0.0, MaterialStockMovement::balance('accessory', $accessory->id));
            $this->assertSame(0, $item->materialLots()->count());
            $this->actingAs($user)->get($response->headers->get('Location'))->assertOk()->assertSee('10,00');
            $this->actingAs($user)->get(route('warehouse.purchase-orders', ['search' => $order->po_number]))->assertOk()->assertSee('Chờ giao bổ sung');
            if ($delivery === 1) {
                $this->actingAs($user)->post(route('warehouse.purchase-orders.mark-delivered', $order))->assertSessionHas('success');
            }
            $receiptCodes = MaterialReceipt::where('purchase_order_id', $order->id)->pluck('receipt_code');
            $page = $this->actingAs($user)->get(route('purchase-orders.show', $order))->assertOk();
            foreach ($receiptCodes as $code) {
                $page->assertSee($code);
            }
        }

        MaterialStockMovement::create([
            'material_type' => 'accessory', 'material_id' => $accessory->id, 'purchase_order_item_id' => $item->id,
            'movement_type' => 'REJECT_PURCHASE', 'direction' => 'none', 'quantity' => 3,
        ]);
        $this->assertSame(3.0, $item->fresh()->processedQuantity());
        $state = app(\App\Services\PurchaseOrderWorkflow::class)->snapshot($order->fresh());
        $this->assertTrue($state['remaining']);
        $this->assertTrue($state['has_returns']);
    }

    public function test_ingredients_accessories_excipients_and_packaging_have_separate_stock(): void
    {
        $user = $this->itUser();
        $supplier = Supplier::create(['name' => 'NCC materials', 'code' => 'NCC-MAT']);
        $ingredient = Ingredient::create(['sku' => 'MAT-ING', 'name' => 'Nguyen lieu', 'slug' => 'mat-ing', 'unit' => 'Kg']);
        $accessory = Accessory::create(['sku' => 'MAT-ACC', 'name' => 'Phu lieu', 'slug' => 'mat-acc', 'unit' => 'Kg']);
        $excipient = Excipient::create(['sku' => 'MAT-EXC', 'name' => 'Ta duoc', 'slug' => 'mat-exc', 'unit' => 'Kg']);
        $packaging = PackagingMaterial::create(['sku' => 'MAT-PKG', 'name' => 'Bao bi', 'slug' => 'mat-pkg', 'unit' => 'Cai']);

        $this->actingAs($user)->post(route('purchase-orders.store'), [
            'po_number' => 'PO-MATERIAL-CATEGORIES',
            'tax_rate' => 5,
            'supplier_id' => $supplier->id,
            'order_date' => today()->toDateString(),
            'items' => [
                ['item_type' => 'ingredient', 'item_id' => $ingredient->id, 'quantity' => 3, 'unit_price' => 10],
                ['item_type' => 'accessory', 'item_id' => $accessory->id, 'quantity' => 2, 'unit_price' => 10],
                ['item_type' => 'excipient', 'item_id' => $excipient->id, 'quantity' => 4, 'unit_price' => 10],
                ['item_type' => 'packaging', 'item_id' => $packaging->id, 'quantity' => 5, 'unit_price' => 10],
            ],
        ])->assertSessionHasNoErrors();

        $purchaseOrder = PurchaseOrder::where('po_number', 'PO-MATERIAL-CATEGORIES')->firstOrFail();
        $purchaseOrder->update(['status' => 'delivered']);
        $purchaseItems = $purchaseOrder->items()->get();
        $this->actingAs($user)->get(route('material-receipts.create', $purchaseOrder))
            ->assertOk()
            ->assertSee('MAT-EXC')
            ->assertSee('MAT-PKG');
        $this->actingAs($user)->post(route('material-receipts.store', $purchaseOrder), $this->receiptPayload(
            $purchaseItems->mapWithKeys(fn ($item) => [$item->id => [
                'received_quantity' => $item->quantity,
                'returned_quantity' => 0,
            ]])->all(),
        ))->assertSessionHasNoErrors();

        $itemIds = $purchaseItems->modelKeys();
        foreach (MaterialLot::whereIn('purchase_order_item_id', $itemIds)->get() as $lot) {
            $this->qcPassAndStock($user, $lot, '');
        }

        $this->assertSame(3.0, MaterialStockMovement::balance('ingredient', $ingredient->id));
        $this->assertSame(2.0, MaterialStockMovement::balance('accessory', $accessory->id));
        $this->assertSame(4.0, MaterialStockMovement::balance('excipient', $excipient->id));
        $this->assertSame(5.0, MaterialStockMovement::balance('packaging', $packaging->id));
        $this->actingAs($user)->get(route('warehouse.material-stock'))->assertOk()->assertSee('MAT-EXC')->assertSee('MAT-PKG');
    }

    public function test_production_returns_have_a_separate_material_stock_column(): void
    {
        $user = $this->itUser();
        $raw = RawMaterial::create(['sku' => 'DLT-RETURN', 'name' => 'Returned raw material', 'slug' => 'dlt-return', 'unit' => 'Kg']);

        MaterialStockMovement::create(['material_type' => 'raw_material', 'material_id' => $raw->id, 'movement_type' => 'RECEIVE_PURCHASE', 'direction' => 'in', 'quantity' => 10]);
        MaterialStockMovement::create(['material_type' => 'raw_material', 'material_id' => $raw->id, 'movement_type' => 'RETURN_PRODUCTION', 'direction' => 'in', 'quantity' => 2]);
        MaterialStockMovement::create(['material_type' => 'raw_material', 'material_id' => $raw->id, 'movement_type' => 'ISSUE_PRODUCTION', 'direction' => 'out', 'quantity' => 3]);

        $this->actingAs($user)->get(route('warehouse.material-stock', ['type' => 'raw_material', 'search' => 'DLT-RETURN']))
            ->assertOk()
            ->assertSeeInOrder(['Đã nhập', 'Nhập lại từ SX thừa', 'Đã xuất'])
            ->assertSeeInOrder(['10,00 Kg', '2,00 Kg', '3,00 Kg', '9,00 Kg'])
            ->assertDontSee('20 biến động gần nhất');
    }

    public function test_material_stock_lot_history_shows_changes_for_the_selected_lot_only(): void
    {
        $user = $this->itUser();
        $raw = RawMaterial::create(['sku' => 'DLT-HISTORY', 'name' => 'History raw material', 'slug' => 'dlt-history', 'unit' => 'Kg']);

        MaterialStockMovement::create([
            'material_type' => 'raw_material',
            'material_id' => $raw->id,
            'movement_type' => 'RECEIVE_PURCHASE',
            'direction' => 'in',
            'quantity' => 10,
            'batch_number' => 'LOT-A',
            'note' => 'Nhập lô A',
        ]);
        MaterialStockMovement::create([
            'material_type' => 'raw_material',
            'material_id' => $raw->id,
            'movement_type' => 'ISSUE_PRODUCTION',
            'direction' => 'out',
            'quantity' => 3,
            'batch_number' => 'LOT-A',
            'note' => 'Xuất lô A cho sản xuất',
        ]);
        MaterialStockMovement::create([
            'material_type' => 'raw_material',
            'material_id' => $raw->id,
            'movement_type' => 'RECEIVE_PURCHASE',
            'direction' => 'in',
            'quantity' => 5,
            'batch_number' => 'LOT-B',
            'note' => 'Không hiển thị giao dịch lô B',
        ]);

        $this->actingAs($user)
            ->get(route('warehouse.material-stock.lot-movements', [
                'type' => 'raw_material',
                'item_id' => $raw->id,
                'batch_number' => 'LOT-A',
                'legacy' => 1,
            ]))
            ->assertOk()
            ->assertSee('Nhập mua')
            ->assertSee('Xuất sản xuất')
            ->assertSee('Nhập lô A')
            ->assertSee('Xuất lô A cho sản xuất')
            ->assertDontSee('Không hiển thị giao dịch lô B');
    }

    public function test_raw_material_sales_order_flows_to_warehouse_issue(): void
    {
        $user = $this->itUser();
        $raw = RawMaterial::create(['sku' => 'NL200', 'name' => 'NL2', 'slug' => 'nl-200', 'unit' => 'Kg']);
        MaterialStockMovement::create(['material_type' => 'raw_material', 'material_id' => $raw->id, 'movement_type' => 'RECEIVE_PURCHASE', 'direction' => 'in', 'quantity' => 5]);
        $customer = Customer::create(['code' => 'KH1', 'name' => 'KH', 'type' => 'Retail']);

        $orderCode = 'DLT' . today()->format('ym') . '0001';
        $this->actingAs($user)->post(route('orders.store'), [
            'order_code' => $orderCode, 'customer_id' => $customer->id, 'order_type' => 'DLT',
            'sales_approver_id' => $this->salesApprover()->id,
            'order_date' => today()->toDateString(), 'delivery_date' => today()->addDay()->toDateString(), 'province_city' => 'HN',
            'items' => [['item_id' => $raw->id, 'quantity' => 6]],
        ])->assertSessionHasNoErrors();
        $order = Order::where('order_code', $orderCode)->firstOrFail();
        $this->assertDatabaseHas('order_items', ['order_id' => $order->id, 'raw_material_id' => $raw->id, 'product_id' => null]);

        $this->actingAs($user)->post(route('orders.submit-sales', $order))->assertSessionHasNoErrors();
        $this->actingAs($user)->post(route('orders.approve-sales', $order))->assertSessionHasNoErrors();
        $this->assertSame('pending_material_issue', $order->fresh()->status);
        $this->actingAs($user)->get(route('orders.show', $order))->assertOk()->assertSee('NL200');
        $this->actingAs($user)->get(route('warehouse.material-issues'))->assertOk()->assertSee($orderCode);

        $this->actingAs($user)->post(route('warehouse.material-issues.issue', $order))->assertSessionHas('error');
        $this->assertSame('pending_material_issue', $order->fresh()->status);

        MaterialStockMovement::create(['material_type' => 'raw_material', 'material_id' => $raw->id, 'movement_type' => 'RECEIVE_PURCHASE', 'direction' => 'in', 'quantity' => 5]);
        $this->actingAs($user)->post(route('warehouse.material-issues.issue', $order))->assertSessionHas('success');
        $this->assertSame('ready_to_ship', $order->fresh()->status);
        $this->assertSame(10.0, MaterialStockMovement::balance('raw_material', $raw->id));
        $this->actingAs($user)->post(route('warehouse.sales-orders.ship', $order))->assertSessionHas('error');
        $this->assignAndShipRawOrder($user, $order);
        $this->assertSame('completed', $order->fresh()->status);
        $this->assertSame(4.0, MaterialStockMovement::balance('raw_material', $raw->id));
    }

    public function test_herbal_sales_order_still_uses_products_and_legacy_payload(): void
    {
        $user = $this->itUser();
        $product = Product::create(['name' => 'SP', 'slug' => 'sp-x', 'sku' => 'SPX', 'unit' => 'Kg', 'classification' => 'DLSC']);
        $customer = Customer::create(['code' => 'KH2', 'name' => 'KH', 'type' => 'Retail']);

        $this->actingAs($user)->post(route('orders.store'), [
            'order_code' => 'DLSC' . today()->format('ym') . '0001', 'customer_id' => $customer->id, 'order_type' => 'DLSC',
            'sales_approver_id' => $this->salesApprover()->id,
            'order_date' => today()->toDateString(), 'delivery_date' => today()->addDay()->toDateString(), 'province_city' => 'HN',
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('order_items', ['product_id' => $product->id, 'raw_material_id' => null]);
    }

    public function test_supplier_return_uses_rejected_material_lot_and_blocks_over_return(): void
    {
        $user = $this->itUser();
        $supplier = Supplier::create(['name' => 'NCC', 'code' => 'NCC8']);
        $raw = RawMaterial::create(['sku' => 'NL300', 'name' => 'NL3', 'slug' => 'nl-300', 'unit' => 'Kg']);
        $po = PurchaseOrder::create(['po_number' => 'PO-RET-1', 'supplier_id' => $supplier->id, 'order_date' => today(), 'status' => 'delivered', 'user_id' => $user->id]);
        $item = $po->items()->create(['material_type' => 'raw_material', 'material_id' => $raw->id, 'quantity' => 10, 'unit_price' => 1, 'total_price' => 10, 'unit' => 'Kg']);
        $lot = MaterialLot::create([
            'purchase_order_item_id' => $item->id,
            'material_type' => 'raw_material',
            'material_id' => $raw->id,
            'batch_number' => 'LOT-R1',
            'quantity' => 10,
            'unit' => 'Kg',
            'status' => 'rejected',
            'qc_note' => 'Kém chất lượng',
        ]);

        $this->actingAs($user)->get(route('supplier-returns.index'))->assertOk()->assertSee('NL300');

        $payload = ['material_lot_id' => $lot->id, 'qc_test_report' => 'PKN-1', 'qc_date' => today()->toDateString(), 'reason' => 'Kém chất lượng'];
        $this->actingAs($user)->post(route('supplier-returns.store', $item), $payload + ['quantity' => 11])->assertSessionHas('error');
        $this->actingAs($user)->post(route('supplier-returns.store', $item), $payload + ['quantity' => 4])->assertSessionHas('success');

        $returnOrder = \App\Models\SupplierReturnOrder::sole();
        $this->assertSame((int) $lot->id, (int) $returnOrder->material_lot_id);
        $this->assertSame('pending_dispatch', $returnOrder->status);
        $this->actingAs($user)->post(route('supplier-returns.store', $item), $payload + ['quantity' => 7])->assertSessionHas('error');
        $this->actingAs($user)->get(route('supplier-returns.index'))->assertOk()
            ->assertSee('<button disabled class="rounded bg-emerald-700', false)
            ->assertSee('Chờ Kinh doanh chọn cách xử lý.');
        $this->actingAs($user)->post(route('supplier-returns.dispatch', $returnOrder))->assertSessionHas('error');
        $this->assertSame('pending_dispatch', $returnOrder->fresh()->status);
        $this->assertSame('rejected', $lot->fresh()->status);
        $this->actingAs($user)->post(route('supplier-returns.resolve', $returnOrder), ['resolution' => 'replace'])->assertSessionHas('success');
        $page = $this->get(route('supplier-returns.index'))->assertOk()
            ->assertDontSee('<button disabled class="rounded bg-emerald-700', false);
        $dom = new \DOMDocument();
        @$dom->loadHTML('<?xml encoding="UTF-8">'.$page->getContent());
        $feedback = (new \DOMXPath($dom))->query('//dialog[@id="return-item-'.$item->id.'"]//*[@data-return-feedback and @role="status"]');
        $this->assertCount(1, $feedback);
        $this->assertSame('Đã ghi nhận cách xử lý phần hàng trả nhà cung cấp.', trim($feedback->item(0)->textContent));
        $this->actingAs($user)->post(route('supplier-returns.dispatch', $returnOrder))->assertSessionHas('success');
        $this->assertSame('dispatched', $returnOrder->fresh()->status);
    }

    public function test_supplier_returns_are_grouped_by_purchase_order_line_with_legacy_returns_kept_separate(): void
    {
        $user = $this->itUser();
        $supplier = Supplier::create(['name' => 'NCC', 'code' => 'NCC-GROUP']);
        $raw = RawMaterial::create(['sku' => 'NL-GROUP', 'name' => 'Hàng nhóm', 'slug' => 'nl-group', 'unit' => 'Kg']);
        $po = PurchaseOrder::create(['po_number' => 'PO-GROUP', 'supplier_id' => $supplier->id, 'order_date' => today(), 'status' => 'delivered', 'user_id' => $user->id]);
        $item = $po->items()->create(['material_type' => 'raw_material', 'material_id' => $raw->id, 'quantity' => 200, 'unit_price' => 1, 'total_price' => 200, 'unit' => 'Kg']);
        $lot = MaterialLot::create([
            'purchase_order_item_id' => $item->id, 'material_type' => 'raw_material', 'material_id' => $raw->id,
            'batch_number' => 'GROUP-LOT', 'quantity' => 200, 'unit' => 'Kg', 'status' => 'rejected', 'return_resolution' => 'close',
        ]);
        foreach ([50, 150] as $quantity) {
            $this->actingAs($user)->post(route('supplier-returns.store', $item), [
                'material_lot_id' => $lot->id, 'quantity' => $quantity, 'reason' => 'Không đạt',
            ])->assertSessionHas('success');
        }
        [$first, $second] = \App\Models\SupplierReturnOrder::orderBy('id')->get()->all();
        $this->post(route('supplier-returns.dispatch', $first))->assertSessionHas('success');

        $otherItem = $po->items()->create(['material_type' => 'raw_material', 'material_id' => $raw->id, 'quantity' => 400, 'unit_price' => 1, 'total_price' => 400, 'unit' => 'Kg']);
        $otherLot = MaterialLot::create([
            'purchase_order_item_id' => $otherItem->id, 'material_type' => 'raw_material', 'material_id' => $raw->id,
            'batch_number' => 'GROUP-QC', 'quantity' => 400, 'qc_passed_quantity' => 200, 'unit' => 'Kg', 'status' => 'pending_purchase_decision',
        ]);
        $legacy = \App\Models\SupplierReturnOrder::create([
            'return_code' => 'RTN-LEGACY', 'supplier_id' => $supplier->id, 'purchase_order_id' => $po->id,
            'quantity' => 1, 'unit' => 'Kg', 'reason' => 'Phiếu cũ', 'status' => 'dispatched',
        ]);
        $response = $this->get(route('supplier-returns.index'))->assertOk()
            ->assertSee('Phiếu cũ chưa gắn dòng hàng đơn mua')
            ->assertSee('RTN-LEGACY')
            ->assertSee(route('purchase-orders.quality-issues.resolve', [$po, $otherLot]), false);

        $dom = new \DOMDocument();
        @$dom->loadHTML('<?xml encoding="UTF-8">'.$response->getContent());
        $xpath = new \DOMXPath($dom);
        $rows = $xpath->query('//tr[@data-return-item-id="'.$item->id.'"]');
        $this->assertCount(1, $rows);
        $cells = $xpath->query('./td', $rows->item(0));
        $this->assertSame('0,00 Kg', trim($cells->item(3)->textContent));
        $this->assertSame('200,00 Kg', trim($cells->item(4)->textContent));
        $this->assertSame('150,00 Kg', trim($cells->item(5)->textContent));
        $this->assertSame('50,00 Kg', trim($cells->item(6)->textContent));
        $this->assertCount(1, $xpath->query('//button[@data-open-return-dialog="return-item-'.$item->id.'"]'));
        $this->assertCount(1, $xpath->query('//button[@data-open-return-dialog="return-item-'.$otherItem->id.'"]'));
        $this->assertCount(1, $xpath->query('//dialog[@id="return-item-'.$item->id.'"]//*[@data-return-order-id="'.$first->id.'"]'));
        $this->assertCount(1, $xpath->query('//dialog[@id="return-item-'.$item->id.'"]//*[@data-return-order-id="'.$second->id.'"]'));
        $this->assertCount(1, $xpath->query('//dialog[@id="legacy-return-'.$legacy->id.'"]//*[@data-return-order-id="'.$legacy->id.'"]'));

        $warehouse = User::factory()->create(['role' => 'warehouse']);
        $this->actingAs($warehouse)->get(route('supplier-returns.index'))->assertOk()
            ->assertDontSee(route('purchase-orders.quality-issues.resolve', [$po, $otherLot]), false)
            ->assertSee('Chờ Kinh doanh quyết định.');
        $this->actingAs($user)->post(route('supplier-returns.resolve', $legacy), ['resolution' => 'replace'])->assertSessionHas('success');
        $this->assertSame('dispatched', $legacy->fresh()->status);
        $this->assertSame('replace', $legacy->fresh()->resolution);

        $this->post(route('supplier-returns.dispatch', $second))->assertSessionHas('success');
        $this->assertSame('returned_supplier', $lot->fresh()->status);
        $this->get(route('supplier-returns.index'))->assertOk()
            ->assertSee('data-open-return-dialog="return-item-'.$item->id.'"', false);
    }

    public function test_supplier_return_dialogs_restore_input_after_errors(): void
    {
        $user = $this->itUser();
        $supplier = Supplier::create(['name' => 'NCC', 'code' => 'NCC-RETURN-FORM']);
        $raw = RawMaterial::create(['sku' => 'NL-RETURN-FORM', 'name' => 'Nguyên liệu', 'slug' => 'nl-return-form', 'unit' => 'Kg']);
        $po = PurchaseOrder::create(['po_number' => 'PO-RETURN-FORM', 'supplier_id' => $supplier->id, 'order_date' => today(), 'status' => 'delivered', 'user_id' => $user->id]);
        $item = $po->items()->create(['material_type' => 'raw_material', 'material_id' => $raw->id, 'quantity' => 20, 'unit_price' => 1, 'total_price' => 20, 'unit' => 'Kg']);
        foreach (['LOT-FORM-1', 'LOT-FORM-2'] as $batch) {
            $lot = MaterialLot::create([
                'purchase_order_item_id' => $item->id,
                'material_type' => 'raw_material',
                'material_id' => $raw->id,
                'batch_number' => $batch,
                'quantity' => 10,
                'unit' => 'Kg',
                'status' => 'rejected',
            ]);
        }

        $payload = [
            '_return_item' => (string) $item->id,
            'material_lot_id' => (string) $lot->id,
            'quantity' => '11',
            'reason' => 'Hàng bị lỗi',
            'qc_test_report' => 'BB-123',
            'qc_date' => '2026-01-02',
        ];
        $this->actingAs($user)->from(route('supplier-returns.index'))
            ->post(route('supplier-returns.store', $item), $payload)->assertSessionHas('error');
        $page = $this->get(route('supplier-returns.index'))->assertOk()
            ->assertSee('const failedReturnItem = "'.$item->id.'";', false)
            ->assertSee('value="11"', false)
            ->assertSee('value="Hàng bị lỗi"', false)
            ->assertSee('value="BB-123"', false)
            ->assertSee('value="2026-01-02"', false);
        $this->assertMatchesRegularExpression('/<option value="'.$lot->id.'"[^>]*selected/', $page->getContent());

        $this->actingAs($user)->post(route('supplier-returns.store', $item), array_replace($payload, ['quantity' => '4']))
            ->assertSessionHas('success');
        $return = \App\Models\SupplierReturnOrder::sole();
        $this->from(route('supplier-returns.index'))->post(route('supplier-returns.resolve', $return), [
            '_return_order' => (string) $return->id,
            'resolution' => '',
        ])->assertSessionHasErrors('resolution');
        $page = $this->get(route('supplier-returns.index'))->assertOk()
            ->assertSee('const failedReturnOrder = "'.$return->id.'";', false)
            ->assertSee('data-return-order-id="'.$return->id.'"', false);
        $dom = new \DOMDocument();
        @$dom->loadHTML('<?xml encoding="UTF-8">'.$page->getContent());
        $feedback = (new \DOMXPath($dom))->query('//dialog[@id="return-item-'.$item->id.'"]//*[@data-return-feedback and @role="alert"]');
        $this->assertCount(1, $feedback);
        $this->assertNotSame('', trim($feedback->item(0)->textContent));
    }

    public function test_raw_material_receipt_splits_lots_and_runs_sensory_lab_then_stock(): void
    {
        $user = $this->itUser();
        $supplier = Supplier::create(['name' => 'NCC', 'code' => 'NCC7']);
        $raw = RawMaterial::create(['sku' => 'NL400', 'name' => 'NL4', 'slug' => 'nl-400', 'unit' => 'Kg']);
        $acc = \App\Models\Accessory::create(['sku' => 'PL400', 'name' => 'PL4', 'slug' => 'pl-400', 'unit' => 'Cái']);
        $po = PurchaseOrder::create(['po_number' => 'PO-LOT-1', 'supplier_id' => $supplier->id, 'order_date' => today(), 'status' => 'delivered', 'user_id' => $user->id]);
        $rawItem = $po->items()->create(['material_type' => 'raw_material', 'material_id' => $raw->id, 'quantity' => 5, 'unit_price' => 1, 'total_price' => 5, 'unit' => 'Kg']);
        $accItem = $po->items()->create(['material_type' => 'accessory', 'material_id' => $acc->id, 'quantity' => 5, 'unit_price' => 1, 'total_price' => 5, 'unit' => 'Cái']);

        $this->actingAs($user)->withSession(['_old_input' => ['items' => [
            $rawItem->id => ['lots' => [
                0 => ['quantity' => 2],
                2 => ['quantity' => 3],
            ]],
        ]]])->get(route('material-receipts.create', $po))
            ->assertOk()
            ->assertSee('data-next-index="3"', false)
            ->assertSee("document.querySelectorAll('[data-lot-list]')", false);

        $this->actingAs($user)->post(route('material-receipts.store', $po), ['items' => [
            $rawItem->id => [
                'received_quantity' => 5,
                'returned_quantity' => 0,
                'lots' => [
                    ['quantity' => 2, 'batch_number' => 'NL400-A', 'mfg_date' => '2026-01-01', 'exp_date' => '2027-01-01'],
                    ['quantity' => 3, 'batch_number' => 'NL400-B', 'mfg_date' => '2026-02-01', 'exp_date' => '2027-02-01'],
                ],
            ],
            $accItem->id => ['received_quantity' => 5, 'returned_quantity' => 0],
        ]])->assertSessionHas('success');

        $this->assertSame(0.0, MaterialStockMovement::balance('raw_material', $raw->id));
        $this->assertSame(0.0, MaterialStockMovement::balance('accessory', $acc->id));
        $accLot = MaterialLot::where('material_type', 'accessory')->firstOrFail();
        $this->qcPassAndStock($user, $accLot, '');
        $this->assertSame(5.0, MaterialStockMovement::balance('accessory', $acc->id));
        $lots = MaterialLot::where('material_type', 'raw_material')->orderBy('id')->get();
        $this->assertCount(2, $lots);
        $this->assertSame(['pending_sensory_inspection', 'pending_sensory_inspection'], $lots->pluck('status')->all());
        $this->assertSame(['NL400-A', 'NL400-B'], $lots->pluck('batch_number')->all());
        $this->assertSame([2.0, 3.0], $lots->map(fn ($lot) => (float) $lot->quantity)->all());
        $this->assertSame(0, MaterialLot::where('status', 'temporary_stored')->count());

        $this->assertSame(0.0, MaterialStockMovement::balance('raw_material', $raw->id));
        foreach ($lots as $index => $lot) {
            $this->sensoryInspect($user, $lot);
            $this->assertSame('pending_lab_inspection', $lot->fresh()->status);
            $this->laboratoryInspect($user, $lot, 'passed', null, 'PKN-NL400-' . ($index + 1));
            $this->assertSame('qc_passed_pending_receipt', $lot->fresh()->status);
        }
        $this->actingAs($user)->get(route('warehouse.material-lots.ready'))->assertOk()->assertSee('NL400-A')->assertSee('NL400-B');
        foreach ($lots as $lot) {
            $this->actingAs($user)->post(route('material-lots.stock-receipt.post', $lot))->assertSessionHas('success');
        }
        $this->assertDatabaseHas('material_stock_movements', ['material_type' => 'raw_material', 'batch_number' => 'NL400-A']);
        $this->assertDatabaseHas('material_stock_movements', ['material_type' => 'raw_material', 'batch_number' => 'NL400-B']);
        $this->assertSame(5.0, MaterialStockMovement::balance('raw_material', $raw->id));
        $this->actingAs($user)->get(route('warehouse.material-stock'))->assertOk()->assertSee('NL400-A')->assertSee('NL400-B');
    }

    public function test_warehouse_creates_one_stock_receipt_for_selected_ready_lots_of_one_order(): void
    {
        $warehouse = User::factory()->create(['role' => 'warehouse']);
        $viewer = User::factory()->create(['role' => 'production']);
        $supplier = Supplier::create(['name' => 'NCC gộp phiếu', 'code' => 'NCC-GROUP']);
        $raw = RawMaterial::create(['sku' => 'GROUP-RAW', 'name' => 'Dược liệu gộp', 'slug' => 'group-raw', 'unit' => 'Kg']);
        $accessory = Accessory::create(['sku' => 'GROUP-ACC', 'name' => 'Phụ liệu gộp', 'slug' => 'group-acc', 'unit' => 'Cái']);
        $order = PurchaseOrder::create(['po_number' => 'PO-GROUP', 'supplier_id' => $supplier->id, 'order_date' => today(), 'status' => 'delivered', 'user_id' => $warehouse->id]);
        $otherOrder = PurchaseOrder::create(['po_number' => 'PO-OTHER', 'supplier_id' => $supplier->id, 'order_date' => today(), 'status' => 'delivered', 'user_id' => $warehouse->id]);
        $rawItem = $order->items()->create(['material_type' => 'raw_material', 'material_id' => $raw->id, 'quantity' => 5, 'unit' => 'Kg', 'unit_price' => 1, 'total_price' => 5]);
        $accessoryItem = $order->items()->create(['material_type' => 'accessory', 'material_id' => $accessory->id, 'quantity' => 2, 'unit' => 'Cái', 'unit_price' => 1, 'total_price' => 2]);
        $otherItem = $otherOrder->items()->create(['material_type' => 'raw_material', 'material_id' => $raw->id, 'quantity' => 1, 'unit' => 'Kg', 'unit_price' => 1, 'total_price' => 1]);
        $makeLot = fn ($item, $quantity, $batch, $status = 'qc_passed_pending_receipt') => MaterialLot::create([
            'purchase_order_item_id' => $item->id, 'material_type' => $item->material_type, 'material_id' => $item->material_id,
            'quantity' => $quantity, 'unit' => $item->unit, 'batch_number' => $batch, 'status' => $status,
        ]);
        $first = $makeLot($rawItem, 2, 'GROUP-A');
        $second = $makeLot($accessoryItem, 2, null);
        $later = $makeLot($rawItem, 3, 'GROUP-B');
        $unready = $makeLot($rawItem, 1, 'GROUP-WAIT', 'pending_sensory_inspection');
        $other = $makeLot($otherItem, 1, 'GROUP-OTHER');
        $route = route('material-lots.stock-receipt.selected', $order);

        $this->actingAs($warehouse)->get(route('warehouse.material-lots.ready'))
            ->assertOk()->assertSee('GROUP-A')->assertSee('Phụ liệu gộp')->assertSee('PO-GROUP');
        $this->actingAs($viewer)->get(route('warehouse.material-lots.ready'))
            ->assertOk()
            ->assertSee('GROUP-A')
            ->assertDontSee('<input type="checkbox" name="lot_ids[]"', false)
            ->assertDontSee($route, false);
        $this->actingAs($viewer)->post($route, ['lot_ids' => [$first->id]])->assertForbidden();
        $this->actingAs($warehouse)->post($route, [])->assertSessionHasErrors('lot_ids');
        $this->actingAs($warehouse)->post($route, ['lot_ids' => [$first->id, $first->id]])->assertSessionHasErrors('lot_ids.1');
        foreach ([$other, $unready] as $invalid) {
            $this->actingAs($warehouse)->post($route, ['lot_ids' => [$first->id, $invalid->id]])->assertSessionHas('error');
        }
        $this->assertSame('qc_passed_pending_receipt', $first->fresh()->status);
        $this->assertSame(0, MaterialStockMovement::where('material_lot_id', $first->id)->count());

        $this->actingAs($warehouse)->post($route, ['lot_ids' => [$first->id, $second->id]])->assertSessionHas('success');
        $first->refresh();
        $second->refresh();
        $this->assertNotNull($first->material_stock_receipt_id);
        $this->assertSame($first->material_stock_receipt_id, $second->material_stock_receipt_id);
        $this->assertSame('qc_passed_pending_receipt', $later->fresh()->status);
        $this->assertSame(2.0, MaterialStockMovement::balance('raw_material', $raw->id));
        $this->assertSame(2.0, MaterialStockMovement::balance('accessory', $accessory->id));
        foreach ([$first, $second] as $lot) {
            $this->actingAs($warehouse)->get(route('material-lots.stock-receipt', $lot))
                ->assertOk()->assertSee('GROUP-A')->assertSee('Dược liệu gộp')->assertSee('Phụ liệu gộp')
                ->assertSee($first->stockReceipt->receipt_code);
        }
        $orderPage = $this->actingAs($warehouse)->get(route('purchase-orders.show', $order))
            ->assertOk()->assertSee($first->stockReceipt->receipt_code);
        $this->assertSame(1, substr_count($orderPage->getContent(), $first->stockReceipt->receipt_code));
        $this->actingAs($warehouse)->post($route, ['lot_ids' => [$first->id, $later->id]])->assertSessionHas('error');
        $this->assertSame('qc_passed_pending_receipt', $later->fresh()->status);
        $this->actingAs($warehouse)->post($route, ['lot_ids' => [$later->id]])->assertSessionHas('success');
        $this->assertNotSame($first->material_stock_receipt_id, $later->fresh()->material_stock_receipt_id);
    }

    public function test_old_stock_receipts_are_grouped_by_order_and_day_without_changing_original_receipts(): void
    {
        $user = $this->itUser();
        $supplier = Supplier::create(['name' => 'NCC cũ', 'code' => 'NCC-OLD-GROUP']);
        $raw = RawMaterial::create(['sku' => 'OLD-GROUP', 'name' => 'Hàng cũ', 'slug' => 'old-group', 'unit' => 'Kg']);
        $order = PurchaseOrder::create(['po_number' => 'PO-OLD-GROUP', 'supplier_id' => $supplier->id, 'order_date' => today(), 'status' => 'completed', 'user_id' => $user->id]);
        $otherOrder = PurchaseOrder::create(['po_number' => 'PO-OLD-SINGLE', 'supplier_id' => $supplier->id, 'order_date' => today(), 'status' => 'completed', 'user_id' => $user->id]);
        $item = $order->items()->create(['material_type' => 'raw_material', 'material_id' => $raw->id, 'quantity' => 2, 'unit' => 'Kg', 'unit_price' => 1, 'total_price' => 2]);
        $otherItem = $otherOrder->items()->create(['material_type' => 'raw_material', 'material_id' => $raw->id, 'quantity' => 1, 'unit' => 'Kg', 'unit_price' => 1, 'total_price' => 1]);
        $makeOldLot = fn ($orderItem, $batch, $code, $date) => MaterialLot::create([
            'purchase_order_item_id' => $orderItem->id, 'material_type' => 'raw_material', 'material_id' => $raw->id,
            'quantity' => 1, 'unit' => 'Kg', 'batch_number' => $batch, 'status' => 'active',
            'stock_receipt_code' => $code, 'stock_received_by' => $user->id, 'stock_received_at' => $date,
        ]);
        $first = $makeOldLot($item, 'OLD-LOT-1', 'OLD-RECEIPT-1', '2026-01-01 10:00:00');
        $second = $makeOldLot($item, 'OLD-LOT-2', 'OLD-RECEIPT-2', '2026-01-01 15:00:00');
        $differentDay = $makeOldLot($item, 'OLD-DIFFERENT-DAY', 'OLD-RECEIPT-DAY', '2026-03-01 10:00:00');
        $noDate = $makeOldLot($item, 'OLD-NO-DATE', 'OLD-RECEIPT-NO-DATE', null);
        $single = $makeOldLot($otherItem, 'OLD-LOT-3', 'OLD-RECEIPT-3', '2026-03-01 10:00:00');
        $originalUpdatedAt = $first->updated_at->toDateTimeString();

        $migration = require database_path('legacy-migrations/2026_12_18_110100_group_legacy_material_stock_receipts.php');
        $migration->up();
        $migration->up();
        $first->refresh();
        $second->refresh();
        $this->assertNotNull($first->material_stock_receipt_id);
        $this->assertSame($first->material_stock_receipt_id, $second->material_stock_receipt_id);
        $this->assertNull($differentDay->fresh()->material_stock_receipt_id);
        $this->assertNull($noDate->fresh()->material_stock_receipt_id);
        $this->assertNull($single->fresh()->material_stock_receipt_id);
        $this->assertTrue($first->stockReceipt->is_historical_group);
        $this->assertSame('OLD-RECEIPT-1', $first->stock_receipt_code);
        $this->assertSame('2026-01-01 10:00:00', $first->stock_received_at->toDateTimeString());
        $this->assertSame($user->id, $first->stock_received_by);
        $this->assertSame($originalUpdatedAt, $first->updated_at->toDateTimeString());
        $this->actingAs($user)->get(route('material-lots.stock-receipt', $first))
            ->assertOk()->assertSee('OLD-LOT-1')->assertSee('OLD-LOT-2')
            ->assertSee('OLD-RECEIPT-1')->assertSee('OLD-RECEIPT-2')->assertSee('Bản tổng hợp')->assertDontSee('OLD-DIFFERENT-DAY');
        $this->actingAs($user)->get(route('material-lots.stock-receipt', ['materialLot' => $first, 'original' => 1]))
            ->assertOk()->assertSee('OLD-RECEIPT-1')->assertSee('OLD-LOT-1')->assertDontSee('OLD-LOT-2');
        $this->actingAs($user)->get(route('material-lots.stock-receipt', $single))
            ->assertOk()->assertSee('OLD-RECEIPT-3');
    }

    public function test_qc_rejecting_raw_material_lot_keeps_it_out_of_stock(): void
    {
        $user = $this->itUser();
        $supplier = Supplier::create(['name' => 'NCC', 'code' => 'NCC8']);
        $raw = RawMaterial::create(['sku' => 'NL500', 'name' => 'NL5', 'slug' => 'nl-500', 'unit' => 'Kg']);
        $po = PurchaseOrder::create(['po_number' => 'PO-LOT-2', 'supplier_id' => $supplier->id, 'order_date' => today(), 'status' => 'delivered', 'user_id' => $user->id]);
        $item = $po->items()->create(['material_type' => 'raw_material', 'material_id' => $raw->id, 'quantity' => 4, 'unit_price' => 1, 'total_price' => 4, 'unit' => 'Kg']);
        $this->actingAs($user)->post(route('material-receipts.store', $po), $this->receiptPayload([$item->id => ['received_quantity' => 4, 'returned_quantity' => 0]]))->assertSessionHas('success');
        $lot = MaterialLot::firstOrFail();
        $this->sensoryInspect($user, $lot, 'failed');

        $this->assertSame('pending_purchase_decision', $lot->fresh()->status);
        $this->actingAs($user)->post(route('purchase-orders.quality-issues.resolve', [$po, $lot]), ['decision' => 'close'])->assertSessionHas('success');
        $this->actingAs($user)->get(route('supplier-returns.index'))->assertOk()->assertSee('NL500');
        $this->assertSame(0.0, MaterialStockMovement::balance('raw_material', $raw->id));
        $this->assertSame(4.0, $item->fresh()->processedQuantity());
        $this->actingAs($user)->post('/qa/material-lots/'.$lot->id.'/approve')->assertNotFound();
    }

    public function test_qc_passed_dlt_can_be_stocked_without_coa_or_qa_release(): void
    {
        $warehouse = User::factory()->create(['role' => 'warehouse_manager']);
        $qc = User::factory()->create(['role' => 'qc']);
        $supplier = Supplier::create(['name' => 'NCC raw material review', 'code' => 'NCC-RAW-REVIEW']);
        $raw = RawMaterial::create(['sku' => 'RAW-REVIEW', 'name' => 'Raw review', 'slug' => 'raw-review', 'unit' => 'Kg']);
        $purchaseOrder = PurchaseOrder::create([
            'po_number' => 'PO-RAW-REVIEW',
            'supplier_id' => $supplier->id,
            'order_date' => today(),
            'status' => 'delivered',
            'user_id' => $warehouse->id,
        ]);
        $item = $purchaseOrder->items()->create([
            'material_type' => 'raw_material',
            'material_id' => $raw->id,
            'quantity' => 3,
            'unit_price' => 1,
            'total_price' => 3,
            'unit' => 'Kg',
        ]);
        $this->actingAs($warehouse)->post(route('material-receipts.store', $purchaseOrder), $this->receiptPayload([
            $item->id => ['received_quantity' => 3, 'returned_quantity' => 0],
        ]))->assertSessionHas('success');
        $lot = MaterialLot::where('material_type', 'raw_material')->sole();
        $this->assertNotNull($lot->batch_number);
        $this->assertNull($lot->coa_file);
        $this->actingAs($warehouse)->post(route('material-lots.stock-receipt.post', $lot))->assertSessionHas('error');
        $this->actingAs($qc)->post(route('material-lots.sensory-inspect', $lot), [
            'sensory_result' => 'passed', 'sensory_findings' => 'Đạt cảm quan',
        ])->assertSessionHas('success');
        $this->assertSame('pending_lab_inspection', $lot->fresh()->status);
        $this->actingAs($qc)->post(route('material-lots.lab-inspect', $lot), [
            'lab_result' => 'not_required',
        ])->assertSessionHas('success');
        $this->assertSame('qc_passed_pending_receipt', $lot->fresh()->status);
        $this->actingAs($warehouse)->post(route('material-lots.stock-receipt.post', $lot))->assertSessionHas('success');
        $this->assertSame('active', $lot->fresh()->status);
    }

    public function test_qc_lot_filters_keep_raw_material_separate_from_other_materials(): void
    {
        $user = $this->itUser();

        $this->actingAs($user)
            ->get(route('qc.material-lots.index', ['type' => 'raw_material']))
            ->assertOk()
            ->assertSee('value="raw_material"', false)
            ->assertSee('type=ingredient', false)
            ->assertSee('type=accessory', false)
            ->assertSee('type=excipient', false)
            ->assertSee('type=packaging', false);

        $this->actingAs($user)
            ->get(route('qc.material-lots.index', ['type' => 'accessory']))
            ->assertOk()
            ->assertSee('value="accessory"', false)
            ->assertSee('type=raw_material', false)
            ->assertSee('type=ingredient', false)
            ->assertSee('type=excipient', false)
            ->assertSee('type=packaging', false);
    }

    public function test_laboratory_partial_failure_routes_passed_quantity_to_stock_after_sales_decision(): void
    {
        $user = $this->itUser();
        $supplier = Supplier::create(['name' => 'NCC lab split', 'code' => 'NCC-LAB-SPLIT']);
        $raw = RawMaterial::create(['sku' => 'RAW-LAB-SPLIT', 'name' => 'Dược liệu lab split', 'slug' => 'raw-lab-split', 'unit' => 'Kg']);
        $order = PurchaseOrder::create([
            'po_number' => 'PO-LAB-SPLIT',
            'supplier_id' => $supplier->id,
            'order_date' => today(),
            'status' => 'delivered',
            'user_id' => $user->id,
        ]);
        $item = $order->items()->create([
            'material_type' => 'raw_material',
            'material_id' => $raw->id,
            'quantity' => 10,
            'unit_price' => 1,
            'total_price' => 10,
            'unit' => 'Kg',
        ]);
        $this->actingAs($user)->post(route('material-receipts.store', $order), $this->receiptPayload([
            $item->id => ['received_quantity' => 10, 'returned_quantity' => 0],
        ]))->assertSessionHas('success');
        $lot = MaterialLot::where('purchase_order_item_id', $item->id)->sole();

        $this->sensoryInspect($user, $lot);
        $this->laboratoryInspect($user, $lot, 'failed', 4, 'PKN-LAB-SPLIT');
        $this->assertSame('pending_purchase_decision', $lot->fresh()->status);
        $this->assertSame('laboratory_inspection', $lot->fresh()->qc_failure_stage);

        $this->actingAs($user)->post(route('purchase-orders.quality-issues.resolve', [$order, $lot]), ['decision' => 'replace'])
            ->assertSessionHas('success');
        $passed = MaterialLot::where('parent_lot_id', $lot->id)->sole();
        $this->assertSame('qc_passed_pending_receipt', $passed->status);
        $this->assertSame(6.0, (float) $passed->quantity);
        $this->assertDatabaseHas('material_lot_inspections', [
            'material_lot_id' => $passed->id,
            'inspection_stage' => 'laboratory_inspection',
            'result' => 'passed',
            'report_number' => 'PKN-LAB-SPLIT',
        ]);
        $this->actingAs($user)->post(route('material-lots.stock-receipt.post', $passed))->assertSessionHas('success');
        $this->assertSame(6.0, MaterialStockMovement::balance('raw_material', $raw->id));
    }

    public function test_receipt_requires_valid_split_totals_and_lot_metadata_for_dlt(): void
    {
        $user = $this->itUser();
        $supplier = Supplier::create(['name' => 'NCC receipt validation', 'code' => 'NCC-RECEIPT-VALIDATION']);
        $raw = RawMaterial::create(['sku' => 'RAW-RECEIPT-VALIDATION', 'name' => 'Dược liệu kiểm tra phiếu', 'slug' => 'raw-receipt-validation', 'unit' => 'Kg']);
        $order = PurchaseOrder::create([
            'po_number' => 'PO-RECEIPT-VALIDATION',
            'supplier_id' => $supplier->id,
            'order_date' => today(),
            'status' => 'delivered',
            'user_id' => $user->id,
        ]);
        $item = $order->items()->create([
            'material_type' => 'raw_material',
            'material_id' => $raw->id,
            'quantity' => 10,
            'unit_price' => 1,
            'total_price' => 10,
            'unit' => 'Kg',
        ]);

        $this->actingAs($user)->post(route('material-receipts.store', $order), [
            'items' => [$item->id => [
                'received_quantity' => 10,
                'returned_quantity' => 0,
                'lots' => [['quantity' => 9, 'batch_number' => 'LOT-9', 'mfg_date' => '2026-01-01', 'exp_date' => '2027-01-01']],
            ]],
        ])->assertSessionHas('error', 'Tổng số lượng các lô phải bằng số lượng DLT tiếp nhận.');
        $this->assertSame(0, MaterialReceipt::count());
        $this->assertSame(0, MaterialLot::count());
    }

    public function test_qc_can_reject_a_non_raw_material_lot_without_adding_stock(): void
    {
        $user = $this->itUser();
        $supplier = Supplier::create(['name' => 'NCC excipient', 'code' => 'NCC-EXC-QC']);
        $excipient = Excipient::create(['sku' => 'EXC-QC', 'name' => 'Tá dược QC', 'slug' => 'exc-qc', 'unit' => 'Kg']);
        $purchaseOrder = PurchaseOrder::create([
            'po_number' => 'PO-EXC-QC',
            'supplier_id' => $supplier->id,
            'order_date' => today(),
            'status' => 'delivered',
            'user_id' => $user->id,
        ]);
        $item = $purchaseOrder->items()->create([
            'material_type' => 'excipient',
            'material_id' => $excipient->id,
            'quantity' => 3,
            'unit_price' => 1,
            'total_price' => 3,
            'unit' => 'Kg',
        ]);

        $this->actingAs($user)
            ->post(route('material-receipts.store', $purchaseOrder), $this->receiptPayload([
                $item->id => ['received_quantity' => 3, 'returned_quantity' => 0],
            ]))
            ->assertSessionHas('success');

        $lot = MaterialLot::where('material_type', 'excipient')->sole();
        $this->sensoryInspect($user, $lot);
        $this->laboratoryInspect($user, $lot, 'failed', null, 'PKN-EXC-FAILED');

        $this->assertSame('pending_purchase_decision', $lot->fresh()->status);
        $this->assertSame('Không đạt kiểm nghiệm', $lot->fresh()->qc_note);
        $this->assertSame(0.0, MaterialStockMovement::balance('excipient', $excipient->id));
        $this->assertDatabaseHas('material_lot_inspections', [
            'material_lot_id' => $lot->id,
            'inspection_stage' => 'laboratory_inspection',
            'result' => 'failed',
            'report_number' => 'PKN-EXC-FAILED',
        ]);
        $this->actingAs($user)->post(route('purchase-orders.quality-issues.resolve', [$purchaseOrder, $lot]), ['decision' => 'close'])->assertSessionHas('success');
        $this->actingAs($user)->get(route('supplier-returns.index'))->assertOk()->assertSee('EXC-QC');
    }

    public function test_qc_sensory_and_optional_lab_are_separate_for_dlt(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        $user = $this->itUser();
        $raw = RawMaterial::create(['sku' => 'RAW-QA-QC', 'name' => 'Dược liệu kiểm thử', 'slug' => 'raw-qa-qc', 'unit' => 'Kg']);
        $supplier = Supplier::create(['name' => 'NCC QA QC', 'code' => 'NCC-QA-QC']);
        $purchaseOrder = PurchaseOrder::create([
            'po_number' => 'PO-QA-QC',
            'supplier_id' => $supplier->id,
            'order_date' => today(),
            'status' => 'delivered',
            'user_id' => $user->id,
        ]);
        $item = $purchaseOrder->items()->create([
            'material_type' => 'raw_material',
            'material_id' => $raw->id,
            'quantity' => 1,
            'unit_price' => 1,
            'total_price' => 1,
            'unit' => 'Kg',
        ]);
        $lot = MaterialLot::create([
            'purchase_order_item_id' => $item->id,
            'material_type' => 'raw_material',
            'material_id' => $raw->id,
            'quantity' => 1,
            'unit' => 'Kg',
            'status' => 'temporary_stored',
        ]);

        $qaDepartment = Department::firstOrCreate(['code' => 'QA'], ['name' => 'QA']);
        $qcDepartment = Department::firstOrCreate(['code' => 'QC'], ['name' => 'QC']);
        $warehouseUser = User::factory()->create(['role' => 'warehouse_manager']);
        $qaUser = User::factory()->create(['department_id' => $qaDepartment->id, 'role' => 'qa']);
        $qcUser = User::factory()->create(['department_id' => $qcDepartment->id, 'role' => 'qc']);

        $this->get('/qa/material-lots')->assertNotFound();
        $this->get('/qa/material-lots/raw-materials')->assertNotFound();
        $this->get('/warehouse/material-lots/raw-materials')->assertNotFound();
        $this->get('/qa/material-lots/'.$lot->id.'/coa')->assertNotFound();
        $this->patch('/warehouse/material-lots/'.$lot->id.'/coa')->assertNotFound();
        $this->post('/qa/material-lots/'.$lot->id.'/review-coa')->assertNotFound();
        $this->post('/qc/material-lots/'.$lot->id.'/inspection')->assertNotFound();
        $this->actingAs($qaUser)->get(route('qc.material-lots.index'))->assertOk()->assertSee('Chế độ chỉ xem');

        $this->actingAs($warehouseUser)->post(route('material-lots.move-from-temporary', $lot))->assertSessionHas('success');
        foreach ([$qaUser, $warehouseUser, User::factory()->create(['role' => 'production'])] as $viewer) {
            foreach (['raw_material', 'ingredient'] as $type) {
                $this->actingAs($viewer)->get(route('qc.material-lots.index', ['type' => $type]))
                    ->assertOk()
                    ->assertSee('Chế độ chỉ xem')
                    ->assertDontSee('data-qc-form-toggle aria-controls', false);
            }
            $this->actingAs($viewer)->post(route('material-lots.sensory-inspect', $lot), ['sensory_result' => 'passed'])->assertForbidden();
            $this->actingAs($viewer)->post(route('material-lots.lab-inspect', $lot), ['lab_result' => 'not_required'])->assertForbidden();
        }
        $this->actingAs($user)->get(route('qc.material-lots.index', ['type' => 'raw_material']))
            ->assertOk()->assertSee('Ghi nhận cảm quan');
        $this->actingAs($qcUser)->get(route('qc.material-lots.index', ['type' => 'raw_material']))
            ->assertOk()
            ->assertSee('Ghi nhận cảm quan')
            ->assertSee('material-lots-qc-sensory')
            ->assertSee("document.querySelectorAll('[data-sensory-result]')", false)
            ->assertDontSee('name="qc_test_report"', false)
            ->assertSee('name="failed_quantity"', false)
            ->assertDontSee('name="coa_file"', false);

        $this->actingAs($qcUser)->post(route('material-lots.sensory-inspect', $lot), [
            'sensory_result' => 'passed', 'qc_note' => 'Cảm quan đạt',
        ])->assertSessionHas('success');
        $this->assertSame('pending_lab_inspection', $lot->fresh()->status);
        $this->assertSame(1, $lot->fresh()->inspections()->where('inspection_stage', 'sensory_inspection')->count());
        $this->assertSame(0, $lot->fresh()->inspections()->where('inspection_stage', 'laboratory_inspection')->count());

        $this->actingAs($qcUser)->get(route('qc.material-lots.index', ['type' => 'raw_material']))
            ->assertOk()
            ->assertSee('Ghi nhận kiểm nghiệm')
            ->assertSee('material-lots-qc-lab')
            ->assertSee("document.querySelectorAll('[data-lab-result]')", false)
            ->assertSee('name="qc_test_report"', false);
        $this->actingAs($qcUser)->post(route('material-lots.lab-inspect', $lot), ['lab_result' => 'not_required'])
            ->assertSessionHas('success');
        $this->assertSame('qc_passed_pending_receipt', $lot->fresh()->status);
        $this->actingAs($warehouseUser)->post(route('material-lots.stock-receipt.post', $lot))->assertSessionHas('success');
    }

    public function test_issue_consumes_lots_in_expiry_order_and_return_is_per_lot(): void
    {
        $user = $this->itUser();
        $raw = RawMaterial::create(['sku' => 'NL500', 'name' => 'NL5', 'slug' => 'nl-500', 'unit' => 'Kg']);
        $in = fn ($lot, $qty, $exp) => MaterialStockMovement::create(['material_type' => 'raw_material', 'material_id' => $raw->id, 'movement_type' => 'RECEIVE_PURCHASE', 'direction' => 'in', 'quantity' => $qty, 'batch_number' => $lot, 'exp_date' => $exp]);
        $in('LOT-OLD', 5, '2027-01-01');
        $in('LOT-NEW', 5, '2027-12-31');
        $customer = Customer::create(['code' => 'KH5', 'name' => 'KH', 'type' => 'Retail']);
        $orderCode = 'DLT' . today()->format('ym') . '0001';
        $this->actingAs($user)->post(route('orders.store'), [
            'order_code' => $orderCode, 'customer_id' => $customer->id, 'order_type' => 'DLT',
            'sales_approver_id' => $this->salesApprover()->id,
            'order_date' => today()->toDateString(), 'delivery_date' => today()->addDay()->toDateString(), 'province_city' => 'HN',
            'items' => [['item_id' => $raw->id, 'quantity' => 7]],
        ])->assertSessionHasNoErrors();
        $order = Order::where('order_code', $orderCode)->firstOrFail();
        $this->actingAs($user)->post(route('orders.submit-sales', $order))->assertSessionHasNoErrors();
        $this->actingAs($user)->post(route('orders.approve-sales', $order));
        $this->actingAs($user)->post(route('warehouse.material-issues.issue', $order))->assertSessionHas('success');
        $this->assignAndShipRawOrder($user, $order);

        $lots = MaterialStockMovement::lotBalances('raw_material', $raw->id)->keyBy('batch');
        $this->assertCount(1, $lots);
        $this->assertSame(3.0, $lots['LOT-NEW']->balance);
        $this->assertSame(0.0, MaterialStockMovement::lotBalance('raw_material', $raw->id, 'LOT-OLD'));
        $this->actingAs($user)->get(route('warehouse.material-stock'))
            ->assertOk()
            ->assertSee('data-material-stock-detail="material-stock-detail-raw_material-' . $raw->id . '"', false)
            ->assertSee('id="material-stock-detail-dialog"', false)
            ->assertSee('dialog.showModal()', false)
            ->assertSeeInOrder(['LOT-NEW', 'LOT-OLD']);
    }

    public function test_production_issue_picks_raw_material_lots_and_returns_unused_to_same_lot(): void
    {
        $user = $this->itUser();
        $raw = RawMaterial::create(['sku' => 'NL600', 'name' => 'NL6', 'slug' => 'nl-600', 'unit' => 'Kg']);
        $neverReceived = RawMaterial::create(['sku' => 'NL601', 'name' => 'Chưa nhập', 'slug' => 'nl-601', 'unit' => 'Kg']);
        $depleted = RawMaterial::create(['sku' => 'NL602', 'name' => 'Đã hết', 'slug' => 'nl-602', 'unit' => 'Kg']);
        $acc = \App\Models\Accessory::create(['sku' => 'PL600', 'name' => 'PL6', 'slug' => 'pl-600', 'unit' => 'Cái']);
        $in = fn ($type, $id, $lot, $qty) => MaterialStockMovement::create(['material_type' => $type, 'material_id' => $id, 'movement_type' => 'RECEIVE_PURCHASE', 'direction' => 'in', 'quantity' => $qty, 'batch_number' => $lot]);
        $receipt = $in('raw_material', $raw->id, 'NCC-A', 10);
        $receipt->update(['mfg_date' => '2025-03-01', 'exp_date' => '2027-03-01', 'created_at' => '2026-03-01 10:00:00']);
        $in('raw_material', $raw->id, 'NCC-B', 3);
        $in('raw_material', $depleted->id, 'NCC-EMPTY', 2);
        MaterialStockMovement::create(['material_type' => 'raw_material', 'material_id' => $depleted->id, 'movement_type' => 'ISSUE_PRODUCTION', 'direction' => 'out', 'quantity' => 2, 'batch_number' => 'NCC-EMPTY']);
        $in('accessory', $acc->id, null, 20);
        $product = Product::create(['name' => 'TP', 'slug' => 'tp-6', 'sku' => 'TP6', 'unit' => 'kg', 'classification' => 'VT']);
        $mo = \App\Models\ProductionOrder::create(['production_code' => 'MO-NL-6', 'product_id' => $product->id, 'planned_quantity' => 5, 'unit' => 'kg', 'yield_rate' => 1, 'status' => 'released']);
        $this->actingAs($user)->post(route('production-orders.assign-batch-number', $mo), [
            'batch_number' => 'LOT-MO-NL-6',
        ])->assertSessionHas('success');

        $this->actingAs($user)->get(route('warehouse.production-issues.show', $mo))
            ->assertOk()
            ->assertSee('Tìm dược liệu theo tên hoặc mã')
            ->assertSee('NCC-A')->assertSee('NCC-B')->assertSee('PL6')
            ->assertSee('Chưa nhập · NL601 · Chưa có tồn kho')
            ->assertSee('Đã hết · NL602 · Chưa có tồn kho')
            ->assertDontSee('data-raw-group="'.$neverReceived->id.'"', false)
            ->assertDontSee('data-raw-group="'.$depleted->id.'"', false)
            ->assertSee('01/03/2025')->assertSee('01/03/2027')->assertSee('01/03/2026')
            ->assertSee('Nhập kho đầu tiên')
            ->assertSee('material_lots[raw_'.$raw->id.'_'.hash('sha256', 'NCC-A').'][quantity]', false);

        $this->actingAs($user)->post(route('production-orders.issue-materials', $mo), ['material_lots' => [
            ['type' => 'raw_material', 'id' => $depleted->id, 'batch' => 'NCC-EMPTY', 'quantity' => 1],
        ]])->assertSessionHas('error');
        $this->assertSame(0.0, MaterialStockMovement::lotBalance('raw_material', $depleted->id, 'NCC-EMPTY'));

        $this->actingAs($user)->post(route('production-orders.issue-materials', $mo), ['material_lots' => [
            ['type' => 'raw_material', 'id' => $raw->id, 'batch' => 'NCC-A', 'quantity' => 11],
        ]])->assertSessionHas('error');
        $this->assertSame(10.0, MaterialStockMovement::lotBalance('raw_material', $raw->id, 'NCC-A'));
        $this->assertSame(0, $mo->stockIssues()->count());

        $this->actingAs($user)->post(route('production-orders.issue-materials', $mo), ['material_lots' => [
            ['type' => 'raw_material', 'id' => $raw->id, 'batch' => 'NCC-A', 'quantity' => 6],
            ['type' => 'raw_material', 'id' => $raw->id, 'batch' => 'NCC-B', 'quantity' => 1],
            ['type' => 'accessory', 'id' => $acc->id, 'batch' => '', 'quantity' => 4],
        ]])->assertSessionHas('success');
        $this->assertSame(4.0, MaterialStockMovement::lotBalance('raw_material', $raw->id, 'NCC-A'));
        $this->assertSame(2.0, MaterialStockMovement::lotBalance('raw_material', $raw->id, 'NCC-B'));
        $this->assertSame(16.0, MaterialStockMovement::lotBalance('accessory', $acc->id, ''));
        $this->assertSame('materials_issued', $mo->fresh()->status);
        $firstIssue = $mo->stockIssues()->with('items')->sole();
        $this->assertCount(3, $firstIssue->items);
        $this->actingAs($user)->get(route('warehouse.stock-issues.print', $firstIssue))
            ->assertOk()->assertSee('MO-NL-6')->assertSee('NCC-A')->assertSee('6,00')->assertSee('PL600');
        $firstIssuedAt = $mo->fresh()->materials_issued_at->toDateTimeString();
        $this->actingAs($user)->get(route('warehouse.production-issues.show', $mo))
            ->assertOk()->assertSee('Xuất bổ sung và trừ kho')->assertSee('Chỉ nhập lượng xuất thêm');
        $this->travel(1)->minutes();
        $this->actingAs($user)->post(route('production-orders.issue-materials', $mo), ['material_lots' => [
            ['type' => 'raw_material', 'id' => $raw->id, 'batch' => 'NCC-A', 'quantity' => 1],
        ]])->assertSessionHas('success', 'Đã xuất bổ sung nguyên liệu theo lô và trừ kho.');
        $this->assertSame(2, $mo->stockIssues()->count());
        $secondIssue = $mo->stockIssues()->with('items')->latest('id')->firstOrFail();
        $this->assertCount(1, $secondIssue->items);
        $this->assertEquals(1, $secondIssue->items->first()->quantity);
        $this->assertNotSame($firstIssue->document_number, $secondIssue->document_number);
        $this->assertSame($firstIssuedAt, $mo->fresh()->materials_issued_at->toDateTimeString());
        $this->assertSame(3.0, MaterialStockMovement::lotBalance('raw_material', $raw->id, 'NCC-A'));
        $this->assertEquals(8, $mo->materials()->where('material_type', 'raw_material')->firstOrFail()->issued_quantity);
        $this->assertDatabaseHas('material_stock_movements', [
            'material_type' => 'raw_material',
            'material_id' => $raw->id,
            'movement_type' => 'ISSUE_PRODUCTION',
            'note' => 'Xuất bổ sung sản xuất theo lệnh '.$mo->id,
        ]);
        $this->travelBack();

        $lot = \App\Models\ProductionMaterialLot::whereHas('material', fn ($q) => $q->where('material_type', 'raw_material'))->where('batch_number', 'NCC-A')->orderBy('id')->firstOrFail();
        $this->actingAs($user)->post(route('production-orders.start-production', $mo))->assertSessionHas('success');
        $snapshotIds = \App\Models\ProductionMaterialLot::whereHas('material', fn ($q) => $q->where('production_order_id', $mo->id))->pluck('id')->all();
        $this->actingAs($user)->get(route('warehouse.production-issues.show', $mo))
            ->assertOk()->assertSee('Xuất bổ sung và trừ kho');
        $this->actingAs($user)->get(route('warehouse.production-issues'))
            ->assertOk()->assertSee('Xuất bổ sung');
        $this->actingAs($user)->post(route('production-orders.issue-materials', $mo), ['material_lots' => [
            ['type' => 'raw_material', 'id' => $raw->id, 'batch' => 'NCC-B', 'quantity' => 1],
        ]])->assertSessionHas('success', 'Đã xuất bổ sung nguyên liệu theo lô và trừ kho.');
        $this->assertSame('production_started', $mo->fresh()->status);
        $this->assertSame($firstIssuedAt, $mo->fresh()->materials_issued_at->toDateTimeString());
        $this->assertSame(1.0, MaterialStockMovement::lotBalance('raw_material', $raw->id, 'NCC-B'));
        $this->actingAs($user)->post(route('production-orders.report-output', $mo), [
            'actual_quantity' => 5, 'issued_lot_snapshot_present' => 1, 'issued_lot_ids' => $snapshotIds,
            'reported_returned_materials' => [$lot->id => 2],
        ])->assertSessionHas('error', 'Nguyên liệu đã thay đổi do Kho xuất bổ sung. Vui lòng kiểm tra lại các lô và lượng dự kiến trả trước khi báo sản lượng.');
        $this->assertSame('production_started', $mo->fresh()->status);
        $this->actingAs($user)->post(route('production-orders.report-output', $mo), [
            'actual_quantity' => 5, 'issued_lot_snapshot_present' => 1,
            'issued_lot_ids' => \App\Models\ProductionMaterialLot::whereHas('material', fn ($q) => $q->where('production_order_id', $mo->id))->pluck('id')->all(),
            'reported_returned_materials' => [$lot->id => 2],
        ])->assertSessionHas('success');
        $this->actingAs($user)->post(route('production-orders.issue-materials', $mo), ['material_lots' => [
            ['type' => 'raw_material', 'id' => $raw->id, 'batch' => 'NCC-B', 'quantity' => 1],
        ]])->assertSessionHas('error');
        $this->assertSame(1.0, MaterialStockMovement::lotBalance('raw_material', $raw->id, 'NCC-B'));
        $this->actingAs($user)->post(route('production-orders.confirm-completion', $mo), [
            'returned_materials' => [$lot->id => 2],
        ])->assertSessionHasNoErrors();
        $this->assertSame(5.0, MaterialStockMovement::lotBalance('raw_material', $raw->id, 'NCC-A'));
    }

    public function test_production_issue_can_search_catalog_when_no_raw_material_has_stock(): void
    {
        $user = $this->itUser();
        $raw = RawMaterial::create(['sku' => 'NL603', 'name' => 'Chưa có tồn', 'slug' => 'nl-603', 'unit' => 'Kg']);
        $product = Product::create(['name' => 'TP', 'slug' => 'tp-603', 'sku' => 'TP603', 'unit' => 'kg', 'classification' => 'VT']);
        $mo = \App\Models\ProductionOrder::create(['production_code' => 'MO-NL-603', 'product_id' => $product->id, 'planned_quantity' => 5, 'unit' => 'kg', 'yield_rate' => 1, 'status' => 'released']);
        $this->actingAs($user)->post(route('production-orders.assign-batch-number', $mo), ['batch_number' => 'LOT-MO-NL-603'])->assertSessionHas('success');

        $this->get(route('warehouse.production-issues.show', $mo))
            ->assertOk()
            ->assertSee('Tìm dược liệu theo tên hoặc mã')
            ->assertSee('Chưa có tồn · NL603 · Chưa có tồn kho')
            ->assertDontSee('data-raw-group="'.$raw->id.'"', false);
    }

    public function test_sales_issue_uses_manually_chosen_lots_and_supplier_return_targets_rejected_accessory_lot(): void
    {
        $user = $this->itUser();
        $raw = RawMaterial::create(['sku' => 'NL700', 'name' => 'NL7', 'slug' => 'nl-700', 'unit' => 'Kg']);
        foreach (['LOT-X' => '2027-01-01', 'LOT-Y' => '2027-12-31'] as $lot => $exp) {
            MaterialStockMovement::create(['material_type' => 'raw_material', 'material_id' => $raw->id, 'movement_type' => 'RECEIVE_PURCHASE', 'direction' => 'in', 'quantity' => 5, 'batch_number' => $lot, 'exp_date' => $exp]);
        }
        $customer = Customer::create(['code' => 'KH7', 'name' => 'KH', 'type' => 'Retail']);
        $orderCode = 'DLT' . today()->format('ym') . '0001';
        $this->actingAs($user)->post(route('orders.store'), [
            'order_code' => $orderCode, 'customer_id' => $customer->id, 'order_type' => 'DLT',
            'sales_approver_id' => $this->salesApprover()->id,
            'order_date' => today()->toDateString(), 'delivery_date' => today()->addDay()->toDateString(), 'province_city' => 'HN',
            'items' => [['item_id' => $raw->id, 'quantity' => 4]],
        ])->assertSessionHasNoErrors();
        $order = Order::where('order_code', $orderCode)->firstOrFail();
        $this->actingAs($user)->post(route('orders.submit-sales', $order))->assertSessionHasNoErrors();
        $this->actingAs($user)->post(route('orders.approve-sales', $order));
        $itemId = $order->items()->firstOrFail()->id;

        $this->actingAs($user)->post(route('warehouse.material-issues.issue', $order), ['lots' => [$itemId => [['batch' => 'LOT-Y', 'quantity' => 3]]]])->assertSessionHas('error');
        $this->actingAs($user)->post(route('warehouse.material-issues.issue', $order), ['lots' => [$itemId => [['batch' => 'LOT-Y', 'quantity' => 4]]]])->assertSessionHas('success');
        $this->assignAndShipRawOrder($user, $order);
        $issue = $order->stockIssues()->with('items')->sole();
        $this->assertEquals(4, $issue->items->sole()->quantity);
        $this->actingAs($user)->get(route('warehouse.stock-issues.print', $issue))
            ->assertOk()->assertSee('LOT-Y')->assertSee('NL700')->assertSee('4,00');
        $this->assertSame(5.0, MaterialStockMovement::lotBalance('raw_material', $raw->id, 'LOT-X'));
        $this->assertSame(1.0, MaterialStockMovement::lotBalance('raw_material', $raw->id, 'LOT-Y'));

        $supplier = Supplier::create(['name' => 'NCC', 'code' => 'NCC6']);
        $acc = \App\Models\Accessory::create(['sku' => 'PL700', 'name' => 'PL7', 'slug' => 'pl-700', 'unit' => 'Cái']);
        $po = PurchaseOrder::create(['po_number' => 'PO-ACC-7', 'supplier_id' => $supplier->id, 'order_date' => today(), 'status' => 'delivered', 'user_id' => $user->id]);
        $item = $po->items()->create(['material_type' => 'accessory', 'material_id' => $acc->id, 'quantity' => 10, 'unit_price' => 1, 'total_price' => 10, 'unit' => 'Cái']);
        $this->actingAs($user)->post(route('material-receipts.store', $po), $this->receiptPayload([$item->id => ['received_quantity' => 10, 'returned_quantity' => 0]]))->assertSessionHas('success');
        $this->qcPassAndStock($user, MaterialLot::where('material_type', 'accessory')->firstOrFail(), '');
        $this->assertDatabaseHas('material_stock_movements', ['material_type' => 'accessory', 'material_id' => $acc->id, 'batch_number' => null]);
        $rejectedLot = MaterialLot::create([
            'purchase_order_item_id' => $item->id,
            'material_type' => 'accessory',
            'material_id' => $acc->id,
            'batch_number' => 'PL-REJECTED',
            'quantity' => 3,
            'unit' => 'Cái',
            'status' => 'rejected',
            'qc_note' => 'x',
        ]);
        $payload = ['material_lot_id' => $rejectedLot->id, 'qc_test_report' => 'PKN', 'qc_date' => today()->toDateString(), 'reason' => 'x'];
        $this->actingAs($user)->post(route('supplier-returns.store', $item), $payload + ['quantity' => 3])->assertSessionHas('success');
        $this->assertSame(10.0, MaterialStockMovement::balance('accessory', $acc->id));
    }

    public function test_sales_issue_rolls_back_when_repeated_material_lines_exceed_stock(): void
    {
        $user = $this->itUser();
        $raw = RawMaterial::create(['sku' => 'DLT-SHORT', 'name' => 'Thiếu tồn', 'slug' => 'dlt-short', 'unit' => 'Kg']);
        MaterialStockMovement::create([
            'material_type' => 'raw_material', 'material_id' => $raw->id, 'movement_type' => 'RECEIVE_PURCHASE',
            'direction' => 'in', 'quantity' => 10, 'batch_number' => 'SHORT-LOT', 'exp_date' => today()->addDay(),
        ]);
        $customer = Customer::create(['code' => 'DLT-SHORT-CUST', 'name' => 'Khách', 'type' => 'Retail']);
        $order = Order::create([
            'order_code' => 'DLT-SHORT-ORDER', 'customer_id' => $customer->id, 'order_type' => 'DLT',
            'order_date' => today(), 'delivery_date' => today(), 'province_city' => 'HN', 'status' => 'pending_material_issue',
        ]);
        $order->items()->createMany([
            ['raw_material_id' => $raw->id, 'quantity' => 6],
            ['raw_material_id' => $raw->id, 'quantity' => 6],
        ]);

        $this->actingAs($user)->get(route('warehouse.material-issues'))->assertOk()
            ->assertSee('Tồn có thể xuất')->assertSee('disabled');
        $this->actingAs($user)->post(route('warehouse.material-issues.issue', $order))->assertSessionHas('error');
        $this->assertSame('pending_material_issue', $order->fresh()->status);
        $this->assertSame(10.0, MaterialStockMovement::balance('raw_material', $raw->id));
        $this->assertSame(0, MaterialStockMovement::where('movement_type', 'ISSUE_SALE')->count());
        $this->assertSame(0.0, (float) $order->items()->sum('actual_quantity'));

        MaterialStockMovement::create([
            'material_type' => 'raw_material', 'material_id' => $raw->id, 'movement_type' => 'RECEIVE_PURCHASE',
            'direction' => 'in', 'quantity' => 2, 'batch_number' => 'SHORT-LOT', 'exp_date' => today()->addDay(),
        ]);
        $this->actingAs($user)->post(route('warehouse.material-issues.issue', $order))->assertSessionHas('success');
        $this->assertSame(12.0, MaterialStockMovement::balance('raw_material', $raw->id));
        $this->assignAndShipRawOrder($user, $order);
        $this->assertSame('completed', $order->fresh()->status);
        $this->assertSame(12.0, (float) $order->items()->sum('actual_quantity'));
        $this->assertSame(0.0, MaterialStockMovement::balance('raw_material', $raw->id));
    }

    public function test_sales_issue_rejects_expired_lots_and_requires_exact_selected_quantity(): void
    {
        $user = $this->itUser();
        $raw = RawMaterial::create(['sku' => 'DLT-EXP', 'name' => 'Có hạn dùng', 'slug' => 'dlt-exp', 'unit' => 'Kg']);
        foreach (['EXPIRED-LOT' => today()->subDay(), 'TODAY-LOT' => today()] as $lot => $expiry) {
            MaterialStockMovement::create([
                'material_type' => 'raw_material', 'material_id' => $raw->id, 'movement_type' => 'RECEIVE_PURCHASE',
                'direction' => 'in', 'quantity' => 5, 'batch_number' => $lot, 'exp_date' => $expiry,
            ]);
        }
        $customer = Customer::create(['code' => 'DLT-EXP-CUST', 'name' => 'Khách', 'type' => 'Retail']);
        $order = Order::create([
            'order_code' => 'DLT-EXP-ORDER', 'customer_id' => $customer->id, 'order_type' => 'DLT',
            'order_date' => today(), 'delivery_date' => today(), 'province_city' => 'HN', 'status' => 'pending_material_issue',
        ]);
        $item = $order->items()->create(['raw_material_id' => $raw->id, 'quantity' => 1]);

        $this->actingAs($user)->get(route('warehouse.material-issues'))->assertOk()
            ->assertSee('TODAY-LOT')->assertDontSee('EXPIRED-LOT');
        $item->update(['quantity' => 6]);
        $this->actingAs($user)->post(route('warehouse.material-issues.issue', $order))->assertSessionHas('error');
        $this->actingAs($user)->post(route('warehouse.material-issues.issue', $order), [
            'lots' => [$item->id => [
                ['batch' => 'TODAY-LOT', 'quantity' => 3],
                ['batch' => 'TODAY-LOT', 'quantity' => 3],
            ]],
        ])->assertSessionHas('error');
        $item->update(['quantity' => 1]);
        foreach ([['EXPIRED-LOT', 1], ['TODAY-LOT', 0.9999]] as [$batch, $quantity]) {
            $this->actingAs($user)->post(route('warehouse.material-issues.issue', $order), [
                'lots' => [$item->id => [['batch' => $batch, 'quantity' => $quantity]]],
            ])->assertSessionHas('error');
        }
        $this->assertSame(0, MaterialStockMovement::where('movement_type', 'ISSUE_SALE')->count());
        $this->actingAs($user)->post(route('warehouse.material-issues.issue', $order))
            ->assertSessionHas('success');
        $this->assignAndShipRawOrder($user, $order);
        $this->assertSame('completed', $order->fresh()->status);
        $this->assertSame(5.0, MaterialStockMovement::lotBalance('raw_material', $raw->id, 'EXPIRED-LOT'));
        $this->assertSame(4.0, MaterialStockMovement::lotBalance('raw_material', $raw->id, 'TODAY-LOT'));
    }

    public function test_raw_material_export_requires_production_packaging_before_shipping(): void
    {
        $warehouse = $this->itUser();
        $planning = User::factory()->create(['role' => 'planning']);
        $raw = RawMaterial::create(['sku' => 'DLT-RECHECK', 'name' => 'Dược liệu', 'slug' => 'dlt-recheck', 'unit' => 'Kg']);
        MaterialStockMovement::create([
            'material_type' => 'raw_material', 'material_id' => $raw->id, 'movement_type' => 'RECEIVE_PURCHASE',
            'direction' => 'in', 'quantity' => 5, 'batch_number' => 'LOT-A', 'exp_date' => today()->addDay(),
        ]);
        $customer = Customer::create(['code' => 'DLT-RECHECK', 'name' => 'Khách', 'type' => 'Retail']);
        $order = Order::create([
            'order_code' => 'DLT-RECHECK', 'customer_id' => $customer->id, 'order_type' => 'DLT',
            'order_date' => today(), 'delivery_date' => today(), 'province_city' => 'HN', 'status' => 'pending_material_issue',
        ]);
        $item = $order->items()->create(['raw_material_id' => $raw->id, 'quantity' => 5]);
        $this->actingAs($warehouse)->post(route('warehouse.material-issues.issue', $order))->assertSessionHas('success');
        $this->assertSame(5.0, MaterialStockMovement::balance('raw_material', $raw->id));
        $this->actingAs($planning)->post(route('delivery-planning.assign', $order), [
            'vehicle_plate' => '29C-12345', 'driver_name' => 'Tài xế', 'scheduled_date' => today()->toDateString(),
        ])->assertSessionHas('error');
        $this->actingAs($warehouse)->post(route('production.sales-orders.packing.confirm', $order), ['items' => [$item->id => 5]])->assertSessionHas('success');
        $this->assertNotNull($order->fresh()->production_packaged_at);
        $this->assertNull($order->fresh()->warehouse_packed_at);
        $this->actingAs($planning)->post(route('delivery-planning.assign', $order), [
            'vehicle_plate' => '29C-12345', 'driver_name' => 'Tài xế', 'scheduled_date' => today()->toDateString(),
        ])->assertSessionHas('success');
        MaterialStockMovement::create([
            'material_type' => 'raw_material', 'material_id' => $raw->id, 'movement_type' => 'ISSUE_PRODUCTION',
            'direction' => 'out', 'quantity' => 1, 'batch_number' => 'LOT-A',
        ]);
        $this->actingAs($warehouse)->post(route('warehouse.sales-orders.ship', $order))->assertSessionHas('error');
        $this->assertSame(0, MaterialStockMovement::where('movement_type', 'ISSUE_SALE')->count());
        $this->assertSame(4.0, MaterialStockMovement::balance('raw_material', $raw->id));
        $this->assertNull($order->deliveryAssignments()->sole()->shipped_at);
        $this->actingAs($warehouse)->post(route('warehouse.material-issues.reopen-packing', $order))->assertSessionHas('error');
        MaterialStockMovement::create([
            'material_type' => 'raw_material', 'material_id' => $raw->id, 'movement_type' => 'RECEIVE_PURCHASE',
            'direction' => 'in', 'quantity' => 1, 'batch_number' => 'LOT-A',
        ]);
        $this->actingAs($warehouse)->post(route('warehouse.sales-orders.ship', $order))->assertSessionHas('success');
        $this->assertSame('completed', $order->fresh()->status);
        $this->assertSame(5.0, (float) $item->fresh()->actual_quantity);
    }

    public function test_standalone_dlt_can_ship_selected_lines_and_quantities_across_trips(): void
    {
        $warehouse = $this->itUser();
        $planning = User::factory()->create(['role' => 'planning']);
        $customer = Customer::create(['code' => 'DLT-PARTIAL', 'name' => 'DLT Partial', 'type' => 'Retail']);
        $firstRaw = RawMaterial::create(['sku' => 'DLT-PARTIAL-A', 'name' => 'DLT A', 'slug' => 'dlt-partial-a', 'unit' => 'Kg']);
        $secondRaw = RawMaterial::create(['sku' => 'DLT-PARTIAL-B', 'name' => 'DLT B', 'slug' => 'dlt-partial-b', 'unit' => 'Kg']);
        foreach ([[$firstRaw, 'LOT-A', 4], [$secondRaw, 'LOT-B', 6]] as [$raw, $batch, $quantity]) {
            MaterialStockMovement::create([
                'material_type' => 'raw_material', 'material_id' => $raw->id, 'movement_type' => 'RECEIVE_PURCHASE',
                'direction' => 'in', 'quantity' => $quantity, 'batch_number' => $batch, 'exp_date' => today()->addYear(),
            ]);
        }
        $order = Order::create([
            'order_code' => 'DLT-PARTIAL-ORDER', 'customer_id' => $customer->id, 'order_type' => 'DLT',
            'order_date' => today(), 'delivery_date' => today(), 'province_city' => 'HN', 'status' => 'pending_material_issue',
        ]);
        $first = $order->items()->create(['raw_material_id' => $firstRaw->id, 'quantity' => 4]);
        $second = $order->items()->create(['raw_material_id' => $secondRaw->id, 'quantity' => 6]);

        $this->actingAs($warehouse)->post(route('warehouse.material-issues.issue', $order))->assertSessionHas('success');
        $this->post(route('production.sales-orders.packing.confirm', $order), [
            'items' => [$first->id => 2, $second->id => 0],
        ])->assertSessionHas('success');
        $this->actingAs($planning)->post(route('delivery-planning.assign', $order), [
            'vehicle_plate' => '29C-22221', 'driver_name' => 'Driver', 'scheduled_date' => today()->toDateString(),
        ])->assertSessionHas('success');
        $this->actingAs($warehouse)->post(route('warehouse.sales-orders.ship', $order))->assertSessionHas('success');
        $this->assertSame('ready_to_ship', $order->fresh()->status);
        $this->assertSame(2.0, (float) $first->fresh()->actual_quantity);
        $this->assertSame(0.0, (float) $second->fresh()->actual_quantity);
        $this->assertSame(2.0, MaterialStockMovement::lotBalance('raw_material', $firstRaw->id, 'LOT-A'));
        $this->assertSame(6.0, MaterialStockMovement::lotBalance('raw_material', $secondRaw->id, 'LOT-B'));

        $this->post(route('production.sales-orders.packing.confirm', $order), [
            'items' => [$first->id => 2, $second->id => 6],
        ])->assertSessionHas('success');
        $this->actingAs($planning)->post(route('delivery-planning.assign', $order), [
            'vehicle_plate' => '29C-22222', 'driver_name' => 'Driver', 'scheduled_date' => today()->toDateString(),
        ])->assertSessionHas('success');
        $this->actingAs($warehouse)->post(route('warehouse.sales-orders.ship', $order))->assertSessionHas('success');
        $this->assertSame('completed', $order->fresh()->status);
        $this->assertSame(4.0, (float) $first->fresh()->actual_quantity);
        $this->assertSame(6.0, (float) $second->fresh()->actual_quantity);
        $this->assertSame(3, MaterialStockMovement::where('movement_type', 'ISSUE_SALE')->count());
    }

    public function test_warehouse_production_issue_list_loads(): void
    {
        $this->actingAs($this->itUser())->get(route('warehouse.production-issues'))->assertOk()->assertSee('Xuất và xác nhận nguyên liệu');
    }}
