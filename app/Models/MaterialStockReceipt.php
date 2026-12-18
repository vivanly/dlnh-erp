<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MaterialStockReceipt extends Model
{
    protected $guarded = [];

    protected $casts = [
        'received_at' => 'datetime',
        'is_historical_group' => 'boolean',
    ];

    public function lots()
    {
        return $this->hasMany(MaterialLot::class);
    }
}
