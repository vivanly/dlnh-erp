<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('production_makeup_plan_lines', function (Blueprint $table) {
            $table->string('proposed_batch_number', 255)->nullable()->after('ppcb_id');
            $table->date('proposed_mfg_date')->nullable()->after('proposed_batch_number');
            $table->date('proposed_exp_date')->nullable()->after('proposed_mfg_date');
        });
    }

    public function down(): void
    {
        Schema::table('production_makeup_plan_lines', function (Blueprint $table) {
            $table->dropColumn([
                'proposed_batch_number',
                'proposed_mfg_date',
                'proposed_exp_date',
            ]);
        });
    }
};
