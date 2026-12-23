<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $columns = [
            'cancelled_at' => ! Schema::hasColumn('warehouse_stock_adjustments', 'cancelled_at'),
            'cancelled_by' => ! Schema::hasColumn('warehouse_stock_adjustments', 'cancelled_by'),
            'cancellation_reason' => ! Schema::hasColumn('warehouse_stock_adjustments', 'cancellation_reason'),
        ];
        $hasCancelledByForeignKey = collect(Schema::getForeignKeys('warehouse_stock_adjustments'))
            ->contains(fn ($foreignKey) => $foreignKey['name'] === 'wsa_cancelled_by_fk');

        if (in_array(true, $columns, true) || ! $hasCancelledByForeignKey) {
            Schema::table('warehouse_stock_adjustments', function (Blueprint $table) use ($columns, $hasCancelledByForeignKey) {
                if ($columns['cancelled_at']) {
                    $table->timestamp('cancelled_at')->nullable();
                }
                if ($columns['cancelled_by']) {
                    $table->unsignedBigInteger('cancelled_by')->nullable();
                }
                if ($columns['cancellation_reason']) {
                    $table->text('cancellation_reason')->nullable();
                }
                if (! $hasCancelledByForeignKey) {
                    $table->foreign('cancelled_by', 'wsa_cancelled_by_fk')
                        ->references('id')->on('users')->nullOnDelete();
                }
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('warehouse_stock_adjustments')) {
            return;
        }

        $hasCancelledByForeignKey = collect(Schema::getForeignKeys('warehouse_stock_adjustments'))
            ->contains(fn ($foreignKey) => $foreignKey['name'] === 'wsa_cancelled_by_fk');

        Schema::table('warehouse_stock_adjustments', function (Blueprint $table) use ($hasCancelledByForeignKey) {
            if ($hasCancelledByForeignKey) {
                $table->dropForeign('wsa_cancelled_by_fk');
            }
            $columnsToDrop = array_values(array_filter(
                ['cancelled_at', 'cancelled_by', 'cancellation_reason'],
                fn ($column) => Schema::hasColumn('warehouse_stock_adjustments', $column),
            ));
            if ($columnsToDrop !== []) {
                $table->dropColumn($columnsToDrop);
            }
        });
    }
};
