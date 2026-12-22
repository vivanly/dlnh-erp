<?php

namespace Tests\Feature;

use App\Models\MaterialLot;
use App\Models\MaterialLotInspection;
use App\Models\MaterialReceipt;
use App\Models\MaterialStockReceipt;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\ViewErrorBag;
use Tests\TestCase;

class MaterialLotViewTest extends TestCase
{
    public function test_warehouse_view_groups_lots_with_the_same_receipt_without_affecting_qc_view(): void
    {
        $user = User::factory()->make(['role' => 'it']);
        $user->setRelation('department', null);
        $this->actingAs($user);

        $request = Request::create('/qc/material-lots?menu=warehouse');
        $request->setLaravelSession($this->app['session.store']);
        $this->app->instance('request', $request);
        $receipt = new MaterialStockReceipt(['id' => 7, 'receipt_code' => 'NK-07']);
        $makeLot = function (int $id) use ($receipt): MaterialLot {
            $lot = new class extends MaterialLot
            {
                public function getCatalogItemAttribute()
                {
                    return (object) ['name' => 'Vật tư '.$this->id, 'sku' => 'SKU-'.$this->id];
                }
            };
            $lot->forceFill([
                'id' => $id, 'material_type' => 'raw_material', 'status' => 'active',
                'quantity' => 1, 'unit' => 'Kg', 'batch_number' => 'LOT-'.$id,
                'material_stock_receipt_id' => 7,
            ]);
            $lot->setRelation('stockReceipt', $receipt);
            $lot->setRelation('purchaseOrderItem', null);
            $lot->setRelation('materialReceipt', null);
            $lot->setRelation('inspections', collect());

            return $lot;
        };
        $first = $makeLot(1);
        $second = $makeLot(2);
        $viewData = [
            'lots' => new LengthAwarePaginator(collect([collect([$first, $second])]), 1, 30),
            'type' => 'raw_material', 'typeLabel' => 'Dược liệu thô',
            'stage' => 'qc', 'canQc' => true, 'errors' => new ViewErrorBag,
        ];
        $html = view('material-lots.index', $viewData)->render();
        $this->assertStringContainsString('Cách xem:', $html);
        $this->assertStringContainsString('2 lô trong phiếu này', $html);
        $this->assertStringContainsString('aria-controls="lot-group-row-1 lot-group-row-2"', $html);
        $this->assertStringContainsString('Mở chi tiết 2 lô', $html);
        $this->assertStringContainsString('LOT-1', $html);
        $this->assertStringContainsString('LOT-2', $html);
        $this->assertSame(1, substr_count($html, 'Xem phiếu nhập kho: NK-07'));

        $request = Request::create('/qc/material-lots');
        $request->setLaravelSession($this->app['session.store']);
        $this->app->instance('request', $request);
        $viewData['lots'] = new LengthAwarePaginator(collect([$first, $second]), 2, 30);
        $html = view('material-lots.index', $viewData)->render();
        $this->assertStringNotContainsString('2 lô trong phiếu này', $html);
        $this->assertStringContainsString('LOT-1', $html);
        $this->assertStringContainsString('LOT-2', $html);
    }

    public function test_stock_receipt_shows_each_lot_and_its_traceability_details(): void
    {
        $user = User::factory()->make(['id' => 1, 'role' => 'it', 'name' => 'Nhân viên kho']);
        $user->setRelation('department', null);
        $this->actingAs($user);

        $supplier = new Supplier(['name' => 'Nhà cung cấp A', 'address' => 'Hà Nội']);
        $order = new PurchaseOrder(['po_number' => 'PO-01']);
        $order->setRelation('supplier', $supplier);
        $item = new PurchaseOrderItem();
        $item->setRelation('purchaseOrder', $order);
        $receipt = new MaterialReceipt(['id' => 3, 'receipt_code' => 'TN-01']);
        $receipt->setRelation('receiver', $user);
        $inspection = new MaterialLotInspection([
            'id' => 7, 'inspection_stage' => 'laboratory_inspection', 'result' => 'passed',
            'report_number' => 'QC-01', 'report_date' => '2026-12-01', 'report_file' => 'report.pdf',
        ]);

        $makeLot = function (int $id, string $type) use ($item, $receipt, $inspection, $user): MaterialLot {
            $lot = new class extends MaterialLot
            {
                public function getCatalogItemAttribute()
                {
                    return $this->material_type === 'raw_material'
                        ? (object) ['sku' => 'DL-01', 'name' => 'Dược liệu A']
                        : (object) ['sku' => 'PL-01', 'name' => 'Phụ liệu B'];
                }
            };
            $lot->forceFill([
                'id' => $id, 'material_type' => $type, 'quantity' => 2.5,
                'unit' => $type === 'raw_material' ? 'Kg' : 'Cái',
                'batch_number' => $type === 'raw_material' ? 'LO-01' : null,
                'mfg_date' => '2026-01-01', 'exp_date' => '2027-01-01',
                'stock_receipt_code' => 'OLD-'.$id, 'stock_received_at' => '2026-12-02 10:30:00',
                'qc_at' => '2026-12-01 09:00:00',
            ]);
            $lot->setRelation('purchaseOrderItem', $item);
            $lot->setRelation('materialReceipt', $receipt);
            $lot->setRelation('inspections', collect([$inspection]));
            $lot->setRelation('qcBy', $user);
            $lot->setRelation('stockReceiver', $user);

            return $lot;
        };
        $first = $makeLot(1, 'raw_material');
        $second = $makeLot(2, 'accessory');
        $lots = collect([$first, $second])->concat(
            collect(range(3, 30))->map(fn (int $id) => $makeLot($id, $id % 2 ? 'raw_material' : 'accessory'))
        );

        $html = view('material-lots.stock-receipt', [
            'lots' => $lots, 'receiptCode' => 'NK-01',
            'historicalGroup' => true, 'errors' => new ViewErrorBag,
        ])->render();

        foreach (['NK-01', 'PO-01', 'Nhà cung cấp A', 'Hà Nội', 'DL-01', 'Dược liệu A',
            'PL-01', 'Phụ liệu B', 'LO-01', '01/01/2027', '2,5000', 'Cái',
            'QC-01', 'Nhân viên kho', 'TN-01', 'Bản tổng hợp', 'FIFO', 'OLD-1', 'OLD-2'] as $value) {
            $this->assertStringContainsString($value, $html);
        }
        $this->assertStringContainsString(route('material-lots.inspection-report', $inspection), $html);
        $this->assertStringContainsString(route('material-receipts.show', $receipt), $html);
        $this->assertStringContainsString(e(route('material-lots.stock-receipt', ['materialLot' => $first, 'original' => 1])), $html);
        $dom = new \DOMDocument;
        @$dom->loadHTML('<?xml encoding="UTF-8">'.$html);
        $xpath = new \DOMXPath($dom);
        $this->assertSame(1, $xpath->query('//input[@id="stock-receipt-print-trace" and not(@checked)]')->length);
        $this->assertSame(1, $xpath->query('//button[@aria-controls="stock-receipt-trace-content" and @aria-expanded="false"]')->length);
        $this->assertSame(30, $xpath->query('//section[@aria-labelledby="receipt-items-title"]//tbody/tr')->length);
        $traceRows = $xpath->query('//section[@aria-labelledby="receipt-trace-title"]//tbody/tr');
        $this->assertSame(30, $traceRows->length);
        foreach ($traceRows as $index => $row) {
            $this->assertStringContainsString('OLD-'.($index + 1), $row->textContent);
            $this->assertStringContainsString('TN-01', $row->textContent);
            $this->assertStringContainsString('QC-01', $row->textContent);
        }

        $order->setRelation('supplier', null);
        $html = view('material-lots.stock-receipt', [
            'lots' => collect([$first]), 'receiptCode' => 'OLD-1',
            'historicalGroup' => false, 'errors' => new ViewErrorBag,
        ])->render();
        $this->assertStringNotContainsString('Bản tổng hợp', $html);
        $this->assertStringNotContainsString('Phụ liệu B', $html);
    }

    public function test_warehouse_and_quality_views_compile_to_valid_php(): void
    {
        foreach ([
            'views/material-lots/index.blade.php',
            'views/material-lots/ready-for-receipt.blade.php',
            'views/material-lots/stock-receipt.blade.php',
            'views/material-receipts/create.blade.php',
            'views/material-receipts/show.blade.php',
            'views/material-lots/temporary-storage.blade.php',
            'views/warehouse/purchase-orders.blade.php',
            'views/warehouse/supplier-returns.blade.php',
            'views/warehouse/partials/supplier-return-order.blade.php',
            'views/warehouse/customer-returns.blade.php',
            'views/layouts/app.blade.php',
            'views/layouts/partials/sidebar-links.blade.php',
        ] as $path) {
            $compiled = Blade::compileString(file_get_contents(resource_path($path)));

            $this->assertNotEmpty(token_get_all($compiled, TOKEN_PARSE), $path);
        }
    }

    public function test_qc_forms_reopen_only_the_lot_with_validation_input(): void
    {
        $request = Request::create('/qc/material-lots?inline-form=1');
        $request->setLaravelSession($this->app['session.store']);
        $this->app->instance('request', $request);

        $makeLot = function (int $id, string $status): MaterialLot {
            $lot = new class extends MaterialLot
            {
                public function getCatalogItemAttribute()
                {
                    return (object) ['name' => 'Dược liệu', 'sku' => 'DL'];
                }
            };
            $lot->forceFill([
                'id' => $id,
                'material_type' => 'raw_material',
                'quantity' => 10,
                'unit' => 'Kg',
                'status' => $status,
                'batch_number' => 'LOT-'.$id,
            ]);
            $lot->setRelation('purchaseOrderItem', null);
            $lot->setRelation('materialReceipt', null);
            $lot->setRelation('inspections', collect());

            return $lot;
        };
        $lots = collect([
            $makeLot(1, 'pending_sensory_inspection'),
            $makeLot(2, 'pending_lab_inspection'),
        ]);
        session()->flashInput(['_material_lot' => '2', 'lab_result' => 'failed', 'failed_quantity' => '3', 'qc_note' => 'Kiểm nghiệm lỗi']);

        $viewData = [
            'lots' => new LengthAwarePaginator($lots, 2, 30),
            'type' => 'raw_material',
            'typeLabel' => 'Dược liệu thô',
            'stage' => 'qc',
            'canQc' => true,
            'errors' => new ViewErrorBag,
        ];
        $html = view('material-lots.index', $viewData)->render();

        $dom = new \DOMDocument;
        @$dom->loadHTML('<?xml encoding="UTF-8">'.$html);
        $xpath = new \DOMXPath($dom);
        $this->assertSame(1, $xpath->query('//dialog[@id="qc-form-1" and not(@data-qc-reopen)]')->length);
        $this->assertSame(1, $xpath->query('//dialog[@id="qc-form-2" and @data-qc-reopen]')->length);
        $this->assertSame(1, $xpath->query('//*[@id="qc-form-2"]//option[@value="failed" and @selected]')->length);
        $this->assertSame(1, $xpath->query('//*[@id="qc-form-2"]//input[@name="failed_quantity" and @value="3"]')->length);
        $this->assertSame(0, $xpath->query('//*[@id="qc-form-1"]//input[@name="failed_quantity" and @value="3"]')->length);

        session()->flashInput(['_material_lot' => '1', 'sensory_result' => 'failed', 'failed_quantity' => '4']);
        @$dom->loadHTML('<?xml encoding="UTF-8">'.view('material-lots.index', $viewData)->render());
        $xpath = new \DOMXPath($dom);
        $this->assertSame(1, $xpath->query('//dialog[@id="qc-form-1" and @data-qc-reopen]')->length);
        $this->assertSame(1, $xpath->query('//dialog[@id="qc-form-2" and not(@data-qc-reopen)]')->length);
        $this->assertSame(1, $xpath->query('//*[@id="qc-form-1"]//option[@value="failed" and @selected]')->length);
        $this->assertSame(1, $xpath->query('//*[@id="qc-form-1"]//input[@name="failed_quantity" and @value="4"]')->length);
    }
}
