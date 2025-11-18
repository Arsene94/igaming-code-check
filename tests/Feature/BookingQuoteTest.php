<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Car;
use App\Models\CarCategory;
use App\Models\CarFuel;
use App\Models\Coupon;
use App\Models\Offer;
use App\Models\Price;
use App\Models\PriceCalendar;
use App\Models\Service;
use App\Services\BookingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BookingQuoteTest extends TestCase
{
    use RefreshDatabase;

    protected function setUpCar(): Car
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

    public function test_quote_endpoint_returns_pricing(): void
    {
        $car = $this->setUpCar();

        $payload = [
            'car_id' => $car->id,
            'rental_start_date' => '2025-01-01T10:00',
            'rental_end_date' => '2025-01-04T09:00',
            'with_deposit' => true,
        ];

        $response = $this->postJson('/api/bookings/quote', $payload);

        $response->assertStatus(200)->assertJson([
            'price_per_day' => 50,
            'total' => 150,
        ]);
    }

    public function test_quote_accepts_start_end_date_keys(): void
    {
        $car = $this->setUpCar();

        $payload = [
            'car_id' => $car->id,
            'start_date' => '2025-01-01T10:00',
            'end_date' => '2025-01-04T09:00',
            'with_deposit' => true,
        ];

        $response = $this->postJson('/api/bookings/quote', $payload);

        $response->assertStatus(200)->assertJson([
            'price_per_day' => 50,
            'total' => 150,
        ]);
    }

    public function test_quote_hydrates_json_body_without_content_type(): void
    {
        $car = $this->setUpCar();

        $payload = [
            'car_id' => $car->id,
            'rental_start_date' => '2025-01-01T10:00',
            'rental_end_date' => '2025-01-04T09:00',
            'with_deposit' => true,
        ];

        $response = $this->call(
            'POST',
            '/api/bookings/quote',
            server: [
                'CONTENT_TYPE' => 'text/plain',
                'HTTP_ACCEPT' => 'application/json',
            ],
            content: json_encode($payload)
        );

        $response->assertStatus(200)->assertJson([
            'price_per_day' => 50,
            'total' => 150,
        ]);
    }

    public function test_fixed_per_day_without_deposit_sets_base_on_no_guarantee(): void
    {
        $car = $this->setUpCar();

        $payload = [
            'car_id' => $car->id,
            'rental_start_date' => '2025-01-01T10:00',
            'rental_end_date' => '2025-01-04T09:00',
            'with_deposit' => false,
            'coupon_type' => 'fixed_per_day',
            'coupon_amount' => 40,
        ];

        $response = $this->postJson('/api/bookings/quote', $payload);

        $response->assertStatus(200)->assertJson([
            'price_per_day' => 20,
            'discount' => 120,
            'coupon_amount' => 120,
            'total' => 60,
        ]);
    }

    public function test_fixed_per_day_discount_clamps_to_zero_when_exceeding_base_price(): void
    {
        $car = $this->setUpCar();

        $payload = [
            'car_id' => $car->id,
            'rental_start_date' => '2025-01-01T10:00',
            'rental_end_date' => '2025-01-04T09:00',
            'with_deposit' => true,
            'coupon_type' => 'fixed_per_day',
            'coupon_amount' => 70,
        ];

        $response = $this->postJson('/api/bookings/quote', $payload);

        $response->assertStatus(200)->assertJson([
            'price_per_day' => 0,
            'discount' => 150,
            'coupon_amount' => 150,
            'total' => 0,
        ]);
    }

    public function test_discount_uses_original_price_for_fixed_rate_coupon(): void
    {
        $car = $this->setUpCar();

        $payload = [
            'car_id' => $car->id,
            'rental_start_date' => '2025-01-01T10:00',
            'rental_end_date' => '2025-01-04T09:00',
            'with_deposit' => false,
            'coupon_type' => 'fixed_per_day',
            'coupon_amount' => 40,
            'original_price_per_day' => 41,
            'original_with_deposit' => false,
        ];

        $response = $this->postJson('/api/bookings/quote', $payload);

        $response->assertStatus(200)->assertJson([
            'price_per_day' => 1,
            'discount' => 120,
            'coupon_amount' => 120,
            'total' => 3,
        ]);
    }

    public function test_price_calendar_structured_json_applies_price_and_discount(): void
    {
        $car = $this->setUpCar();
        $category = $car->categories()->firstOrFail();

        PriceCalendar::create([
            'category_id' => $category->id,
            'jan' => json_encode([
                'prices' => [
                    'default' => 50,
                    '5' => ['price' => 27],
                ],
                'discounts' => [
                    '5' => ['value' => 2],
                ],
            ]),
        ]);

        $expectedCalendar = json_encode([
            'prices' => [
                'default' => 50,
                '5' => ['price' => 27],
            ],
            'discounts' => [
                '5' => ['value' => 2],
            ],
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $this->assertSame($expectedCalendar, PriceCalendar::first()->jan);

        $service = app(\App\Services\Pricing\CarPriceService::class);
        $reflection = new \ReflectionClass($service);
        $method = $reflection->getMethod('interpretCalendarStructuredValue');
        $method->setAccessible(true);
        $parsed = $method->invoke($service, $expectedCalendar, 5, 50.0);

        $selectMethod = $reflection->getMethod('selectStructuredValue');
        $selectMethod->setAccessible(true);
        $pricesArray = json_decode($expectedCalendar, true)['prices'];
        $this->assertSame([
            'default' => 50,
            '5' => ['price' => 27],
        ], $pricesArray);
        $isAssocMethod = $reflection->getMethod('isAssoc');
        $isAssocMethod->setAccessible(true);
        $this->assertTrue($isAssocMethod->invoke($service, $pricesArray));
        $rangeMethod = $reflection->getMethod('parseRangeKey');
        $rangeMethod->setAccessible(true);
        $this->assertSame([5, 5], $rangeMethod->invoke($service, '5'));
        $selected = $selectMethod->invoke($service, $pricesArray, 5);

        $this->assertSame(['price' => 27], $selected);
        $this->assertSame(27.0, $parsed['base']);
        $this->assertSame(-2.0, $parsed['flat']);
        $this->assertNull($parsed['percent']);

        $car->load(['categories.prices', 'categories.priceCalendar']);

        $service->applyRatesToCars(
            [$car],
            '2025-01-05T10:00',
            '2025-01-10T09:00',
            (float) config('dacars.casco_percentage', 20.0)
        );

        $this->assertSame(25, $car->rental_rate);
        $this->assertSame(30, $car->rental_rate_casco);

        $payload = [
            'car_id' => $car->id,
            'rental_start_date' => '2025-01-05T10:00',
            'rental_end_date' => '2025-01-10T09:00',
            'with_deposit' => false,
        ];

        $response = $this->postJson('/api/bookings/quote', $payload);

        $response->assertStatus(200)->assertJson([
            'price_per_day' => 30,
            'total' => 150,
        ]);
    }

    public function test_price_calendar_supports_array_ranges_for_prices(): void
    {
        $car = $this->setUpCar();
        $category = $car->categories()->firstOrFail();

        PriceCalendar::create([
            'category_id' => $category->id,
            'jan' => json_encode([
                'prices' => [
                    ['min' => 1, 'max' => 4, 'price' => 50],
                    ['min' => 5, 'price' => 30],
                ],
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ]);

        $service = app(\App\Services\Pricing\CarPriceService::class);
        $reflection = new \ReflectionClass($service);
        $selectMethod = $reflection->getMethod('selectStructuredValue');
        $selectMethod->setAccessible(true);

        $pricesArray = json_decode(PriceCalendar::first()->jan, true)['prices'];
        $this->assertSame([
            ['min' => 1, 'max' => 4, 'price' => 50],
            ['min' => 5, 'price' => 30],
        ], $pricesArray);

        $selected = $selectMethod->invoke($service, $pricesArray, 5);

        $this->assertSame([
            'min' => 5,
            'price' => 30,
        ], $selected);

        $car->load(['categories.prices', 'categories.priceCalendar']);

        $service->applyRatesToCars(
            [$car],
            '2025-01-05T10:00',
            '2025-01-10T09:00',
            (float) config('dacars.casco_percentage', 20.0)
        );

        $this->assertSame(30, $car->rental_rate);
        $this->assertSame(36, $car->rental_rate_casco);

        $payload = [
            'car_id' => $car->id,
            'rental_start_date' => '2025-01-05T10:00',
            'rental_end_date' => '2025-01-10T09:00',
            'with_deposit' => false,
        ];

        $response = $this->postJson('/api/bookings/quote', $payload);

        $response->assertStatus(200)->assertJson([
            'price_per_day' => 36,
            'base_price' => 30,
            'rental_rate' => 30,
            'total' => 180,
        ]);
    }

    public function test_casco_rate_uses_rounded_base_rate(): void
    {
        $car = $this->setUpCar();
        $category = $car->categories()->firstOrFail();

        $category->prices()->update(['price' => 20.49]);

        $service = app(\App\Services\Pricing\CarPriceService::class);

        $car->load(['categories.prices', 'categories.priceCalendar']);

        $service->applyRatesToCars(
            [$car],
            '2025-01-05T10:00',
            '2025-01-07T09:00',
            (float) config('dacars.casco_percentage', 20.0)
        );

        $this->assertSame(20, $car->rental_rate);
        $this->assertSame(24, $car->rental_rate_casco);

        $payload = [
            'car_id' => $car->id,
            'rental_start_date' => '2025-01-05T10:00',
            'rental_end_date' => '2025-01-07T09:00',
            'with_deposit' => false,
        ];

        $response = $this->postJson('/api/bookings/quote', $payload);

        $response->assertStatus(200)->assertJson([
            'price_per_day' => 24,
            'base_price' => 20,
            'rental_rate' => 20,
        ]);
    }

    public function test_per_day_discount_and_services_affect_totals(): void
    {
        $car = $this->setUpCar();

        $service = Service::create([
            'name' => 'GPS',
            'price' => 30,
            'status' => 'published',
        ]);

        $payload = [
            'car_id' => $car->id,
            'rental_start_date' => '2025-01-01T10:00',
            'rental_end_date' => '2025-01-04T09:00',
            'with_deposit' => true,
            'coupon_type' => 'per_day',
            'coupon_amount' => 5,
            'service_ids' => [$service->id],
        ];

        $response = $this->postJson('/api/bookings/quote', $payload);

        $response->assertStatus(200)->assertJson([
            'price_per_day' => 45,
            'sub_total' => 135,
            'total_services' => 30,
            'service_ids' => [$service->id],
            'total' => 165,
        ]);
    }

    public function test_per_day_discount_uses_original_rate(): void
    {
        $car = $this->setUpCar();

        $payload = [
            'car_id' => $car->id,
            'rental_start_date' => '2025-01-01T10:00',
            'rental_end_date' => '2025-01-04T09:00',
            'with_deposit' => true,
            'coupon_type' => 'per_day',
            'coupon_amount' => 5,
            'original_price_per_day' => 50,
            'original_with_deposit' => true,
        ];

        $response = $this->postJson('/api/bookings/quote', $payload);

        $response->assertStatus(200)->assertJson([
            'price_per_day' => 45,
            'discount' => 15,
            'total' => 135,
        ]);
    }

    public function test_per_day_discount_respects_provided_base_price(): void
    {
        $car = $this->setUpCar();

        $payload = [
            'car_id' => $car->id,
            'rental_start_date' => '2025-01-01T10:00',
            'rental_end_date' => '2025-01-04T09:00',
            'with_deposit' => true,
            'coupon_type' => 'per_day',
            'coupon_amount' => 10,
            'original_price_per_day' => 41,
            'original_with_deposit' => true,
        ];

        $response = $this->postJson('/api/bookings/quote', $payload);

        $response->assertStatus(200)->assertJson([
            'price_per_day' => 31,
            'total' => 93,
        ]);
    }

    public function test_per_day_discount_remains_consistent_when_toggling_deposit(): void
    {
        $car = $this->setUpCar();

        $payload = [
            'car_id' => $car->id,
            'rental_start_date' => '2025-01-01T10:00',
            'rental_end_date' => '2025-01-04T09:00',
            'with_deposit' => true,
            'coupon_type' => 'per_day',
            'coupon_amount' => 5,
        ];

        // Initial quote with deposit
        $first = $this->postJson('/api/bookings/quote', $payload)->json();
        $this->assertEquals(45.0, $first['price_per_day']);

        // Switch to no deposit using price per day from the previous response
        $payload['with_deposit'] = false;
        $payload['original_price_per_day'] = $first['price_per_day'];

        $second = $this->postJson('/api/bookings/quote', $payload)->json();
        $this->assertEquals(40.0, $second['price_per_day']);

        // Switch back to with deposit using the last price per day
        $payload['with_deposit'] = true;
        $payload['original_price_per_day'] = $second['price_per_day'];

        $third = $this->postJson('/api/bookings/quote', $payload)->json();
        $this->assertEquals(35.0, $third['price_per_day']);
    }

    public function test_store_uses_quote_engine(): void
    {
        $car = $this->setUpCar();

        $payload = [
            'car_id' => $car->id,
            'car_name' => 'Test car',
            'rental_start_date' => '2025-01-01T10:00',
            'rental_end_date' => '2025-01-04T09:00',
            'with_deposit' => true,
            'customer_name' => 'John Doe',
            'customer_email' => 'john@example.com',
            'customer_phone' => '123456',
            'price_per_day' => 0,
        ];

        $response = $this->postJson('/api/bookings', $payload);
        $response->assertStatus(201)->assertJsonFragment([
            'price_per_day' => 50,
            'total' => 150,
        ]);
    }

    public function test_store_honors_keep_old_price_rates(): void
    {
        $car = $this->setUpCar();

        $payload = [
            'car_id' => $car->id,
            'car_name' => 'Test car',
            'rental_start_date' => '2025-01-01T10:00',
            'rental_end_date' => '2025-01-04T09:00',
            'with_deposit' => true,
            'customer_name' => 'John Doe',
            'customer_email' => 'john@example.com',
            'customer_phone' => '123456',
            'keep_old_price' => true,
            'base_price' => 40,
            'base_price_casco' => 48,
            'price_per_day' => 0,
        ];

        $response = $this->postJson('/api/bookings', $payload);
        $response->assertStatus(201)->assertJsonFragment([
            'price_per_day' => 40,
            'total' => 120,
        ]);
    }

    public function test_coupon_amount_without_code_applies_discount(): void
    {
        $car = $this->setUpCar();

        $payload = [
            'car_id' => $car->id,
            'rental_start_date' => '2025-01-01T10:00',
            'rental_end_date' => '2025-01-04T09:00',
            'with_deposit' => true,
            'coupon_type' => 'per_day',
            'coupon_amount' => 5,
        ];

        $response = $this->postJson('/api/bookings/quote', $payload);
        $response->assertStatus(200)->assertJson([
            'total' => 135,
            'discount' => 15,
            'coupon_amount' => 5,
            'coupon_code' => null,
        ]);

        $payload['coupon_code'] = 'TEST';
        $payload['coupon_amount'] = 0;

        $response = $this->postJson('/api/bookings/quote', $payload);
        $response->assertStatus(200)->assertJson([
            'total' => 150,
            'coupon_amount' => 0,
            'coupon_code' => null,
        ]);
    }

    public function test_percentage_discount_reduces_totals(): void
    {
        $car = $this->setUpCar();

        $payload = [
            'car_id' => $car->id,
            'rental_start_date' => '2025-01-01T10:00',
            'rental_end_date' => '2025-01-04T09:00',
            'with_deposit' => true,
            'coupon_type' => 'percentage',
            'coupon_amount' => 10,
        ];

        $response = $this->postJson('/api/bookings/quote', $payload);

        $response->assertStatus(200)->assertJson([
            'discount' => 15,
            'coupon_amount' => 15,
            'total' => 135,
        ]);
    }

    public function test_days_discount_uses_deposit_rate_when_selected(): void
    {
        $car = $this->setUpCar();

        $payload = [
            'car_id' => $car->id,
            'rental_start_date' => '2025-01-01T10:00',
            'rental_end_date' => '2025-01-04T09:00',
            'with_deposit' => true,
            'coupon_type' => 'days',
            'coupon_amount' => 1,
        ];

        $response = $this->postJson('/api/bookings/quote', $payload);

        $response->assertStatus(200)->assertJson([
            'discount' => 50,
            'coupon_amount' => 50,
            'total' => 100,
        ]);
    }

    public function test_days_discount_uses_casco_rate_when_without_deposit(): void
    {
        $car = $this->setUpCar();

        $payload = [
            'car_id' => $car->id,
            'rental_start_date' => '2025-01-01T10:00',
            'rental_end_date' => '2025-01-04T09:00',
            'with_deposit' => false,
            'coupon_type' => 'days',
            'coupon_amount' => 1,
        ];

        $response = $this->postJson('/api/bookings/quote', $payload);

        $response->assertStatus(200)->assertJson([
            'discount' => 60,
            'coupon_amount' => 60,
            'total' => 120,
        ]);
    }

    public function test_fixed_per_day_with_keep_old_price_and_no_code(): void
    {
        $car = $this->setUpCar();

        $payload = [
            'car_id' => $car->id,
            'rental_start_date' => '2025-01-01T10:00',
            'rental_end_date' => '2025-01-05T10:00',
            'with_deposit' => true,
            'coupon_type' => 'fixed_per_day',
            'coupon_amount' => 20,
            'keep_old_price' => true,
            'base_price' => 36,
            'base_price_casco' => 43,
        ];

        $response = $this->postJson('/api/bookings/quote', $payload);
        $response->assertStatus(200)->assertJson([
            'price_per_day' => 16,
            'sub_total' => 64,
            'total' => 64,
            'coupon_amount' => 20,
            'coupon_code' => null,
        ]);
    }

    public function test_uses_original_price_when_coupon_zero_and_switches_to_no_deposit(): void
    {
        $car = $this->setUpCar();

        $payload = [
            'car_id' => $car->id,
            'rental_start_date' => '2025-01-01T10:00',
            'rental_end_date' => '2025-01-04T09:00',
            'with_deposit' => false,
            'coupon_type' => 'fixed_per_day',
            'coupon_amount' => 0,
            'original_price_per_day' => 50,
            'original_with_deposit' => true,
        ];

        $response = $this->postJson('/api/bookings/quote', $payload);
        $response->assertStatus(200)->assertJson([
            'price_per_day' => 63,
            'total' => 189,
        ]);
    }

    public function test_uses_original_price_when_coupon_zero_and_switches_to_with_deposit(): void
    {
        $car = $this->setUpCar();

        $payload = [
            'car_id' => $car->id,
            'rental_start_date' => '2025-01-01T10:00',
            'rental_end_date' => '2025-01-04T09:00',
            'with_deposit' => true,
            'coupon_type' => 'fixed_per_day',
            'coupon_amount' => 0,
            'original_price_per_day' => 60,
            'original_with_deposit' => false,
        ];

        $response = $this->postJson('/api/bookings/quote', $payload);
        $response->assertStatus(200)->assertJson([
            'price_per_day' => 48,
            'total' => 144,
        ]);
    }

    public function test_quote_applies_percentage_offer_discount(): void
    {
        $car = $this->setUpCar();
        $offer = Offer::factory()->published()->create([
            'offer_type' => Offer::TYPE_PERCENTAGE_DISCOUNT,
            'offer_value' => '20',
        ]);

        $payload = [
            'car_id' => $car->id,
            'rental_start_date' => '2025-01-01T10:00',
            'rental_end_date' => '2025-01-04T09:00',
            'with_deposit' => true,
            'applied_offers' => [
                ['id' => $offer->id],
            ],
        ];

        $response = $this->postJson('/api/bookings/quote', $payload);

        $response->assertStatus(200)
            ->assertJsonPath('total', 120)
            ->assertJsonPath('offers_discount', 30)
            ->assertJsonPath('applied_offers.0.id', $offer->id)
            ->assertJsonPath('deposit_waived', false);
    }

    public function test_quote_combines_percentage_and_fixed_offer_discounts(): void
    {
        $car = $this->setUpCar();
        $percentage = Offer::factory()->published()->create([
            'offer_type' => Offer::TYPE_PERCENTAGE_DISCOUNT,
            'offer_value' => '10',
        ]);
        $fixed = Offer::factory()->published()->create([
            'offer_type' => Offer::TYPE_FIXED_DISCOUNT,
            'offer_value' => '25 lei',
        ]);

        $payload = [
            'car_id' => $car->id,
            'rental_start_date' => '2025-01-01T10:00',
            'rental_end_date' => '2025-01-04T09:00',
            'with_deposit' => true,
            'applied_offers' => [
                ['id' => $percentage->id],
                ['id' => $fixed->id],
            ],
        ];

        $response = $this->postJson('/api/bookings/quote', $payload);

        $response->assertStatus(200)
            ->assertJsonPath('total', 110)
            ->assertJsonPath('offers_discount', 40)
            ->assertJsonCount(2, 'applied_offers');
    }

    public function test_quote_flags_deposit_waiver_offer(): void
    {
        $car = $this->setUpCar();
        $waiver = Offer::factory()->published()->create([
            'offer_type' => Offer::TYPE_DEPOSIT_WAIVER,
            'offer_value' => null,
        ]);

        $payload = [
            'car_id' => $car->id,
            'rental_start_date' => '2025-01-01T10:00',
            'rental_end_date' => '2025-01-04T09:00',
            'with_deposit' => true,
            'applied_offers' => [
                ['id' => $waiver->id],
            ],
        ];

        $response = $this->postJson('/api/bookings/quote', $payload);

        $response->assertStatus(200)
            ->assertJsonPath('deposit_waived', true)
            ->assertJsonPath('total', 150);
    }

    public function test_coupon_code_rejects_mismatched_email_when_limited(): void
    {
        $car = $this->setUpCar();

        Coupon::create([
            'code' => 'VIPONLY',
            'type' => 'percent',
            'value' => 10,
            'is_unlimited_expires' => true,
            'is_unlimited' => true,
            'limit' => 0,
            'used' => 0,
            'limited_to_email' => 'vip@example.com',
        ]);

        $payload = [
            'car_id' => $car->id,
            'rental_start_date' => '2025-01-01T10:00',
            'rental_end_date' => '2025-01-04T09:00',
            'with_deposit' => true,
            'coupon_type' => 'code',
            'coupon_code' => 'VIPONLY',
            'coupon_amount' => 1,
            'customer_email' => 'guest@example.com',
        ];

        $response = $this->postJson('/api/bookings/quote', $payload);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['coupon_code'])
            ->assertJsonPath('errors.coupon_code.0', 'Emailul din cupon nu coincide cu cel din cererea de rezervare.');
    }

    public function test_coupon_code_rejects_when_outside_valid_dates(): void
    {
        $car = $this->setUpCar();

        Coupon::create([
            'code' => 'DATEONLY',
            'type' => 'percent',
            'value' => 10,
            'is_unlimited_expires' => true,
            'is_unlimited' => true,
            'limit' => 0,
            'used' => 0,
            'is_date_valid' => true,
            'valid_start_date' => '2025-02-01 00:00:00',
            'valid_end_date' => '2025-02-10 23:59:59',
        ]);

        $payload = [
            'car_id' => $car->id,
            'rental_start_date' => '2025-01-01T10:00',
            'rental_end_date' => '2025-01-04T09:00',
            'with_deposit' => true,
            'coupon_type' => 'code',
            'coupon_code' => 'DATEONLY',
            'coupon_amount' => 1,
        ];

        $response = $this->postJson('/api/bookings/quote', $payload);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['coupon_code'])
            ->assertJsonPath('errors.coupon_code.0', 'Cuponul nu este valabil pentru perioada selectată.');
    }

    public function test_coupon_code_accepts_within_valid_dates(): void
    {
        $car = $this->setUpCar();

        Coupon::create([
            'code' => 'DATEOK',
            'type' => 'percent',
            'value' => 10,
            'is_unlimited_expires' => true,
            'is_unlimited' => true,
            'limit' => 0,
            'used' => 0,
            'is_date_valid' => true,
            'valid_start_date' => '2025-01-01 00:00:00',
            'valid_end_date' => '2025-01-10 23:59:59',
        ]);

        $payload = [
            'car_id' => $car->id,
            'rental_start_date' => '2025-01-02T10:00',
            'rental_end_date' => '2025-01-05T09:00',
            'with_deposit' => true,
            'coupon_type' => 'code',
            'coupon_code' => 'DATEOK',
            'coupon_amount' => 1,
        ];

        $response = $this->postJson('/api/bookings/quote', $payload);

        $response->assertStatus(200)
            ->assertJsonPath('coupon_code', 'DATEOK')
            ->assertJsonPath('coupon_amount', fn ($amount) => $amount > 0);
    }

    public function test_coupon_code_accepts_matching_email_when_limited(): void
    {
        $car = $this->setUpCar();

        Coupon::create([
            'code' => 'VIPONLY',
            'type' => 'percent',
            'value' => 10,
            'is_unlimited_expires' => true,
            'is_unlimited' => true,
            'limit' => 0,
            'used' => 0,
            'limited_to_email' => 'vip@example.com',
        ]);

        $payload = [
            'car_id' => $car->id,
            'rental_start_date' => '2025-01-01T10:00',
            'rental_end_date' => '2025-01-04T09:00',
            'with_deposit' => true,
            'coupon_type' => 'code',
            'coupon_code' => 'VIPONLY',
            'coupon_amount' => 1,
            'customer_email' => 'vip@example.com',
        ];

        $response = $this->postJson('/api/bookings/quote', $payload);

        $response->assertStatus(200)
            ->assertJsonPath('coupon_code', 'VIPONLY')
            ->assertJsonPath('coupon_amount', fn ($amount) => $amount > 0);
    }

    public function test_quote_base_prices_use_existing_booking_with_deposit_rate(): void
    {
        config(['dacars.casco_percentage' => 20.0]);

        $car = $this->setUpCar();

        $booking = Booking::withoutEvents(function () use ($car) {
            return Booking::create([
                'customer_name' => 'Deposit Client',
                'customer_email' => 'deposit@example.com',
                'car_id' => $car->id,
                'car_name' => $car->name,
                'rental_start_date' => '2025-02-01 10:00:00',
                'rental_end_date' => '2025-02-05 10:00:00',
                'total' => 0,
                'sub_total' => 0,
                'total_services' => 0,
                'price_per_day' => 50,
                'with_deposit' => true,
                'coupon_amount' => 0,
                'coupon_type' => null,
                'offers_discount' => 0,
                'total_before_wheel_prize' => 0,
                'wheel_prize_discount' => 0,
                'tax_amount' => 0,
                'status' => Booking::ST_PENDING,
            ]);
        });

        $service = app(BookingService::class);

        $quote = $service->calculateQuote([
            'car_id' => $car->id,
            'rental_start_date' => '2025-03-01T09:00:00',
            'rental_end_date' => '2025-03-06T09:00:00',
            'with_deposit' => false,
            'booking_id' => $booking->id,
        ]);

        $this->assertEquals(50.0, $quote['base_price']);
        $this->assertEquals(63.0, $quote['base_price_casco']);
    }

    public function test_quote_uses_existing_booking_defaults_when_present(): void
    {
        config(['dacars.casco_percentage' => 20.0]);

        $car = $this->setUpCar();
        $addon = Service::create([
            'name' => 'GPS',
            'price' => 12,
            'status' => 'published',
        ]);

        $booking = Booking::withoutEvents(function () use ($car, $addon) {
            $record = Booking::create([
                'customer_name' => 'Existing Client',
                'customer_email' => 'client@example.com',
                'car_id' => $car->id,
                'car_name' => $car->name,
                'rental_start_date' => '2025-04-01 09:00:00',
                'rental_end_date' => '2025-04-06 09:00:00',
                'total' => 228,
                'sub_total' => 216,
                'total_services' => 12,
                'price_per_day' => 36,
                'with_deposit' => true,
                'coupon_amount' => 0,
                'coupon_type' => null,
                'offers_discount' => 0,
                'total_before_wheel_prize' => 192,
                'wheel_prize_discount' => 0,
                'tax_amount' => 0,
                'status' => Booking::ST_PENDING,
            ]);

            $record->services()->sync([$addon->id]);

            return $record;
        });

        $bookingService = app(BookingService::class);

        $quote = $bookingService->calculateQuote([
            'car_id' => $car->id,
            'rental_start_date' => '2025-04-01T09:00:00',
            'rental_end_date' => '2025-04-06T09:00:00',
            'with_deposit' => false,
            'booking_id' => $booking->id,
        ]);

        $this->assertTrue($quote['with_deposit']);
        $this->assertEquals(36.0, $quote['price_per_day']);
        $this->assertEquals(36.0, $quote['base_price']);
        $this->assertEqualsWithDelta(45.0, $quote['base_price_casco'], 0.01);
        $this->assertSame([$addon->id], $quote['service_ids']);
        $this->assertEquals(12.0, $quote['total_services']);
        $this->assertEquals(228.0, $quote['total']);
    }

    public function test_quote_base_prices_use_existing_booking_without_deposit_rate(): void
    {
        config(['dacars.casco_percentage' => 20.0]);

        $car = $this->setUpCar();

        $booking = Booking::withoutEvents(function () use ($car) {
            return Booking::create([
                'customer_name' => 'No Deposit Client',
                'customer_email' => 'nodeposit@example.com',
                'car_id' => $car->id,
                'car_name' => $car->name,
                'rental_start_date' => '2025-02-10 10:00:00',
                'rental_end_date' => '2025-02-15 10:00:00',
                'total' => 0,
                'sub_total' => 0,
                'total_services' => 0,
                'price_per_day' => 70,
                'with_deposit' => false,
                'coupon_amount' => 0,
                'coupon_type' => null,
                'offers_discount' => 0,
                'total_before_wheel_prize' => 0,
                'wheel_prize_discount' => 0,
                'tax_amount' => 0,
                'status' => Booking::ST_PENDING,
            ]);
        });

        $service = app(BookingService::class);

        $quote = $service->calculateQuote([
            'car_id' => $car->id,
            'rental_start_date' => '2025-03-10T09:00:00',
            'rental_end_date' => '2025-03-15T09:00:00',
            'with_deposit' => true,
            'booking_id' => $booking->id,
        ]);

        $this->assertEqualsWithDelta(56.0, $quote['base_price'], 0.01);
        $this->assertEquals(70.0, $quote['base_price_casco']);
    }
}
