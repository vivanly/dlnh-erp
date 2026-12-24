<?php

namespace App\Services;

use App\Models\ManualLabelPrint;
use App\Models\OrderItem;
use Illuminate\Support\Facades\DB;

class ManualLabelWorkflow
{
    public function printedCount(OrderItem $item): int
    {
        return (int) ManualLabelPrint::where('order_item_id', $item->id)->sum('copies_count');
    }

    public function deliveredCount(OrderItem $item): int
    {
        return (int) DB::table('manual_label_deliveries')
            ->join('manual_label_prints', 'manual_label_prints.id', '=', 'manual_label_deliveries.manual_label_print_id')
            ->where('manual_label_prints.order_item_id', $item->id)
            ->selectRaw("COALESCE(SUM(CASE WHEN manual_label_deliveries.kind = 'out' THEN manual_label_deliveries.quantity ELSE -manual_label_deliveries.quantity END), 0) as delivered")
            ->value('delivered');
    }

    public function labelsPrinted(OrderItem $item): bool
    {
        return ! $item->require_label_printing
            || ((int) $item->required_label_count > 0 && $this->printedCount($item) >= (int) $item->required_label_count);
    }

    public function labelsDelivered(OrderItem $item): bool
    {
        return $this->labelsPrinted($item)
            && (! $item->require_label_printing
                || $this->deliveredCount($item) >= (int) $item->required_label_count);
    }

    public function syncPrintedStatus(OrderItem $item): void
    {
        if (! $item->require_label_printing || ! $this->labelsPrinted($item)) {
            return;
        }

        $item->update([
            'label_print_status' => 'printed',
            'label_printed_at' => $item->label_printed_at ?? now(),
        ]);

        $order = $item->order;
        if ($order->order_type === 'DLT' && $order->require_label_printing
            && $order->items()->where('require_label_printing', true)->where('label_print_status', '!=', 'printed')->doesntExist()) {
            $order->update(['label_printed_at' => $order->label_printed_at ?? now()]);
        }
    }

}
