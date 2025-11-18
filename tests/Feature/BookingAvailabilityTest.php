<?php

namespace Tests\Feature;

use App\Models\{Booking, Car, CarCategory, Price};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BookingAvailabilityTest extends TestCase
{
    use RefreshDatabase;

    protected function createCarWithPricing(): Car
    {
        $category = CarCategory::create([
            'name' => 'Default',
            'status' => 'published',
            'is_default' => true,
        ]);

        $car = Car::create([
            'name' => 'Availability Car',
            'status' => 'available',
            'deposit' => 100,
        ]);

        $car->categories()->attach($category->id);

        Price::create([
            'category_id' => $category->id,
            'days' => 0,
            'days_end' => 365,
            'price' => 80,
        ]);

        return $car;
    }

    public function test_availability_endpoint_detects_overlap(): void
    {
        $car = $this->createCarWithPricing();

        Booking::create([
            'booking_number' => '#'.uniqid('B'),
            'car_id' => $car->id,
            'car_name' => $car->name,
            'rental_start_date' => '2025-01-01 10:00:00',
            'rental_end_date' => '2025-01-05 10:00:00',
            'status' => Booking::ST_RESERVED,
            'total' => 320,
            'sub_total' => 320,
            'price_per_day' => 80,
            'total_services' => 0,
            'with_deposit' => true,
        ]);

        $response = $this->postJson('/api/bookings/availability/check', [
            'car_id' => $car->id,
            'start_date' => '2025-01-03 09:00:00',
            'end_date' => '2025-01-04 09:00:00',
        ]);

        $response->assertOk()->assertJson(['available' => false]);
    }

    public function test_availability_endpoint_reports_free_slot(): void
    {
        $car = $this->createCarWithPricing();

        Booking::create([
            'booking_number' => '#'.uniqid('B'),
            'car_id' => $car->id,
            'car_name' => $car->name,
            'rental_start_date' => '2025-01-01 10:00:00',
            'rental_end_date' => '2025-01-05 10:00:00',
            'status' => Booking::ST_RESERVED,
            'total' => 320,
            'sub_total' => 320,
            'price_per_day' => 80,
            'total_services' => 0,
            'with_deposit' => true,
        ]);

        $response = $this->postJson('/api/bookings/availability/check', [
            'car_id' => $car->id,
            'start_date' => '2025-01-06 09:00:00',
            'end_date' => '2025-01-08 09:00:00',
        ]);

        $response->assertOk()->assertJson(['available' => true]);
    }
}
