<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FleetService extends Model
{
    protected $fillable = ['vehicle_id', 'type', 'starts_at', 'ends_at', 'description', 'status', 'cost', 'odometer_km', 'note', 'created_by'];

    protected $casts = ['starts_at' => 'datetime', 'ends_at' => 'datetime'];

    public function vehicle()
    {
        return $this->belongsTo(FleetVehicle::class, 'vehicle_id');
    }
}
