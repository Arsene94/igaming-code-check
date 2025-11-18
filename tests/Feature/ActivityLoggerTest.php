<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Car;
use App\Models\TrafficSource;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Tests\TestCase;

class ActivityLoggerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Bus::fake();
    }

    public function test_logs_changes_with_before_and_after_values(): void
    {
        $car = Car::create([
            'name' => 'Dacia Logan',
            'license_plate' => 'B-11-XYZ',
            'status' => 'available',
            'deposit' => 100,
            'weight' => 0,
            'weight_front' => 0,
        ]);

        ActivityLog::query()->delete();

        $car->fill([
            'name' => 'Dacia Logan II',
            'status' => 'maintenance',
        ]);

        $car->save();

        $log = ActivityLog::query()->latest('id')->first();

        $this->assertNotNull($log);
        $this->assertSame('car.updated', $log->action);
        $this->assertArrayHasKey('changes', $log->context);
        $this->assertSame([
            'name' => ['from' => 'Dacia Logan', 'to' => 'Dacia Logan II'],
            'status' => ['from' => 'available', 'to' => 'maintenance'],
        ], $log->context['changes']);

        $this->assertStringContainsString('name: Dacia Logan → Dacia Logan II', $log->message);
        $this->assertStringContainsString('status: available → maintenance', $log->message);
        $this->assertStringContainsString('Dacia Logan II – B-11-XYZ', $log->message);
    }

    public function test_logs_deletions_with_unique_identifier_in_message(): void
    {
        $car = Car::create([
            'name' => 'Dacia Duster',
            'license_plate' => 'B-22-ABC',
            'status' => 'available',
            'deposit' => 100,
            'weight' => 0,
            'weight_front' => 0,
        ]);

        ActivityLog::query()->delete();

        $car->delete();

        $log = ActivityLog::query()->latest('id')->first();

        $this->assertNotNull($log);
        $this->assertSame('car.deleted', $log->action);
        $this->assertStringContainsString('Dacia Duster – B-22-ABC', $log->message);
        $this->assertArrayHasKey('deleted', $log->context);
        $this->assertSame('B-22-ABC', $log->context['deleted']['license_plate']);
    }

    public function test_does_not_log_events_for_traffic_sources(): void
    {
        $source = TrafficSource::create([
            'name' => 'Facebook Remarketing',
            'channel' => 'facebook',
            'cost' => 120.5,
            'leads' => 10,
            'conversions' => 2,
        ]);

        $this->assertSame(0, ActivityLog::query()->count());

        $source->update([
            'leads' => 12,
            'conversions' => 3,
        ]);

        $this->assertSame(0, ActivityLog::query()->count());

        $source->delete();

        $this->assertSame(0, ActivityLog::query()->count());
    }
}
