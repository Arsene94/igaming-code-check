<?php

namespace Tests\Feature;

use App\Jobs\RunTranslationBatch;
use App\Models\Car;
use App\Models\User;
use App\Jobs\TranslateContentJob;
use App\Services\TranslationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class TranslationBatchRouteTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.openai.key' => 'test-key',
            'dacars.translation_source_language' => 'ro',
        ]);

        app()->instance(TranslationService::class, new class extends TranslationService
        {
            public function translate(string $text, string $targetLang, bool $isHtml = false): string
            {
                if ($text === '') {
                    return '';
                }

                return strtoupper($targetLang).' '.$text;
            }
        });
    }

    public function test_it_queues_batch_translation_and_allows_status_polling(): void
    {
        $car = Car::create([
            'name' => 'Dacia Jogger',
            'description' => 'Familiala spatioasa',
            'content' => 'Perfecta pentru drumuri lungi.',
        ]);

        $user = User::create([
            'first_name' => 'Test',
            'last_name' => 'Admin',
            'email' => 'admin'.uniqid().'@example.com',
            'username' => 'admin'.uniqid(),
            'password' => Hash::make('secret123'),
        ]);

        $token = $user->createToken('api')->plainTextToken;

        Queue::fake();

        $response = $this->withToken($token)->getJson('/api/translate/all/en');

        $response->assertStatus(202)
            ->assertJsonPath('data.status', 'queued')
            ->assertJsonPath('data.language', 'en');

        $jobId = $response->json('data.job_id');
        $statusUrl = $response->json('data.status_url');

        $this->assertNotEmpty($jobId);
        $this->assertNotEmpty($statusUrl);

        $dispatchedJob = null;

        Queue::assertPushed(RunTranslationBatch::class, function (RunTranslationBatch $job) use (&$dispatchedJob) {
            $dispatchedJob = $job;

            return $job->language === 'en'
                && $job->queue === config('dacars.translation_queue');
        });

        $this->assertNotNull($dispatchedJob);

        app()->call([$dispatchedJob, 'handle']);

        $pushedTranslations = Queue::pushed(TranslateContentJob::class);

        foreach ($pushedTranslations as $pushed) {
            /** @var TranslateContentJob $jobInstance */
            $jobInstance = $pushed['job'];
            app()->call([$jobInstance, 'handle']);
        }

        $statusResponse = $this->withToken($token)->getJson("/api/translate/all/en/status/{$jobId}");

        $statusResponse->assertOk()
            ->assertJsonPath('data.job_id', $jobId)
            ->assertJsonPath('data.status', 'completed')
            ->assertJsonPath('data.summary.queued_records', 1)
            ->assertJsonPath('data.summary.definitions.car', 1);

        $this->assertDatabaseHas('dacars_cars_translations', [
            'dacars_cars_id' => $car->id,
            'lang_code' => 'en',
            'name' => 'EN Dacia Jogger',
        ]);
    }

    public function test_it_rejects_source_language(): void
    {
        $user = User::create([
            'first_name' => 'Test',
            'last_name' => 'Admin',
            'email' => 'admin'.uniqid().'@example.com',
            'username' => 'admin'.uniqid(),
            'password' => Hash::make('secret123'),
        ]);

        $token = $user->createToken('api')->plainTextToken;

        $response = $this->withToken($token)->getJson('/api/translate/all/ro');

        $response->assertStatus(422)
            ->assertJsonMissingPath('data');
    }
}
