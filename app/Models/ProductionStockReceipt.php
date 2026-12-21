<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProductionStockReceipt extends Model
{
    protected $guarded = [];

    protected $casts = [
        'quantity' => 'decimal:4',
        'mfg_date' => 'date',
        'exp_date' => 'date',
    ];

    public function receiver()
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    public function getDocumentNumberAttribute(): string
    {
        return 'NTP-'.$this->created_at->format('Ymd').'-'.str_pad((string) $this->id, 6, '0', STR_PAD_LEFT);
    }
}
