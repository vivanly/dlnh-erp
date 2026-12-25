<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SalesOrderReturnItem extends Model
{
    protected $fillable = [
        'sales_order_return_id',
        'order_item_id',
        'sales_order_lot_allocation_id',
        'raw_material_batch',
        'production_finished_batch_id',
        'supplier_batch_id',
        'quantity',
        'reported_quantity',
        'return_type',
        'return_reason',
        'status',
        'inspection_note',
        'inspected_by',
        'inspected_at',
        'rework_production_order_id',
        'rework_finished_batch_id',
        'rework_qc_result',
        'rework_qc_report',
        'rework_qc_date',
        'rework_qc_report_file',
        'rework_qc_note',
        'rework_qc_by',
        'rework_qc_at',
        'rework_packaging_quantity',
        'rework_packaging_note',
        'rework_packaged_by',
        'rework_packaged_at',
    ];

    protected $casts = [
        'quantity' => 'decimal:4',
        'reported_quantity' => 'decimal:4',
        'inspected_at' => 'datetime',
        'rework_qc_date' => 'date',
        'rework_qc_at' => 'datetime',
        'rework_packaged_at' => 'datetime',
    ];

    public function salesOrderReturn()
    {
        return $this->belongsTo(SalesOrderReturn::class);
    }

    public function warehouseDisposition()
    {
        return $this->hasOne(SalesOrderReturnDisposition::class);
    }

    public function orderItem()
    {
        return $this->belongsTo(OrderItem::class);
    }

    public function allocation()
    {
        return $this->belongsTo(SalesOrderLotAllocation::class, 'sales_order_lot_allocation_id');
    }

    public function productionFinishedBatch()
    {
        return $this->belongsTo(ProductionFinishedBatch::class);
    }

    public function supplierBatch()
    {
        return $this->belongsTo(SupplierBatch::class);
    }

    public function inspectedBy()
    {
        return $this->belongsTo(User::class, 'inspected_by');
    }

    public function reworkProductionOrder()
    {
        return $this->belongsTo(ProductionOrder::class, 'rework_production_order_id');
    }

    public function reworkFinishedBatch()
    {
        return $this->belongsTo(ProductionFinishedBatch::class, 'rework_finished_batch_id');
    }
}
