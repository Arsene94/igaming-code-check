<?php

namespace Tests\Feature;

use App\Jobs\RunTranslationBatch;
use App\Jobs\TranslateContentJob;
use App\Models\BlogCategory;
use App\Models\BlogPost;
use App\Models\User;
use App\Services\TranslationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class BlogTranslationApiTest extends TestCase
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

    public function test_blog_category_translation_endpoints(): void
    {
        $user = User::create([
            'first_name' => 'Admin',
            'last_name' => 'User',
            'email' => 'admin'.uniqid().'@example.com',
            'username' => 'admin'.uniqid(),
            'password' => Hash::make('secret123'),
        ]);

        $token = $user->createToken('api')->plainTextToken;

        $category = BlogCategory::create([
            'name' => 'Travel Guides',
            'description' => 'Itinerarii și recomandări pentru vacanțe auto.',
        ]);

        $this->assertDatabaseHas('blog_category_translations', [
            'blog_category_id' => $category->id,
            'lang_code' => 'en',
        ]);

        $listResponse = $this->withToken($token)->getJson("/api/blog-categories/{$category->id}/translations");
        $listResponse->assertOk();

        $this->withToken($token)
            ->putJson("/api/blog-categories/{$category->id}/translations/de", [
                'name' => 'Reiseführer',
                'description' => 'Inspiration für Roadtrips in Europa.',
            ])
            ->assertOk()
            ->assertJsonPath('lang_code', 'de');

        $this->assertDatabaseHas('blog_category_translations', [
            'blog_category_id' => $category->id,
            'lang_code' => 'de',
            'name' => 'Reiseführer',
        ]);

        $this->withToken($token)
            ->deleteJson("/api/blog-categories/{$category->id}/translations/de")
            ->assertOk()
            ->assertJsonPath('deleted', true);

        $this->assertDatabaseMissing('blog_category_translations', [
            'blog_category_id' => $category->id,
            'lang_code' => 'de',
        ]);
    }

    public function test_blog_post_batch_translation_job(): void
    {
        $user = User::create([
            'first_name' => 'Admin',
            'last_name' => 'User',
            'email' => 'admin'.uniqid().'@example.com',
            'username' => 'admin'.uniqid(),
            'password' => Hash::make('secret123'),
        ]);

        $token = $user->createToken('api')->plainTextToken;

        $category = BlogCategory::create([
            'name' => 'Travel Guides',
            'description' => 'Itinerarii și recomandări pentru vacanțe auto.',
        ]);

        $post = BlogPost::create([
            'category_id' => $category->id,
            'author_id' => $user->id,
            'title' => 'Cum pregătești mașina pentru munte',
            'excerpt' => 'Checklist de sezon rece pentru turiști.',
            'content' => '<p>Verifică lanțurile, antigelul și cauciucurile de iarnă.</p>',
            'status' => 'draft',
        ]);

        $this->assertDatabaseHas('blog_post_translations', [
            'blog_post_id' => $post->id,
            'lang_code' => 'en',
        ]);

        Queue::fake();

        $response = $this->withToken($token)->postJson('/api/blog-posts/translate/batch');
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
            ->assertJsonPath('data.summary.definitions.blog_post', 1)
            ->assertJsonPath('data.summary.definitions.blog_category', 1)
            ->assertJsonPath('data.summary.queued_records', 2);

        $this->assertDatabaseHas('blog_post_translations', [
            'blog_post_id' => $post->id,
            'lang_code' => 'en',
            'title' => 'EN Cum pregătești mașina pentru munte',
        ]);
    }
}
