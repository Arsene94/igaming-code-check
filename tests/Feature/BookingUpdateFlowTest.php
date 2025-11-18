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

class BookingUpdateFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_update_booking_and_totals_are_recalculated(): void
    {
        config(['tax.rate' => 0.0, 'dacars.casco_percentage' => 0.0]);

        $car = $this->createCarWithPricing();
        $customer = Customer::create([
            'name' => 'Update Client',
            'email' => 'update.client@example.com',
            'password' => Hash::make('password123'),
            'phone' => '0711001100',
            'status' => 'published',
        ]);

        $service = Service::create([
            'name' => 'Child Seat',
            'price' => 25,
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
            'total_services' => 0,
            'coupon_amount' => 0,
            'coupon_type' => null,
        ]);

        $expectedPricing = $bookingService->calculateQuote([
            'car_id' => $car->id,
            'rental_start_date' => '2025-05-01T10:00:00',
            'rental_end_date' => '2025-05-06T10:00:00',
            'with_deposit' => true,
            'coupon_type' => null,
            'coupon_amount' => 0,
            'coupon_code' => null,
            'total_services' => 0,
            'service_ids' => [$service->id],
            'applied_offers' => [],
            'wheel_prize_discount' => 0,
            'wheel_of_fortune_prize_id' => null,
            'customer_email' => $customer->email,
        ]);

        $expectedTotals = $bookingService->computeTotals(
            $expectedPricing['price_per_day'],
            $expectedPricing['days'],
            $expectedPricing['total_services'],
            $expectedPricing['coupon_total_discount'],
            null,
            $expectedPricing['wheel_prize_discount'],
            $expectedPricing['offer_fixed_discount'],
            $expectedPricing['sub_total'],
        );

        $admin = User::create([
            'first_name' => 'Admin',
            'last_name' => 'Editor',
            'email' => 'editor@example.com',
            'username' => 'admin-editor',
            'password' => Hash::make('password123'),
            'super_user' => true,
        ]);

        Sanctum::actingAs($admin);

        $response = $this->putJson("/api/bookings/{$booking->id}", [
            'rental_end_date' => '2025-05-06T10:00:00',
            'with_deposit' => true,
            'service_ids' => [$service->id],
            'coupon_type' => null,
            'coupon_amount' => 0,
            'wheel_prize_discount' => 0,
        ]);

        $response->assertOk()->assertJson(function (AssertableJson $json) use ($booking, $expectedTotals, $service) {
            $json->where('message', 'Booking updated')
                ->where('data.id', $booking->id)
                ->where('data.total_services', fn ($value) => abs((float) $value - 25.0) < 0.01)
                ->where('data.total', fn ($value) => abs((float) $value - $expectedTotals['total']) < 0.01)
                ->where('data.sub_total', fn ($value) => abs((float) $value - $expectedTotals['sub_total']) < 0.01)
                ->where('data.services.0.id', $service->id)
                ->etc();
        });

        $updated = Booking::with('services')->findOrFail($booking->id);

        $this->assertSame($expectedTotals['total'], (float) $updated->total);
        $this->assertSame($expectedTotals['sub_total'], (float) $updated->sub_total);
        $this->assertSame($expectedTotals['tax_amount'], (float) $updated->tax_amount);
        $this->assertSame($expectedTotals['total_before_wheel_prize'], (float) $updated->total_before_wheel_prize);
        $this->assertSame($expectedTotals['wheel_prize_discount'], (float) $updated->wheel_prize_discount);
        $this->assertSame([$service->id], $updated->services->pluck('id')->all());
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
