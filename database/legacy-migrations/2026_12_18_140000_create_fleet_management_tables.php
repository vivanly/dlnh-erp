<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fleet_vehicles', function (Blueprint $table) {
            $table->id();
            $table->string('plate', 30)->unique();
            $table->string('name');
            $table->foreignId('driver_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedBigInteger('odometer_km')->default(0);
            $table->date('inspection_due_date')->nullable();
            $table->date('maintenance_due_date')->nullable();
            $table->unsignedBigInteger('maintenance_due_km')->nullable();
            $table->boolean('active')->default(true);
            $table->text('note')->nullable();
            $table->timestamps();
        });

        Schema::create('fleet_trips', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vehicle_id')->constrained('fleet_vehicles')->restrictOnDelete();
            $table->foreignId('driver_id')->constrained('users')->restrictOnDelete();
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->text('stops');
            $table->string('status', 20)->default('planned');
            $table->text('note')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->index(['vehicle_id', 'starts_at', 'ends_at']);
        });

        Schema::create('fleet_services', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vehicle_id')->constrained('fleet_vehicles')->restrictOnDelete();
            $table->string('type', 20);
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->string('description');
            $table->string('status', 20)->default('planned');
            $table->decimal('cost', 16, 2)->nullable();
            $table->unsignedBigInteger('odometer_km')->nullable();
            $table->text('note')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->index(['vehicle_id', 'starts_at', 'ends_at']);
        });

        Schema::create('fleet_fuel_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vehicle_id')->constrained('fleet_vehicles')->restrictOnDelete();
            $table->date('filled_on');
            $table->unsignedBigInteger('odometer_km');
            $table->decimal('litres', 12, 3);
            $table->decimal('unit_price', 14, 2);
            $table->decimal('total_cost', 16, 2);
            $table->text('note')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->index(['vehicle_id', 'filled_on']);
        });

        Schema::table('delivery_assignments', function (Blueprint $table) {
            $table->foreignId('fleet_trip_id')->nullable()->constrained('fleet_trips')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('delivery_assignments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('fleet_trip_id');
        });
        Schema::dropIfExists('fleet_fuel_entries');
        Schema::dropIfExists('fleet_services');
        Schema::dropIfExists('fleet_trips');
        Schema::dropIfExists('fleet_vehicles');
    }
};
