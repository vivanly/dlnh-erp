<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InventoryMovement extends Model
{
    public static function labelForType(string $type): string
    {
        return [
            'OPENING_BALANCE' => 'Tồn đầu kỳ',
            'RECEIVE_PURCHASE' => 'Nhập mua',
            'RECEIVE_PRODUCTION' => 'Nhập từ sản xuất',
            'EXPORT_PRODUCTION' => 'Xuất sản xuất',
            'SALE_SHIPMENT' => 'Xuất bán',
            'CUSTOMER_RETURN' => 'Hàng khách trả',
            'STOCK_ADJUSTMENT' => 'Điều chỉnh hao hụt',
            'STOCK_ADJUSTMENT_REVERSAL' => 'Hoàn tồn khi hủy phiếu',
        ][$type] ?? $type;
    }

    protected $fillable = [
        'product_id',
        'supplier_batch_id',
        'production_finished_batch_id',
        'movement_type',
        'direction',
        'quantity',
        'unit',
        'reference_type',
        'reference_id',
        'created_by',
        'notes',
    ];

    protected $casts = [
        'quantity' => 'decimal:4',
    ];

    public function product()
    {
        return $this->belongsTo(Product::class);
    }
}