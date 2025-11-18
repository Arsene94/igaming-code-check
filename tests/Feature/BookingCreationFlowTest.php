<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Car;
use App\Models\CarCategory;
use App\Models\CarFuel;
use App\Models\Customer;
use App\Models\Price;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\Fluent\AssertableJson;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class BookingCreationFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_can_create_booking_and_details_are_autofilled(): void
    {
        $car = $this->createCarWithPricing();

        $customer = Customer::create([
            'name' => 'Jane Client',
            'email' => 'jane.client@example.com',
            'password' => Hash::make('password123'),
            'phone' => '0711222333',
            'status' => 'published',
        ]);

        Sanctum::actingAs($customer, ['*'], 'customers');

        $payload = [
            'car_id' => $car->id,
            'rental_start_date' => '2025-05-01T10:00:00',
            'rental_end_date' => '2025-05-05T10:00:00',
            'with_deposit' => true,
            'price_per_day' => 0,
            'total_services' => 0,
        ];

        $response = $this->postJson('/api/bookings', $payload);

        $response->assertCreated()->assertJson(function (AssertableJson $json) use ($customer) {
            $json->where('message', 'Booking created')
                ->where('data.customer_id', $customer->id)
                ->where('data.customer_email', $customer->email)
                ->where('data.customer_name', $customer->name)
                ->where('data.customer_phone', $customer->phone)
                ->where('data.price_per_day', fn ($value) => abs((float) $value - 50.0) < 0.01)
                ->where('data.sub_total', fn ($value) => abs((float) $value - 250.0) < 0.01)
                ->where('data.total', fn ($value) => abs((float) $value - 250.0) < 0.01)
                ->where('data.total_services', fn ($value) => abs((float) $value) < 0.01)
                ->etc();
        });

        $bookingId = $response->json('data.id');
        $this->assertNotNull($bookingId);

        $booking = Booking::find($bookingId);
        $this->assertNotNull($booking);

        $this->assertSame($customer->id, $booking->customer_id);
        $this->assertSame($customer->email, $booking->customer_email);
        $this->assertSame($customer->phone, $booking->customer_phone);
        $this->assertSame($customer->name, $booking->customer_name);
        $this->assertSame(50.0, (float) $booking->price_per_day);
        $this->assertSame(250.0, (float) $booking->sub_total);
        $this->assertSame(250.0, (float) $booking->total);
    }

    public function test_booking_respects_explicit_time_fields_when_provided(): void
    {
        $car = $this->createCarWithPricing();

        $customer = Customer::create([
            'name' => 'Time Sensitive Client',
            'email' => 'time.client@example.com',
            'password' => Hash::make('password123'),
            'phone' => '0733444555',
            'status' => 'published',
        ]);

        Sanctum::actingAs($customer, ['*'], 'customers');

        $payload = [
            'car_id' => $car->id,
            'rental_start_date' => '2025-07-10',
            'rental_start_time' => '09:30',
            'rental_end_date' => '2025-07-12',
            'rental_end_time' => '17:45',
            'with_deposit' => false,
            'price_per_day' => 0,
            'total_services' => 0,
        ];

        $response = $this->postJson('/api/bookings', $payload);

        $response->assertCreated();

        $bookingId = $response->json('data.id');
        $this->assertNotNull($bookingId);

        $booking = Booking::find($bookingId);
        $this->assertNotNull($booking);
        $this->assertSame('2025-07-10 09:30:00', $booking->rental_start_date->format('Y-m-d H:i:s'));
        $this->assertSame('2025-07-12 17:45:00', $booking->rental_end_date->format('Y-m-d H:i:s'));
    }

    public function test_admin_store_contract_creates_booking_with_expected_totals(): void
    {
        $car = $this->createCarWithPricing();

        $customer = Customer::create([
            'name' => 'Corporate Client',
            'email' => 'corporate@example.com',
            'password' => Hash::make('password123'),
            'phone' => '0722333444',
            'status' => 'published',
        ]);

        $admin = User::create([
            'first_name' => 'Admin',
            'last_name' => 'User',
            'email' => 'admin@example.com',
            'username' => 'admin-user',
            'password' => Hash::make('password123'),
            'super_user' => true,
        ]);

        Sanctum::actingAs($admin);

        $payload = [
            'customer_id' => $customer->id,
            'customer_name' => $customer->name,
            'customer_email' => $customer->email,
            'customer_phone' => $customer->phone,
            'car_id' => $car->id,
            'rental_start_date' => '2025-06-01T08:00:00',
            'rental_end_date' => '2025-06-04T08:00:00',
            'price_per_day' => 60,
            'with_deposit' => true,
            'advance_payment' => 120,
            'total_services' => 30,
        ];

        $response = $this->postJson('/api/bookings/store-contract', $payload);

        $response->assertCreated()->assertJson(function (AssertableJson $json) use ($customer) {
            $json->where('message', 'Booking created')
                ->where('data.customer_id', $customer->id)
                ->where('data.customer_email', $customer->email)
                ->where('data.customer_phone', $customer->phone)
                ->where('data.price_per_day', fn ($value) => abs((float) $value - 60.0) < 0.01)
                ->where('data.sub_total', fn ($value) => abs((float) $value - 240.0) < 0.01)
                ->where('data.total', fn ($value) => abs((float) $value - 270.0) < 0.01)
                ->where('data.total_services', fn ($value) => abs((float) $value - 30.0) < 0.01)
                ->where('data.advance_payment', fn ($value) => abs((float) $value - 120.0) < 0.01)
                ->etc();
        });

        $bookingId = $response->json('data.id');
        $this->assertNotNull($bookingId);

        $booking = Booking::find($bookingId);
        $this->assertNotNull($booking);

        $this->assertSame($customer->id, $booking->customer_id);
        $this->assertSame(60.0, (float) $booking->price_per_day);
        $this->assertSame(240.0, (float) $booking->sub_total);
        $this->assertSame(270.0, (float) $booking->total);
        $this->assertSame(30.0, (float) $booking->total_services);
        $this->assertSame(120.0, (float) $booking->advance_payment);
    }

    private function createCarWithPricing(float $pricePerDay = 50.0): Car
    {
        $category = CarCategory::create([
            'name' => 'Test category',
            'status' => 'published',
            'is_default' => true,
        ]);

        $fuel = CarFuel::create([
            'name' => 'Diesel',
            'status' => 'published',
        ]);

        $car = Car::create([
            'name' => 'Functional Test Car',
            'status' => 'available',
            'deposit' => 100,
            'fuel_type_id' => $fuel->id,
        ]);

        $car->categories()->attach($category->id);

        Price::create([
            'category_id' => $category->id,
            'days' => 0,
            'days_end' => 365,
            'price' => $pricePerDay,
        ]);

        return $car;
    }
}
