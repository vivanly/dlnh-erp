<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SupplierBatchEvent extends Model
{
    protected $guarded = [];

    protected $casts = [
        'details' => 'array',
    ];

    public function supplierBatch()
    {
        return $this->belongsTo(SupplierBatch::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
