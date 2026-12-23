<?php

namespace App\Services;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\RawMaterial;
use Illuminate\Support\Collection;

class MixOrderValidator
{
    /**
     * Validate MIX order items - ensure line_type matches product/material type
     */
    public static function validateLineTypes(Order $order): array
    {
        $errors = [];

        if ($order->order_type !== 'MIX') {
            return $errors;
        }

        foreach ($order->items as $item) {
            if (!$item->line_type) {
                $errors[] = "Dòng sản phẩm #{$item->id} chưa chọn loại hàng";
                continue;
            }

            // Validate that product/material type matches line_type
            if ($item->line_type === 'DLT') {
                if (!$item->raw_material_id) {
                    $errors[] = "Dòng DLT #{$item->id} phải chọn nguyên liệu";
                    continue;
                }

                $material = RawMaterial::find($item->raw_material_id);
                if (!$material) {
                    $errors[] = "Dòng DLT #{$item->id} - Nguyên liệu không tồn tại";
                    continue;
                }

                // Check if material type matches DLT
                if (!self::isMaterialDlt($material)) {
                    $errors[] = "Dòng DLT #{$item->id} - Nguyên liệu '{$material->name}' không phải là DLT";
                }
            } else {
                if (!$item->product_id) {
                    $errors[] = "Dòng {$item->line_type} #{$item->id} phải chọn sản phẩm";
                    continue;
                }

                $product = Product::find($item->product_id);
                if (!$product) {
                    $errors[] = "Dòng {$item->line_type} #{$item->id} - Sản phẩm không tồn tại";
                    continue;
                }

                // Check if product type matches line_type
                if (!self::isProductType($product, $item->line_type)) {
                    $errors[] = "Dòng {$item->line_type} #{$item->id} - Sản phẩm '{$product->name}' không phải loại {$item->line_type}";
                }
            }
        }

        return $errors;
    }

    /**
     * Check if a RawMaterial is DLT type
     */
    private static function isMaterialDlt(RawMaterial $material): bool
    {
        // Assumes RawMaterial has a 'type' or 'classification' field
        // Adjust based on actual schema
        return $material->type === 'DLT' || str_contains(strtolower($material->classification ?? ''), 'dlt');
    }

    /**
     * Check if a Product matches the given type (DLSC, VTCT, TPCN)
     */
    private static function isProductType(Product $product, string $lineType): bool
    {
        // Assumes Product has a 'type' or 'product_type' field
        // Adjust based on actual schema
        $productType = $product->product_type ?? $product->type ?? '';

        return match ($lineType) {
            'DLSC' => $productType === 'DLSC' || str_contains(strtolower($productType), 'dlsc'),
            'VTCT' => $productType === 'VTCT',
            'TPCN' => $productType === 'TPCN',
            default => false,
        };
    }

    /**
     * Validate that all required fields for DLT lines are set
     */
    public static function validateDltLines(Order $order): array
    {
        $errors = [];

        if ($order->order_type !== 'MIX') {
            return $errors;
        }

        foreach ($order->items()->where('line_type', 'DLT')->get() as $item) {
            // DLT lines should not have PPCB
            if ($item->ppcb_id !== null) {
                $errors[] = "Dòng DLT #{$item->id} không được có PPCB";
            }

            // DLT lines should have require_label_printing set
            // (can be true or false, but should be explicit)
            // - Already handled by default value in migration
        }

        return $errors;
    }

    /**
     * Validate that all items in MIX order ready for processing
     */
    public static function validateMixOrderReadyForProcessing(Order $order): array
    {
        $errors = [];

        if ($order->order_type !== 'MIX') {
            return $errors;
        }

        // Validate line types
        $errors = array_merge($errors, self::validateLineTypes($order));

        // Validate DLT-specific requirements
        $errors = array_merge($errors, self::validateDltLines($order));

        return $errors;
    }
}
