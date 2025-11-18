<?php

namespace Tests\Feature;

use App\Models\Car;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\Fluent\AssertableJson;
use Tests\TestCase;

class CarLicensePlateFilterTest extends TestCase
{
    use RefreshDatabase;

    public function test_can_filter_cars_by_license_plate_like_parameter(): void
    {
        Car::create([
            'name' => 'Dacia Spring',
            'license_plate' => 'B-55-SPR',
            'status' => 'available',
        ]);

        Car::create([
            'name' => 'Renault Megane',
            'license_plate' => 'CJ-10-MGN',
            'status' => 'available',
        ]);

        $response = $this->getJson('/api/cars?license_plate_like=B-55');

        $response
            ->assertOk()
            ->assertJson(fn (AssertableJson $json) => $json
                ->where('data.0.license_plate', 'B-55-SPR')
                ->etc()
            )
            ->assertJsonCount(1, 'data');
    }
}
