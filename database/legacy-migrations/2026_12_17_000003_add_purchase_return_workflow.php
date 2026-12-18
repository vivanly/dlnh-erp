<?php

use App\Models\PurchaseOrder;
use App\Services\PurchaseOrderWorkflow;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('material_lots', function (Blueprint $table) {
            $table->foreignId('parent_lot_id')->nullable()->constrained('material_lots')->restrictOnDelete();
            $table->decimal('qc_passed_quantity', 15, 4)->nullable();
            $table->string('return_resolution', 16)->nullable();
            $table->foreignId('return_decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('return_decided_at')->nullable();
        });
        Schema::table('supplier_return_orders', function (Blueprint $table) {
            $table->string('resolution', 16)->nullable();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('resolved_at')->nullable();
        });

        PurchaseOrder::where('status', 'completed')
            ->whereHas('items.materialLots')
            ->chunkById(100, function ($orders) {
                foreach ($orders as $order) {
                    DB::transaction(function () use ($order) {
                        $locked = PurchaseOrder::whereKey($order->id)->lockForUpdate()->firstOrFail();
                        app(PurchaseOrderWorkflow::class)->sync($locked, true);
                    });
                }
            });
    }

    public function down(): void
    {
        Schema::table('supplier_return_orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('resolved_by');
            $table->dropColumn(['resolution', 'resolved_at']);
        });
        Schema::table('material_lots', function (Blueprint $table) {
            $table->dropConstrainedForeignId('return_decided_by');
            $table->dropColumn(['qc_passed_quantity', 'return_resolution', 'return_decided_at']);
            $table->dropConstrainedForeignId('parent_lot_id');
        });
    }
};
