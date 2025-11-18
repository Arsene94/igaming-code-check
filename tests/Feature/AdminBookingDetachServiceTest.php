<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Car;
use App\Models\CarCategory;
use App\Models\CarFuel;
use App\Models\Customer;
use App\Models\Price;
use App\Models\Service;
use App\Models\User;
use App\Services\BookingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\Fluent\AssertableJson;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminBookingDetachServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_detach_service_from_booking(): void
    {
        config(['tax.rate' => 0.0, 'dacars.casco_percentage' => 0.0]);

        $car = $this->createCarWithPricing();

        $service = Service::create([
            'name' => 'GPS Unit',
            'price' => 15,
            'status' => 'published',
        ]);

        $customer = Customer::create([
            'name' => 'Detach Client',
            'email' => 'detach.client@example.com',
            'password' => Hash::make('password123'),
            'phone' => '0712002200',
            'status' => 'published',
        ]);

        /** @var BookingService $bookingService */
        $bookingService = app(BookingService::class);

        /** @var Booking $booking */
        $booking = $bookingService->create([
            'car_id' => $car->id,
            'customer_id' => $customer->id,
            'customer_name' => $customer->name,
            'customer_email' => $customer->email,
            'customer_phone' => $customer->phone,
            'rental_start_date' => '2025-05-01T10:00:00',
            'rental_end_date' => '2025-05-03T10:00:00',
            'with_deposit' => true,
            'service_ids' => [$service->id],
            'total_services' => 0,
            'coupon_amount' => 0,
            'coupon_type' => null,
        ])->load('services');

        $this->assertSame([$service->id], $booking->services->pluck('id')->all());

        $admin = User::create([
            'first_name' => 'Admin',
            'last_name' => 'Manager',
            'email' => 'admin.manager@example.com',
            'username' => 'admin-manager',
            'password' => Hash::make('password123'),
            'super_user' => true,
        ]);

        Sanctum::actingAs($admin);

        $response = $this->deleteJson("/api/bookings/{$booking->id}/services/{$service->id}");

        $response->assertOk()->assertJson(function (AssertableJson $json) use ($booking) {
            $json->where('message', 'Service removed from booking')
                ->where('data.id', $booking->id)
                ->where('data.total_services', fn ($value) => abs((float) $value) < 0.01)
                ->where('data.services', [])
                ->etc();
        });

        $booking->refresh()->load('services');

        $this->assertSame(0.0, (float) $booking->total_services);
        $this->assertEmpty($booking->services);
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
            'name' => 'Detach Test Car',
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
