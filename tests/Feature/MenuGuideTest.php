<?php

namespace Tests\Feature;

use App\Services\MenuGuide;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Tests\TestCase;

class MenuGuideTest extends TestCase
{
    private function requestFor(string $name, string $query = ''): Request
    {
        $request = Request::create('/'.$query);
        $route = (new Route('GET', '/', fn () => null))->name($name);
        $request->setRouteResolver(fn () => $route);

        return $request;
    }

    public function test_every_sidebar_menu_has_a_readable_contextual_guide(): void
    {
        $sidebar = file_get_contents(resource_path('views/layouts/partials/sidebar-links.blade.php'));
        preg_match_all("/route\\('([^']+)'/", $sidebar, $matches);

        foreach (array_unique($matches[1]) as $routeName) {
            if ($routeName === 'dashboard') {
                continue;
            }

            $guide = app(MenuGuide::class)->forRequest($this->requestFor($routeName));
            $this->assertNotNull($guide, "Missing guide for {$routeName}");
            $this->assertNotEmpty($guide['html'], "Missing guide content for {$routeName}");
            $this->assertStringContainsString('<h3>', $guide['html']);
        }
    }

    public function test_purchase_approval_queue_gets_its_own_guide(): void
    {
        $service = app(MenuGuide::class);
        $approval = $service->forRequest($this->requestFor('purchase-orders.index', '?status=pending'));
        $normal = $service->forRequest($this->requestFor('purchase-orders.index'));

        $this->assertSame('Duyệt đơn mua', $approval['title']);
        $this->assertStringContainsString('4.2. Duyệt đơn mua', $approval['html']);
        $this->assertStringNotContainsString('4.1. Lập đơn mua', $approval['html']);
        $this->assertStringContainsString('4.1. Lập đơn mua', $normal['html']);
    }

    public function test_production_label_guide_opens_in_a_dialog_and_is_separate_from_manual_labels(): void
    {
        $request = $this->requestFor('production-labels.index');
        $this->app->instance('request', $request);

        $html = view('components.menu-guide')->render();

        $this->assertStringContainsString('<dialog', $html);
        $this->assertStringContainsString('.showModal()', $html);
        $this->assertStringContainsString('.close()', $html);
        $this->assertStringContainsString('Nhãn sản xuất và kho nhãn riêng', $html);
        $this->assertStringContainsString('Nếu hộp thoại in bị hủy', $html);
        $this->assertStringNotContainsString('Tạo nhãn nhập tay', $html);
        $this->assertStringNotContainsString('href=', $html);
    }

    public function test_label_packaging_guide_is_available(): void
    {
        $service = app(MenuGuide::class);
        $labelPackaging = $service->forRequest($this->requestFor('production.packaging.index'));

        $this->assertSame('Xác nhận nhãn đã đóng gói', $labelPackaging['title']);
    }

    public function test_qc_material_menu_title_follows_the_selected_type(): void
    {
        $service = app(MenuGuide::class);
        $rawMaterial = $service->forRequest($this->requestFor('qc.material-lots.index', '?type=raw_material'));
        $ingredient = $service->forRequest($this->requestFor('qc.material-lots.index', '?type=ingredient'));

        $this->assertSame('Kiểm tra dược liệu thô (cảm quan, kiểm nghiệm nếu cần)', $rawMaterial['title']);
        $this->assertSame('Kiểm tra nguyên liệu, phụ liệu, tá dược và bao bì', $ingredient['title']);
    }

    public function test_dashboard_and_guide_page_do_not_get_contextual_guides(): void
    {
        $service = app(MenuGuide::class);

        $this->assertNull($service->forRequest($this->requestFor('dashboard')));
        $this->assertNull($service->forRequest($this->requestFor('guide.index')));
    }
}
