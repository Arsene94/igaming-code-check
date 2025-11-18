<?php

namespace Tests\Feature;

use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use App\Models\{Car, CarCategory, CarFuel, Price, User};

class BookingContractStoreTest extends TestCase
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

    public function test_store_contract_calculates_totals_from_price_per_day(): void
    {
        $car = $this->setUpCar();

        $user = User::create([
            'first_name' => 'Contract',
            'last_name' => 'User',
            'email' => 'contract@example.com',
            'username' => 'contract-user',
            'password' => Hash::make('password123'),
        ]);

        $token = $user->createToken('api')->plainTextToken;

        $payload = [
            'car_id' => $car->id,
            'rental_start_date' => '2025-09-14T08:00',
            'rental_end_date' => '2025-09-18T09:00',
            'price_per_day' => 30,
            'with_deposit' => true,
            'advance_payment' => 50,
            'deposit' => 80,
            'car' => [
                'fuel' => ['name' => 'Diesel'],
            ],
        ];

        $response = $this->withToken($token)->postJson('/api/bookings/store-contract', $payload);

        $response->assertStatus(201)->assertJson([
            'data' => [
                'price_per_day' => 30,
                'sub_total' => 150,
                'total' => 150,
                'advance_payment' => 50,
            ],
        ]);

        $contractUrl = $response->json('contract_url');
        $path = storage_path('app/public' . str_replace('/storage', '', $contractUrl));
        $this->assertFileExists($path);
        $pdf = file_get_contents($path);
        $this->assertGreaterThan(0, strlen($pdf));
    }
}
