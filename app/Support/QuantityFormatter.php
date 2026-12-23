<?php

namespace App\Support;

class QuantityFormatter
{
    public static function format(float|int|string|null $quantity): string
    {
        [$integer, $fraction] = explode(',', number_format((float) $quantity, 4, ',', '.'), 2);
        $fraction = rtrim($fraction, '0');

        return $integer.','.str_pad($fraction, 2, '0');
    }
}
