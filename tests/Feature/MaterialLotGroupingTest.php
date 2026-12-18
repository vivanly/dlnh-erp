<?php

namespace Tests\Feature;

use App\Http\Controllers\MaterialLotController;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class MaterialLotGroupingTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite' => [
                'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => true,
            ],
        ]);
        DB::purge('sqlite');
        $connection = DB::connection('sqlite');
        $this->assertSame(':memory:', $connection->getDatabaseName());
        $connection->getPdo()->sqliteCreateFunction('FIELD', function (...$values) {
            $needle = array_shift($values);
            $index = array_search($needle, $values, true);

            return $index === false ? 0 : $index + 1;
        }, -1);

        Schema::connection('sqlite')->create('material_lots', function (Blueprint $table) {
            $table->id();
            $table->string('material_type');
            $table->unsignedBigInteger('material_id')->nullable();
            $table->string('status');
            $table->unsignedBigInteger('material_stock_receipt_id')->nullable();
            $table->unsignedBigInteger('purchase_order_item_id')->nullable();
            $table->unsignedBigInteger('material_receipt_id')->nullable();
            $table->string('batch_number')->nullable();
        });
        Schema::connection('sqlite')->create('material_stock_receipts', function (Blueprint $table) {
            $table->id();
            $table->string('receipt_code');
        });
        Schema::connection('sqlite')->create('material_lot_inspections', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('material_lot_id');
        });
        Schema::connection('sqlite')->create('supplier_return_orders', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('material_lot_id');
        });
        Schema::connection('sqlite')->create('raw_materials', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('sku');
        });

        DB::table('material_stock_receipts')->insert(['id' => 7, 'receipt_code' => 'NK-07']);
        $rows = [];
        for ($i = 1; $i <= 35; $i++) {
            $rows[] = [
                'id' => $i, 'material_type' => 'raw_material', 'status' => 'active',
                'material_stock_receipt_id' => 7, 'batch_number' => $i <= 2 ? 'MATCH-'.$i : 'LOT-'.$i,
            ];
        }
        for ($i = 36; $i <= 66; $i++) {
            $rows[] = [
                'id' => $i, 'material_type' => 'raw_material', 'status' => 'active',
                'material_stock_receipt_id' => null, 'batch_number' => 'LOT-'.$i,
            ];
        }
        $rows[] = [
            'id' => 67, 'material_type' => 'raw_material', 'status' => 'pending_sensory_inspection',
            'material_stock_receipt_id' => 7, 'batch_number' => 'PENDING',
        ];
        $rows[] = [
            'id' => 68, 'material_type' => 'accessory', 'status' => 'active',
            'material_stock_receipt_id' => 7, 'batch_number' => 'OTHER-TYPE',
        ];
        DB::table('material_lots')->insert($rows);

        $user = User::factory()->make(['role' => 'it']);
        $user->setRelation('department', null);
        $this->actingAs($user);
    }

    private function listLots(array $parameters)
    {
        $request = Request::create('/qc/material-lots', 'GET', $parameters);
        $this->app->instance('request', $request);

        return app(MaterialLotController::class)->qcIndex($request)->getData()['lots'];
    }

    public function test_receipt_groups_are_paginated_without_splitting_and_pending_lots_stay_separate(): void
    {
        $firstPage = $this->listLots(['menu' => 'warehouse']);
        $secondPage = $this->listLots(['menu' => 'warehouse', 'page' => 2]);

        $this->assertSame(33, $firstPage->total());
        $this->assertCount(30, $firstPage->items());
        $this->assertSame(67, $firstPage->items()[0]->first()->id);
        $this->assertSame([35, 1, 1], collect($secondPage->items())->map->count()->sortDesc()->values()->all());
        $this->assertSame(35, collect($secondPage->items())->first(fn ($group) => $group->count() === 35)->count());
        $accessories = $this->listLots(['menu' => 'warehouse', 'type' => 'accessory']);
        $this->assertSame([68], $accessories->items()[0]->pluck('id')->all());

        $qcLots = $this->listLots([]);
        $this->assertSame(67, $qcLots->total());
        $this->assertCount(30, $qcLots->items());
    }

    public function test_search_groups_only_matching_lots(): void
    {
        $lots = $this->listLots(['menu' => 'warehouse', 'search' => 'MATCH']);

        $this->assertSame(1, $lots->total());
        $this->assertSame([2, 1], $lots->items()[0]->pluck('id')->all());
    }
}
