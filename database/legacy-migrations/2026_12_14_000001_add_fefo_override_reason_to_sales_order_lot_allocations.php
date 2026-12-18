<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales_order_lot_allocations', function (Blueprint $table) {
            $table->string('fefo_override_reason', 1000)->nullable();
            $table->string('order_priority_override_reason', 1000)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('sales_order_lot_allocations', function (Blueprint $table) {
            $table->dropColumn(['fefo_override_reason', 'order_priority_override_reason']);
        });
    }
};
