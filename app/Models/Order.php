<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Order extends Model
{
    use HasFactory;

    public const TYPE_CODES = ['DLT', 'DLSC', 'VTCT', 'TCT', 'TPCN', 'MIX'];

    protected $table = 'orders';

    protected $fillable = [
        'order_code',
        'customer_id',
        'order_type',
        'sales_channel',
        'sales_approver_id',
        'order_date',
        'delivery_date',
        'province_city',
        'contact_person',
        'notes',
        'status',
        'warehouse_confirmed_at',
        'warehouse_stock_checked_at',
        'warehouse_stock_checked_by',
        'warehouse_packed_at',
        'production_packaged_at',
        'production_packaged_by',
        'qa_confirmed_at',
        'sales_approved_at',
        'sales_approved_by',
        'sales_rejection_reason',
        'production_plan_approved_at',
        'production_plan_approved_by',
        'production_plan_rejection_reason',
        'delivery_confirmed_at',
        'delivery_confirmed_by',
        'delivery_issue_note',
        'delivery_issue_reported_at',
        'locked_at',
        'locked_by',
        'require_label_printing',
        'label_printed_at',
        'material_exported_at',
    ];

    protected $casts = [
        'warehouse_confirmed_at' => 'datetime',
        'warehouse_stock_checked_at' => 'datetime',
        'warehouse_packed_at' => 'datetime',
        'production_packaged_at' => 'datetime',
        'qa_confirmed_at' => 'datetime',
        'sales_approved_at' => 'datetime',
        'production_plan_approved_at' => 'datetime',
        'delivery_confirmed_at' => 'datetime',
        'delivery_issue_reported_at' => 'datetime',
        'locked_at' => 'datetime',
        'require_label_printing' => 'boolean',
        'label_printed_at' => 'datetime',
        'material_exported_at' => 'datetime',
    ];

    /**
     * Quan hệ: 1 Đơn hàng thuộc về 1 Khách hàng
     */
    public function customer()
    {
        return $this->belongsTo(Customer::class, 'customer_id');
    }

    /**
     * Quan hệ: 1 Đơn hàng có nhiều chi tiết sản phẩm / vị thuốc (order_items)
     */
    public function items()
    {
        return $this->hasMany(OrderItem::class, 'order_id');
    }

    public function manualLabelPrints()
    {
        return $this->hasMany(ManualLabelPrint::class);
    }
    public function productionOrders()
    {
        return $this->hasMany(ProductionOrder::class, 'order_id');
    }

    public function stockIssues()
    {
        return $this->hasMany(WarehouseStockIssue::class);
    }

    public function returns()
    {
        return $this->hasMany(SalesOrderReturn::class, 'order_id');
    }

    public function deliveryItemOutcomes()
    {
        return $this->hasMany(DeliveryItemOutcome::class, 'order_id');
    }

    public function hasPendingDeliveryShortage(): bool
    {
        return $this->deliveryItemOutcomes()
            ->whereRaw('redelivery_quantity > redelivery_fulfilled_quantity')
            ->exists();
    }

    public function hasShippedQuantity(): bool
    {
        return $this->items()->where('actual_quantity', '>', 0)->exists();
    }

    public function hasUnshippedQuantity(): bool
    {
        return $this->items()->whereRaw('COALESCE(actual_quantity, 0) + 0.0001 < quantity')->exists();
    }

    public function changeRequests()
    {
        return $this->hasMany(SalesOrderChangeRequest::class, 'order_id')->latest();
    }

    public function deliveryAssignments()
    {
        return $this->hasMany(DeliveryAssignment::class, 'order_id');
    }

    public function scopeAwaitingShipment(Builder $query): void
    {
        $query->where('status', 'ready_to_ship')
            ->whereNull('warehouse_confirmed_at')
            ->where(fn (Builder $query) => $query->where('order_type', 'DLT')
                ->orWhereNotNull('qa_confirmed_at')
                ->orWhere(fn (Builder $query) => $query->where('order_type', 'MIX')
                    ->whereHas('items')
                    ->whereDoesntHave('items', fn (Builder $items) => $items
                        ->where(fn (Builder $items) => $items->whereNull('line_type')->orWhere('line_type', '!=', 'DLT')))));
    }

    public function hasRequiredShipmentApproval(): bool
    {
        return $this->order_type === 'DLT' || $this->qa_confirmed_at !== null
            || ($this->isMixOrder() && $this->items()->exists()
                && ! $this->items()->where(fn (Builder $query) => $query->whereNull('line_type')->orWhere('line_type', '!=', 'DLT'))->exists());
    }

    public function scopePackedForShipment(Builder $query): void
    {
        $query->where(fn (Builder $query) => $query
            ->whereNotNull('production_packaged_at')
            ->orWhereNotNull('warehouse_packed_at'));
    }

    public function getCurrentPackingTimestampAttribute()
    {
        return $this->production_packaged_at ?? $this->warehouse_packed_at;
    }

    public function deliveryConfirmedBy()
    {
        return $this->belongsTo(User::class, 'delivery_confirmed_by');
    }

    public function lockedBy()
    {
        return $this->belongsTo(User::class, 'locked_by');
    }

    public function hasOpenDeliveryIssue(): bool
    {
        if (! $this->delivery_issue_reported_at) {
            return false;
        }

        $returnsAfterIssue = $this->returns()->where('received_at', '>=', $this->delivery_issue_reported_at);
        if (! (clone $returnsAfterIssue)->exists()) {
            return true;
        }

        return (clone $returnsAfterIssue)->whereHas('items', fn (Builder $query) => $query
            ->whereIn('status', [
                'pending_inspection', 'qc_passed_pending_restock', 'qc_failed_pending_disposal', 'rework',
                'rework_qc_passed_pending_packaging', 'rework_qc_failed_pending_plan', 'rework_packaged_pending_receipt',
            ]))->exists();
    }

    public function isApproved(): bool
    {
        return in_array($this->status, ['pending_warehouse_check', 'pending_planning', 'waiting_finished_goods_receipt', 'waiting_production', 'processing', 'ready_to_ship', 'completed'], true);
    }

    public function getOrderTypeLabelAttribute(): string
    {
        return match ($this->order_type) {
            'DLT' => 'Dược liệu thô',
            'DLSC' => 'Dược liệu sơ chế',
            'VTCT' => 'Vị thuốc cổ truyền',
            'TCT' => 'Thuốc cổ truyền',
            'TPCN' => 'Thực phẩm chức năng',
            'MIX' => 'Đơn hỗn hợp (DLT + DLSC + VTCT + TPCN)',
            default => (string) $this->order_type,
        };
    }

    /**
     * Kiểm tra xem đây có phải MIX order không
     */
    public function isMixOrder(): bool
    {
        return $this->order_type === 'MIX';
    }

    /**
     * Kiểm tra xem tất cả dòng trong MIX order có hoàn thành hay không
     */
    public function isMixOrderComplete(): bool
    {
        if ($this->order_type !== 'MIX') {
            return true;
        }

        $items = $this->items()->get();

        return $items->isNotEmpty()
            && $items->every(fn (OrderItem $item) => in_array($item->line_type, ['DLT', 'DLSC', 'VTCT', 'TPCN'], true)
                && $item->isMixProcessingComplete());
    }

    public function hasPackedMixItemsForShipment(): bool
    {
        if (! $this->isMixOrder()) {
            return true;
        }

        $items = $this->items()->get();

        return $items->isNotEmpty()
            && $items->every(fn (OrderItem $item) => in_array($item->line_type, ['DLT', 'DLSC', 'VTCT', 'TPCN'], true)
                && ((float) $item->packed_quantity <= 0 || $item->isMixProcessingComplete()))
            && $items->contains(fn (OrderItem $item) => (float) $item->packed_quantity > 0);
    }


    public function isEditLockedAfterProgress(): bool
    {
        return in_array($this->status, ['pending_planning', 'waiting_finished_goods_receipt', 'waiting_production', 'pending_production_approval', 'processing', 'ready_to_ship', 'completed'], true);
    }

    public function salesApprovedBy()
    {
        return $this->belongsTo(User::class, 'sales_approved_by');
    }

    public function salesApprover()
    {
        return $this->belongsTo(User::class, 'sales_approver_id');
    }

    public function getSalesChannelLabelAttribute(): string
    {
        return match ($this->sales_channel) {
            'tender' => 'Đơn Thầu',
            'business' => 'Đơn Kinh doanh',
            default => 'Đơn bán hàng',
        };
    }

    public function productionPlanApprovedBy()
    {
        return $this->belongsTo(User::class, 'production_plan_approved_by');
    }

    public function warehouseStockCheckedBy()
    {
        return $this->belongsTo(User::class, 'warehouse_stock_checked_by');
    }

    public function getLotAssignmentStatusAttribute(): string
    {
        $items = $this->items;
        $assignedCount = $items->filter(function ($item) {
            $reservedQuantity = $item->lotAllocations->whereIn('status', ['reserved', 'shipped'])->sum(function ($allocation) {
                return (float) $allocation->reserved_quantity;
            });

            return $reservedQuantity >= (float) $item->quantity;
        })->count();

        if ($assignedCount === 0) {
            return 'Chưa phân lô';
        }

        return $assignedCount === $items->count() ? 'Đã phân lô' : 'Phân lô một phần';
    }

}
