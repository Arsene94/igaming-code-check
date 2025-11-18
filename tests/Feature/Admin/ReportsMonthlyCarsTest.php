<?php

namespace Tests\Feature\Admin;

use App\Http\Middleware\RequirePermission;
use App\Models\Booking;
use App\Models\Car;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ReportsMonthlyCarsTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_computes_monthly_car_usage_from_existing_bookings(): void
    {
        config(['app.timezone' => 'UTC', 'openai.api_key' => 'test']);

        $this->withoutMiddleware(RequirePermission::class);
        $user = User::create([
            'first_name' => 'Admin',
            'last_name' => 'User',
            'email' => 'admin@example.com',
            'password' => Hash::make('password'),
        ]);
        Sanctum::actingAs($user);

        $carA = Car::withoutEvents(function () {
            return Car::create([
                'name' => 'VW Golf',
                'license_plate' => 'B-01-AAA',
                'status' => 'available',
            ]);
        });

        $carB = Car::withoutEvents(function () {
            return Car::create([
                'name' => 'Audi A3',
                'license_plate' => 'B-02-BBB',
                'status' => 'available',
            ]);
        });

        $this->createBooking($carA, '2025-10-05 00:00:00', '2025-10-10 00:00:00', 500);
        $this->createBooking($carA, '2025-10-20 00:00:00', '2025-10-22 00:00:00', 200);
        $this->createBooking($carB, '2025-10-12 00:00:00', '2025-10-14 00:00:00', 300);

        $response = $this->getJson('/api/admin/reports/monthly/cars?month=2025-10&timezone=UTC');

        $response->assertOk()
            ->assertJsonCount(2, 'cars')
            ->assertJsonPath('summary.total_days_rented', 9)
            ->assertJsonPath('summary.total_revenue.eur', 1000)
            ->assertJsonPath('summary.total_revenue.ron', 5000)
            ->assertJsonPath('summary.average_daily_rate.eur', 111.11)
            ->assertJsonPath('summary.average_daily_rate.ron', 555.55)
            ->assertJsonPath('cars.0.car_id', $carA->id)
            ->assertJsonPath('cars.0.days_rented', 7)
            ->assertJsonPath('cars.0.bookings_count', 2)
            ->assertJsonPath('cars.0.total_revenue', 700)
            ->assertJsonPath('cars.0.average_daily_rate', 100)
            ->assertJsonPath('cars.1.car_id', $carB->id)
            ->assertJsonPath('cars.1.days_rented', 2)
            ->assertJsonPath('cars.1.bookings_count', 1)
            ->assertJsonPath('cars.1.total_revenue', 300)
            ->assertJsonPath('cars.1.average_daily_rate', 150);
    }

    private function createBooking(Car $car, string $start, string $end, float $total): void
    {
        $startDate = Carbon::parse($start);
        $endDate = Carbon::parse($end);
        $days = max(1, $startDate->diffInDays($endDate));

        Booking::create([
            'customer_name' => 'Test Customer',
            'customer_email' => 'test@example.com',
            'customer_phone' => '0000',
            'car_id' => $car->id,
            'car_name' => $car->name,
            'rental_start_date' => $startDate,
            'rental_end_date' => $endDate,
            'total' => $total,
            'sub_total' => $total,
            'total_services' => 0,
            'price_per_day' => $total / $days,
            'status' => Booking::ST_RESERVED,
        ]);
    }
}
