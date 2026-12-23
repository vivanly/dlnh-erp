<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;

class FleetVehicle extends Model
{
    protected $fillable = ['plate', 'name', 'driver_id', 'odometer_km', 'inspection_due_date', 'maintenance_due_date', 'maintenance_due_km', 'active', 'note'];

    protected $casts = [
        'inspection_due_date' => 'date',
        'maintenance_due_date' => 'date',
        'active' => 'boolean',
    ];

    public function driver()
    {
        return $this->belongsTo(User::class, 'driver_id');
    }

    public function trips()
    {
        return $this->hasMany(FleetTrip::class, 'vehicle_id');
    }

    public function services()
    {
        return $this->hasMany(FleetService::class, 'vehicle_id');
    }

    public function fuelEntries()
    {
        return $this->hasMany(FleetFuelEntry::class, 'vehicle_id');
    }

    public function scopeDueForAttention(Builder $query): void
    {
        $query->where(function ($query) {
            $query->whereDate('inspection_due_date', '<=', today()->addDays(10))
                ->orWhereDate('maintenance_due_date', '<=', today()->addDays(10))
                ->orWhereRaw('maintenance_due_km <= odometer_km + ?', [1000]);
        });
    }

    public function reminders(): array
    {
        $reminders = [];
        if ($this->inspection_due_date && $this->inspection_due_date->lte(today()->addDays(10))) {
            $reminders[] = 'Đăng kiểm hạn '.$this->inspection_due_date->format('d/m/Y');
        }
        if ($this->maintenance_due_date && $this->maintenance_due_date->lte(today()->addDays(10))) {
            $reminders[] = 'Bảo dưỡng hạn '.$this->maintenance_due_date->format('d/m/Y');
        }
        if ($this->maintenance_due_km !== null && $this->odometer_km + 1000 >= $this->maintenance_due_km) {
            $reminders[] = 'Bảo dưỡng mốc '.number_format($this->maintenance_due_km, 0, ',', '.').' km';
        }

        return $reminders;
    }
}
