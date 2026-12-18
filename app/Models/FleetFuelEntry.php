<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FleetFuelEntry extends Model
{
    protected $fillable = ['vehicle_id', 'filled_on', 'odometer_km', 'litres', 'unit_price', 'total_cost', 'note', 'created_by'];

    protected $casts = ['filled_on' => 'date'];

    public function vehicle()
    {
        return $this->belongsTo(FleetVehicle::class, 'vehicle_id');
    }
}
