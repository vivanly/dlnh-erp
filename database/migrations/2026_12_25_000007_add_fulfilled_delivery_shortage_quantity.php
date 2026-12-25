<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('delivery_item_outcomes', function (Blueprint $table) {
            $table->decimal('redelivery_fulfilled_quantity', 14, 4)->default(0)->after('redelivery_quantity');
        });
    }

    public function down(): void
    {
        Schema::table('delivery_item_outcomes', function (Blueprint $table) {
            $table->dropColumn('redelivery_fulfilled_quantity');
        });
    }
};
