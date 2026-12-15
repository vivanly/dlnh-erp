<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProductionMakeupPlanDemand extends Model
{
    protected $fillable = [
        'production_makeup_plan_line_id',
        'order_item_id',
        'planned_quantity',
        'allocated_quantity',
    ];

    protected $casts = [
        'planned_quantity' => 'decimal:4',
        'allocated_quantity' => 'decimal:4',
    ];

    public function line()
    {
        return $this->belongsTo(ProductionMakeupPlanLine::class, 'production_makeup_plan_line_id');
    }

    public function orderItem()
    {
        return $this->belongsTo(OrderItem::class);
    }
}
