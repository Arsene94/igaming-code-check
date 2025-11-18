<?php

namespace Tests\Feature;

use App\Models\{Car, CarCategory, Coupon, Price};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CouponValidationTest extends TestCase
{
    use RefreshDatabase;

    protected function createCarForCoupon(): Car
    {
        $category = CarCategory::create([
            'name' => 'Coupon Category',
            'status' => 'published',
            'is_default' => true,
        ]);

        $car = Car::create([
            'name' => 'Coupon Car',
            'status' => 'available',
            'deposit' => 150,
        ]);

        $car->categories()->attach($category->id);

        Price::create([
            'category_id' => $category->id,
            'days' => 0,
            'days_end' => 365,
            'price' => 100,
        ]);

        return $car;
    }

    protected function createPercentCoupon(string $code = 'SAVE10'): Coupon
    {
        return Coupon::create([
            'code' => $code,
            'type' => 'percent',
            'value' => 10,
            'is_unlimited_expires' => true,
            'is_unlimited' => true,
            'limit' => 0,
            'used' => 0,
        ]);
    }

    protected function createDateLimitedCoupon(string $code = 'DATEWIN'): Coupon
    {
        return Coupon::create([
            'code' => $code,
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
    }

    public function test_validate_code_endpoint_returns_discount_details(): void
    {
        $coupon = $this->createPercentCoupon();

        $response = $this->getJson('/api/coupons/validate?code='.$coupon->code.'&sub_total=200');

        $response->assertOk()
            ->assertJson([
                'valid' => true,
                'amount' => 20.0,
                'type' => 'percent',
                'value' => 10.0,
            ]);
    }

    public function test_apply_to_car_returns_discounted_prices(): void
    {
        $car = $this->createCarForCoupon();
        $coupon = $this->createPercentCoupon();

        $payload = [
            'code' => $coupon->code,
            'car_id' => $car->id,
            'start_date' => '2025-01-01T10:00:00',
            'end_date' => '2025-01-04T10:00:00',
        ];

        $response = $this->postJson('/api/coupons/validate', $payload);

        $response->assertOk();

        $data = $response->json('data');

        $this->assertEquals($car->id, $data['id']);
        $this->assertEquals(90.0, (float) $data['rental_rate']);
        $this->assertEquals(360.0, (float) $data['total_deposit']);
        $this->assertEquals(432.0, (float) $data['total_without_deposit']);
        $this->assertEquals($coupon->code, $data['coupon']['code']);
        $this->assertEquals(40.0, (float) $data['coupon']['discount_deposit']);
        $this->assertEquals(48.0, (float) $data['coupon']['discount_casco']);
        $this->assertEquals(4, $data['days']);
    }

    public function test_date_limited_coupon_requires_reservation_window(): void
    {
        $coupon = $this->createDateLimitedCoupon();

        $response = $this->getJson('/api/coupons/validate?code='.$coupon->code.'&sub_total=100');
        $response->assertOk()->assertExactJson(['valid' => false]);

        $response = $this->getJson('/api/coupons/validate?code='.$coupon->code.'&sub_total=100&start_date=2025-02-03T10:00:00&end_date=2025-02-06T10:00:00');
        $response->assertOk()->assertJson([
            'valid' => true,
            'amount' => 10.0,
            'type' => 'percent',
            'value' => 10.0,
        ]);

        $response = $this->getJson('/api/coupons/validate?code='.$coupon->code.'&sub_total=100&start_date=2025-01-03T10:00:00&end_date=2025-01-06T10:00:00');
        $response->assertOk()->assertExactJson(['valid' => false]);
    }
}
