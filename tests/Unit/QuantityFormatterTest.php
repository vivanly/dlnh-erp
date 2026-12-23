<?php

namespace Tests\Unit;

use App\Models\ManualLabelPrint;
use App\Support\QuantityFormatter;
use PHPUnit\Framework\TestCase;

class QuantityFormatterTest extends TestCase
{
    public function test_it_formats_quantities_with_unambiguous_separators_and_keeps_precision(): void
    {
        $this->assertSame('1.000,00', QuantityFormatter::format(1000));
        $this->assertSame('1.000.000,00', QuantityFormatter::format(1000000));
        $this->assertSame('1,25', QuantityFormatter::format(1.25));
        $this->assertSame('1,2345', QuantityFormatter::format(1.2345));
    }

    public function test_manual_label_total_weight_uses_the_same_quantity_format(): void
    {
        $print = new ManualLabelPrint([
            'net_weight' => '1,25 kg',
            'copies_count' => 1000,
        ]);

        $this->assertSame('1.250,00 kg', $print->total_weight);
    }
}
