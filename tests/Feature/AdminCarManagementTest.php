<?php

namespace Tests\Feature;

use App\Models\Car;
use App\Models\CarFuel;
use App\Models\CarMake;
use App\Models\CarTransmission;
use App\Models\CarType;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\Fluent\AssertableJson;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminCarManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_create_car_with_complete_payload(): void
    {
        $admin = $this->makeAdmin();
        Sanctum::actingAs($admin);

        $make = CarMake::create(['name' => 'Tesla', 'status' => 'published']);
        $type = CarType::create(['name' => 'Electric', 'status' => 'published']);
        $transmission = CarTransmission::create(['name' => 'Automată', 'status' => 'published']);
        $fuel = CarFuel::create(['name' => 'Electric', 'status' => 'published']);
        $partner = $this->makeAdmin([
            'first_name' => 'Partner',
            'email' => 'partner'.Str::random(6).'@example.com',
            'username' => 'partner_'.Str::lower(Str::random(6)),
        ]);

        $images = [
            'https://cdn.example.com/cars/model-3/front.jpg',
            'https://cdn.example.com/cars/model-3/interior.jpg',
        ];

        $now = CarbonImmutable::now();
        $itpExpiry = $now->addYear()->format('Y-m-d');
        $roadTaxExpiry = $now->addMonths(6)->format('Y-m-d');
        $insuranceExpiry = $now->addMonths(8)->format('Y-m-d');

        $payload = [
            'name' => 'Tesla Model 3 Long Range',
            'description' => 'Sedan electric cu autonomie mare.',
            'content' => '<p>Baterie de 75 kWh și tracțiune integrală.</p>',
            'images' => json_encode($images),
            'license_plate' => 'B-88-TES',
            'make_id' => $make->id,
            'status' => 'available',
            'year' => 2024,
            'mileage' => 4500,
            'vehicle_type_id' => $type->id,
            'transmission_id' => $transmission->id,
            'fuel_type_id' => $fuel->id,
            'number_of_seats' => 5,
            'number_of_doors' => 4,
            'vin' => '5YJ3E1EA7JF000001',
            'deposit' => 350,
            'weight' => 1847,
            'weight_front' => 920,
            'is_partner' => true,
            'partner_id' => $partner->id,
            'partner_percentage' => 40,
            'itp_expires_at' => $itpExpiry,
            'rovinieta_expires_at' => $roadTaxExpiry,
            'insurance_expires_at' => $insuranceExpiry,
        ];

        $response = $this->postJson('/api/cars', $payload);

        $response->assertCreated()
            ->assertJson(fn (AssertableJson $json) => $json
                ->where('data.name', 'Tesla Model 3 Long Range')
                ->where('data.status', 'available')
                ->where('data.make_id', $make->id)
                ->where('data.vehicle_type_id', $type->id)
                ->where('data.transmission_id', $transmission->id)
                ->where('data.fuel_type_id', $fuel->id)
                ->where('data.images', $images)
                ->where('data.is_partner', true)
                ->where('data.partner_id', $partner->id)
                ->where('data.partner_percentage', 40)
                ->where('data.itp_expires_at', $itpExpiry)
                ->where('data.rovinieta_expires_at', $roadTaxExpiry)
                ->where('data.insurance_expires_at', $insuranceExpiry)
            );

        $this->assertDatabaseHas('dacars_cars', [
            'name' => 'Tesla Model 3 Long Range',
            'license_plate' => 'B-88-TES',
            'make_id' => $make->id,
            'vehicle_type_id' => $type->id,
            'transmission_id' => $transmission->id,
            'fuel_type_id' => $fuel->id,
            'vin' => '5YJ3E1EA7JF000001',
            'deposit' => 350,
            'weight' => 1847,
            'weight_front' => 920,
            'is_partner' => 1,
            'partner_id' => $partner->id,
            'partner_percentage' => 40,
            'itp_expires_at' => CarbonImmutable::parse($itpExpiry)->startOfDay()->toDateTimeString(),
            'rovinieta_expires_at' => CarbonImmutable::parse($roadTaxExpiry)->startOfDay()->toDateTimeString(),
            'insurance_expires_at' => CarbonImmutable::parse($insuranceExpiry)->startOfDay()->toDateTimeString(),
            'images' => json_encode($images),
        ]);
    }

    public function test_admin_can_update_existing_car_payload(): void
    {
        $admin = $this->makeAdmin();
        Sanctum::actingAs($admin);

        $initialMake = CarMake::create(['name' => 'Dacia', 'status' => 'published']);
        $updatedMake = CarMake::create(['name' => 'Renault', 'status' => 'published']);
        $type = CarType::create(['name' => 'SUV', 'status' => 'published']);
        $transmission = CarTransmission::create(['name' => 'Manuală', 'status' => 'published']);
        $fuel = CarFuel::create(['name' => 'Hybrid', 'status' => 'published']);
        $partner = $this->makeAdmin([
            'first_name' => 'Partner',
            'email' => 'partner'.Str::random(6).'@example.com',
            'username' => 'partner_'.Str::lower(Str::random(6)),
        ]);

        $car = Car::create([
            'name' => 'Dacia Duster Essential',
            'make_id' => $initialMake->id,
            'vehicle_type_id' => $type->id,
            'transmission_id' => $transmission->id,
            'fuel_type_id' => $fuel->id,
            'status' => 'available',
            'mileage' => 12000,
            'deposit' => 250,
            'is_partner' => true,
            'partner_id' => $partner->id,
            'partner_percentage' => 30,
            'images' => json_encode(['https://cdn.example.com/cars/duster/front.jpg']),
        ]);

        $now = CarbonImmutable::now();
        $itpExpiry = $now->addMonths(3)->format('Y-m-d');
        $roadTaxExpiry = $now->addMonths(5)->format('Y-m-d');
        $insuranceExpiry = $now->addMonths(7)->format('Y-m-d');

        $imageList = "https://cdn.example.com/cars/austral/front.jpg\nhttps://cdn.example.com/cars/austral/interior.jpg";

        $payload = [
            'name' => 'Renault Austral E-Tech',
            'make_id' => $updatedMake->id,
            'status' => 'maintenance',
            'mileage' => 1800,
            'year' => 2025,
            'number_of_seats' => 5,
            'number_of_doors' => 5,
            'vin' => 'VF1RJB00212345678',
            'deposit' => 400,
            'weight' => 1635,
            'weight_front' => 810,
            'is_partner' => false,
            'partner_id' => null,
            'partner_percentage' => 0,
            'images' => $imageList,
            'itp_expires_at' => $itpExpiry,
            'rovinieta_expires_at' => $roadTaxExpiry,
            'insurance_expires_at' => $insuranceExpiry,
        ];

        $response = $this->putJson("/api/cars/{$car->id}", $payload);

        $expectedImages = [
            'https://cdn.example.com/cars/austral/front.jpg',
            'https://cdn.example.com/cars/austral/interior.jpg',
        ];

        $response->assertOk()
            ->assertJson(fn (AssertableJson $json) => $json
                ->where('data.id', $car->id)
                ->where('data.name', 'Renault Austral E-Tech')
                ->where('data.make_id', $updatedMake->id)
                ->where('data.status', 'maintenance')
                ->where('data.images', $expectedImages)
                ->where('data.is_partner', false)
                ->where('data.partner_id', null)
                ->where('data.partner_percentage', 0)
                ->where('data.itp_expires_at', $itpExpiry)
                ->where('data.rovinieta_expires_at', $roadTaxExpiry)
                ->where('data.insurance_expires_at', $insuranceExpiry)
            );

        $car->refresh();

        $this->assertSame('Renault Austral E-Tech', $car->name);
        $this->assertSame($updatedMake->id, $car->make_id);
        $this->assertSame('maintenance', $car->status);
        $this->assertSame(1800, $car->mileage);
        $this->assertSame(2025, $car->year);
        $this->assertSame(5, $car->number_of_seats);
        $this->assertSame(5, $car->number_of_doors);
        $this->assertSame('VF1RJB00212345678', $car->vin);
        $this->assertSame(400, $car->deposit);
        $this->assertSame(1635, $car->weight);
        $this->assertSame(810, $car->weight_front);
        $this->assertFalse($car->is_partner);
        $this->assertNull($car->partner_id);
        $this->assertSame(0, $car->partner_percentage);
        $this->assertSame($itpExpiry, optional($car->itp_expires_at)->toDateString());
        $this->assertSame($roadTaxExpiry, optional($car->rovinieta_expires_at)->toDateString());
        $this->assertSame($insuranceExpiry, optional($car->insurance_expires_at)->toDateString());
        $this->assertSame($imageList, $car->images);
    }

    public function test_admin_can_append_images_via_multipart_update(): void
    {
        Storage::fake('public');

        $admin = $this->makeAdmin();
        Sanctum::actingAs($admin);

        $car = Car::create([
            'name' => 'Opel Corsa',
            'status' => 'available',
            'images' => json_encode(['cars/gallery/corsa/front.webp']),
        ]);

        $front = UploadedFile::fake()->image('front.jpg', 800, 600);
        $side = UploadedFile::fake()->image('side.png', 800, 600);

        $response = $this->post(
            "/api/cars/{$car->id}",
            [
                '_method' => 'PUT',
                'name' => 'Opel Corsa Ultimate',
                'images' => [$front, $side],
            ],
            ['Accept' => 'application/json']
        );

        $response->assertOk();

        $car->refresh();
        $images = $car->images_array;

        $this->assertSame('Opel Corsa Ultimate', $car->name);
        $this->assertCount(3, $images);

        $newUploads = array_slice($images, -2);
        foreach ($newUploads as $path) {
            Storage::disk('public')->assertExists($path);
        }

        $response->assertJson(fn (AssertableJson $json) => $json
            ->where('data.id', $car->id)
            ->where('data.name', 'Opel Corsa Ultimate')
            ->where('data.images', $images)
        );
    }

    public function test_updating_without_images_keeps_existing_gallery(): void
    {
        $admin = $this->makeAdmin();
        Sanctum::actingAs($admin);

        $initialImages = [
            'https://cdn.example.com/cars/jogger/front.jpg',
            'https://cdn.example.com/cars/jogger/interior.jpg',
        ];

        $car = Car::create([
            'name' => 'Dacia Jogger',
            'status' => 'available',
            'images' => json_encode($initialImages),
        ]);

        $response = $this->putJson("/api/cars/{$car->id}", [
            'status' => 'maintenance',
        ]);

        $response->assertOk()
            ->assertJson(fn (AssertableJson $json) => $json
                ->where('data.images', $initialImages)
                ->where('data.status', 'maintenance')
            );

        $car->refresh();

        $this->assertSame($initialImages, $car->images_array);
    }

    private function makeAdmin(array $overrides = []): User
    {
        return User::create(array_merge([
            'first_name' => 'Test',
            'last_name' => 'Admin',
            'email' => Str::lower(Str::uuid().'@example.com'),
            'username' => 'admin_'.Str::lower(Str::random(6)),
            'password' => Hash::make('secret123'),
            'super_user' => true,
        ], $overrides));
    }
}
