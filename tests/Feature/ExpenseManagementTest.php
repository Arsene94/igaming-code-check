<?php

namespace Tests\Feature;

use App\Models\Car;
use App\Models\Expense;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ExpenseManagementTest extends TestCase
{
    use RefreshDatabase;

    private function actingAsAdmin(): array
    {
        $user = User::create([
            'first_name' => 'Test',
            'last_name' => 'Admin',
            'email' => 'admin'.uniqid().'@example.com',
            'username' => 'admin'.uniqid(),
            'password' => Hash::make('secret123'),
        ]);

        $token = $user->createToken('api')->plainTextToken;

        return [$user, $token];
    }

    private function createCar(): Car
    {
        return Car::create([
            'name' => 'Dacia Logan',
        ]);
    }

    public function test_can_create_one_time_expense(): void
    {
        [$user, $token] = $this->actingAsAdmin();
        $car = $this->createCar();

        $payload = [
            'type' => 'spalat',
            'description' => 'Spalare interior/exterior',
            'amount' => 120.5,
            'spent_at' => '2025-03-10',
            'car_id' => $car->id,
        ];

        $response = $this->withToken($token)->postJson('/api/expenses', $payload);

        $response->assertCreated()
            ->assertJsonPath('data.type', 'spalat')
            ->assertJsonPath('data.is_recurring', false)
            ->assertJsonPath('data.created_by', $user->id);

        $this->assertDatabaseHas('dacars_expenses', [
            'type' => 'spalat',
            'description' => 'Spalare interior/exterior',
            'car_id' => $car->id,
            'is_recurring' => 0,
            'created_by' => $user->id,
        ]);
    }

    public function test_recurring_expense_generates_months_up_to_now(): void
    {
        Carbon::setTestNow(Carbon::create(2025, 3, 15, 12));

        [$user, $token] = $this->actingAsAdmin();

        $payload = [
            'type' => 'parcare',
            'description' => 'Abonament parcare centrala',
            'amount' => 200,
            'spent_at' => '2025-01-05',
            'is_recurring' => true,
        ];

        $response = $this->withToken($token)->postJson('/api/expenses', $payload);

        $response->assertCreated()
            ->assertJsonPath('data.is_recurring', true);

        $expense = Expense::find($response->json('data.id'));
        $this->assertNotNull($expense);
        $this->assertTrue($expense->is_recurring);
        $this->assertSame($user->id, $expense->created_by);

        $occurrences = Expense::query()
            ->where('recurrence_id', $expense->recurrence_id)
            ->orderBy('spent_at')
            ->pluck('spent_at')
            ->map(fn ($date) => Carbon::parse($date)->toDateString())
            ->all();

        $this->assertSame(['2025-01-05', '2025-02-05', '2025-03-05'], $occurrences);

        $this->assertSame(
            [$user->id, $user->id, $user->id],
            Expense::query()
                ->where('recurrence_id', $expense->recurrence_id)
                ->orderBy('spent_at')
                ->pluck('created_by')
                ->all()
        );

        Carbon::setTestNow();
    }

    public function test_can_include_created_by_user(): void
    {
        [$user, $token] = $this->actingAsAdmin();

        $payload = [
            'type' => 'altele',
            'amount' => 50,
            'spent_at' => '2025-03-01',
        ];

        $this->withToken($token)->postJson('/api/expenses', $payload)->assertCreated();

        $response = $this->withToken($token)->getJson('/api/expenses?include=createdBy');

        $response->assertOk()
            ->assertJsonPath('data.0.created_by', $user->id)
            ->assertJsonPath('data.0.created_by_user.id', $user->id)
            ->assertJsonPath('data.0.created_by_user.email', $user->email)
            ->assertJsonPath('data.0.created_by_user.username', $user->username);
    }

    public function test_can_create_service_report(): void
    {
        [, $token] = $this->actingAsAdmin();
        $car = $this->createCar();

        $payload = [
            'mechanic_name' => 'Ion Popescu',
            'car_id' => $car->id,
            'serviced_at' => '2025-03-20T10:30:00+02:00',
            'odometer_km' => 123450,
            'oil_type' => '5W30',
            'work_performed' => 'Schimb ulei si filtre',
            'observations' => 'Totul in parametri',
        ];

        $response = $this->withToken($token)->postJson('/api/service-reports', $payload);

        $response->assertCreated()
            ->assertJsonPath('data.mechanic_name', 'Ion Popescu')
            ->assertJsonPath('data.service_date', '2025-03-20');

        $this->assertDatabaseHas('dacars_service_reports', [
            'mechanic_name' => 'Ion Popescu',
            'car_id' => $car->id,
            'oil_type' => '5W30',
        ]);
    }
}
