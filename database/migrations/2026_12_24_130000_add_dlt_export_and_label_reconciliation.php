<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->timestamp('material_exported_at')->nullable();
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->unsignedInteger('required_label_count')->nullable();
        });

        Schema::table('manual_label_prints', function (Blueprint $table) {
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('order_item_id')->nullable()->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('manual_label_prints', function (Blueprint $table) {
            $table->dropConstrainedForeignId('order_id');
            $table->dropConstrainedForeignId('order_item_id');
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->dropColumn('required_label_count');
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn('material_exported_at');
        });
    }
};
