<?php

namespace Tests\Unit;

use App\Models\Order;
use App\Models\OrderItem;
use PHPUnit\Framework\TestCase;

class MixOrderModelTest extends TestCase
{
    public function test_order_model_has_mix_type()
    {
        $this->assertStringContainsString('MIX', implode(',', Order::TYPE_CODES));
    }

    public function test_order_item_line_type_enum_values()
    {
        // Verify that the order item can handle line types
        $item = new OrderItem();
        $item->line_type = 'DLT';
        $this->assertEquals('DLT', $item->line_type);

        $item->line_type = 'DLSC';
        $this->assertEquals('DLSC', $item->line_type);

        $item->line_type = 'VTCT';
        $this->assertEquals('VTCT', $item->line_type);

        $item->line_type = 'TPCN';
        $this->assertEquals('TPCN', $item->line_type);
    }

    public function test_order_item_require_label_printing()
    {
        $item = new OrderItem();
        $item->require_label_printing = true;
        $this->assertTrue($item->require_label_printing);

        $item->require_label_printing = false;
        $this->assertFalse($item->require_label_printing);
    }

    public function test_order_item_workflow_status_fields()
    {
        $item = new OrderItem();
        
        // Test default values
        $this->assertNull($item->material_export_status ?? null);
        $this->assertNull($item->label_print_status ?? null);
        $this->assertNull($item->production_packing_status ?? null);

        // Test setting values
        $item->material_export_status = 'exported';
        $item->label_print_status = 'printed';
        $item->production_packing_status = 'packed';

        $this->assertEquals('exported', $item->material_export_status);
        $this->assertEquals('printed', $item->label_print_status);
        $this->assertEquals('packed', $item->production_packing_status);
    }

    public function test_order_item_isDlt_method_exists()
    {
        $item = new OrderItem(['line_type' => 'DLT']);
        $this->assertTrue(method_exists($item, 'isDlt'));
    }

    public function test_order_item_isDlsc_method_exists()
    {
        $item = new OrderItem(['line_type' => 'DLSC']);
        $this->assertTrue(method_exists($item, 'isDlsc'));
    }

    public function test_order_item_isVtct_method_exists()
    {
        $item = new OrderItem(['line_type' => 'VTCT']);
        $this->assertTrue(method_exists($item, 'isVtct'));
    }

    public function test_order_item_isTpcn_method_exists()
    {
        $item = new OrderItem(['line_type' => 'TPCN']);
        $this->assertTrue(method_exists($item, 'isTpcn'));
    }

    public function test_order_model_isMixOrder_method_exists()
    {
        $order = new Order(['order_type' => 'MIX']);
        $this->assertTrue(method_exists($order, 'isMixOrder'));
    }

    public function test_order_model_isMixOrderComplete_method_exists()
    {
        $order = new Order();
        $this->assertTrue(method_exists($order, 'isMixOrderComplete'));
    }
}
