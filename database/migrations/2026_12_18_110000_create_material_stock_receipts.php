<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('material_stock_receipts', function (Blueprint $table) {
            $table->id();
            $table->string('receipt_code')->unique();
            $table->foreignId('purchase_order_id')->constrained('purchase_orders');
            $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('received_at')->nullable();
            $table->boolean('is_historical_group')->default(false);
            $table->timestamps();
        });

        Schema::table('material_lots', function (Blueprint $table) {
            $table->foreignId('material_stock_receipt_id')->nullable()->constrained('material_stock_receipts');
        });
    }

    public function down(): void
    {
        Schema::table('material_lots', function (Blueprint $table) {
            $table->dropConstrainedForeignId('material_stock_receipt_id');
        });

        Schema::dropIfExists('material_stock_receipts');
    }
};
