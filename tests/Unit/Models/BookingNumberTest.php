<?php

namespace Tests\Unit\Models;

use App\Models\Booking;
use App\Models\Car;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class BookingNumberTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        Queue::fake();
        Http::fake();
    }

    protected function createCar(): Car
    {
        return Car::withoutEvents(function () {
            return Car::create([
                'name' => 'Test Car',
                'status' => 'available',
                'deposit' => 100,
            ]);
        });
    }

    protected function baseBookingPayload(Car $car, array $overrides = []): array
    {
        return array_merge([
            'car_id' => $car->id,
            'car_name' => $car->name,
            'rental_start_date' => '2025-01-01 10:00:00',
            'rental_end_date' => '2025-01-05 10:00:00',
            'status' => Booking::ST_RESERVED,
            'total' => 320,
            'sub_total' => 320,
            'total_services' => 0,
            'price_per_day' => 80,
            'with_deposit' => true,
        ], $overrides);
    }

    public function test_generates_incremental_number_when_missing(): void
    {
        $car = $this->createCar();

        Booking::create($this->baseBookingPayload($car, [
            'booking_number' => '#1000010',
        ]));

        $second = Booking::create($this->baseBookingPayload($car, [
            'booking_number' => null,
            'rental_start_date' => '2025-02-01 10:00:00',
            'rental_end_date' => '2025-02-05 10:00:00',
        ]));

        $this->assertSame('#1000011', $second->booking_number);
    }

    public function test_preserves_prefix_and_padding_when_incrementing(): void
    {
        $car = $this->createCar();

        Booking::create($this->baseBookingPayload($car, [
            'booking_number' => 'BK-0099',
        ]));

        $booking = Booking::create($this->baseBookingPayload($car, [
            'booking_number' => '',
            'rental_start_date' => '2025-03-01 10:00:00',
            'rental_end_date' => '2025-03-05 10:00:00',
        ]));

        $this->assertSame('BK-0100', $booking->booking_number);
    }
}
