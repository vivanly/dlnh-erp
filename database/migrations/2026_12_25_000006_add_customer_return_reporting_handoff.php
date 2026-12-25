<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales_order_returns', function (Blueprint $table) {
            $table->foreignId('reported_by')->nullable()->after('order_id')->constrained('users')->nullOnDelete();
            $table->timestamp('reported_at')->nullable()->after('reported_by');
            $table->foreignId('received_by')->nullable()->change();
            $table->timestamp('received_at')->nullable()->change();
        });

        Schema::table('sales_order_return_items', function (Blueprint $table) {
            $table->decimal('reported_quantity', 15, 4)->default(0)->after('quantity');
            $table->string('return_type', 32)->nullable()->after('reported_quantity');
            $table->text('return_reason')->nullable()->after('return_type');
        });

        DB::table('sales_order_return_items')->update(['reported_quantity' => DB::raw('quantity')]);
    }

    public function down(): void
    {
        Schema::table('sales_order_return_items', function (Blueprint $table) {
            $table->dropColumn(['reported_quantity', 'return_type', 'return_reason']);
        });

        Schema::table('sales_order_returns', function (Blueprint $table) {
            $table->dropConstrainedForeignId('reported_by');
            $table->foreignId('received_by')->nullable(false)->change();
            $table->timestamp('received_at')->nullable(false)->change();
        });
    }
};
