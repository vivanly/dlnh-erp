<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('production_finished_batches', function (Blueprint $table) {
            $table->timestamp('qc_approved_at')->nullable()->after('qc_result');
            $table->foreignId('qc_approved_by')->nullable()->after('qc_approved_at')->constrained('users')->nullOnDelete();
        });

        DB::table('production_finished_batches')
            ->whereNotNull('qa_approved_at')
            ->update([
                'qc_approved_at' => DB::raw('qa_approved_at'),
                'qc_approved_by' => DB::raw('qa_approved_by'),
            ]);
    }

    public function down(): void
    {
        Schema::table('production_finished_batches', function (Blueprint $table) {
            $table->dropConstrainedForeignId('qc_approved_by');
            $table->dropColumn('qc_approved_at');
        });
    }
};
