<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('supplier_batches', function (Blueprint $table) {
            $table->timestamp('warehouse_recorded_at')->nullable();
            $table->foreignId('warehouse_recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('coa_review_status')->default('pending');
            $table->text('coa_review_notes')->nullable();
            $table->timestamp('coa_reviewed_at')->nullable();
            $table->foreignId('coa_reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('qc_result')->nullable();
            $table->string('qc_report_number')->nullable();
            $table->date('qc_date')->nullable();
            $table->string('qc_report_file')->nullable();
            $table->text('qc_note')->nullable();
            $table->timestamp('qc_recorded_at')->nullable();
            $table->foreignId('qc_recorded_by')->nullable()->constrained('users')->nullOnDelete();
        });

        Schema::create('supplier_batch_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supplier_batch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('event_type');
            $table->json('details')->nullable();
            $table->timestamps();
            $table->index(['supplier_batch_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_batch_events');

        Schema::table('supplier_batches', function (Blueprint $table) {
            $table->dropConstrainedForeignId('warehouse_recorded_by');
            $table->dropConstrainedForeignId('coa_reviewed_by');
            $table->dropConstrainedForeignId('qc_recorded_by');
            $table->dropColumn([
                'warehouse_recorded_at',
                'coa_review_status',
                'coa_review_notes',
                'coa_reviewed_at',
                'qc_result',
                'qc_report_number',
                'qc_date',
                'qc_report_file',
                'qc_note',
                'qc_recorded_at',
            ]);
        });
    }
};
