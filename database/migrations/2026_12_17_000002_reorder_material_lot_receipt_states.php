<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('material_lots')
            ->where('status', 'pending_qa')
            ->update(['status' => 'pending_qc_inspection']);

        DB::table('material_lots')
            ->where('material_type', '<>', 'raw_material')
            ->where('status', 'qc_passed_pending_receipt')
            ->update(['status' => 'qa_release_pending']);
    }

    public function down(): void
    {
        DB::table('material_lots')
            ->where('material_type', 'raw_material')
            ->where('status', 'pending_qc_inspection')
            ->whereNull('qc_at')
            ->update(['status' => 'pending_qa']);

        DB::table('material_lots')
            ->where('material_type', '<>', 'raw_material')
            ->where('status', 'qa_release_pending')
            ->update(['status' => 'qc_passed_pending_receipt']);
    }
};
