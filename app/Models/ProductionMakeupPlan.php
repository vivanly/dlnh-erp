<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProductionMakeupPlan extends Model
{
    protected $fillable = [
        'plan_code',
        'status',
        'created_by',
        'approved_by',
        'approved_at',
        'rejection_reason',
    ];

    protected $casts = [
        'approved_at' => 'datetime',
    ];

    public function lines()
    {
        return $this->hasMany(ProductionMakeupPlanLine::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function approver()
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function refreshCompletionStatus(): void
    {
        if ($this->status !== 'approved') {
            return;
        }

        $lines = $this->lines()->with('productionOrder.finishedBatches')->get();
        $productionComplete = $lines->isNotEmpty() && $lines->every(function ($line) {
            $productionOrder = $line->productionOrder;

            return $productionOrder
                && $productionOrder->status === 'completed'
                && $productionOrder->finishedBatches->isNotEmpty()
                && $productionOrder->finishedBatches->every(fn ($batch) => $batch->status === 'active'
                    && in_array($batch->qc_result, ['passed', 'failed'], true)
                    && $batch->qc_test_report_file);
        });
        $hasUnallocatedDemand = ProductionMakeupPlanDemand::query()
            ->whereHas('line', fn ($query) => $query->where('production_makeup_plan_id', $this->id))
            ->whereColumn('allocated_quantity', '<', 'planned_quantity')
            ->exists();

        if ($productionComplete && ! $hasUnallocatedDemand) {
            $this->update(['status' => 'completed']);
        }
    }
}
