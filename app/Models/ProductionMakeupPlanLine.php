<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProductionMakeupPlanLine extends Model
{
    protected $fillable = [
        'production_makeup_plan_id',
        'product_id',
        'ppcb_id',
        'planned_quantity',
        'unit',
        'notes',
        'proposed_batch_number',
        'proposed_mfg_date',
        'proposed_exp_date',
    ];

    protected $casts = [
        'planned_quantity' => 'decimal:4',
        'proposed_mfg_date' => 'date',
        'proposed_exp_date' => 'date',
    ];

    public function plan()
    {
        return $this->belongsTo(ProductionMakeupPlan::class, 'production_makeup_plan_id');
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function ppcb()
    {
        return $this->belongsTo(Ppcb::class);
    }

    public function demands()
    {
        return $this->hasMany(ProductionMakeupPlanDemand::class);
    }

    public function productionOrder()
    {
        return $this->hasOne(ProductionOrder::class);
    }

    public function reconcileDemandWithQcOutput(): void
    {
        $productionOrder = $this->productionOrder()->with('finishedBatches')->first();
        if (! $productionOrder || $productionOrder->status !== 'completed') {
            return;
        }

        $batches = $productionOrder->finishedBatches;
        if ($batches->isEmpty() || $batches->contains(fn ($batch) => ! $batch->qc_test_report_file
            || ! in_array($batch->qc_result, ['passed', 'failed'], true)
            || ($batch->qc_result === 'passed' && ! $batch->qaReleasedForSales()))) {
            return;
        }

        $availableOutput = $batches
            ->filter(fn ($batch) => $batch->status === 'active'
                && $batch->qaReleasedForSales())
            ->sum(fn ($batch) => max(0, (float) $batch->initial_quantity));
        $demands = $this->demands()->with('orderItem.order')->lockForUpdate()->get();
        $demands = $demands->sortBy(fn ($demand) => $demand->orderItem->order->delivery_date)->values();

        foreach ($demands as $demand) {
            $plannedQuantity = (float) $demand->planned_quantity;
            $allocatedQuantity = (float) $demand->allocated_quantity;
            $releasedQuantity = min($plannedQuantity, $availableOutput);
            $demand->update([
                'planned_quantity' => max($allocatedQuantity, $releasedQuantity),
            ]);
            $availableOutput = max(0, $availableOutput - $releasedQuantity);
        }
    }
}
