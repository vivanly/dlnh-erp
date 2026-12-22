<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales_order_change_requests', function (Blueprint $table) {
            $table->string('change_code', 50)->nullable()->unique()->after('order_id');
        });

        foreach (DB::table('sales_order_change_requests')->whereNull('change_code')->get(['id', 'created_at']) as $request) {
            $date = $request->created_at ? substr((string) $request->created_at, 0, 10) : date('Y-m-d');
            DB::table('sales_order_change_requests')
                ->where('id', $request->id)
                ->update(['change_code' => 'SOC-'.str_replace('-', '', $date).'-'.$request->id]);
        }

        Schema::table('sales_order_change_requests', function (Blueprint $table) {
            $table->string('change_code', 50)->nullable(false)->change();
        });
    }

    public function down(): void
    {
        Schema::table('sales_order_change_requests', function (Blueprint $table) {
            $table->dropUnique(['change_code']);
            $table->dropColumn('change_code');
        });
    }
};
