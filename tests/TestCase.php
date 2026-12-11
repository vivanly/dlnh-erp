<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function assignVehicle(\App\Models\Order $order): \App\Models\DeliveryAssignment
    {
        return $order->deliveryAssignments()->create([
            'vehicle_plate' => '29C-123.45',
            'driver_name' => 'Tài xế thử nghiệm',
            'scheduled_date' => today(),
        ]);
    }
}
