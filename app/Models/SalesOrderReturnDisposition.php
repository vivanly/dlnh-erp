<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SalesOrderReturnDisposition extends Model
{
    protected $guarded = [];

    protected $casts = ['quantity' => 'decimal:4', 'completed_at' => 'datetime'];

    public function returnItem()
    {
        return $this->belongsTo(SalesOrderReturnItem::class, 'sales_order_return_item_id');
    }
}
