<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProductionLabelRequest extends Model
{
    protected $fillable = ['production_order_id', 'requested_by'];

    public function productionOrder()
    {
        return $this->belongsTo(ProductionOrder::class);
    }

    public function lines()
    {
        return $this->hasMany(ProductionLabelRequestLine::class);
    }

    public function requestedBy()
    {
        return $this->belongsTo(User::class, 'requested_by');
    }
}
