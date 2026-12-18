<?php

namespace App\Services;

use App\Models\DeliveryAssignment;
use App\Models\FleetService;
use App\Models\FleetTrip;
use Illuminate\Support\Carbon;

class FleetSchedule
{
    public function conflicts(?int $vehicleId, string $plate, ?int $driverId, string $startsAt, string $endsAt): array
    {
        $trips = FleetTrip::with('vehicle')->whereIn('status', ['planned', 'running'])
            ->where('starts_at', '<', $endsAt)->where('ends_at', '>', $startsAt)
            ->where(function ($query) use ($vehicleId, $driverId) {
                if ($vehicleId) {
                    $query->where('vehicle_id', $vehicleId);
                }
                if ($driverId) {
                    $vehicleId ? $query->orWhere('driver_id', $driverId) : $query->where('driver_id', $driverId);
                }
                if (! $vehicleId && ! $driverId) {
                    $query->whereRaw('1 = 0');
                }
            })->get();
        $services = $vehicleId
            ? FleetService::with('vehicle')->where('vehicle_id', $vehicleId)->where('status', 'planned')
                ->where('starts_at', '<', $endsAt)->where('ends_at', '>', $startsAt)->get()
            : collect();
        $legacy = DeliveryAssignment::whereNull('fleet_trip_id')
            ->whereDate('scheduled_date', '>=', Carbon::parse($startsAt)->toDateString())
            ->whereDate('scheduled_date', '<=', Carbon::parse($endsAt)->subSecond()->toDateString())
            ->where(fn ($query) => $query->where('vehicle_plate', $plate)
                ->when($driverId, fn ($query) => $query->orWhere('driver_id', $driverId)))
            ->get();

        return $trips->map(fn ($trip) => 'Trùng chuyến #'.$trip->id.' ('.$trip->vehicle->plate.').')
            ->concat($services->map(fn ($service) => 'Trùng lịch công việc #'.$service->id.' ('.$service->vehicle->plate.').'))
            ->concat($legacy->map(fn ($assignment) => 'Có điều xe cũ #'.$assignment->id.' cùng ngày; lịch cũ không lưu giờ để xác định trùng chính xác.'))
            ->all();
    }
}
