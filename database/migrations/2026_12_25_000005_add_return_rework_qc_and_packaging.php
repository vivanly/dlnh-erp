<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales_order_return_items', function (Blueprint $table) {
            $table->string('status', 64)->default('pending_inspection')->change();
            $table->foreignId('rework_finished_batch_id')->nullable()->constrained('production_finished_batches')->nullOnDelete();
            $table->string('rework_qc_result', 16)->nullable();
            $table->string('rework_qc_report')->nullable();
            $table->date('rework_qc_date')->nullable();
            $table->string('rework_qc_report_file')->nullable();
            $table->text('rework_qc_note')->nullable();
            $table->foreignId('rework_qc_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('rework_qc_at')->nullable();
            $table->decimal('rework_packaging_quantity', 15, 4)->nullable();
            $table->text('rework_packaging_note')->nullable();
            $table->foreignId('rework_packaged_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('rework_packaged_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('sales_order_return_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('rework_finished_batch_id');
            $table->dropConstrainedForeignId('rework_qc_by');
            $table->dropConstrainedForeignId('rework_packaged_by');
            $table->dropColumn([
                'rework_qc_result', 'rework_qc_report', 'rework_qc_date', 'rework_qc_report_file',
                'rework_qc_note', 'rework_qc_at', 'rework_packaging_quantity', 'rework_packaging_note', 'rework_packaged_at',
            ]);
            $table->string('status', 32)->default('pending_inspection')->change();
        });
    }
};
