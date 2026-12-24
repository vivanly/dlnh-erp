<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

class OrderItem extends Model
{
    use HasFactory;

    protected $table = 'order_items';

    protected $fillable = [
        'order_id',
        'product_id',
        'raw_material_id',
        'quantity',
        'actual_quantity',
        'packed_quantity',
        'raw_material_packed_lots',
        'warehouse_stock_available_quantity',
        'warehouse_stock_confirmed_quantity',
        'packaging_spec',
        'finished_quantity',
        'ppcb_id',
        'notes',
        'line_type',
        'require_label_printing',
        'required_label_count',
        'material_export_status',
        'label_print_status',
        'production_packing_status',
        'material_exported_at',
        'label_printed_at',
        'production_packed_at',
    ];

    protected $casts = [
        'quantity' => 'decimal:2',
        'finished_quantity' => 'decimal:2',
        'actual_quantity' => 'decimal:2',
        'packed_quantity' => 'decimal:4',
        'raw_material_packed_lots' => 'array',
        'warehouse_stock_available_quantity' => 'decimal:4',
        'warehouse_stock_confirmed_quantity' => 'decimal:4',
        'require_label_printing' => 'boolean',
        'required_label_count' => 'integer',
        'material_exported_at' => 'datetime',
        'label_printed_at' => 'datetime',
        'production_packed_at' => 'datetime',
    ];

    // Quan hệ ngược về đơn hàng tổng
    public function order()
    {
        return $this->belongsTo(Order::class, 'order_id');
    }

    public function manualLabelPrints()
    {
        return $this->hasMany(ManualLabelPrint::class);
    }

    // Quan hệ tới vị thuốc/sản phẩm
    public function product()
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    public function rawMaterial()
    {
        return $this->belongsTo(RawMaterial::class, 'raw_material_id');
    }

    public function getCatalogItemAttribute()
    {
        return $this->raw_material_id ? $this->rawMaterial : $this->product;
    }

    public function ppcb()
    {
        return $this->belongsTo(Ppcb::class, 'ppcb_id');
    }

    public function productionOrders()
    {
        return $this->hasMany(ProductionOrder::class);
    }

    public function makeupPlanDemands()
    {
        return $this->hasMany(ProductionMakeupPlanDemand::class);
    }

    public function saleMovements()
    {
        return $this->hasMany(MaterialStockMovement::class)->where('movement_type', 'ISSUE_SALE');
    }

    public function lotAllocations()
    {
        return $this->hasMany(SalesOrderLotAllocation::class);
    }

    public function labelPrints()
    {
        return $this->hasMany(SalesOrderLabelPrint::class);
    }

    public function getLabelTargetCountAttribute(): int
    {
        if ((float) $this->finished_quantity > 0) {
            return (int) round((float) $this->finished_quantity);
        }

        preg_match('/[\d.,]+/', (string) $this->packaging_spec, $matches);
        $packageSize = isset($matches[0]) ? (float) str_replace(',', '.', $matches[0]) : 0.0;

        return $packageSize > 0
            ? (int) ceil(((float) $this->quantity / $packageSize) - 0.000001)
            : 0;
    }

    public function distributeLabelTarget(Collection $allocations): array
    {
        $target = $this->label_target_count;
        $totalQuantity = $allocations->sum(fn ($allocation) => max(0, (float) $allocation->reserved_quantity));
        if ($target <= 0 || $totalQuantity <= 0) {
            return $allocations->mapWithKeys(fn ($allocation) => [$allocation->id => 0])->all();
        }

        $shares = $allocations->map(function ($allocation) use ($target, $totalQuantity) {
            $exact = $target * max(0, (float) $allocation->reserved_quantity) / $totalQuantity;

            return ['id' => $allocation->id, 'count' => (int) floor($exact), 'remainder' => $exact - floor($exact)];
        });
        $remaining = $target - $shares->sum('count');
        foreach ($shares->sortByDesc('remainder')->take($remaining) as $share) {
            $shares = $shares->map(fn ($candidate) => $candidate['id'] === $share['id']
                ? [...$candidate, 'count' => $candidate['count'] + 1]
                : $candidate);
        }

        return $shares->mapWithKeys(fn ($share) => [$share['id'] => $share['count']])->all();
    }

    /**
     * Lấy loại hàng của dòng
     * Nếu line_type được set (MIX order), dùng line_type
     * Ngược lại, lấy từ order_type của đơn hàng
     */
    public function getEffectiveLineType(): string
    {
        return $this->line_type ?? $this->order->order_type;
    }

    /**
     * Kiểm tra xem dòng này có phải DLT không
     */
    public function isDlt(): bool
    {
        return in_array($this->getEffectiveLineType(), ['DLT', 'DL'], true);
    }

    /**
     * Kiểm tra xem dòng này có phải DLSC không
     */
    public function isDlsc(): bool
    {
        return $this->getEffectiveLineType() === 'DLSC';
    }

    /**
     * Kiểm tra xem dòng này có phải VTCT không
     */
    public function isVtct(): bool
    {
        return in_array($this->getEffectiveLineType(), ['VTCT', 'VT'], true);
    }

    /**
     * Kiểm tra xem dòng này có phải TPCN không
     */
    public function isTpcn(): bool
    {
        return $this->getEffectiveLineType() === 'TPCN';
    }

    /**
     * Kiểm tra xem dòng này có cần PPCB không (DLT không cần)
     */
    public function requiresPpcb(): bool
    {
        return !$this->isDlt();
    }

    /**
     * Kiểm tra xem dòng này đã hoàn thành tất cả công đoạn hay không (cho MIX order)
     */
    public function isMixProcessingComplete(): bool
    {
        $order = $this->order;
        if ($order->order_type !== 'MIX') {
            return true; // Non-MIX orders không dùng per-line status
        }

        if ($this->isDlt()) {
            // DLT: material export → optional label print → production packing
            if ($this->material_export_status !== 'exported') {
                return false;
            }
            if ($this->require_label_printing && $this->label_print_status !== 'printed') {
                return false;
            }
            if ($this->require_label_printing
                && ! app(\App\Services\ManualLabelWorkflow::class)->labelsDelivered($this)) {
                return false;
            }
            if ($this->production_packing_status !== 'packed') {
                return false;
            }
        } else {
            // Other types: material export (or skipped) → production packing
            if ($this->material_export_status !== 'exported' && $this->material_export_status !== 'skipped') {
                return false;
            }
            if ($this->production_packing_status !== 'packed') {
                return false;
            }
        }

        return true;
    }
}