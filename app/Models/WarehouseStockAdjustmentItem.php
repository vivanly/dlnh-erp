<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WarehouseStockAdjustmentItem extends Model
{
    protected $guarded = [];

    protected $casts = [
        'quantity' => 'decimal:4',
        'balance_before' => 'decimal:4',
    ];

    public function adjustment()
    {
        return $this->belongsTo(WarehouseStockAdjustment::class, 'warehouse_stock_adjustment_id');
    }
}
