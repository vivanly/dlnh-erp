<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('delivery_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->string('vehicle_plate', 30);
            $table->foreignId('driver_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('driver_name')->nullable();
            $table->string('driver_phone', 30)->nullable();
            $table->date('scheduled_date');
            $table->text('note')->nullable();
            $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('shipped_at')->nullable();
            $table->timestamps();

            $table->index(['order_id', 'shipped_at']);
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->timestamp('delivery_confirmed_at')->nullable();
            $table->foreignId('delivery_confirmed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('delivery_issue_note')->nullable();
            $table->timestamp('delivery_issue_reported_at')->nullable();
            $table->timestamp('locked_at')->nullable();
            $table->foreignId('locked_by')->nullable()->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('delivery_confirmed_by');
            $table->dropConstrainedForeignId('locked_by');
            $table->dropColumn(['delivery_confirmed_at', 'delivery_issue_note', 'delivery_issue_reported_at', 'locked_at']);
        });

        Schema::dropIfExists('delivery_assignments');
    }
};
