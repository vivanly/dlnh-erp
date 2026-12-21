<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('production_stock_receipts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('inventory_movement_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->foreignId('production_finished_batch_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('production_order_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('production_code');
            $table->string('item_name');
            $table->string('item_sku')->nullable();
            $table->string('classification');
            $table->string('batch_number');
            $table->date('mfg_date')->nullable();
            $table->date('exp_date')->nullable();
            $table->string('unit');
            $table->decimal('quantity', 20, 4);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('production_stock_receipts');
    }
};
