<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        $groups = DB::table('material_lots as lots')
            ->join('purchase_order_items as items', 'items.id', '=', 'lots.purchase_order_item_id')
            ->where('lots.status', 'active')
            ->whereNotNull('lots.stock_receipt_code')
            ->whereNotNull('lots.stock_received_at')
            ->whereNull('lots.material_stock_receipt_id')
            ->selectRaw('items.purchase_order_id, DATE(lots.stock_received_at) as receipt_date')
            ->groupBy('items.purchase_order_id', DB::raw('DATE(lots.stock_received_at)'))
            ->havingRaw('COUNT(*) > 1')
            ->get();

        foreach ($groups as $group) {
            DB::transaction(function () use ($group) {
                $orderId = $group->purchase_order_id;
                DB::table('purchase_orders')->where('id', $orderId)->lockForUpdate()->first();
                $lots = DB::table('material_lots')
                    ->whereIn('purchase_order_item_id', DB::table('purchase_order_items')->where('purchase_order_id', $orderId)->select('id'))
                    ->where('status', 'active')
                    ->whereNotNull('stock_receipt_code')
                    ->whereDate('stock_received_at', $group->receipt_date)
                    ->whereNull('material_stock_receipt_id')
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get();
                if ($lots->count() < 2) {
                    return;
                }

                $receiptId = DB::table('material_stock_receipts')->insertGetId([
                    'receipt_code' => (string) Str::uuid(),
                    'purchase_order_id' => $orderId,
                    'is_historical_group' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                DB::table('material_stock_receipts')->where('id', $receiptId)->update([
                    'receipt_code' => 'IN-MAT-H'.str_pad((string) $receiptId, 6, '0', STR_PAD_LEFT),
                ]);
                DB::table('material_lots')->whereIn('id', $lots->pluck('id'))->update(['material_stock_receipt_id' => $receiptId]);
            });
        }
    }

    public function down(): void
    {
        DB::transaction(function () {
            $ids = DB::table('material_stock_receipts')->where('is_historical_group', true)->pluck('id');
            DB::table('material_lots')->whereIn('material_stock_receipt_id', $ids)->update(['material_stock_receipt_id' => null]);
            DB::table('material_stock_receipts')->whereIn('id', $ids)->delete();
        });
    }
};
