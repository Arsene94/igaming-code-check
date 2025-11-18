<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Car;
use App\Models\CarCategory;
use App\Models\Price;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CarAvailabilityTest extends TestCase
{
    use RefreshDatabase;

    protected function createCarWithRates(string $name): Car
    {
        $category = CarCategory::create([
            'name' => $name.' Category',
            'status' => 'published',
            'is_default' => true,
        ]);

        $car = Car::create([
            'name' => $name,
            'status' => 'available',
            'deposit' => 50,
        ]);

        $car->categories()->attach($category->id);

        Price::create([
            'category_id' => $category->id,
            'days' => 0,
            'days_end' => 365,
            'price' => 100,
        ]);

        return $car;
    }

    public function test_index_marks_cars_with_overlapping_reservations_as_unavailable(): void
    {
        $availableCar = $this->createCarWithRates('Free Car');
        $busyCar = $this->createCarWithRates('Busy Car');

        Booking::create([
            'booking_number' => '#'.uniqid('B'),
            'car_id' => $busyCar->id,
            'car_name' => $busyCar->name,
            'rental_start_date' => '2025-01-05 09:00:00',
            'rental_end_date' => '2025-01-07 09:00:00',
            'status' => Booking::ST_RESERVED,
            'total' => 200,
            'sub_total' => 200,
            'price_per_day' => 100,
            'total_services' => 0,
            'with_deposit' => true,
        ]);

        $response = $this->getJson('/api/cars?pickup=2025-01-06T08:00:00&dropoff=2025-01-08T08:00:00&limit=10');

        $response->assertOk()
            ->assertJsonCount(2, 'data');

        $data = collect($response->json('data'))->keyBy('id');

        $this->assertTrue($data[$availableCar->id]['available']);
        $this->assertFalse($data[$busyCar->id]['available']);
    }

    public function test_index_marks_car_unavailable_when_status_is_not_available(): void
    {
        $car = $this->createCarWithRates('Offline Car');
        $car->update(['status' => 'maintenance']);

        $response = $this->getJson('/api/cars?pickup=2025-03-01T09:00:00&dropoff=2025-03-03T09:00:00&limit=10');

        $response->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $car->id)
            ->assertJsonPath('data.0.available', false);
    }

    public function test_info_for_booking_returns_precise_totals(): void
    {
        $category = CarCategory::create([
            'name' => 'Precision Category',
            'status' => 'published',
            'is_default' => true,
        ]);

        $car = Car::create([
            'name' => 'Precision Car',
            'status' => 'available',
            'deposit' => 150,
        ]);

        $car->categories()->attach($category->id);

        Price::create([
            'category_id' => $category->id,
            'days' => 0,
            'days_end' => 365,
            'price' => 85.75,
        ]);

        $response = $this->getJson(sprintf(
            '/api/cars/%d/info-for-booking?start_date=2025-01-01T10:00:00&end_date=2025-01-03T10:00:00',
            $car->id
        ));

        $response->assertOk();

        $data = $response->json('data');

        $this->assertEquals(3, $data['days']);
        $this->assertEquals(86.0, (float) $data['rental_rate']);
        $this->assertEquals(103.0, (float) $data['rental_rate_casco']);
        $this->assertEquals(258.0, (float) $data['total_deposit']);
        $this->assertEquals(309.0, (float) $data['total_without_deposit']);
        $this->assertTrue($response->json('available'));
    }

    public function test_annotated_availability_marks_car_unavailable_when_reservation_overlaps(): void
    {
        $car = $this->createCarWithRates('Overlap Car');

        Booking::create([
            'booking_number' => '#'.uniqid('B'),
            'car_id' => $car->id,
            'car_name' => $car->name,
            'rental_start_date' => '2025-02-10 09:00:00',
            'rental_end_date' => '2025-02-12 09:00:00',
            'status' => Booking::ST_RESERVED,
            'total' => 200,
            'sub_total' => 200,
            'price_per_day' => 100,
            'total_services' => 0,
            'with_deposit' => true,
        ]);

        $response = $this->getJson('/api/cars?pickup=2025-02-11T08:00:00&dropoff=2025-02-12T12:00:00&annotateAvailability=1&limit=10');

        $response->assertOk()
            ->assertJsonPath('data.0.id', $car->id)
            ->assertJsonPath('data.0.available', false);
    }

    public function test_annotated_availability_remains_true_for_back_to_back_reservations(): void
    {
        $car = $this->createCarWithRates('BackToBack Car');

        Booking::create([
            'booking_number' => '#'.uniqid('B'),
            'car_id' => $car->id,
            'car_name' => $car->name,
            'rental_start_date' => '2025-02-10 09:00:00',
            'rental_end_date' => '2025-02-12 09:00:00',
            'status' => Booking::ST_RESERVED,
            'total' => 200,
            'sub_total' => 200,
            'price_per_day' => 100,
            'total_services' => 0,
            'with_deposit' => true,
        ]);

        $response = $this->getJson('/api/cars?pickup=2025-02-12T12:00:00&dropoff=2025-02-14T09:00:00&annotateAvailability=1&limit=10');

        $response->assertOk()
            ->assertJsonPath('data.0.id', $car->id)
            ->assertJsonPath('data.0.available', true);
    }
}
