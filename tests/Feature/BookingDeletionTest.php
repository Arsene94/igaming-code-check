<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Car;
use App\Models\Customer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class BookingDeletionTest extends TestCase
{
    use RefreshDatabase;

    protected function createCustomer(array $overrides = []): Customer
    {
        return Customer::create(array_merge([
            'name' => 'Client '.uniqid(),
            'email' => uniqid('client').'@example.com',
            'password' => Hash::make('password123'),
            'phone' => '+40712345678',
            'status' => 'published',
        ], $overrides));
    }

    protected function createCar(): Car
    {
        return Car::create([
            'name' => 'Booking Car '.uniqid(),
            'status' => 'available',
            'deposit' => 100,
        ]);
    }

    protected function bookingPayload(Car $car, Customer $customer): array
    {
        return [
            'booking_number' => '#'.uniqid('B'),
            'car_id' => $car->id,
            'car_name' => $car->name,
            'customer_id' => $customer->id,
            'customer_name' => $customer->name,
            'customer_email' => $customer->email,
            'customer_phone' => $customer->phone,
            'rental_start_date' => '2025-01-01 10:00:00',
            'rental_end_date' => '2025-01-03 10:00:00',
            'status' => Booking::ST_RESERVED,
            'total' => 200,
            'sub_total' => 200,
            'price_per_day' => 100,
            'total_services' => 0,
            'with_deposit' => false,
        ];
    }

    public function test_customer_can_delete_own_booking(): void
    {
        $customer = $this->createCustomer();
        $car = $this->createCar();
        $booking = Booking::create($this->bookingPayload($car, $customer));

        Sanctum::actingAs($customer, ['*']);

        $this->deleteJson("/api/bookings/{$booking->id}")
            ->assertOk()
            ->assertJson(['deleted' => true]);

        $this->assertDatabaseMissing('dacars_bookings', ['id' => $booking->id]);
    }

    public function test_customer_cannot_delete_booking_they_do_not_own(): void
    {
        $customer = $this->createCustomer(['email' => 'owner@example.com']);
        $otherCustomer = $this->createCustomer(['email' => 'other@example.com']);
        $car = $this->createCar();
        $booking = Booking::create($this->bookingPayload($car, $otherCustomer));

        Sanctum::actingAs($customer, ['*']);

        $this->deleteJson("/api/bookings/{$booking->id}")
            ->assertForbidden();

        $this->assertDatabaseHas('dacars_bookings', ['id' => $booking->id]);
    }

    public function test_guest_cannot_delete_booking(): void
    {
        $customer = $this->createCustomer();
        $car = $this->createCar();
        $booking = Booking::create($this->bookingPayload($car, $customer));

        $this->deleteJson("/api/bookings/{$booking->id}")
            ->assertUnauthorized();

        $this->assertDatabaseHas('dacars_bookings', ['id' => $booking->id]);
    }
}
