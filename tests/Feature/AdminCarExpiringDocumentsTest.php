<?php

namespace Tests\Feature;

use App\Models\Car;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminCarExpiringDocumentsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(null);
    }

    private function authenticate(): void
    {
        $user = User::create([
            'first_name' => 'Fleet',
            'last_name' => 'Manager',
            'email' => 'fleet.manager@example.com',
            'username' => 'fleet-manager',
            'password' => Hash::make('secret'),
            'super_user' => true,
        ]);

        $this->actingAs($user, 'sanctum');
    }

    private function createCar(array $overrides = []): Car
    {
        $defaults = [
            'name' => 'Test Car',
            'status' => 'available',
            'license_plate' => 'B-'.strtoupper(substr(md5(uniqid('', true)), 0, 6)),
            'deposit' => 100,
        ];

        return Car::create(array_merge($defaults, $overrides));
    }

    public function test_lists_cars_with_documents_expiring_in_default_window(): void
    {
        Carbon::setTestNow(Carbon::create(2025, 2, 10, 9, 0, 0, 'Europe/Bucharest'));

        $this->authenticate();

        $itpSoon = $this->createCar([
            'name' => 'ITP Soon',
            'license_plate' => 'B-10-ITP',
            'itp_expires_at' => '2025-02-12',
            'rovinieta_expires_at' => '2025-03-01',
            'insurance_expires_at' => '2025-02-15',
        ]);

        $rovinietaSoon = $this->createCar([
            'name' => 'Rovinieta Soon',
            'license_plate' => 'B-20-ROV',
            'rovinieta_expires_at' => '2025-02-11',
        ]);

        $this->createCar([
            'name' => 'Insurance Later',
            'license_plate' => 'B-30-LTR',
            'insurance_expires_at' => '2025-02-25',
        ]);

        $this->createCar([
            'name' => 'Already Expired',
            'license_plate' => 'B-40-OLD',
            'itp_expires_at' => '2025-02-05',
        ]);

        $response = $this->getJson('/api/admin/cars/expiring-documents');

        $response->assertOk()
            ->assertJsonPath('meta.count', 2)
            ->assertJsonPath('meta.current_page', 1)
            ->assertJsonPath('meta.per_page', 50)
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.0.id', $rovinietaSoon->id)
            ->assertJsonPath('data.0.rovinieta_expires_at', '2025-02-11')
            ->assertJsonPath('data.1.id', $itpSoon->id)
            ->assertJsonPath('data.1.itp_expires_at', '2025-02-12');

        $this->getJson('/api/admin/cars/expiring-documents?within_days=1')
            ->assertOk()
            ->assertJsonPath('meta.count', 1)
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $rovinietaSoon->id);

        Carbon::setTestNow();
    }

    public function test_endpoint_works_outside_testing_environment(): void
    {
        $originalEnv = app()->environment();
        app()->instance('env', 'production');

        try {
            Carbon::setTestNow(Carbon::create(2025, 2, 10, 9, 0, 0, 'Europe/Bucharest'));

            $this->authenticate();

            $car = $this->createCar([
                'name' => 'Prod Env Car',
                'license_plate' => 'B-99-PROD',
                'insurance_expires_at' => '2025-02-12',
            ]);

            $this->getJson('/api/admin/cars/expiring-documents')
                ->assertOk()
                ->assertJsonPath('meta.total', 1)
                ->assertJsonPath('data.0.id', $car->id);
        } finally {
            Carbon::setTestNow();
            app()->instance('env', $originalEnv);
        }
    }
}
