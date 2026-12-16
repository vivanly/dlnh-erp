<?php

namespace Tests\Feature;

use Tests\TestCase;

class LabelPrintTest extends TestCase
{
    public function test_order_label_routes_are_removed(): void
    {
        $this->get('/labels')->assertNotFound();
        $this->get('/labels/orders/1')->assertNotFound();
        $this->post('/labels/orders/1/print-direct')->assertNotFound();
    }
}
