<?php

namespace Tests\Feature;

use App\Jobs\GenerateMissingCarContent;
use App\Models\Car;
use App\Models\CarFuel;
use App\Models\CarMake;
use App\Models\CarTransmission;
use App\Models\CarType;
use App\Models\User;
use App\Observers\CarObserver;
use App\Services\Cars\CarContentGenerator;
use App\Services\TranslationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

class CarContentGenerationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        app()->instance(CarContentGenerator::class, new class extends CarContentGenerator
        {
            public function generate(Car $car, array $examples = []): ?string
            {
                return '<h3>'.$car->name.'</h3><p>Conținut generat automat</p>';
            }
        });

        app()->instance(TranslationService::class, new class extends TranslationService
        {
            public function translate(string $text, string $targetLang, bool $isHtml = false): string
            {
                $upper = strtoupper($targetLang);

                if ($text === '') {
                    return '';
                }

                return str_contains($text, 'Conținut generat automat')
                    ? $upper.' content'
                    : $upper.' '.trim(strip_tags($text));
            }
        });

        Car::flushEventListeners();
        Car::observe(app()->make(CarObserver::class));
    }

    public function test_admin_can_dispatch_generation_job(): void
    {
        $user = User::create([
            'first_name' => 'Test',
            'last_name' => 'Admin',
            'email' => 'admin'.uniqid().'@example.com',
            'username' => 'admin'.uniqid(),
            'password' => Hash::make('secret123'),
            'super_user' => true,
        ]);

        $this->actingAs($user, 'sanctum');

        Queue::fake();

        $response = $this->postJson('/api/cars/generate-missing-content');

        $response->assertStatus(202)
            ->assertJsonStructure(['job_id', 'status', 'status_url']);

        $jobId = $response->json('job_id');

        Queue::assertPushed(GenerateMissingCarContent::class, function (GenerateMissingCarContent $job) use ($jobId) {
            return $job->jobId === $jobId
                && $job->queue === config('dacars.translation_queue');
        });
    }

    public function test_status_endpoint_returns_cached_payload(): void
    {
        $jobId = (string) Str::uuid();

        Cache::put(
            GenerateMissingCarContent::cacheKey($jobId),
            [
                'job_id' => $jobId,
                'status' => 'running',
                'processed' => 2,
                'total' => 5,
            ],
            now()->addMinute()
        );

        $user = User::create([
            'first_name' => 'Test',
            'last_name' => 'Admin',
            'email' => 'admin'.uniqid().'@example.com',
            'username' => 'admin'.uniqid(),
            'password' => Hash::make('secret123'),
            'super_user' => true,
        ]);

        $this->actingAs($user, 'sanctum');

        $response = $this->getJson("/api/cars/generate-missing-content/status/{$jobId}");

        $response->assertOk()
            ->assertJsonPath('job_id', $jobId)
            ->assertJsonPath('status', 'running')
            ->assertJsonPath('processed', 2)
            ->assertJsonPath('total', 5);
    }

    public function test_job_generates_content_and_translations_for_missing_cars(): void
    {
        config(['services.openai.key' => '']);

        $make = CarMake::create(['name' => 'Dacia']);
        $type = CarType::create(['name' => 'SUV']);
        $transmission = CarTransmission::create(['name' => 'Automată']);
        $fuel = CarFuel::create(['name' => 'Benzină']);

        Car::create([
            'name' => 'Dacia Logan',
            'description' => 'Sedan fiabil',
            'content' => '<h3>Exemplu</h3><p>Text existent pentru ghidare.</p>',
            'make_id' => $make->id,
            'vehicle_type_id' => $type->id,
            'transmission_id' => $transmission->id,
            'fuel_type_id' => $fuel->id,
        ]);

        $car = Car::withoutEvents(function () use ($make, $type, $transmission, $fuel) {
            return Car::create([
                'name' => 'Dacia Duster',
                'description' => 'SUV versatil pentru orice drum.',
                'content' => null,
                'make_id' => $make->id,
                'vehicle_type_id' => $type->id,
                'transmission_id' => $transmission->id,
                'fuel_type_id' => $fuel->id,
                'number_of_seats' => 5,
                'number_of_doors' => 5,
            ]);
        });

        config(['services.openai.key' => 'test-key']);

        $jobId = (string) Str::uuid();
        $job = new GenerateMissingCarContent($jobId, chunkSize: 10, exampleLimit: 3);
        $job->handle(app(CarContentGenerator::class));

        $state = Cache::get(GenerateMissingCarContent::cacheKey($jobId));

        $this->assertNotNull($state);
        $this->assertSame('completed', $state['status']);
        $this->assertSame(1, $state['generated']);
        $this->assertSame(1, $state['processed']);
        $this->assertSame(0, $state['failed']);

        $car->refresh();
        $this->assertSame('<h3>Dacia Duster</h3><p>Conținut generat automat</p>', $car->content);

    }

    public function test_car_content_is_generated_and_translated_on_save_when_missing(): void
    {
        config([
            'services.openai.key' => 'test-key',
            'dacars.translation_languages' => ['en'],
        ]);

        $make = CarMake::create(['name' => 'Tesla']);
        $type = CarType::create(['name' => 'SUV']);
        $transmission = CarTransmission::create(['name' => 'Automată']);
        $fuel = CarFuel::create(['name' => 'Electric']);

        Car::create([
            'name' => 'Model X exemplu',
            'description' => 'Conținut existent pentru referință.',
            'content' => '<p>Exemplu existent</p>',
            'make_id' => $make->id,
            'vehicle_type_id' => $type->id,
            'transmission_id' => $transmission->id,
            'fuel_type_id' => $fuel->id,
            'number_of_seats' => 5,
            'number_of_doors' => 5,
        ]);

        $car = Car::create([
            'name' => 'Tesla Model Y',
            'description' => 'SUV electric spațios.',
            'content' => '',
            'make_id' => $make->id,
            'vehicle_type_id' => $type->id,
            'transmission_id' => $transmission->id,
            'fuel_type_id' => $fuel->id,
            'number_of_seats' => 5,
            'number_of_doors' => 5,
        ]);

        $car->refresh();

        $this->assertSame(
            '<h3>Tesla Model Y</h3><p>Conținut generat automat</p>',
            $car->content
        );

        $this->assertDatabaseHas('dacars_cars_translations', [
            'dacars_cars_id' => $car->id,
            'lang_code' => 'en',
            'content' => 'EN content',
        ]);
    }
}
