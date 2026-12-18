<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PurchaseOrderItem extends Model
{
    use HasFactory;

    protected $table = 'purchase_order_items';

    protected $fillable = [
        'purchase_order_id',
        'product_id',
        'material_type',
        'material_id',
        'quantity',
        'unit',
        'unit_price',
        'total_price',
    ];

    // Quan hệ ngược lại với Đơn mua hàng
    public function purchaseOrder()
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    // Quan hệ với Vị thuốc / Dược liệu
    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function rawMaterial()
    {
        return $this->belongsTo(RawMaterial::class, 'material_id');
    }

    public function accessory()
    {
        return $this->belongsTo(Accessory::class, 'material_id');
    }

    public function ingredient()
    {
        return $this->belongsTo(Ingredient::class, 'material_id');
    }

    public function excipient()
    {
        return $this->belongsTo(Excipient::class, 'material_id');
    }

    public function packagingMaterial()
    {
        return $this->belongsTo(PackagingMaterial::class, 'material_id');
    }

    public function materialLots()
    {
        return $this->hasMany(MaterialLot::class, 'purchase_order_item_id');
    }

    public function supplierReturns()
    {
        return $this->hasMany(SupplierReturnOrder::class, 'purchase_order_item_id');
    }

    public static function catalogExists(string $type, int $id): bool
    {
        if ($type === 'product') {
            return Product::whereKey($id)->exists();
        }

        $model = CatalogItem::modelForType($type);

        return $model !== null && $model::whereKey($id)->exists();
    }

    public static function catalogColumns(string $type, int $id): array
    {
        return $type === 'product'
            ? ['product_id' => $id, 'material_type' => null, 'material_id' => null]
            : ['product_id' => null, 'material_type' => CatalogItem::codeForType($type), 'material_id' => $id];
    }

    // Resolve the catalog behind a purchase-order line.
    public function getCatalogItemAttribute()
    {
        return $this->material_type
            ? CatalogItem::findByType($this->material_type, (int) $this->material_id)
            : $this->product;
    }

    public function getItemTypeAttribute(): string
    {
        return $this->material_type ?: 'product';
    }

    public function getItemTypeLabelAttribute(): string
    {
        return $this->material_type
            ? CatalogItem::labelForType($this->item_type)
            : 'Dược liệu / Sản phẩm';
    }

    // Lượng đã xử lý (đạt + trả) của dòng hàng, kể cả các nhóm vật tư
    public function processedQuantity(): float
    {
        if ($this->material_type) {
            return (float) MaterialStockMovement::where('purchase_order_item_id', $this->id)
                ->where('material_type', CatalogItem::normalizeType($this->material_type))
                ->whereIn('movement_type', ['RECEIVE_PURCHASE', 'REJECT_PURCHASE'])
                ->sum('quantity')
                + (float) MaterialLot::where('purchase_order_item_id', $this->id)
                    ->where('status', '<>', 'active')
                    ->sum('quantity')
                - (float) SupplierReturnOrder::where('purchase_order_item_id', $this->id)
                    ->where('status', 'dispatched')
                    ->where('resolution', 'replace')
                    ->sum('quantity');
        }

        return (float) GoodsReceiptItem::where('purchase_order_item_id', $this->id)
            ->selectRaw('COALESCE(SUM(received_quantity + returned_quantity), 0) as q')
            ->value('q');
    }

    public function materialMovements()
    {
        return $this->hasMany(MaterialStockMovement::class, 'purchase_order_item_id')
            ->whereIn('movement_type', ['RECEIVE_PURCHASE', 'REJECT_PURCHASE', MaterialStockMovement::REJECT_PURCHASE_REPLACE]);
    }

    public function goodsReceiptItems()
    {
        return $this->hasMany(GoodsReceiptItem::class, 'purchase_order_item_id');
    }
}
