<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Car;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class AutoCompleteReservationsCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_overdue_reserved_bookings_are_completed_after_grace_period(): void
    {
        Carbon::setTestNow('2025-03-15 12:00:00');

        try {
            $car = Car::create([
                'name' => 'Grace Period Sedan',
            ]);

            $base = [
                'car_id' => $car->id,
                'car_name' => $car->name,
                'rental_start_date' => Carbon::now()->subDays(2),
                'total' => 100,
                'sub_total' => 100,
                'price_per_day' => 50,
            ];

            $overdue = Booking::create($base + [
                'status' => Booking::ST_RESERVED,
                'rental_end_date' => Carbon::now()->subHours(5),
            ]);

            $withinGrace = Booking::create($base + [
                'status' => Booking::ST_RESERVED,
                'rental_end_date' => Carbon::now()->subHours(3),
            ]);

            $alreadyCompleted = Booking::create($base + [
                'status' => Booking::ST_COMPLETED,
                'rental_end_date' => Carbon::now()->subHours(7),
            ]);

            $this->artisan('bookings:auto-complete')->assertExitCode(0);

            $this->assertSame(Booking::ST_COMPLETED, $overdue->fresh()->status);
            $this->assertSame(Booking::ST_RESERVED, $withinGrace->fresh()->status);
            $this->assertSame(Booking::ST_COMPLETED, $alreadyCompleted->fresh()->status);
        } finally {
            Carbon::setTestNow();
        }
    }
}
