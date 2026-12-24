<?php

namespace Tests\Feature;

use App\Models\User;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WarehouseNavigationTest extends TestCase
{
    use RefreshDatabase;

    public function test_warehouse_menu_groups_all_links_in_workflow_order(): void
    {
        $warehouse = User::factory()->create(['role' => 'warehouse']);
        $response = $this->actingAs($warehouse)->get(route('warehouse.stock'))->assertOk();
        $document = new DOMDocument();
        $previousErrors = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="UTF-8">'.$response->getContent());
        libxml_clear_errors();
        libxml_use_internal_errors($previousErrors);
        $xpath = new DOMXPath($document);
        $menus = $xpath->query('//details[./summary//span[normalize-space(.)="Kho"]]');
        $this->assertCount(1, $menus);
        $menu = $menus->item(0);
        $items = [];
        foreach ($xpath->query('./div/div | ./div/a', $menu) as $node) {
            $items[] = trim($node->textContent);
        }

        $this->assertSame([
            'Nhập kho',
            'Lập phiếu tiếp nhận tạm vật tư',
            'Danh sách kho tạm',
            'Nhập kho vật tư QC đạt',
            'Xem / in phiếu vật tư theo lô',
            'Trả hàng nhà cung cấp',
            'Sản xuất',
            'Xuất / nhận lại NL sản xuất',
            'Nhập thành phẩm',
            'Phiếu nhập BTP / TP',
            'Đơn bán',
            'Kiểm tra tồn đơn bán',
            'Đóng hàng đơn dược liệu thô',
            'Đóng gói và xuất hàng',
            'Đơn đã giao',
            'Hàng khách trả / khu cách ly',
            'Tồn kho',
            'Tồn kho bán thành phẩm / thành phẩm',
            'Tồn nguyên liệu / phụ liệu / bao bì / tá dược',
            'Phiếu xuất kho',
            'Phiếu điều chỉnh kho',
        ], $items);

        foreach ([
            'warehouse.purchase-orders',
            'material-lots.temporary-storage',
            'warehouse.material-lots.ready',
            'supplier-returns.index',
            'warehouse.production-issues',
            'warehouse.production-batches',
            'warehouse.sales-order-stock-checks',
            'warehouse.material-issues',
            'warehouse.sales-orders',
            'warehouse.delivered-sales-orders',
            'warehouse.customer-returns',
            'warehouse.stock',
            'warehouse.material-stock',
            'warehouse.stock-adjustments.index',
        ] as $routeName) {
            $this->assertCount(1, $xpath->query('.//a[@href="'.route($routeName).'"]', $menu), $routeName);
        }

        $activeLink = $xpath->query('.//a[@href="'.route('warehouse.stock').'"]', $menu)->item(0);
        $this->assertStringContainsString('bg-blue-50', $activeLink->getAttribute('class'));
    }
}
