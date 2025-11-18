<?php

namespace Tests\Feature;

use App\Models\{Booking, Car, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class AdminMetricsTest extends TestCase
{
    use RefreshDatabase;

    protected function authenticate(): string
    {
        $user = User::create([
            'first_name' => 'Metric',
            'last_name' => 'Admin',
            'email' => 'metric@example.com',
            'username' => 'metric-admin',
            'password' => Hash::make('metricpass'),
        ]);

        return $user->createToken('api')->plainTextToken;
    }

    protected function createCar(string $name = 'Metric Car'): Car
    {
        return Car::create([
            'name' => $name,
            'status' => 'available',
            'deposit' => 100,
        ]);
    }

    public function test_bookings_today_counts_records_by_creation_date(): void
    {
        Cache::clear();
        $token = $this->authenticate();
        $car = $this->createCar();

        Carbon::setTestNow('2025-01-09 10:00:00');
        Booking::create([
            'booking_number' => '#'.uniqid('B'),
            'car_id' => $car->id,
            'car_name' => $car->name,
            'rental_start_date' => '2025-01-12 10:00:00',
            'rental_end_date' => '2025-01-13 10:00:00',
            'status' => Booking::ST_RESERVED,
            'total' => 120,
            'sub_total' => 120,
            'price_per_day' => 120,
            'total_services' => 0,
            'with_deposit' => true,
        ]);

        Carbon::setTestNow('2025-01-10 11:00:00');
        Booking::create([
            'booking_number' => '#'.uniqid('B'),
            'car_id' => $car->id,
            'car_name' => $car->name,
            'rental_start_date' => '2025-01-14 10:00:00',
            'rental_end_date' => '2025-01-15 10:00:00',
            'status' => Booking::ST_COMPLETED,
            'total' => 150,
            'sub_total' => 150,
            'price_per_day' => 150,
            'total_services' => 0,
            'with_deposit' => true,
        ]);

        $response = $this->withToken($token)
            ->getJson('/api/admin/metrics/bookings-today?by=created');

        $response->assertOk()
            ->assertJsonPath('count', 1)
            ->assertJsonPath('date', '2025-01-10');

        Carbon::setTestNow();
    }

    public function test_cars_total_honours_status_filter(): void
    {
        Cache::clear();
        $token = $this->authenticate();

        $this->createCar('Available Car');
        Car::create([
            'name' => 'Pending Car',
            'status' => 'pending',
            'deposit' => 50,
        ]);

        $response = $this->withToken($token)
            ->getJson('/api/admin/metrics/cars-total?status=available');

        $response->assertOk()
            ->assertJsonPath('count', 1)
            ->assertJsonPath('status', 'available');
    }

    public function test_bookings_total_defaults_to_active_statuses(): void
    {
        Cache::clear();
        $token = $this->authenticate();
        $car = $this->createCar('Totals Car');

        Carbon::setTestNow('2025-01-10 10:00:00');
        Booking::create([
            'booking_number' => '#'.uniqid('B'),
            'car_id' => $car->id,
            'car_name' => $car->name,
            'rental_start_date' => '2025-01-11 08:00:00',
            'rental_end_date' => '2025-01-12 08:00:00',
            'status' => Booking::ST_PENDING,
            'total' => 100,
            'sub_total' => 100,
            'price_per_day' => 100,
            'total_services' => 0,
            'with_deposit' => true,
        ]);

        Booking::create([
            'booking_number' => '#'.uniqid('B'),
            'car_id' => $car->id,
            'car_name' => $car->name,
            'rental_start_date' => '2025-01-13 08:00:00',
            'rental_end_date' => '2025-01-14 08:00:00',
            'status' => Booking::ST_CANCELLED,
            'total' => 120,
            'sub_total' => 120,
            'price_per_day' => 120,
            'total_services' => 0,
            'with_deposit' => true,
        ]);

        $response = $this->withToken($token)
            ->getJson('/api/admin/metrics/bookings-total');

        $response->assertOk()
            ->assertJsonPath('count', 1)
            ->assertJsonPath('statuses.0', Booking::ST_PENDING);

        Carbon::setTestNow();
    }
}
