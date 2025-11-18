<?php

namespace Tests\Feature;

use App\Enums\WheelOfFortuneType;
use App\Models\Car;
use App\Models\CarCategory;
use App\Models\CarFuel;
use App\Models\Offer;
use App\Models\Price;
use App\Models\WheelOfFortune;
use App\Models\WheelOfFortunePeriod;
use App\Models\WheelOfFortunePrize;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\Fluent\AssertableJson;
use Tests\TestCase;

class BookingStoreWheelPrizeTest extends TestCase
{
    use RefreshDatabase;

    public function test_store_response_includes_wheel_prize_and_applied_offers(): void
    {
        $car = $this->setUpCar();

        $offer = Offer::factory()->published()->create([
            'offer_type' => Offer::TYPE_PERCENTAGE_DISCOUNT,
            'offer_value' => '15',
        ]);

        $period = WheelOfFortunePeriod::create([
            'name' => 'Spring campaign',
            'starts_at' => '2025-01-01 00:00:00',
            'ends_at' => '2025-12-31 23:59:59',
            'active' => true,
            'active_months' => [3],
        ]);

        $wheel = WheelOfFortune::create([
            'period_id' => $period->id,
            'title' => 'Lucky spin',
            'description' => '10% discount for March bookings',
            'probability' => 100,
            'type' => WheelOfFortuneType::PERCENTAGE_DISCOUNT,
            'amount' => 10,
            'color' => '#FF0000',
        ]);

        $prize = WheelOfFortunePrize::create([
            'wheel_of_fortune_id' => $wheel->id,
            'name' => 'Demo prize',
            'phone' => '0712345678',
            'ip_address' => '127.0.0.1',
        ]);

        $payload = [
            'customer_name' => 'Client Test',
            'customer_email' => 'client@example.com',
            'customer_phone' => '0712345678',
            'car_id' => $car->id,
            'rental_start_date' => '2025-03-10T09:00:00',
            'rental_end_date' => '2025-03-13T09:00:00',
            'with_deposit' => true,
            'price_per_day' => 0,
            'total_services' => 0,
            'applied_offers' => [
                ['id' => $offer->id],
            ],
            'wheel_of_fortune_prize_id' => $prize->id,
        ];

        $response = $this->postJson('/api/bookings', $payload);

        $response->assertStatus(201)->assertJson(function (AssertableJson $json) use ($offer, $wheel) {
            $json->where('message', 'Booking created')
                ->where('data.applied_offers.0.id', $offer->id)
                ->where('data.applied_offers.0.discount_amount', fn ($value) => $value > 0)
                ->where('data.applied_offers.0.discount_amount_deposit', fn ($value) => $value > 0)
                ->where('data.wheel_prize.type', WheelOfFortuneType::PERCENTAGE_DISCOUNT->value)
                ->where('data.wheel_prize.wheel_of_fortune_id', $wheel->id)
                ->where('data.wheel_prize.discount_value', fn ($value) => $value > 0)
                ->where('data.wheel_prize.discount_value_deposit', fn ($value) => $value > 0)
                ->where('data.wheel_prize.discount_value_casco', fn ($value) => $value >= 0)
                ->etc();
        });
    }

    private function setUpCar(): Car
    {
        $category = CarCategory::create([
            'name' => 'Test',
            'status' => 'published',
            'is_default' => true,
        ]);

        $fuel = CarFuel::create([
            'name' => 'Diesel',
            'status' => 'published',
        ]);

        $car = Car::create([
            'name' => 'Test car',
            'status' => 'available',
            'deposit' => 100,
            'fuel_type_id' => $fuel->id,
        ]);

        $car->categories()->attach($category->id);

        Price::create([
            'category_id' => $category->id,
            'days' => 0,
            'days_end' => 365,
            'price' => 50,
        ]);

        return $car;
    }
}
