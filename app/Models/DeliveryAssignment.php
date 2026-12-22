<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DeliveryAssignment extends Model
{
    protected $fillable = [
        'order_id',
        'fleet_trip_id',
        'vehicle_plate',
        'driver_id',
        'driver_name',
        'driver_phone',
        'scheduled_date',
        'note',
        'assigned_by',
        'shipped_at',
    ];

    protected $casts = [
        'scheduled_date' => 'date',
        'shipped_at' => 'datetime',
    ];

    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    public function driver()
    {
        return $this->belongsTo(User::class, 'driver_id');
    }

    public function assignedBy()
    {
        return $this->belongsTo(User::class, 'assigned_by');
    }

    public function scopeOpen($query)
    {
        return $query->whereNull('shipped_at');
    }

    public function belongsToCurrentPacking(Order $order): bool
    {
        $packingTimestamp = $order->current_packing_timestamp;

        return ! $this->shipped_at && $packingTimestamp
            && $this->created_at && $this->created_at->gte($packingTimestamp);
    }

    public function getDriverLabelAttribute(): string
    {
        return $this->driver?->name ?: ($this->driver_name ?: '---');
    }
}
