<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\MaterialStockMovement;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductionFinishedBatch;
use App\Models\ProductionMakeupPlan;
use App\Models\ProductionMakeupPlanDemand;
use App\Models\ProductionMakeupPlanLine;
use App\Models\ProductionOrder;
use App\Models\RawMaterial;
use App\Models\SalesOrderLotAllocation;
use App\Models\User;
use App\Services\OrderProgressTimeline;
use Illuminate\Support\ViewErrorBag;
use Tests\TestCase;

class OrderDetailWorkflowTest extends TestCase
{
    public function test_makeup_production_is_tracked_before_its_lot_is_allocated_to_the_order(): void
    {
        [$order, $item] = $this->order('DL', 'pending_planning');
        $batch = (new ProductionFinishedBatch)->forceFill([
            'id' => 3, 'batch_number' => 'SX-01', 'warehouse_received_at' => now(),
        ]);
        $production = (new ProductionOrder)->forceFill([
            'id' => 2, 'provisional_batch_number' => 'SX-01',
            'materials_issued_at' => now(), 'production_reported_at' => now(), 'completed_at' => now(),
        ]);
        $production->setRelation('finishedBatches', collect([$batch]));
        $plan = (new ProductionMakeupPlan)->forceFill(['id' => 1, 'plan_code' => 'BU-01', 'status' => 'approved']);
        $plan->setRelation('approver', null);
        $line = (new ProductionMakeupPlanLine)->forceFill(['id' => 1]);
        $line->setRelation('plan', $plan);
        $line->setRelation('productionOrder', $production);
        $demand = new ProductionMakeupPlanDemand;
        $demand->setRelation('line', $line);
        $item->setRelation('makeupPlanDemands', collect([$demand]));

        $stages = collect(app(OrderProgressTimeline::class)->build($order))->keyBy('key');
        $this->assertSame('completed', $stages['production_plan']['state']);
        $this->assertSame('completed', $stages['production_batch_assignment']['state']);
        $this->assertSame('completed', $stages['finished_batch_receipt']['state']);
        $this->assertSame('active', $stages['finished_batch_qc']['state']);
        $this->assertSame('pending', $stages['finished_batch_qa_release']['state']);
        $this->assertStringContainsString('BU-01', $stages['production_plan']['detail']);

        $batch->forceFill(['qc_result' => 'failed']);
        $stages = collect(app(OrderProgressTimeline::class)->build($order))->keyBy('key');
        $this->assertSame('rejected', $stages['finished_batch_qc']['state']);
        $this->assertStringContainsString('1 lô không đạt', $stages['finished_batch_qc']['detail']);
    }

    public function test_completed_order_does_not_invent_production_and_partial_shipment_is_not_counted_twice(): void
    {
        [$order, $item] = $this->order('DL', 'completed');
        $item->forceFill(['quantity' => 10, 'actual_quantity' => 4, 'warehouse_stock_confirmed_quantity' => 6]);
        $batch = (new ProductionFinishedBatch)->forceFill(['id' => 4, 'batch_number' => 'TON-SAN']);
        $shipped = (new SalesOrderLotAllocation)->forceFill(['status' => 'shipped', 'reserved_quantity' => 4, 'shipped_quantity' => 4]);
        $reserved = (new SalesOrderLotAllocation)->forceFill(['status' => 'reserved', 'reserved_quantity' => 6, 'shipped_quantity' => 0]);
        foreach ([$shipped, $reserved] as $allocation) {
            $allocation->setRelation('supplierBatch', null);
            $allocation->setRelation('finishedBatch', $batch);
        }
        $item->setRelation('lotAllocations', collect([$shipped, $reserved]));

        $stages = collect(app(OrderProgressTimeline::class)->build($order))->keyBy('key');
        $this->assertSame('skipped', $stages['production_plan']['state']);
        $this->assertSame('skipped', $stages['finished_batch_qc']['state']);
        $html = $this->renderOrder($order, $stages->values()->all());
        $this->assertStringContainsString('Đủ hàng', $html);
        $this->assertStringContainsString('Hiện giữ 6,00 · Đã gửi 4,00', $html);
        $this->assertStringNotContainsString('Thiếu 4,00', $html);
        $this->assertStringContainsString('TON-SAN', $html);
        $this->assertStringNotContainsString('</x-app-layout>p-layout>', $html);
    }

    public function test_repeat_stock_check_and_raw_material_issue_follow_their_actual_flows(): void
    {
        [$order] = $this->order('DL', 'pending_warehouse_check');
        $stages = collect(app(OrderProgressTimeline::class)->build($order))->keyBy('key');
        $this->assertSame('active', $stages['warehouse_stock']['state']);
        $this->assertStringContainsString('xác nhận bổ sung', $stages['warehouse_stock']['detail']);

        [$rawOrder, $item] = $this->order('DLT', 'completed');
        $item->forceFill(['raw_material_id' => 1, 'actual_quantity' => 10]);
        $item->setRelation('rawMaterial', new RawMaterial(['name' => 'Dược liệu thô', 'unit' => 'kg']));
        $movement = (new MaterialStockMovement)->forceFill([
            'batch_number' => 'NCC-01', 'quantity' => 10, 'unit' => 'kg', 'created_at' => now(),
        ]);
        $item->setRelation('saleMovements', collect([$movement]));
        $stages = collect(app(OrderProgressTimeline::class)->build($rawOrder))->keyBy('key');
        $this->assertSame('completed', $stages['shipment']['state']);
        $this->assertFalse($stages->has('production_plan'));
        $html = $this->renderOrder($rawOrder, $stages->values()->all());
        $this->assertStringContainsString('NCC-01', $html);
        $this->assertStringNotContainsString('Chưa phân lô', $html);
        $this->assertStringNotContainsString('Kho xác nhận tồn</th>', $html);
        $this->assertStringNotContainsString(route('orders.edit', $rawOrder), $html);
    }

    public function test_fully_shipped_mix_raw_line_does_not_show_its_stale_lot_as_held(): void
    {
        [$order, $item] = $this->order('MIX', 'completed');
        $item->forceFill([
            'line_type' => 'DLT', 'raw_material_id' => 1, 'quantity' => 20,
            'actual_quantity' => 20, 'raw_material_packed_lots' => [['batch' => 'NCC-BTN-2026-001', 'quantity' => 20]],
        ]);
        $item->setRelation('rawMaterial', new RawMaterial(['name' => 'Ba tử nhân', 'unit' => 'kg']));
        $movement = (new MaterialStockMovement)->forceFill([
            'batch_number' => 'NCC-BTN-2026-001', 'quantity' => 20, 'unit' => 'kg', 'created_at' => now(),
        ]);
        $item->setRelation('saleMovements', collect([$movement]));

        $html = $this->renderOrder($order, app(OrderProgressTimeline::class)->build($order));

        $this->assertStringContainsString('NCC-BTN-2026-001', $html);
        $this->assertStringContainsString('Đã xuất 20,00 kg', $html);
        $this->assertStringNotContainsString('Đang giữ 20,00 kg', $html);
    }

    public function test_rejected_order_shows_reason_and_submit_action(): void
    {
        [$order] = $this->order('DL', 'sales_rejected');
        $order->forceFill(['sales_approved_at' => null, 'sales_rejection_reason' => 'Cần điều chỉnh số lượng']);
        $stages = app(OrderProgressTimeline::class)->build($order);
        $html = $this->renderOrder($order, $stages);

        $this->assertStringContainsString('Cần điều chỉnh số lượng', $html);
        $this->assertStringContainsString(route('orders.submit-sales', $order), $html);
    }

    private function order(string $type, string $status): array
    {
        $order = (new Order)->forceFill([
            'id' => 1, 'order_code' => 'DH-01', 'order_type' => $type, 'status' => $status,
            'order_date' => '2026-12-01', 'delivery_date' => '2026-12-20',
            'sales_approved_at' => now(), 'warehouse_stock_checked_at' => now(),
        ]);
        $item = (new OrderItem)->forceFill(['id' => 1, 'quantity' => 10, 'actual_quantity' => 0]);
        $item->setRelation('product', new Product(['name' => 'Thành phẩm', 'sku' => 'TP-01', 'unit' => 'kg']));
        $item->setRelation('rawMaterial', null);
        $item->setRelation('ppcb', null);
        $item->setRelation('lotAllocations', collect());
        $item->setRelation('makeupPlanDemands', collect());
        $item->setRelation('saleMovements', collect());
        $order->setRelation('items', collect([$item]));
        $order->setRelation('customer', new Customer(['name' => 'Khách hàng']));
        $order->setRelation('productionOrders', collect());
        $order->setRelation('deliveryAssignments', collect());
        foreach (['salesApprovedBy', 'warehouseStockCheckedBy', 'productionPlanApprovedBy', 'deliveryConfirmedBy', 'lockedBy'] as $relation) {
            $order->setRelation($relation, null);
        }

        return [$order, $item];
    }

    private function renderOrder(Order $order, array $stages): string
    {
        $user = User::factory()->make(['role' => 'it']);
        $user->setRelation('department', null);
        $this->actingAs($user);

        return view('orders.show', [
            'order' => $order,
            'orderProgress' => $stages,
            'canManageLockedOrders' => true,
            'errors' => new ViewErrorBag,
        ])->render();
    }
}
