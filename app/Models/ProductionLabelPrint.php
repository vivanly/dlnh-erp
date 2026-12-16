<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProductionLabelPrint extends Model
{
    protected $fillable = ['production_label_request_line_id', 'copies_count', 'label_data', 'printed_by'];

    protected $casts = ['label_data' => 'array'];

    public function requestLine()
    {
        return $this->belongsTo(ProductionLabelRequestLine::class, 'production_label_request_line_id');
    }

    public function deliveries()
    {
        return $this->hasMany(ProductionLabelDelivery::class);
    }

    public function printedBy()
    {
        return $this->belongsTo(User::class, 'printed_by');
    }
}
