<?php

namespace Tests\Feature;

use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use App\Models\{Booking, Car};

class BookingStatusFilterTest extends TestCase
{
    use RefreshDatabase;

    public function test_index_accepts_multiple_statuses_csv(): void
    {
        $car = Car::create([
            'name' => 'FilterCar',
        ]);

        $base = [
            'car_id'            => $car->id,
            'car_name'          => $car->name,
            'rental_start_date' => '2025-01-01 10:00:00',
            'rental_end_date'   => '2025-01-02 10:00:00',
            'total'             => 100,
            'sub_total'         => 100,
            'price_per_day'     => 100,
        ];

        Booking::create($base + ['status' => Booking::ST_RESERVED, 'booking_number' => '#'.uniqid('R')]);
        Booking::create($base + ['status' => Booking::ST_COMPLETED, 'booking_number' => '#'.uniqid('R')]);
        Booking::create($base + ['status' => Booking::ST_PENDING, 'booking_number' => '#'.uniqid('R')]);

        $response = $this->getJson('/api/bookings?status=reserved,completed');

        $response->assertStatus(200)->assertJsonCount(2, 'data');
        $statuses = array_column($response->json('data'), 'status');
        $this->assertEqualsCanonicalizing(
            [Booking::ST_RESERVED, Booking::ST_COMPLETED],
            $statuses
        );
    }
}

