<?php

namespace Tests\Feature;

use App\Models\Car;
use App\Models\CarCashflow;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CarCashflowManagementTest extends TestCase
{
    use RefreshDatabase;

    private function actingAsAdmin(): array
    {
        $user = User::create([
            'first_name' => 'Cashflow',
            'last_name' => 'Admin',
            'email' => 'cashflow'.uniqid().'@example.com',
            'username' => 'cashflow'.uniqid(),
            'password' => Hash::make('secret123'),
        ]);

        $token = $user->createToken('api')->plainTextToken;

        return [$user, $token];
    }

    private function createCar(): Car
    {
        return Car::create([
            'name' => 'Volkswagen Golf',
        ]);
    }

    public function test_can_create_income_with_cash_payment(): void
    {
        [$user, $token] = $this->actingAsAdmin();
        $car = $this->createCar();

        $payload = [
            'car_id' => $car->id,
            'direction' => 'income',
            'payment_method' => 'cash',
            'total_amount' => 550.75,
            'occurred_on' => '2025-03-12 10:15:00',
        ];

        $response = $this->withToken($token)->postJson('/api/car-cashflows', $payload);

        $response->assertCreated()
            ->assertJsonPath('data.direction', 'income')
            ->assertJsonPath('data.payment_method', 'cash')
            ->assertJsonPath('data.cash_amount', 550.75)
            ->assertJsonPath('data.card_amount', 0)
            ->assertJsonPath('data.created_by', $user->id)
            ->assertJsonPath('data.occurred_on', '2025-03-12 10:15:00');

        $this->assertDatabaseHas('dacars_car_cashflows', [
            'car_id' => $car->id,
            'direction' => 'income',
            'payment_method' => 'cash',
            'cash_amount' => 550.75,
            'card_amount' => 0,
            'total_amount' => 550.75,
            'occurred_on' => '2025-03-12 10:15:00',
        ]);
    }

    public function test_can_create_expense_with_card_payment(): void
    {
        [$user, $token] = $this->actingAsAdmin();
        $car = $this->createCar();

        $payload = [
            'car_id' => $car->id,
            'direction' => 'expense',
            'expense_type' => 'car',
            'payment_method' => 'card',
            'total_amount' => 899.99,
            'occurred_on' => '2025-03-10 09:00:00',
        ];

        $response = $this->withToken($token)->postJson('/api/car-cashflows', $payload);

        $response->assertCreated()
            ->assertJsonPath('data.direction', 'expense')
            ->assertJsonPath('data.expense_type', 'car')
            ->assertJsonPath('data.payment_method', 'card')
            ->assertJsonPath('data.card_amount', 899.99)
            ->assertJsonPath('data.cash_amount', 0)
            ->assertJsonPath('data.occurred_on', '2025-03-10 09:00:00');

        $this->assertDatabaseHas('dacars_car_cashflows', [
            'car_id' => $car->id,
            'direction' => 'expense',
            'expense_type' => 'car',
            'payment_method' => 'card',
            'cash_amount' => 0,
            'card_amount' => 899.99,
            'occurred_on' => '2025-03-10 09:00:00',
        ]);
    }

    public function test_can_create_non_car_expense_without_vehicle(): void
    {
        [, $token] = $this->actingAsAdmin();

        $payload = [
            'direction' => 'expense',
            'expense_type' => 'marketing',
            'payment_method' => 'cash',
            'total_amount' => 1500,
            'occurred_on' => '2025-03-11 10:00:00',
            'description' => 'Campanie Google Ads',
        ];

        $response = $this->withToken($token)->postJson('/api/car-cashflows', $payload);

        $response->assertCreated()
            ->assertJsonPath('data.direction', 'expense')
            ->assertJsonPath('data.expense_type', 'marketing')
            ->assertJsonPath('data.car_id', null)
            ->assertJsonPath('data.cash_amount', 1500)
            ->assertJsonPath('data.card_amount', 0)
            ->assertJsonPath('data.total_amount', 1500);

        $this->assertDatabaseHas('dacars_car_cashflows', [
            'car_id' => null,
            'direction' => 'expense',
            'expense_type' => 'marketing',
            'cash_amount' => 1500,
            'total_amount' => 1500,
        ]);
    }

    public function test_requires_car_for_income_and_car_expenses(): void
    {
        [, $token] = $this->actingAsAdmin();

        $incomePayload = [
            'direction' => 'income',
            'payment_method' => 'cash',
            'total_amount' => 200,
            'occurred_on' => '2025-03-09 09:00:00',
        ];

        $this->withToken($token)
            ->postJson('/api/car-cashflows', $incomePayload)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['car_id']);

        $expensePayload = [
            'direction' => 'expense',
            'expense_type' => 'car',
            'payment_method' => 'cash',
            'total_amount' => 100,
            'occurred_on' => '2025-03-09 09:00:00',
        ];

        $this->withToken($token)
            ->postJson('/api/car-cashflows', $expensePayload)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['car_id']);
    }

    public function test_requires_breakdown_for_mixed_payment(): void
    {
        [, $token] = $this->actingAsAdmin();
        $car = $this->createCar();

        $payload = [
            'car_id' => $car->id,
            'direction' => 'income',
            'payment_method' => 'cash_card',
            'total_amount' => 400,
            'occurred_on' => '2025-03-15 12:00:00',
        ];

        $response = $this->withToken($token)->postJson('/api/car-cashflows', $payload);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['cash_amount']);
    }

    public function test_can_update_cashflow_breakdown(): void
    {
        [$user, $token] = $this->actingAsAdmin();
        $car = $this->createCar();

        $cashflow = CarCashflow::create([
            'car_id' => $car->id,
            'direction' => 'income',
            'payment_method' => 'cash',
            'cash_amount' => 300,
            'card_amount' => 0,
            'total_amount' => 300,
            'occurred_on' => '2025-03-01 08:45:00',
            'created_by' => $user->id,
        ]);

        $payload = [
            'payment_method' => 'cash_card',
            'cash_amount' => 120,
            'card_amount' => 180,
            'total_amount' => 300,
        ];

        $response = $this->withToken($token)->patchJson("/api/car-cashflows/{$cashflow->id}", $payload);

        $response->assertOk()
            ->assertJsonPath('data.payment_method', 'cash_card')
            ->assertJsonPath('data.cash_amount', 120)
            ->assertJsonPath('data.card_amount', 180)
            ->assertJsonPath('data.total_amount', 300)
            ->assertJsonPath('data.occurred_on', '2025-03-01 08:45:00');

        $this->assertDatabaseHas('dacars_car_cashflows', [
            'id' => $cashflow->id,
            'payment_method' => 'cash_card',
            'cash_amount' => 120.00,
            'card_amount' => 180.00,
            'total_amount' => 300.00,
            'occurred_on' => '2025-03-01 08:45:00',
        ]);
    }

    public function test_index_filters_by_payment_method_direction_creator_and_dates(): void
    {
        [$user, $token] = $this->actingAsAdmin();
        $car = $this->createCar();

        $otherUser = User::create([
            'first_name' => 'Second',
            'last_name' => 'Operator',
            'email' => 'operator'.uniqid().'@example.com',
            'username' => 'operator'.uniqid(),
            'password' => Hash::make('secret123'),
        ]);

        $matchingCashflow = CarCashflow::create([
            'car_id' => $car->id,
            'direction' => 'income',
            'payment_method' => 'cash',
            'cash_amount' => 200,
            'card_amount' => 0,
            'total_amount' => 200,
            'occurred_on' => '2025-03-12 10:15:00',
            'created_by' => $user->id,
        ]);

        $matchingCashflow->forceFill([
            'created_at' => '2025-03-12 12:00:00',
            'updated_at' => '2025-03-12 12:00:00',
        ])->save();

        $differentMethod = CarCashflow::create([
            'car_id' => $car->id,
            'direction' => 'income',
            'payment_method' => 'card',
            'cash_amount' => 0,
            'card_amount' => 350,
            'total_amount' => 350,
            'occurred_on' => '2025-03-12 15:30:00',
            'created_by' => $user->id,
        ]);

        $differentMethod->forceFill([
            'created_at' => '2025-03-12 16:00:00',
            'updated_at' => '2025-03-12 16:00:00',
        ])->save();

        $differentMonth = CarCashflow::create([
            'car_id' => $car->id,
            'direction' => 'expense',
            'expense_type' => 'car',
            'payment_method' => 'cash',
            'cash_amount' => 120,
            'card_amount' => 0,
            'total_amount' => 120,
            'occurred_on' => '2025-04-05 09:00:00',
            'created_by' => $otherUser->id,
        ]);

        $differentMonth->forceFill([
            'created_at' => '2025-04-05 11:00:00',
            'updated_at' => '2025-04-05 11:00:00',
        ])->save();

        $response = $this->withToken($token)->getJson(sprintf(
            '/api/car-cashflows?payment_method=cash&direction=income&created_by=%d&occurred_on_date=2025-03-12',
            $user->id
        ));

        $response->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $matchingCashflow->id);

        $monthResponse = $this->withToken($token)->getJson('/api/car-cashflows?occurred_on_month=2025-04');

        $monthResponse->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $differentMonth->id);

        $createdMonthResponse = $this->withToken($token)->getJson('/api/car-cashflows?created_month=2025-03');

        $createdMonthResponse->assertOk()
            ->assertJsonCount(2, 'data');
    }
}
