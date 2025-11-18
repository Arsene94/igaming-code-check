<?php

namespace Tests\Feature;

use App\Enums\WheelOfFortuneType;
use App\Models\User;
use App\Models\WheelOfFortune;
use App\Models\WheelOfFortunePeriod;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\Fluent\AssertableJson;
use Tests\TestCase;

class WheelOfFortuneManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function adminToken(): string
    {
        $user = User::create([
            'first_name' => 'Wheel',
            'last_name' => 'Manager',
            'email' => 'wheel-manager@example.com',
            'username' => 'wheel-manager',
            'password' => Hash::make('secret123'),
        ]);

        return $user->createToken('api')->plainTextToken;
    }

    public function test_can_create_wheel_of_fortune_segment(): void
    {
        $token = $this->adminToken();
        $period = WheelOfFortunePeriod::create([
            'name' => 'Black Friday',
            'starts_at' => '2025-11-01 00:00:00',
            'ends_at' => '2025-11-30 23:59:59',
            'active' => true,
            'active_months' => [11],
        ]);

        $payload = [
            'period_id' => $period->id,
            'title' => 'Mega reducere',
            'description' => '10% reducere pentru inchirieri in noiembrie',
            'color' => '#AA00FF',
            'probability' => 35,
            'type' => WheelOfFortuneType::PERCENTAGE_DISCOUNT->value,
            'amount' => 10,
        ];

        $response = $this->withToken($token)->postJson('/api/wheel-of-fortunes', $payload);

        $response->assertCreated()->assertJson(fn (AssertableJson $json) => $json
            ->where('period_id', $period->id)
            ->where('title', 'Mega reducere')
            ->where('description', '10% reducere pentru inchirieri in noiembrie')
            ->where('color', '#AA00FF')
            ->where('probability', 35)
            ->where('type', WheelOfFortuneType::PERCENTAGE_DISCOUNT->value)
            ->where('amount', 10)
            ->etc()
        );

        $this->assertDatabaseHas('dacars_wheel_of_fortunes', [
            'period_id' => $period->id,
            'title' => 'Mega reducere',
            'color' => '#AA00FF',
            'probability' => 35,
            'type' => WheelOfFortuneType::PERCENTAGE_DISCOUNT->value,
            'amount' => 10,
        ]);
    }

    public function test_can_update_wheel_of_fortune_segment(): void
    {
        $token = $this->adminToken();
        $period = WheelOfFortunePeriod::create([
            'name' => 'Spring Offers',
            'starts_at' => '2025-03-01 00:00:00',
            'ends_at' => '2025-03-31 23:59:59',
            'active' => true,
            'active_months' => [3],
        ]);

        $wheel = WheelOfFortune::create([
            'period_id' => $period->id,
            'title' => 'Reducere veche',
            'description' => 'descriere initiala',
            'color' => '#00AAFF',
            'probability' => 20,
            'type' => WheelOfFortuneType::PERCENTAGE_DISCOUNT,
            'amount' => 5,
        ]);

        $payload = [
            'title' => 'Reducere actualizata',
            'description' => 'descriere actualizata',
            'probability' => 50,
            'type' => WheelOfFortuneType::FIXED_DISCOUNT->value,
            'amount' => 75,
        ];

        $response = $this->withToken($token)->patchJson("/api/wheel-of-fortunes/{$wheel->id}", $payload);

        $response->assertOk()->assertJson(fn (AssertableJson $json) => $json
            ->where('id', $wheel->id)
            ->where('title', 'Reducere actualizata')
            ->where('description', 'descriere actualizata')
            ->where('probability', 50)
            ->where('type', WheelOfFortuneType::FIXED_DISCOUNT->value)
            ->where('amount', 75)
            ->etc()
        );

        $this->assertDatabaseHas('dacars_wheel_of_fortunes', [
            'id' => $wheel->id,
            'title' => 'Reducere actualizata',
            'description' => 'descriere actualizata',
            'probability' => 50,
            'type' => WheelOfFortuneType::FIXED_DISCOUNT->value,
            'amount' => 75,
        ]);
    }

    public function test_update_requires_amount_for_discount_types(): void
    {
        $token = $this->adminToken();
        $period = WheelOfFortunePeriod::create([
            'name' => 'Winter Offers',
            'starts_at' => '2025-12-01 00:00:00',
            'ends_at' => '2026-01-31 23:59:59',
            'active' => true,
            'active_months' => [12, 1],
        ]);

        $wheel = WheelOfFortune::create([
            'period_id' => $period->id,
            'title' => 'Oferta fara reducere',
            'description' => 'initial',
            'color' => '#00FFAA',
            'probability' => 15,
            'type' => WheelOfFortuneType::PERCENTAGE_DISCOUNT,
            'amount' => 12,
        ]);

        $response = $this->withToken($token)->patchJson("/api/wheel-of-fortunes/{$wheel->id}", [
            'amount' => null,
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors('amount');
    }

    public function test_can_create_period_with_cooldown_minutes(): void
    {
        $token = $this->adminToken();
        $payload = [
            'name' => 'Martie 2025',
            'starts_at' => '2025-03-01T00:00:00',
            'ends_at' => '2025-03-31T23:59:59',
            'active' => true,
            'active_months' => [3],
            'cooldown_minutes' => 1440,
        ];

        $response = $this->withToken($token)->postJson('/api/wheel-of-fortune-periods', $payload);

        $response->assertCreated()->assertJson(fn (AssertableJson $json) => $json
            ->where('name', 'Martie 2025')
            ->where('cooldown_minutes', 1440)
            ->where('spin_cooldown_minutes', 1440)
            ->etc()
        );

        $this->assertDatabaseHas('dacars_wheel_of_fortune_periods', [
            'name' => 'Martie 2025',
            'cooldown_minutes' => 1440,
        ]);
    }

    public function test_store_accepts_spin_cooldown_minutes_alias(): void
    {
        $token = $this->adminToken();
        $payload = [
            'name' => 'Aprilie 2025',
            'starts_at' => '2025-04-01T00:00:00',
            'ends_at' => '2025-04-30T23:59:59',
            'active_months' => [4],
            'spin_cooldown_minutes' => 0,
        ];

        $response = $this->withToken($token)->postJson('/api/wheel-of-fortune-periods', $payload);

        $response->assertCreated()->assertJson(fn (AssertableJson $json) => $json
            ->where('name', 'Aprilie 2025')
            ->where('cooldown_minutes', 0)
            ->where('spin_cooldown_minutes', 0)
            ->etc()
        );

        $this->assertDatabaseHas('dacars_wheel_of_fortune_periods', [
            'name' => 'Aprilie 2025',
            'cooldown_minutes' => 0,
        ]);
    }
}
