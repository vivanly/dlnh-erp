<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DeliveryItemOutcome extends Model
{
    protected $guarded = [];

    protected $casts = [
        'accepted_quantity' => 'decimal:4',
        'returned_quantity' => 'decimal:4',
        'redelivery_quantity' => 'decimal:4',
        'redelivery_fulfilled_quantity' => 'decimal:4',
        'next_order_quantity' => 'decimal:4',
    ];

    public function orderItem()
    {
        return $this->belongsTo(OrderItem::class);
    }
}
