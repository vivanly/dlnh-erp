<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected $loadEnvironmentVariables = true;

    protected function setUp(): void
    {
        parent::setUp();
        // Disable CSRF middleware globally for tests
        $this->withoutMiddleware([
            \App\Http\Middleware\VerifyCsrfToken::class,
        ]);
    }

    protected function assignVehicle(\App\Models\Order $order): \App\Models\DeliveryAssignment
    {
        return $order->deliveryAssignments()->create([
            'vehicle_plate' => '29C-123.45',
            'driver_name' => 'Tài xế thử nghiệm',
            'scheduled_date' => today(),
        ]);
    }
}
