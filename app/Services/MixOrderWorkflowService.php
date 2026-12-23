<?php

namespace App\Services;

use App\Models\Order;
use App\Models\OrderItem;
use Illuminate\Database\Eloquent\Collection;

class MixOrderWorkflowService
{
    /**
     * Transition a MIX order item through material export
     */
    public static function markItemMaterialExported(OrderItem $item): void
    {
        if ($item->order->order_type !== 'MIX') {
            throw new \DomainException('Non-MIX orders do not support per-line material export tracking');
        }

        $item->update([
            'material_export_status' => 'exported',
            'material_exported_at' => now(),
        ]);
    }

    /**
     * Skip material export for non-DLT lines if applicable
     */
    public static function skipItemMaterialExport(OrderItem $item): void
    {
        if ($item->order->order_type !== 'MIX') {
            throw new \DomainException('Non-MIX orders do not support per-line material export tracking');
        }

        $item->update([
            'material_export_status' => 'skipped',
        ]);
    }

    /**
     * Mark item label printing as done
     */
    public static function markItemLabelPrinted(OrderItem $item): void
    {
        if ($item->order->order_type !== 'MIX') {
            throw new \DomainException('Non-MIX orders do not support per-line label printing tracking');
        }

        if (!$item->require_label_printing) {
            throw new \DomainException('Item does not require label printing');
        }

        $item->update([
            'label_print_status' => 'printed',
            'label_printed_at' => now(),
        ]);
    }

    /**
     * Skip label printing for items that don't require it
     */
    public static function skipItemLabelPrinting(OrderItem $item): void
    {
        if ($item->order->order_type !== 'MIX') {
            throw new \DomainException('Non-MIX orders do not support per-line label printing tracking');
        }

        if ($item->require_label_printing) {
            throw new \DomainException('Item requires label printing, cannot skip');
        }

        $item->update([
            'label_print_status' => 'skipped',
        ]);
    }

    /**
     * Mark item production packing as done
     */
    public static function markItemProductionPacked(OrderItem $item): void
    {
        if ($item->order->order_type !== 'MIX') {
            throw new \DomainException('Non-MIX orders do not support per-line production packing tracking');
        }

        $item->update([
            'production_packing_status' => 'packed',
            'production_packed_at' => now(),
        ]);
    }

    /**
     * Get all DLT items in a MIX order that require label printing
     */
    public static function getDltItemsRequiringLabelPrint(Order $order): Collection
    {
        if ($order->order_type !== 'MIX') {
            return new Collection();
        }

        return $order->items()
            ->whereIn('line_type', ['DLT', 'DL'])
            ->where('require_label_printing', true)
            ->get();
    }

    /**
     * Get items pending material export
     */
    public static function getItemsPendingMaterialExport(Order $order): Collection
    {
        if ($order->order_type !== 'MIX') {
            return new Collection();
        }

        return $order->items()
            ->where('material_export_status', 'pending')
            ->get();
    }

    /**
     * Get items pending label printing (DLT only)
     */
    public static function getItemsPendingLabelPrint(Order $order): Collection
    {
        if ($order->order_type !== 'MIX') {
            return new Collection();
        }

        return $order->items()
            ->whereIn('line_type', ['DLT', 'DL'])
            ->where('require_label_printing', true)
            ->where('label_print_status', 'pending')
            ->get();
    }

    /**
     * Get items pending production packing
     */
    public static function getItemsPendingProductionPacking(Order $order): Collection
    {
        if ($order->order_type !== 'MIX') {
            return new Collection();
        }

        return $order->items()
            ->where('production_packing_status', 'pending')
            ->get();
    }

    /**
     * Check if a MIX order can proceed to dispatch
     * All items must have completed their workflows
     */
    public static function canMixOrderProceedToDispatch(Order $order): bool
    {
        if ($order->order_type !== 'MIX') {
            return true; // Non-MIX orders use different logic
        }

        return $order->items()
            ->get()
            ->every(fn (OrderItem $item) => $item->isMixProcessingComplete());
    }

    /**
     * Get summary of MIX order processing status per item
     */
    public static function getMixOrderProcessingSummary(Order $order): array
    {
        if ($order->order_type !== 'MIX') {
            return [];
        }

        return $order->items()
            ->map(fn (OrderItem $item) => [
                'id' => $item->id,
                'product_name' => $item->product?->name ?? $item->rawMaterial?->name,
                'line_type' => $item->line_type,
                'material_export_status' => $item->material_export_status,
                'label_print_status' => $item->label_print_status,
                'production_packing_status' => $item->production_packing_status,
                'require_label_printing' => $item->require_label_printing,
                'is_complete' => $item->isMixProcessingComplete(),
            ])
            ->all();
    }
}
