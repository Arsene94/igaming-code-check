<?php

namespace Tests\Unit\Admin;

use App\Http\Controllers\API\Admin\BookingController;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

class BookingControllerPricingTest extends TestCase
{
    /**
     * @param  array<string, mixed>  $pricing
     * @param  array<int, mixed>  $appliedOffers
     * @param  array<string, mixed>  $fallbacks
     */
    private function invokeBuildPricingAssignments(array $pricing, array $appliedOffers, array $fallbacks): array
    {
        $controller = new BookingController();
        $reflection = new ReflectionClass($controller);
        $method = $reflection->getMethod('buildPricingAssignments');
        $method->setAccessible(true);

        /** @var array<string, mixed> $result */
        $result = $method->invoke($controller, $pricing, $appliedOffers, $fallbacks);

        return $result;
    }

    public function testBuildPricingAssignmentsFallsBackWhenDiscountTotalsEmpty(): void
    {
        $pricing = [
            'price_per_day' => 28,
            'total_services' => 0,
            'advance_payment' => 0,
            'total_before_wheel_prize' => 84,
            'sub_total' => 84,
            'total' => 84,
            'discount' => [
                'coupon_code' => null,
                'discount' => 0,
                'subtotal' => 0,
                'coupon_amount' => 0,
                'total' => 0,
            ],
        ];

        $fallbacks = [
            'with_deposit' => true,
            'price_per_day' => 28,
            'sub_total' => 84,
            'total' => 84,
            'total_services' => 0,
            'total_before_wheel_prize' => 84,
            'wheel_prize_discount' => 0,
            'advance_payment' => 0,
            'coupon_amount' => 0,
            'coupon_code' => null,
            'offers_discount' => 0,
            'deposit_waived' => false,
            'wheel_of_fortune_prize_id' => null,
        ];

        $result = $this->invokeBuildPricingAssignments($pricing, [], $fallbacks);

        $this->assertSame(84.0, $result['sub_total']);
        $this->assertSame(84.0, $result['total']);
        $this->assertSame(84.0, $result['total_before_wheel_prize']);
    }

    public function testBuildPricingAssignmentsUsesDiscountTotalsWhenPresent(): void
    {
        $pricing = [
            'price_per_day' => 28,
            'total_services' => 0,
            'advance_payment' => 0,
            'total_before_wheel_prize' => 60,
            'sub_total' => 84,
            'total' => 60,
            'discount' => [
                'coupon_code' => 'SAVE',
                'discount' => 24,
                'subtotal' => 60,
                'coupon_amount' => 24,
                'total' => 60,
            ],
            'days' => 3,
            'rental_rate' => 20,
        ];

        $fallbacks = [
            'with_deposit' => true,
            'price_per_day' => 28,
            'sub_total' => 84,
            'total' => 84,
            'total_services' => 0,
            'total_before_wheel_prize' => 84,
            'wheel_prize_discount' => 0,
            'advance_payment' => 0,
            'coupon_amount' => 0,
            'coupon_code' => null,
            'offers_discount' => 0,
            'deposit_waived' => false,
            'wheel_of_fortune_prize_id' => null,
        ];

        $result = $this->invokeBuildPricingAssignments($pricing, [], $fallbacks);

        $this->assertSame(60.0, $result['sub_total']);
        $this->assertSame(60.0, $result['total']);
        $this->assertSame('SAVE', $result['coupon_code']);
        $this->assertSame(24.0, $result['coupon_amount']);
    }

    public function testBuildPricingAssignmentsFallsBackWhenDiscountTotalsZeroButCouponProvided(): void
    {
        $pricing = [
            'rental_rate' => 28,
            'total_services' => 0,
            'advance_payment' => 0,
            'total_before_wheel_prize' => 0,
            'subtotal' => 112,
            'total' => 112,
            'discount' => [
                'coupon_code' => 'SPRING',
                'discount' => 0,
                'subtotal' => 0,
                'coupon_amount' => 24,
                'total' => 0,
            ],
            'days' => 4,
        ];

        $fallbacks = [
            'with_deposit' => true,
            'price_per_day' => 28,
            'sub_total' => 112,
            'total' => 112,
            'total_services' => 0,
            'total_before_wheel_prize' => 112,
            'wheel_prize_discount' => 0,
            'advance_payment' => 0,
            'coupon_amount' => 0,
            'coupon_code' => null,
            'offers_discount' => 0,
            'deposit_waived' => false,
            'wheel_of_fortune_prize_id' => null,
        ];

        $result = $this->invokeBuildPricingAssignments($pricing, [], $fallbacks);

        $this->assertSame(112.0, $result['sub_total']);
        $this->assertSame(112.0, $result['total']);
        $this->assertSame('SPRING', $result['coupon_code']);
        $this->assertSame(24.0, $result['coupon_amount']);
    }

    public function testBuildPricingAssignmentsHonoursFullDiscountTotals(): void
    {
        $pricing = [
            'rental_rate' => 0,
            'total_services' => 0,
            'advance_payment' => 0,
            'total_before_wheel_prize' => 0,
            'subtotal' => 112,
            'total' => 112,
            'discount' => [
                'coupon_code' => 'FREE',
                'discount' => 112,
                'subtotal' => 0,
                'coupon_amount' => 112,
                'total' => 0,
            ],
            'days' => 4,
        ];

        $fallbacks = [
            'with_deposit' => true,
            'price_per_day' => 28,
            'sub_total' => 112,
            'total' => 112,
            'total_services' => 0,
            'total_before_wheel_prize' => 112,
            'wheel_prize_discount' => 0,
            'advance_payment' => 0,
            'coupon_amount' => 0,
            'coupon_code' => null,
            'offers_discount' => 0,
            'deposit_waived' => false,
            'wheel_of_fortune_prize_id' => null,
        ];

        $result = $this->invokeBuildPricingAssignments($pricing, [], $fallbacks);

        $this->assertSame(0.0, $result['sub_total']);
        $this->assertSame(0.0, $result['total']);
        $this->assertSame('FREE', $result['coupon_code']);
        $this->assertSame(112.0, $result['coupon_amount']);
    }

    public function testBuildPricingAssignmentsDoesNotTreatNumericDiscountAsTotal(): void
    {
        $pricing = [
            'price_per_day' => 28,
            'total_services' => 0,
            'advance_payment' => 0,
            'total_before_wheel_prize' => 112,
            'sub_total' => 112,
            'total' => 112,
            'discount' => 12,
        ];

        $fallbacks = [
            'with_deposit' => true,
            'price_per_day' => 28,
            'sub_total' => 112,
            'total' => 112,
            'total_services' => 0,
            'total_before_wheel_prize' => 112,
            'wheel_prize_discount' => 0,
            'advance_payment' => 0,
            'coupon_amount' => 0,
            'coupon_code' => null,
            'offers_discount' => 0,
            'deposit_waived' => false,
            'wheel_of_fortune_prize_id' => null,
        ];

        $result = $this->invokeBuildPricingAssignments($pricing, [], $fallbacks);

        $this->assertSame(112.0, $result['total']);
        $this->assertSame(112.0, $result['sub_total']);
    }

    public function testBuildPricingAssignmentsKeepsTotalsWhenAdvanceProvided(): void
    {
        $pricing = [
            'price_per_day' => 28,
            'total_services' => 0,
            'advance_payment' => 20,
            'total_before_wheel_prize' => 0,
            'sub_total' => 112,
            'total' => 0,
            'discount' => 0,
            'days' => 4,
        ];

        $fallbacks = [
            'with_deposit' => true,
            'price_per_day' => 28,
            'sub_total' => 112,
            'total' => 0,
            'total_services' => 0,
            'total_before_wheel_prize' => 112,
            'wheel_prize_discount' => 0,
            'advance_payment' => 20,
            'coupon_amount' => 0,
            'coupon_code' => null,
            'offers_discount' => 0,
            'deposit_waived' => false,
            'wheel_of_fortune_prize_id' => null,
        ];

        $result = $this->invokeBuildPricingAssignments($pricing, [], $fallbacks);

        $this->assertSame(112.0, $result['total']);
        $this->assertSame(112.0, $result['total_before_wheel_prize']);
        $this->assertSame(20.0, $result['advance_payment']);
    }

    public function testBuildPricingAssignmentsRestoresNetTotalsWhenAdvancePersisted(): void
    {
        $pricing = [
            'price_per_day' => 28,
            'total_services' => 0,
            'advance_payment' => 20,
            'total_before_wheel_prize' => 92,
            'sub_total' => 112,
            'total' => 92,
            'discount' => [
                'discount' => 0,
                'subtotal' => 0,
                'coupon_amount' => 0,
                'total' => -20,
            ],
            'days' => 4,
        ];

        $fallbacks = [
            'with_deposit' => true,
            'price_per_day' => 28,
            'sub_total' => 112,
            'total' => 0,
            'total_services' => 0,
            'total_before_wheel_prize' => 112,
            'wheel_prize_discount' => 0,
            'advance_payment' => 20,
            'coupon_amount' => 0,
            'coupon_code' => null,
            'offers_discount' => 0,
            'deposit_waived' => false,
            'wheel_of_fortune_prize_id' => null,
        ];

        $result = $this->invokeBuildPricingAssignments($pricing, [], $fallbacks);

        $this->assertSame(112.0, $result['total']);
        $this->assertSame(112.0, $result['total_before_wheel_prize']);
    }
}

