<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('production_makeup_plans', function (Blueprint $table) {
            $table->id();
            $table->string('plan_code')->unique();
            $table->string('status', 32)->default('pending_approval');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->timestamps();
            $table->index(['status', 'created_at']);
        });

        Schema::create('production_makeup_plan_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('production_makeup_plan_id');
            $table->foreign('production_makeup_plan_id', 'makeup_lines_plan_fk')
                ->references('id')
                ->on('production_makeup_plans')
                ->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->decimal('planned_quantity', 15, 4);
            $table->string('unit', 32);
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->unique(['production_makeup_plan_id', 'product_id'], 'makeup_plan_lines_plan_product_unique');
        });

        Schema::create('production_makeup_plan_demands', function (Blueprint $table) {
            $table->id();
            $table->foreignId('production_makeup_plan_line_id');
            $table->foreign('production_makeup_plan_line_id', 'makeup_demands_line_fk')
                ->references('id')
                ->on('production_makeup_plan_lines')
                ->cascadeOnDelete();
            $table->foreignId('order_item_id')->constrained()->restrictOnDelete();
            $table->decimal('planned_quantity', 15, 4);
            $table->decimal('allocated_quantity', 15, 4)->default(0);
            $table->timestamps();
            $table->unique(['production_makeup_plan_line_id', 'order_item_id'], 'makeup_demands_line_item_unique');
        });

        Schema::table('production_orders', function (Blueprint $table) {
            $table->foreignId('production_makeup_plan_line_id')
                ->nullable()
                ->after('production_monthly_plan_line_id')
                ->constrained('production_makeup_plan_lines')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('production_orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('production_makeup_plan_line_id');
        });

        Schema::dropIfExists('production_makeup_plan_demands');
        Schema::dropIfExists('production_makeup_plan_lines');
        Schema::dropIfExists('production_makeup_plans');
    }
};
