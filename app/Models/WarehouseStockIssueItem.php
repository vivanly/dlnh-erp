<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WarehouseStockIssueItem extends Model
{
    protected $guarded = [];

    protected $casts = [
        'quantity' => 'decimal:4',
    ];
}
