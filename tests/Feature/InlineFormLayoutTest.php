<?php

namespace Tests\Feature;

use Illuminate\Http\Request;
use Illuminate\Support\HtmlString;
use Tests\TestCase;

class InlineFormLayoutTest extends TestCase
{
    public function test_inline_form_layout_shows_the_form_without_the_app_navigation(): void
    {
        $request = Request::create('/inline-form?inline-form=1');
        $this->app->instance('request', $request);

        $html = view('layouts.app', [
            'header' => new HtmlString('Thêm mục'),
            'slot' => new HtmlString('<form id="inline-form-test"></form>'),
        ])->render();

        $this->assertStringContainsString('inline-form-page', $html);
        $this->assertStringContainsString('id="inline-form-test"', $html);
        $this->assertStringContainsString('id="page-dialog"', $html);
        $this->assertStringNotContainsString('erp-app-frame', $html);
        $this->assertStringNotContainsString('erp-sidebar', $html);
    }
}
