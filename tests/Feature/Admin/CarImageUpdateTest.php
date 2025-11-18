<?php

namespace Tests\Feature\Admin;

use App\Models\Car;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CarImageUpdateTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        Queue::fake();
    }

    private function actingAsAdmin(): void
    {
        $user = User::create([
            'email' => 'admin@example.com',
            'password' => Hash::make('secret'),
            'super_user' => true,
        ]);

        Sanctum::actingAs($user);
    }

    private function createCarWithImages(array $images): Car
    {
        return Car::create([
            'name' => 'Test car',
            'status' => 'available',
            'images' => $images,
        ]);
    }

    public function test_update_with_empty_images_payload_keeps_existing_list(): void
    {
        $this->actingAsAdmin();

        $car = $this->createCarWithImages(['cars/original.jpg']);

        $response = $this->patchJson("/api/cars/{$car->id}", [
            'images' => [],
        ]);

        $response->assertOk();

        $car->refresh();

        $this->assertSame([
            'cars/original.jpg',
        ], $car->images);
    }

    public function test_update_can_clear_images_with_explicit_flag(): void
    {
        $this->actingAsAdmin();

        $car = $this->createCarWithImages(['cars/original.jpg']);

        $response = $this->patchJson("/api/cars/{$car->id}", [
            'images_clear' => true,
        ]);

        $response->assertOk();

        $car->refresh();

        $this->assertSame([], $car->images ?? []);
    }
}
