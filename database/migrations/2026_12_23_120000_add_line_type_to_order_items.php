<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('order_items', function (Blueprint $table) {
            // Line type for MIX orders: null = use order_type logic, or DLT/DLSC/VTCT/TPCN
            $table->enum('line_type', ['DLT', 'DLSC', 'VTCT', 'TPCN'])->nullable()->comment('Loại hàng của dòng (cho đơn MIX)');
            
            // Per-line label printing requirement (only for DLT lines in MIX orders)
            $table->boolean('require_label_printing')->default(false)->comment('Yêu cầu in nhãn cho dòng này');
            
            // Per-line workflow status tracking for MIX orders
            $table->enum('material_export_status', ['pending', 'exported', 'skipped'])->default('pending')->comment('Trạng thái xuất nguyên liệu');
            $table->enum('label_print_status', ['pending', 'printed', 'skipped'])->default('pending')->comment('Trạng thái in nhãn');
            $table->enum('production_packing_status', ['pending', 'packed', 'skipped'])->default('pending')->comment('Trạng thái đóng gói sản xuất');
            
            $table->datetime('material_exported_at')->nullable();
            $table->datetime('label_printed_at')->nullable();
            $table->datetime('production_packed_at')->nullable();
        });
    }

    public function down(): void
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
};
