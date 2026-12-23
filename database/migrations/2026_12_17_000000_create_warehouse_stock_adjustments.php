<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('warehouse_stock_adjustments')) {
            Schema::create('warehouse_stock_adjustments', function (Blueprint $table) {
                $table->id();
                $table->string('adjustment_number')->nullable()->unique();
                $table->string('reason', 500);
                $table->text('note')->nullable();
                $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('warehouse_stock_adjustment_items')) {
            Schema::create('warehouse_stock_adjustment_items', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('warehouse_stock_adjustment_id');
                $table->string('stock_type', 30);
                $table->unsignedBigInteger('product_id')->nullable();
                $table->unsignedBigInteger('supplier_batch_id')->nullable();
                $table->unsignedBigInteger('production_finished_batch_id')->nullable();
                $table->string('material_type', 30)->nullable();
                $table->unsignedBigInteger('material_id')->nullable();
                $table->unsignedBigInteger('material_lot_id')->nullable();
                $table->string('batch_number')->nullable();
                $table->string('item_name');
                $table->string('item_sku')->nullable();
                $table->string('location_label', 100);
                $table->string('lot_label')->nullable();
                $table->decimal('quantity', 15, 4);
                $table->decimal('balance_before', 15, 4);
                $table->string('unit', 32)->nullable();
                $table->timestamps();
            });
        }

        $foreignKeys = collect(Schema::getForeignKeys('warehouse_stock_adjustment_items'))
            ->pluck('name')
            ->all();
        $indexes = collect(Schema::getIndexes('warehouse_stock_adjustment_items'))
            ->pluck('name')
            ->all();

        Schema::table('warehouse_stock_adjustment_items', function (Blueprint $table) use ($foreignKeys, $indexes) {
            if (! in_array('wsa_items_adjustment_fk', $foreignKeys, true)) {
                $table->foreign('warehouse_stock_adjustment_id', 'wsa_items_adjustment_fk')
                    ->references('id')->on('warehouse_stock_adjustments')->cascadeOnDelete();
            }
            if (! in_array('wsa_items_product_fk', $foreignKeys, true)) {
                $table->foreign('product_id', 'wsa_items_product_fk')
                    ->references('id')->on('products')->restrictOnDelete();
            }
            if (! in_array('wsa_items_supplier_batch_fk', $foreignKeys, true)) {
                $table->foreign('supplier_batch_id', 'wsa_items_supplier_batch_fk')
                    ->references('id')->on('supplier_batches')->restrictOnDelete();
            }
            if (! in_array('wsa_items_finished_batch_fk', $foreignKeys, true)) {
                $table->foreign('production_finished_batch_id', 'wsa_items_finished_batch_fk')
                    ->references('id')->on('production_finished_batches')->restrictOnDelete();
            }
            if (! in_array('wsa_items_material_lot_fk', $foreignKeys, true)) {
                $table->foreign('material_lot_id', 'wsa_items_material_lot_fk')
                    ->references('id')->on('material_lots')->nullOnDelete();
            }
            if (! in_array('wsa_items_material_lookup_idx', $indexes, true)) {
                $table->index(['stock_type', 'material_type', 'material_id'], 'wsa_items_material_lookup_idx');
            }
        });

        $hasReferenceType = Schema::hasColumn('material_stock_movements', 'reference_type');
        $hasReferenceId = Schema::hasColumn('material_stock_movements', 'reference_id');
        $hasReferenceIndex = Schema::hasIndex('material_stock_movements', 'material_stock_movement_reference_idx');

        if (! $hasReferenceType || ! $hasReferenceId || ! $hasReferenceIndex) {
            Schema::table('material_stock_movements', function (Blueprint $table) use ($hasReferenceType, $hasReferenceId, $hasReferenceIndex) {
                if (! $hasReferenceType) {
                    $table->string('reference_type', 100)->nullable()->after('user_id');
                }
                if (! $hasReferenceId) {
                    $table->unsignedBigInteger('reference_id')->nullable()->after('reference_type');
                }
                if (! $hasReferenceIndex) {
                    $table->index(['reference_type', 'reference_id'], 'material_stock_movement_reference_idx');
                }
            });
        }
    }

    public function down(): void
    {
        Schema::table('material_stock_movements', function (Blueprint $table) {
            $table->dropIndex('material_stock_movement_reference_idx');
            $table->dropColumn(['reference_type', 'reference_id']);
        });

        Schema::dropIfExists('warehouse_stock_adjustment_items');
        Schema::dropIfExists('warehouse_stock_adjustments');
    }
};
