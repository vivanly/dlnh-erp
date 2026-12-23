<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddLineTypeToOrderItems extends Migration
{
    public function up()
    {
        Schema::table('order_items', function (Blueprint $table) {
            // Per-line type tracking for MIX orders
            $table->enum('line_type', ['DLT', 'DLSC', 'VTCT', 'TPCN'])->nullable()->after('order_id');
            
            // Label printing requirement (for DLT lines in MIX orders)
            $table->boolean('require_label_printing')->default(false)->after('line_type');
            
            // Per-line workflow status tracking
            $table->enum('material_export_status', ['pending', 'exported', 'failed'])->default('pending')->after('require_label_printing');
            $table->enum('label_print_status', ['pending', 'printed', 'failed'])->default('pending')->after('material_export_status');
            $table->enum('production_packing_status', ['pending', 'packed', 'failed'])->default('pending')->after('label_print_status');
            
            // Timestamps for workflow steps
            $table->timestamp('material_exported_at')->nullable()->after('production_packing_status');
            $table->timestamp('label_printed_at')->nullable()->after('material_exported_at');
            $table->timestamp('production_packed_at')->nullable()->after('label_printed_at');
        });
    }

    public function down()
    {
        Schema::table('order_items', function (Blueprint $table) {
            $table->dropColumn([
                'line_type',
                'require_label_printing',
                'material_export_status',
                'label_print_status',
                'production_packing_status',
                'material_exported_at',
                'label_printed_at',
                'production_packed_at',
            ]);
        });
    }
}
