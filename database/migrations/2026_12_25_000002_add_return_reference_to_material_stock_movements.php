<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('material_stock_movements', function (Blueprint $table) {
            $table->foreignId('sales_order_return_item_id')
                ->nullable()
                ->after('order_item_id')
                ->constrained('sales_order_return_items')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('material_stock_movements', function (Blueprint $table) {
            $table->dropConstrainedForeignId('sales_order_return_item_id');
        });
    }
};
