<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('production_label_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('production_order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['production_order_id', 'created_at']);
        });

        Schema::create('production_label_request_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('production_label_request_id');
            $table->foreign('production_label_request_id', 'pl_request_lines_request_fk')
                ->references('id')->on('production_label_requests')->cascadeOnDelete();
            $table->string('pack_spec', 64);
            $table->unsignedInteger('labels_requested');
            $table->timestamps();
        });

        Schema::create('production_label_prints', function (Blueprint $table) {
            $table->id();
            $table->foreignId('production_label_request_line_id');
            $table->foreign('production_label_request_line_id', 'pl_prints_request_line_fk')
                ->references('id')->on('production_label_request_lines')->cascadeOnDelete();
            $table->unsignedInteger('copies_count');
            $table->json('label_data');
            $table->foreignId('printed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('production_label_deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('production_label_print_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('quantity');
            $table->string('kind', 8)->default('out');
            $table->string('received_by')->nullable();
            $table->string('note')->nullable();
            $table->foreignId('delivered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('delivered_at')->useCurrent();
            $table->timestamps();
        });

        Schema::create('production_label_packagings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('production_label_request_line_id');
            $table->foreign('production_label_request_line_id', 'pl_pack_request_line_fk')
                ->references('id')->on('production_label_request_lines')->cascadeOnDelete();
            $table->unsignedInteger('quantity');
            $table->foreignId('packaged_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('packaged_at')->useCurrent();
            $table->timestamps();
        });

        Schema::table('production_orders', function (Blueprint $table) {
            $table->decimal('packaging_loss_quantity', 12, 4)->default(0);
            $table->text('packaging_loss_reason')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('production_orders', function (Blueprint $table) {
            $table->dropColumn(['packaging_loss_quantity', 'packaging_loss_reason']);
        });

        Schema::dropIfExists('production_label_packagings');
        Schema::dropIfExists('production_label_deliveries');
        Schema::dropIfExists('production_label_prints');
        Schema::dropIfExists('production_label_request_lines');
        Schema::dropIfExists('production_label_requests');
    }
};
