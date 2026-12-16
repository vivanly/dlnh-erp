<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProductionLabelPackaging extends Model
{
    protected $fillable = ['production_label_request_line_id', 'quantity', 'packaged_by', 'packaged_at'];

    protected $casts = ['packaged_at' => 'datetime'];

    public function requestLine()
    {
        return $this->belongsTo(ProductionLabelRequestLine::class, 'production_label_request_line_id');
    }

    public function packagedBy()
    {
        return $this->belongsTo(User::class, 'packaged_by');
    }
}
