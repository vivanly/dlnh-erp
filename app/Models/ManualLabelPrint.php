<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ManualLabelPrint extends Model
{
    protected $fillable = [
        'label_type', 'traditional_medicine_name', 'product_name', 'batch', 'scientific_name',
        'mfg_date', 'part_used', 'exp_date', 'origin', 'net_weight', 'registration', 'standard',
        'storage', 'qr_content', 'hide_net_weight', 'include_packaging_control', 'packaging_controller', 'packaging_performer',
        'watermark', 'copies_count', 'delivered_count', 'returned_count', 'customer', 'note', 'order_id', 'order_item_id', 'order_code', 'label_code', 'printed_by',
    ];

    protected $casts = [
        'traditional_medicine_name' => 'boolean',
        'hide_net_weight' => 'boolean',
        'include_packaging_control' => 'boolean',
        'watermark' => 'boolean',
    ];

    public function printedBy()
    {
        return $this->belongsTo(User::class, 'printed_by');
    }

    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    public function orderItem()
    {
        return $this->belongsTo(OrderItem::class);
    }

    public function deliveries()
    {
        return $this->hasMany(ManualLabelDelivery::class)->latest('delivered_at');
    }

    public function getRemainingCountAttribute(): int
    {
        return max(0, $this->copies_count - $this->delivered_count + $this->returned_count);
    }

    public function getReturnableCountAttribute(): int
    {
        return max(0, $this->delivered_count - $this->returned_count);
    }

    public function getTotalWeightAttribute(): ?string
    {
        if (! preg_match('/^\s*(\d+(?:[.,]\d+)?)\s*(kg|g)/iu', (string) $this->net_weight, $m)) {
            return null;
        }
        $total = (float) str_replace(',', '.', $m[1]) * $this->copies_count;

        return \App\Support\QuantityFormatter::format($total) . ' ' . strtolower($m[2]);
    }

    public function toLabelArray(): array
    {
        return [
            'label_type' => $this->label_type,
            'traditional_medicine_name' => $this->traditional_medicine_name,
            'product' => $this->product_name,
            'batch' => $this->batch,
            'scientific' => $this->scientific_name,
            'mfg' => $this->mfg_date,
            'part' => $this->part_used,
            'exp' => $this->exp_date,
            'origin' => $this->origin,
            'weight' => $this->net_weight === null ? null : mb_strtoupper($this->net_weight),
            'hide_net_weight' => $this->hide_net_weight,
            'registration' => $this->registration,
            'standard' => $this->standard,
            'storage' => $this->storage,
            'include_packaging_control' => $this->include_packaging_control,
            'packaging_controller' => $this->packaging_controller,
            'packaging_performer' => $this->packaging_performer,
            'qr_url' => $this->qr_content ?: null,
        ];
    }
}
