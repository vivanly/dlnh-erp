<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WarehouseStockAdjustment extends Model
{
    protected $guarded = [];

    protected $casts = [
        'cancelled_at' => 'datetime',
    ];

    public function items()
    {
        return $this->hasMany(WarehouseStockAdjustmentItem::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function cancelledBy()
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }
}
