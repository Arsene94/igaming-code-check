<?php

namespace Tests\Unit\Services;

use App\Models\Booking;
use App\Models\Car;
use App\Models\CarCategory;
use App\Models\CarFuel;
use App\Models\Customer;
use App\Models\Price;
use App\Models\Service;
use App\Services\BookingService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class BookingServiceTest extends TestCase
{
    use RefreshDatabase;

    private BookingService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = new BookingService();
    }

    public function test_compute_totals_basic_flow(): void
    {
        config(['tax.rate' => 0.19]);

        $result = $this->service->computeTotals(
            pricePerDay: 100,
            days: 3,
            totalServices: 30,
            coupon: 50,
            taxRate: null,
            wheelPrizeDiscount: 20,
            offersDiscount: 0,
            overrideSubTotal: null,
        );

        $this->assertSame([
            'sub_total' => 300.0,
            'tax_amount' => 57.0,
            'total_before_wheel_prize' => 337.0,
            'wheel_prize_discount' => 20.0,
            'total' => 317.0,
        ], $result);
    }

    public function test_compute_totals_with_overrides_and_guards(): void
    {
        config(['tax.rate' => 0.2]);

        $result = $this->service->computeTotals(
            pricePerDay: 120,
            days: 2,
            totalServices: -15,
            coupon: -10,
            taxRate: null,
            wheelPrizeDiscount: 500,
            offersDiscount: -5,
            overrideSubTotal: -100,
        );

        $this->assertSame([
            'sub_total' => 0.0,
            'tax_amount' => 0.0,
            'total_before_wheel_prize' => 0.0,
            'wheel_prize_discount' => 0.0,
            'total' => 0.0,
        ], $result);
    }

    public function test_compute_totals_with_override_subtotal_and_offers_discount(): void
    {
        config(['tax.rate' => 0.05]);

        $result = $this->service->computeTotals(
            pricePerDay: 0,
            days: 5,
            totalServices: 40,
            coupon: 10,
            taxRate: null,
            wheelPrizeDiscount: 15,
            offersDiscount: 25,
            overrideSubTotal: 200,
        );

        $this->assertSame([
            'sub_total' => 200.0,
            'tax_amount' => 10.0,
            'total_before_wheel_prize' => 215.0,
            'wheel_prize_discount' => 15.0,
            'total' => 200.0,
        ], $result);
    }

    public function test_update_recalculates_totals_and_syncs_services(): void
    {
        config(['tax.rate' => 0.0, 'dacars.casco_percentage' => 0.0]);

        $car = $this->createCarWithPricing(50.0);
        $customer = $this->createCustomer('Update Client', 'update.client@example.com');
        $addon = Service::create([
            'name' => 'GPS',
            'price' => 30,
            'status' => 'published',
        ]);

        /** @var Booking $booking */
        $booking = $this->service->create([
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

        $expectedPricing = $this->service->calculateQuote([
            'car_id' => $car->id,
            'rental_start_date' => '2025-05-01T10:00:00',
            'rental_end_date' => '2025-05-06T10:00:00',
            'with_deposit' => true,
            'coupon_type' => null,
            'coupon_amount' => 0,
            'coupon_code' => null,
            'total_services' => 0,
            'service_ids' => [$addon->id],
            'applied_offers' => [],
            'wheel_prize_discount' => 0,
            'wheel_of_fortune_prize_id' => null,
            'customer_email' => $customer->email,
        ]);

        $expectedTotals = $this->service->computeTotals(
            $expectedPricing['price_per_day'],
            $expectedPricing['days'],
            $expectedPricing['total_services'],
            $expectedPricing['coupon_total_discount'],
            null,
            $expectedPricing['wheel_prize_discount'],
            $expectedPricing['offer_fixed_discount'],
            $expectedPricing['sub_total'],
        );

        $updated = $this->service->update($booking, [
            'rental_end_date' => '2025-05-06T10:00:00',
            'service_ids' => [$addon->id],
            'with_deposit' => true,
            'coupon_amount' => 0,
            'coupon_type' => null,
            'wheel_prize_discount' => 0,
        ]);

        $this->assertSame($expectedPricing['price_per_day'], (float) $updated->price_per_day);
        $this->assertSame($expectedTotals['sub_total'], (float) $updated->sub_total);
        $this->assertSame($expectedTotals['tax_amount'], (float) $updated->tax_amount);
        $this->assertSame($expectedTotals['total_before_wheel_prize'], (float) $updated->total_before_wheel_prize);
        $this->assertSame($expectedTotals['wheel_prize_discount'], (float) $updated->wheel_prize_discount);
        $this->assertSame($expectedTotals['total'], (float) $updated->total);
        $this->assertSame($expectedPricing['total_services'], (float) $updated->total_services);
        $this->assertSame([$addon->id], $updated->services->pluck('id')->all());
    }

    public function test_update_preserves_percentage_coupon_value(): void
    {
        config(['tax.rate' => 0.0, 'dacars.casco_percentage' => 0.0]);

        $car = $this->createCarWithPricing(50.0);
        $customer = $this->createCustomer('Discount Client', 'discount.client@example.com');

        /** @var Booking $booking */
        $booking = $this->service->create([
            'car_id' => $car->id,
            'customer_id' => $customer->id,
            'customer_name' => $customer->name,
            'customer_email' => $customer->email,
            'customer_phone' => $customer->phone,
            'rental_start_date' => '2025-06-01T10:00:00',
            'rental_end_date' => '2025-06-04T10:00:00',
            'with_deposit' => true,
            'coupon_type' => 'percentage',
            'coupon_amount' => 10,
        ]);

        $initialQuote = $this->service->calculateQuote([
            'car_id' => $car->id,
            'rental_start_date' => '2025-06-01T10:00:00',
            'rental_end_date' => '2025-06-04T10:00:00',
            'with_deposit' => true,
            'coupon_type' => 'percentage',
            'coupon_amount' => 10,
        ]);

        $this->assertSame('percentage', $booking->coupon_type);
        $this->assertEquals($initialQuote['coupon_amount'], (float) $booking->coupon_amount);

        $updated = $this->service->update($booking, [
            'rental_end_date' => '2025-06-05T10:00:00',
        ]);

        $updatedQuote = $this->service->calculateQuote([
            'car_id' => $car->id,
            'rental_start_date' => '2025-06-01T10:00:00',
            'rental_end_date' => '2025-06-05T10:00:00',
            'with_deposit' => true,
            'coupon_type' => 'percentage',
            'coupon_amount' => 10,
        ]);

        $this->assertSame('percentage', $updated->coupon_type);
        $this->assertEquals($updatedQuote['coupon_amount'], (float) $updated->coupon_amount);
    }

    public function test_update_allows_clearing_coupon_metadata(): void
    {
        config(['tax.rate' => 0.0, 'dacars.casco_percentage' => 0.0]);

        $car = $this->createCarWithPricing(80.0);
        $customer = $this->createCustomer('Coupon Removal', 'coupon.removal@example.com');

        /** @var Booking $booking */
        $booking = $this->service->create([
            'car_id' => $car->id,
            'customer_id' => $customer->id,
            'customer_name' => $customer->name,
            'customer_email' => $customer->email,
            'customer_phone' => $customer->phone,
            'rental_start_date' => '2025-07-01T10:00:00',
            'rental_end_date' => '2025-07-05T10:00:00',
            'with_deposit' => true,
            'coupon_type' => 'percentage',
            'coupon_amount' => 15,
        ]);

        $this->assertSame('percentage', $booking->coupon_type);
        $this->assertGreaterThan(0.0, (float) $booking->coupon_amount);

        $updated = $this->service->update($booking, [
            'coupon_type' => null,
            'coupon_code' => null,
            'coupon_amount' => 0,
        ]);

        $this->assertNull($updated->coupon_type);
        $this->assertSame(0.0, (float) $updated->coupon_amount);
        $this->assertSame((float) $updated->sub_total, (float) $updated->total);
    }

    public function test_update_throws_when_interval_overlaps_another_booking(): void
    {
        config(['tax.rate' => 0.0, 'dacars.casco_percentage' => 0.0]);

        $car = $this->createCarWithPricing(45.0);
        $customer = $this->createCustomer('Conflicting Client', 'conflict@example.com');

        $this->service->create([
            'car_id' => $car->id,
            'customer_id' => $customer->id,
            'customer_name' => $customer->name,
            'customer_email' => $customer->email,
            'customer_phone' => $customer->phone,
            'rental_start_date' => '2025-05-01T10:00:00',
            'rental_end_date' => '2025-05-05T10:00:00',
            'with_deposit' => true,
            'total_services' => 0,
            'coupon_amount' => 0,
            'coupon_type' => null,
            'status' => Booking::ST_RESERVED,
        ]);

        $bookingToUpdate = $this->service->create([
            'car_id' => $car->id,
            'customer_id' => $customer->id,
            'customer_name' => $customer->name,
            'customer_email' => $customer->email,
            'customer_phone' => $customer->phone,
            'rental_start_date' => '2025-05-10T10:00:00',
            'rental_end_date' => '2025-05-12T10:00:00',
            'with_deposit' => true,
            'total_services' => 0,
            'coupon_amount' => 0,
            'coupon_type' => null,
            'status' => Booking::ST_RESERVED,
        ]);

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Car not available in the selected interval.');

        $this->service->update($bookingToUpdate, [
            'rental_start_date' => '2025-05-03T10:00:00',
            'rental_end_date' => '2025-05-07T10:00:00',
        ]);
    }

    public function test_update_can_skip_availability_when_flag_is_true(): void
    {
        config(['tax.rate' => 0.0, 'dacars.casco_percentage' => 0.0]);

        $car = $this->createCarWithPricing(45.0);
        $customer = $this->createCustomer('Conflicting Client', 'conflict@example.com');

        $this->service->create([
            'car_id' => $car->id,
            'customer_id' => $customer->id,
            'customer_name' => $customer->name,
            'customer_email' => $customer->email,
            'customer_phone' => $customer->phone,
            'rental_start_date' => '2025-05-01T10:00:00',
            'rental_end_date' => '2025-05-05T10:00:00',
            'with_deposit' => true,
            'total_services' => 0,
            'coupon_amount' => 0,
            'coupon_type' => null,
            'status' => Booking::ST_RESERVED,
        ]);

        $bookingToUpdate = $this->service->create([
            'car_id' => $car->id,
            'customer_id' => $customer->id,
            'customer_name' => $customer->name,
            'customer_email' => $customer->email,
            'customer_phone' => $customer->phone,
            'rental_start_date' => '2025-05-10T10:00:00',
            'rental_end_date' => '2025-05-12T10:00:00',
            'with_deposit' => true,
            'total_services' => 0,
            'coupon_amount' => 0,
            'coupon_type' => null,
            'status' => Booking::ST_RESERVED,
        ]);

        $updated = $this->service->update(
            $bookingToUpdate,
            [
                'rental_start_date' => '2025-05-03T10:00:00',
                'rental_end_date' => '2025-05-07T10:00:00',
            ],
            skipAvailabilityCheck: true,
        );

        $this->assertTrue($updated->rental_start_date->equalTo(CarbonImmutable::parse('2025-05-03T10:00:00')));
        $this->assertTrue($updated->rental_end_date->equalTo(CarbonImmutable::parse('2025-05-07T10:00:00')));
    }

    public function test_update_keeps_manual_fixed_per_day_discount_when_keep_old_price_is_used(): void
    {
        config(['tax.rate' => 0.0, 'dacars.casco_percentage' => 20.0]);

        $car = $this->createCarWithPricing(50.0);
        $customer = $this->createCustomer('Manual Rate', 'manual@example.com');

        /** @var Booking $booking */
        $booking = $this->service->create([
            'car_id' => $car->id,
            'customer_id' => $customer->id,
            'customer_name' => $customer->name,
            'customer_email' => $customer->email,
            'customer_phone' => $customer->phone,
            'rental_start_date' => '2025-07-01T09:00:00',
            'rental_end_date' => '2025-07-06T09:00:00',
            'with_deposit' => false,
            'coupon_amount' => 0,
            'coupon_type' => null,
        ]);

        $updated = $this->service->update($booking, [
            'coupon_type' => 'fixed_per_day',
            'coupon_amount' => 10,
            'with_deposit' => false,
            '_pricing_context' => [
                'keep_old_price' => true,
                'base_price' => 8,
                'base_price_casco' => 10,
            ],
        ]);

        $this->assertSame('fixed_per_day', $updated->coupon_type);
        $this->assertSame(10.0, (float) $updated->coupon_amount);
        $this->assertSame(0.0, (float) $updated->price_per_day);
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
            'name' => 'Test Car',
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

    private function createCustomer(string $name, string $email): Customer
    {
        return Customer::create([
            'name' => $name,
            'email' => $email,
            'phone' => '0700000000',
            'password' => Hash::make('password123'),
            'status' => 'published',
        ]);
    }
}
