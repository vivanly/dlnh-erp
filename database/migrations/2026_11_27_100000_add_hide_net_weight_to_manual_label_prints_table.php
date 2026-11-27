<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('manual_label_prints', function (Blueprint $table) {
            $table->boolean('hide_net_weight')->default(false)->after('net_weight');
        });
    }

    public function down(): void
    {
        Schema::table('manual_label_prints', function (Blueprint $table) {
            $table->dropColumn('hide_net_weight');
        });
    }
};
