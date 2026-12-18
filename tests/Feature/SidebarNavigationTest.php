<?php

namespace Tests\Feature;

use App\Models\User;
use DOMDocument;
use DOMXPath;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Routing\Route;
use Illuminate\Support\ViewErrorBag;
use Tests\TestCase;

class SidebarNavigationTest extends TestCase
{
    private function setCurrentRoute(string $name, string $query = ''): void
    {
        $request = Request::create('/'.$query);
        $route = (new Route('GET', '/', fn () => null))->name($name);
        $route->bind($request);
        $request->setRouteResolver(fn () => $route);
        $this->app->instance('request', $request);
    }

    public function test_sidebar_opens_only_the_menu_for_the_current_page(): void
    {
        $user = User::factory()->make(['role' => 'it']);
        $user->setRelation('department', null);
        $this->actingAs($user);

        foreach ([
            ['material-lots.temporary-storage', '', 'Kho'],
            ['qc.material-lots.index', '?type=raw_material', 'Kiểm tra chất lượng (QC)'],
            ['qc.material-lots.index', '?type=ingredient', 'Kiểm tra chất lượng (QC)'],
            ['qc.material-lots.index', '?type=raw_material&menu=warehouse', 'Kho'],
            ['qc.material-lots.index', '?type=ingredient&menu=warehouse', 'Kho'],
            ['purchase-orders.index', '?status=pending', 'Ban Giám Đốc'],
            ['production-monthly-plans.approvals', '', 'Ban Giám Đốc'],
            ['production-monthly-plans.index', '', 'Kế hoạch'],
            ['boms.index', '', 'Ban Giám Đốc'],
            ['boms.index', '?menu=planning', 'Kế hoạch'],
            ['boms.plan', '', 'Kế hoạch'],
            ['products.index', '', 'QA'],
            ['warehouse.stock-adjustments.index', '', 'Kho'],
        ] as [$route, $query, $expected]) {
            $this->setCurrentRoute($route, $query);
            $document = new DOMDocument();
            $previousErrors = libxml_use_internal_errors(true);
            $document->loadHTML('<?xml encoding="UTF-8">'.view('layouts.partials.sidebar-links')->render());
            libxml_clear_errors();
            libxml_use_internal_errors($previousErrors);

            $xpath = new DOMXPath($document);
            $openMenus = $xpath->query('//details[@open]');
            $this->assertCount(1, $openMenus, $route.$query);
            $label = $xpath->query('./summary//span', $openMenus->item(0))->item(0);
            $this->assertSame($expected, trim($label->textContent), $route.$query);

            $activeLinks = $xpath->query('//a[contains(concat(" ", normalize-space(@class), " "), " bg-blue-50 ")]');
            $this->assertCount(1, $activeLinks, $route.$query);
            $this->assertTrue($openMenus->item(0)->isSameNode(
                $xpath->query('./ancestor::details', $activeLinks->item(0))->item(0)
            ), $route.$query);
        }
    }

    public function test_material_lot_filters_and_tabs_preserve_warehouse_menu_context(): void
    {
        $user = User::factory()->make(['role' => 'it']);
        $user->setRelation('department', null);
        $this->actingAs($user);
        $this->setCurrentRoute('qc.material-lots.index', '?type=raw_material&menu=warehouse');

        $html = view('material-lots.index', [
            'typeLabel' => 'Dược liệu thô',
            'type' => 'raw_material',
            'stage' => 'qc',
            'canQc' => true,
            'lots' => new LengthAwarePaginator([], 0, 30),
            'errors' => new ViewErrorBag(),
        ])->render();

        $this->assertStringContainsString('name="menu" value="warehouse"', $html);
        $this->assertStringContainsString(
            e(route('qc.material-lots.index', ['type' => 'ingredient', 'menu' => 'warehouse'])),
            $html
        );
    }

    public function test_bom_search_preserves_planning_menu_context(): void
    {
        $user = User::factory()->make(['role' => 'it']);
        $user->setRelation('department', null);
        $this->actingAs($user);
        $this->setCurrentRoute('boms.index', '?menu=planning');

        $html = view('boms.index', [
            'canManageBoms' => false,
            'canApproveBoms' => false,
            'boms' => new LengthAwarePaginator([], 0, 30),
            'errors' => new ViewErrorBag(),
        ])->render();

        $this->assertStringContainsString('name="menu" value="planning"', $html);
    }
}
