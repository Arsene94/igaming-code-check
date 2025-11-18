<?php

namespace Tests\Unit;

use App\Enums\WheelOfFortuneType;
use App\Models\WheelOfFortune;
use App\Models\WheelOfFortunePeriod;
use App\Services\Pricing\WheelPrizeCalculator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WheelPrizeCalculatorTest extends TestCase
{
    use RefreshDatabase;

    public function test_prize_discount_is_blocked_when_rental_month_not_allowed(): void
    {
        $period = WheelOfFortunePeriod::create([
            'name' => 'Black Friday',
            'starts_at' => '2025-10-20',
            'ends_at' => '2025-11-30',
            'active' => true,
            'active_months' => [12],
        ]);

        $wheel = WheelOfFortune::create([
            'period_id' => $period->id,
            'title' => '10% reducere',
            'description' => null,
            'color' => '#FF0000',
            'probability' => 50,
            'type' => WheelOfFortuneType::PERCENTAGE_DISCOUNT,
            'amount' => 10,
        ]);

        $calculator = app(WheelPrizeCalculator::class);

        $details = $calculator->resolve([
            'wheel_of_fortune_id' => $wheel->id,
            'rental_start_date' => '2025-11-20',
            'rental_end_date' => '2025-11-25',
        ]);

        $discount = $calculator->discountForTotal($details, 1000, 100, 5);

        $this->assertSame(0.0, $discount);
        $this->assertFalse($details['metadata']['eligible']);
    }

    public function test_prize_discount_applies_when_month_allowed(): void
    {
        $period = WheelOfFortunePeriod::create([
            'name' => 'Holiday wheel',
            'starts_at' => '2025-10-20',
            'ends_at' => '2025-11-30',
            'active' => true,
            'active_months' => [11, 12],
        ]);

        $wheel = WheelOfFortune::create([
            'period_id' => $period->id,
            'title' => '10% reducere',
            'description' => null,
            'color' => '#00FF00',
            'probability' => 50,
            'type' => WheelOfFortuneType::PERCENTAGE_DISCOUNT,
            'amount' => 10,
        ]);

        $calculator = app(WheelPrizeCalculator::class);

        $details = $calculator->resolve([
            'wheel_of_fortune_id' => $wheel->id,
            'rental_start_date' => '2025-11-20',
            'rental_end_date' => '2025-11-25',
        ]);

        $discount = $calculator->discountForTotal($details, 1000, 100, 5);

        $this->assertSame(100.0, $discount);
        $this->assertTrue($details['metadata']['eligible']);
    }
}
