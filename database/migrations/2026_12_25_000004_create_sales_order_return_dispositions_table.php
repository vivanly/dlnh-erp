<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales_order_return_dispositions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sales_order_return_item_id');
            $table->foreign('sales_order_return_item_id', 'sordisp_item_fk')
                ->references('id')->on('sales_order_return_items')->cascadeOnDelete();
            $table->unique('sales_order_return_item_id', 'sordisp_item_uq');
            $table->string('document_number', 40)->unique();
            $table->string('disposition', 20);
            $table->decimal('quantity', 15, 4);
            $table->foreignId('inventory_movement_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('material_stock_movement_id')->nullable();
            $table->foreign('material_stock_movement_id', 'sordisp_material_move_fk')
                ->references('id')->on('material_stock_movements')->restrictOnDelete();
            $table->foreignId('warehouse_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('note')->nullable();
            $table->timestamp('completed_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sales_order_return_dispositions');
    }
};
