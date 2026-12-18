<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MaterialLot extends Model
{
    protected $guarded = [];

    protected $casts = [
        'quantity' => 'decimal:4',
        'qc_at' => 'datetime',
        'mfg_date' => 'date',
        'exp_date' => 'date',
        'stock_received_at' => 'datetime',
        'temporary_stored_at' => 'datetime',
    ];

    public function purchaseOrderItem()
    {
        return $this->belongsTo(PurchaseOrderItem::class);
    }

    public function materialReceipt()
    {
        return $this->belongsTo(MaterialReceipt::class);
    }

    public function stockReceipt()
    {
        return $this->belongsTo(MaterialStockReceipt::class, 'material_stock_receipt_id');
    }

    public function inspections()
    {
        return $this->hasMany(MaterialLotInspection::class);
    }

    public function supplierReturns()
    {
        return $this->hasMany(SupplierReturnOrder::class);
    }

    public function qcBy()
    {
        return $this->belongsTo(User::class, 'qc_by');
    }

    public function temporaryStoredBy()
    {
        return $this->belongsTo(User::class, 'temporary_stored_by');
    }

    public function stockReceiver()
    {
        return $this->belongsTo(User::class, 'stock_received_by');
    }

    public function getCatalogItemAttribute()
    {
        return CatalogItem::findByType($this->material_type, (int) $this->material_id);
    }

    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            'temporary_stored' => 'Đã nhập kho tạm',
            'pending_qa' => 'Luồng Kho/COA cũ đã ngừng',
            'qa_release_pending' => $this->material_type === 'raw_material'
                ? 'Luồng Kho/QA cũ đã ngừng'
                : 'Luồng QA cũ đã ngừng',
            'qa_review_pending', 'qa_reviewed' => 'Luồng QA/COA cũ đã ngừng',
            'pending_qc_inspection' => 'Luồng QC cũ đã ngừng',
            'pending_sensory_inspection' => 'Chờ QC kiểm tra cảm quan',
            'pending_lab_inspection' => 'Cảm quan đạt · Chờ QC kiểm nghiệm',
            'qc_passed_pending_receipt' => 'QC đạt · Chờ Kho nhập chính thức',
            'active' => 'Đã nhập kho chính thức',
            'pending_purchase_decision' => 'QC có hàng không đạt · Chờ Kinh doanh quyết định',
            'pending_supplier_return', 'rejected' => 'QC không đạt · Chờ trả nhà cung cấp',
            'returned_supplier' => 'Đã giao trả nhà cung cấp',
            default => 'Chờ xử lý',
        };
    }
}
