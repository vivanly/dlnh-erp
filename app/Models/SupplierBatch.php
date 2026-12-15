<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SupplierBatch extends Model
{
    protected $table = 'supplier_batches';

    protected $fillable = [
        'goods_receipt_item_id',
        'product_id',
        'batch_number',
        'initial_quantity',
        'current_quantity',
        'mfg_date',
        'exp_date',
        'coa_file',
        'status',
        'warehouse_recorded_at',
        'warehouse_recorded_by',
        'coa_review_status',
        'coa_review_notes',
        'coa_reviewed_at',
        'coa_reviewed_by',
        'qc_result',
        'qc_report_number',
        'qc_date',
        'qc_report_file',
        'qc_note',
        'qc_recorded_at',
        'qc_recorded_by',
    ];

    protected $casts = [
        'initial_quantity' => 'decimal:4',
        'current_quantity' => 'decimal:4',
        'mfg_date' => 'date',
        'exp_date' => 'date',
        'qc_date' => 'date',
        'warehouse_recorded_at' => 'datetime',
        'coa_reviewed_at' => 'datetime',
        'qc_recorded_at' => 'datetime',
    ];

    // Mối quan hệ ngược lại với GoodsReceiptItem
    public function goodsReceiptItem()
    {
        return $this->belongsTo(GoodsReceiptItem::class);
    }

    // Mối quan hệ với Product
    public function product()
    {
        return $this->belongsTo(Product::class, 'product_id');
    }
    public function productionMaterialLots()
    {
        return $this->hasMany(ProductionMaterialLot::class);
    }

    public function salesOrderAllocations()
    {
        return $this->hasMany(SalesOrderLotAllocation::class);
    }

    public function traceabilityCode()
    {
        return $this->hasOne(TraceabilityLotCode::class);
    }

    public function inventoryMovements()
    {
        return $this->hasMany(InventoryMovement::class);
    }

    public function events()
    {
        return $this->hasMany(SupplierBatchEvent::class)->latest();
    }

    public function coaReviewer()
    {
        return $this->belongsTo(User::class, 'coa_reviewed_by');
    }

    public function qcRecorder()
    {
        return $this->belongsTo(User::class, 'qc_recorded_by');
    }
}