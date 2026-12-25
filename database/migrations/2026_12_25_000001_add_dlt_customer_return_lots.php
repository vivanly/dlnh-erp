<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales_order_return_items', function (Blueprint $table) {
            $table->dropForeign(['sales_order_lot_allocation_id']);
            $table->foreignId('sales_order_lot_allocation_id')->nullable()->change();
            $table->foreign('sales_order_lot_allocation_id')
                ->references('id')->on('sales_order_lot_allocations')->restrictOnDelete();
            $table->string('raw_material_batch', 255)->nullable()->after('sales_order_lot_allocation_id');
        });
    }

    public function down(): void
    {
        Schema::table('sales_order_return_items', function (Blueprint $table) {
            $table->dropColumn('raw_material_batch');
            $table->dropForeign(['sales_order_lot_allocation_id']);
            $table->foreignId('sales_order_lot_allocation_id')->nullable(false)->change();
            $table->foreign('sales_order_lot_allocation_id')
                ->references('id')->on('sales_order_lot_allocations')->restrictOnDelete();
        });
    }
};
