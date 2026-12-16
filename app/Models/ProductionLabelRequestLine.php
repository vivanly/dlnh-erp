<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProductionLabelRequestLine extends Model
{
    protected $fillable = ['production_label_request_id', 'pack_spec', 'labels_requested'];

    public function request()
    {
        return $this->belongsTo(ProductionLabelRequest::class, 'production_label_request_id');
    }

    public function prints()
    {
        return $this->hasMany(ProductionLabelPrint::class);
    }

    public function packagings()
    {
        return $this->hasMany(ProductionLabelPackaging::class);
    }
}
