<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SupplierReturnOrder extends Model
{
    protected $fillable = [
        'return_code',
        'supplier_id',
        'purchase_order_id',
        'supplier_batch_id',
        'material_type',
        'material_id',
        'purchase_order_item_id',
        'material_lot_id',
        'quantity',
        'unit',
        'reason',
        'qc_test_report',
        'qc_date',
        'status',
        'created_by',
        'resolution',
        'resolved_by',
        'resolved_at',
    ];

    protected $casts = [
        'quantity' => 'decimal:4',
        'qc_date' => 'date',
        'resolved_at' => 'datetime',
    ];

    public function supplier()
    {
        return $this->belongsTo(Supplier::class);
    }

    public function purchaseOrder()
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    public function getCatalogItemAttribute()
    {
        return $this->material_type
            ? CatalogItem::findByType($this->material_type, (int) $this->material_id)
            : null;
    }

    public function supplierBatch()
    {
        return $this->belongsTo(SupplierBatch::class);
    }

    public function materialLot()
    {
        return $this->belongsTo(MaterialLot::class);
    }
}
