<?php

namespace Tests\Unit\Mail;

use App\Models\Booking;
use App\Services\Mail\BookingMailService;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\TestCase;

class BookingMailServicePricingTest extends TestCase
{
    protected function makeService(): BookingMailService
    {
        return new class extends BookingMailService {
            public function __construct()
            {
                // Skip parent dependencies; tests call dedicated helper only.
            }

            public function compute(array $state): array
            {
                return $this->computePricingFallback($state);
            }

            public function days(CarbonImmutable $start, CarbonImmutable $end): int
            {
                return $this->rentalDays($start, $end);
            }

            public function coupon(Booking $booking): float
            {
                return $this->resolveCouponTotal($booking);
            }
        };
    }

    public function testComputePricingFallbackRebuildsTotalsWhenValuesAreZero(): void
    {
        $service = $this->makeService();

        $result = $service->compute([
            'sub_total' => 0.0,
            'total' => 0.0,
            'total_before_wheel' => 0.0,
            'price_per_day' => 28.0,
            'days' => 3,
            'services' => 0.0,
            'tax' => 0.0,
            'coupon' => 0.0,
            'offers_discount' => 0.0,
            'wheel' => 0.0,
            'advance' => 0.0,
        ]);

        $this->assertSame(84.0, $result['sub_total']);
        $this->assertSame(84.0, $result['total_before_wheel_prize']);
        $this->assertSame(84.0, $result['total']);
        $this->assertTrue($result['sub_total_adjusted']);
        $this->assertTrue($result['total_adjusted']);
    }

    public function testComputePricingFallbackKeepsExistingTotals(): void
    {
        $service = $this->makeService();

        $result = $service->compute([
            'sub_total' => 150.0,
            'total' => 120.0,
            'total_before_wheel' => 130.0,
            'price_per_day' => 50.0,
            'days' => 3,
            'services' => 10.0,
            'tax' => 0.0,
            'coupon' => 20.0,
            'offers_discount' => 0.0,
            'wheel' => 10.0,
            'advance' => 0.0,
        ]);

        $this->assertSame(150.0, $result['sub_total']);
        $this->assertSame(130.0, $result['total_before_wheel_prize']);
        $this->assertSame(120.0, $result['total']);
        $this->assertFalse($result['sub_total_adjusted']);
        $this->assertFalse($result['total_adjusted']);
    }

    public function testComputePricingFallbackAppliesDiscountsWithoutRemovingAdvance(): void
    {
        $service = $this->makeService();

        $result = $service->compute([
            'sub_total' => 0.0,
            'total' => 0.0,
            'total_before_wheel' => 0.0,
            'price_per_day' => 40.0,
            'days' => 2,
            'services' => 5.0,
            'tax' => 2.0,
            'coupon' => 10.0,
            'offers_discount' => 3.0,
            'wheel' => 4.0,
            'advance' => 20.0,
        ]);

        $this->assertSame(80.0, $result['sub_total']);
        $this->assertSame(74.0, $result['total_before_wheel_prize']);
        $this->assertSame(70.0, $result['total']);
        $this->assertTrue($result['sub_total_adjusted']);
        $this->assertTrue($result['total_adjusted']);
    }

    public function testComputePricingFallbackRestoresTotalsWhenAdvanceWasSubtracted(): void
    {
        $service = $this->makeService();

        $result = $service->compute([
            'sub_total' => 112.0,
            'total' => 0.0,
            'total_before_wheel' => 0.0,
            'price_per_day' => 28.0,
            'days' => 4,
            'services' => 0.0,
            'tax' => 0.0,
            'coupon' => 0.0,
            'offers_discount' => 0.0,
            'wheel' => 0.0,
            'advance' => 20.0,
        ]);

        $this->assertSame(112.0, $result['sub_total']);
        $this->assertSame(112.0, $result['total_before_wheel_prize']);
        $this->assertSame(112.0, $result['total']);
        $this->assertTrue($result['sub_total_adjusted']);
        $this->assertTrue($result['total_adjusted']);
    }

    public function testComputePricingFallbackCorrectsNetTotalsWhenAdvancePersisted(): void
    {
        $service = $this->makeService();

        $result = $service->compute([
            'sub_total' => 112.0,
            'total' => 92.0,
            'total_before_wheel' => 92.0,
            'price_per_day' => 28.0,
            'days' => 4,
            'services' => 0.0,
            'tax' => 0.0,
            'coupon' => 0.0,
            'offers_discount' => 0.0,
            'wheel' => 0.0,
            'advance' => 20.0,
        ]);

        $this->assertSame(112.0, $result['sub_total']);
        $this->assertSame(112.0, $result['total_before_wheel_prize']);
        $this->assertSame(112.0, $result['total']);
        $this->assertFalse($result['sub_total_adjusted']);
        $this->assertTrue($result['total_before_adjusted']);
        $this->assertTrue($result['total_adjusted']);
    }

    public function testResolveCouponTotalIgnoresMetadataWhenTotalsMatch(): void
    {
        $service = $this->makeService();

        $booking = new Booking();
        $booking->forceFill([
            'sub_total' => 112,
            'total' => 112,
            'total_before_wheel_prize' => 112,
            'total_services' => 0,
            'tax_amount' => 0,
            'coupon_amount' => 20,
            'offers_discount' => 0,
            'rental_start_date' => '2025-10-23 20:31:00',
            'rental_end_date' => '2025-10-26 20:31:00',
        ]);

        $this->assertSame(0.0, $service->coupon($booking));
    }

    public function testResolveCouponTotalUsesStoredDiscountWhenTotalsDiffer(): void
    {
        $service = $this->makeService();

        $booking = new Booking();
        $booking->forceFill([
            'sub_total' => 112,
            'total' => 92,
            'total_before_wheel_prize' => 92,
            'total_services' => 0,
            'tax_amount' => 0,
            'coupon_amount' => 20,
            'offers_discount' => 0,
            'rental_start_date' => '2025-10-23 20:31:00',
            'rental_end_date' => '2025-10-26 20:31:00',
        ]);

        $this->assertSame(20.0, $service->coupon($booking));
    }

    public function testRentalDaysAreInclusive(): void
    {
        $service = $this->makeService();

        $start = CarbonImmutable::parse('2025-05-01 10:00', 'Europe/Bucharest');
        $end = CarbonImmutable::parse('2025-05-04 10:00', 'Europe/Bucharest');

        $this->assertSame(4, $service->days($start, $end));
    }
}

