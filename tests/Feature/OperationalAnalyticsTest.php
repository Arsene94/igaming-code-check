<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Car;
use App\Models\CarCashflow;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\Fluent\AssertableJson;
use Tests\TestCase;

class OperationalAnalyticsTest extends TestCase
{
    use RefreshDatabase;

    public function test_car_details_respects_new_cashflow_expense_types(): void
    {
        $car = Car::create([
            'name' => 'Analytics Car',
            'acquisition_cost' => 0,
        ]);

        Booking::create([
            'booking_number' => 'B-'.uniqid(),
            'car_id' => $car->id,
            'car_name' => $car->name,
            'rental_start_date' => '2025-03-10 10:00:00',
            'rental_end_date' => '2025-03-12 10:00:00',
            'total' => 1000,
            'sub_total' => 1000,
            'total_services' => 0,
            'price_per_day' => 500,
            'with_deposit' => false,
            'coupon_amount' => 0,
            'tax_amount' => 0,
            'status' => Booking::ST_COMPLETED,
        ]);

        CarCashflow::create([
            'car_id' => $car->id,
            'direction' => 'income',
            'expense_type' => null,
            'payment_method' => 'cash',
            'cash_amount' => 500,
            'card_amount' => 0,
            'total_amount' => 500,
            'occurred_on' => '2025-03-15 09:00:00',
        ]);

        CarCashflow::create([
            'car_id' => $car->id,
            'direction' => 'expense',
            'expense_type' => 'car',
            'payment_method' => 'card',
            'cash_amount' => 0,
            'card_amount' => 200,
            'total_amount' => 200,
            'occurred_on' => '2025-03-16 09:00:00',
        ]);

        CarCashflow::create([
            'car_id' => $car->id,
            'direction' => 'expense',
            'expense_type' => 'car',
            'payment_method' => 'cash',
            'cash_amount' => 50,
            'card_amount' => 0,
            'total_amount' => 50,
            'occurred_on' => '2025-03-18 12:00:00',
        ]);

        CarCashflow::create([
            'car_id' => null,
            'direction' => 'expense',
            'expense_type' => 'marketing',
            'payment_method' => 'cash',
            'cash_amount' => 300,
            'card_amount' => 0,
            'total_amount' => 300,
            'occurred_on' => '2025-03-20 09:00:00',
        ]);

        $response = $this->getJson(sprintf(
            '/api/analytics/operational/car/%d?start_date=2025-03-01&end_date=2025-03-31',
            $car->id
        ));

        $response->assertOk()->assertJson(fn (AssertableJson $json) => $json
            ->where('car_id', $car->id)
            ->where('net_profit', 1250)
            ->where('maintenance_cost', 250)
            ->where('total_reservations', 1)
            ->etc()
        );
    }
}
