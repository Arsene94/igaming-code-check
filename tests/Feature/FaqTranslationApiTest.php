<?php

namespace Tests\Feature;

use App\Jobs\RunTranslationBatch;
use App\Jobs\TranslateContentJob;
use App\Models\Faq;
use App\Models\FaqCategory;
use App\Models\User;
use App\Services\TranslationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class FaqTranslationApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.openai.key' => 'test-key',
            'dacars.translation_languages' => ['en'],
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

    public function test_faq_category_translation_endpoints(): void
    {
        $user = User::create([
            'first_name' => 'Admin',
            'last_name' => 'User',
            'email' => 'admin'.uniqid().'@example.com',
            'username' => 'admin'.uniqid(),
            'password' => Hash::make('secret123'),
        ]);

        $token = $user->createToken('api')->plainTextToken;

        $category = FaqCategory::create([
            'name' => 'Închirieri corporate',
            'description' => 'Întrebări dedicate clienților B2B.',
        ]);

        $this->assertDatabaseHas('dacars_faq_categories_translations', [
            'dacars_faq_categories_id' => $category->id,
            'lang_code' => 'en',
        ]);

        $listResponse = $this->withToken($token)->getJson("/api/faq-categories/{$category->id}/translations");
        $listResponse->assertOk();

        $this->withToken($token)
            ->putJson("/api/faq-categories/{$category->id}/translations/de", [
                'name' => 'Firmenkunden',
            ])
            ->assertOk()
            ->assertJsonPath('lang_code', 'de');

        $this->assertDatabaseHas('dacars_faq_categories_translations', [
            'dacars_faq_categories_id' => $category->id,
            'lang_code' => 'de',
            'name' => 'Firmenkunden',
        ]);

        $this->withToken($token)
            ->deleteJson("/api/faq-categories/{$category->id}/translations/de")
            ->assertOk()
            ->assertJsonPath('deleted', true);

        $this->assertDatabaseMissing('dacars_faq_categories_translations', [
            'dacars_faq_categories_id' => $category->id,
            'lang_code' => 'de',
        ]);
    }

    public function test_faq_batch_translation_job(): void
    {
        $user = User::create([
            'first_name' => 'Admin',
            'last_name' => 'User',
            'email' => 'admin'.uniqid().'@example.com',
            'username' => 'admin'.uniqid(),
            'password' => Hash::make('secret123'),
        ]);

        $token = $user->createToken('api')->plainTextToken;

        $category = FaqCategory::create([
            'name' => 'Politici de închiriere',
            'description' => 'Ghid rapid pentru taxe și garanții.',
        ]);

        $faq = Faq::create([
            'category_id' => $category->id,
            'question' => 'Care este limita de kilometri?',
            'answer' => 'Kilometrajul este nelimitat pentru pachetele premium.',
            'status' => 'published',
        ]);

        $this->assertDatabaseHas('dacars_faqs_translations', [
            'dacars_faqs_id' => $faq->id,
            'lang_code' => 'en',
        ]);

        Queue::fake();

        $response = $this->withToken($token)->postJson('/api/faqs/translate/batch');
        $response->assertStatus(202)
            ->assertJsonPath('data.status', 'queued');

        $jobId = $response->json('data.job_id');
        $statusUrl = $response->json('data.status_url');

        $this->assertNotEmpty($jobId);
        $this->assertNotEmpty($statusUrl);

        $dispatchedJob = null;

        Queue::assertPushed(RunTranslationBatch::class, function (RunTranslationBatch $job) use (&$dispatchedJob) {
            $dispatchedJob = $job;

            return $job->queue === config('dacars.translation_queue');
        });

        $this->assertNotNull($dispatchedJob);

        app()->call([$dispatchedJob, 'handle']);

        $pushedTranslations = Queue::pushed(TranslateContentJob::class);

        foreach ($pushedTranslations as $pushed) {
            /** @var TranslateContentJob $jobInstance */
            $jobInstance = $pushed['job'];
            app()->call([$jobInstance, 'handle']);
        }

        $statusResponse = $this->withToken($token)->getJson($statusUrl);
        $statusResponse->assertOk()
            ->assertJsonPath('data.status', 'completed')
            ->assertJsonPath('data.summary.definitions.faq', 1)
            ->assertJsonPath('data.summary.definitions.faq_category', 1)
            ->assertJsonPath('data.summary.queued_records', 2);

        $this->assertDatabaseHas('dacars_faqs_translations', [
            'dacars_faqs_id' => $faq->id,
            'lang_code' => 'en',
            'question' => 'EN Care este limita de kilometri?',
        ]);
    }
}
