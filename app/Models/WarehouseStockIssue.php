<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WarehouseStockIssue extends Model
{
    protected $guarded = [];

    public function items()
    {
        return $this->hasMany(WarehouseStockIssueItem::class);
    }

    public function issuer()
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    public function getDocumentNumberAttribute(): string
    {
        return 'PX-'.$this->created_at->format('Ymd').'-'.str_pad((string) $this->id, 6, '0', STR_PAD_LEFT);
    }
}
