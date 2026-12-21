<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('warehouse_stock_issues', function (Blueprint $table) {
            $table->id();
            $table->string('type', 20);
            $table->foreignId('production_order_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('delivery_assignment_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reference_code');
            $table->string('recipient');
            $table->timestamps();
        });

        Schema::create('warehouse_stock_issue_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('warehouse_stock_issue_id')->constrained()->cascadeOnDelete();
            $table->string('item_name');
            $table->string('item_sku')->nullable();
            $table->string('lot_label')->nullable();
            $table->string('unit')->nullable();
            $table->decimal('quantity', 20, 4);
            $table->string('source_type');
            $table->unsignedBigInteger('source_id');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('warehouse_stock_issue_items');
        Schema::dropIfExists('warehouse_stock_issues');
    }
};
