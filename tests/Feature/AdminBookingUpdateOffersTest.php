<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Car;
use App\Models\CarCategory;
use App\Models\CarFuel;
use App\Models\Offer;
use App\Models\Price;
use App\Models\User;
use App\Services\BookingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminBookingUpdateOffersTest extends TestCase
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

    protected function createToken(): string
    {
        $user = User::create([
            'first_name' => 'Admin',
            'last_name' => 'User',
            'email' => 'admin@example.com',
            'username' => 'admin-user',
            'password' => Hash::make('password123'),
        ]);

        return $user->createToken('api')->plainTextToken;
    }

    public function test_update_syncs_applied_offers_and_deposit_flag(): void
    {
        $car = $this->setUpCar();
        $service = app(BookingService::class);

        /** @var Booking $booking */
        $booking = $service->create([
            'car_id' => $car->id,
            'rental_start_date' => '2025-03-10T09:00:00',
            'rental_end_date' => '2025-03-13T09:00:00',
            'with_deposit' => true,
            'price_per_day' => 50,
            'total_services' => 0,
            'customer_name' => 'Client Test',
            'customer_email' => 'client@example.com',
        ]);

        $waiver = Offer::factory()->published()->create([
            'offer_type' => Offer::TYPE_DEPOSIT_WAIVER,
            'offer_value' => null,
        ]);
        $percentage = Offer::factory()->published()->create([
            'offer_type' => Offer::TYPE_PERCENTAGE_DISCOUNT,
            'offer_value' => '20',
        ]);

        $quote = $service->calculateQuote([
            'car_id' => $booking->car_id,
            'rental_start_date' => $booking->rental_start_date->toISOString(),
            'rental_end_date' => $booking->rental_end_date->toISOString(),
            'with_deposit' => $booking->with_deposit,
            'coupon_type' => $booking->coupon_type,
            'coupon_amount' => $booking->coupon_amount,
            'coupon_code' => $booking->coupon_code,
            'total_services' => $booking->total_services,
            'service_ids' => [],
            'wheel_prize_discount' => $booking->wheel_prize_discount,
            'wheel_of_fortune_prize_id' => $booking->wheel_of_fortune_prize_id,
            'applied_offers' => [
                ['id' => $waiver->id],
                ['id' => $percentage->id],
            ],
            'customer_email' => $booking->customer_email,
        ]);

        $token = $this->createToken();

        $payload = [
            'applied_offers' => [
                [
                    'id' => $waiver->id,
                    'title' => $waiver->title,
                    'offer_type' => $waiver->offer_type,
                    'offer_value' => $waiver->offer_value,
                    'discount_label' => $waiver->discount_label,
                ],
                [
                    'id' => $percentage->id,
                    'title' => 'Reducere 20 €',
                    'offer_type' => $percentage->offer_type,
                    'offer_value' => '20',
                    'discount_label' => '-20% reducere',
                ],
            ],
            'offers_discount' => 999,
        ];

        $response = $this->withToken($token)->putJson("/api/bookings/{$booking->id}", $payload);

        $response->assertStatus(200)
            ->assertJsonPath('data.applied_offers.0.id', $waiver->id)
            ->assertJsonPath('data.applied_offers.1.id', $percentage->id)
            ->assertJsonPath('data.deposit_waived', $quote['deposit_waived'])
            ->assertJsonPath('data.with_deposit', $quote['with_deposit']);

        $payloadData = $response->json('data');

        $this->assertEquals((float) $quote['offers_discount'], (float) $payloadData['offers_discount']);
        $this->assertEquals((float) $quote['total'], (float) $payloadData['total']);
        $this->assertTrue($booking->fresh()->deposit_waived);
    }
}

