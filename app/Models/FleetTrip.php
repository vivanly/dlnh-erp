<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FleetTrip extends Model
{
    protected $fillable = ['vehicle_id', 'driver_id', 'starts_at', 'ends_at', 'stops', 'status', 'note', 'created_by'];

    protected $casts = ['starts_at' => 'datetime', 'ends_at' => 'datetime'];

    public function vehicle()
    {
        return $this->belongsTo(FleetVehicle::class, 'vehicle_id');
    }

    public function driver()
    {
        return $this->belongsTo(User::class, 'driver_id');
    }

    public function assignments()
    {
        return $this->hasMany(DeliveryAssignment::class, 'fleet_trip_id');
    }
}
