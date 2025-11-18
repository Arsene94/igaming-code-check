<?php

namespace App\Http\Controllers\API\Admin\Blog;

use App\Http\Controllers\Controller;
use App\Jobs\RunTranslationBatch;
use App\Services\Translation\TranslatableEntityRegistry;
use App\Support\OpenAi\OpenAiConfigurator;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class BlogTranslationController extends Controller
{
    public function translate(): JsonResponse
    {
        if (! OpenAiConfigurator::hasApiKey()) {
            abort(422, 'OpenAI API key is not configured.');
        }

        $language = $this->determineTargetLanguage();

        if ($language === null) {
            abort(422, 'No target languages configured for translation.');
        }

        $jobId = (string) Str::uuid();
        $cacheKey = RunTranslationBatch::cacheKey($jobId);

        Cache::put($cacheKey, [
            'job_id' => $jobId,
            'status' => 'queued',
            'language' => $language,
            'queued_at' => now()->toIso8601String(),
        ], now()->addDay());

        RunTranslationBatch::dispatch($language, $jobId, 50, $this->blogDefinitionKeys());

        return response()->json([
            'data' => [
                'job_id' => $jobId,
                'status' => 'queued',
                'language' => $language,
                'status_url' => route('blog.translations.status', ['job' => $jobId]),
            ],
        ], 202);
    }

    public function status(string $job): JsonResponse
    {
        $validator = Validator::make([
            'job' => $job,
        ], [
            'job' => ['required', 'string', 'max:64', 'regex:/^[A-Fa-f0-9-]+$/'],
        ]);

        if ($validator->fails()) {
            throw new ValidationException($validator);
        }

        $state = Cache::get(RunTranslationBatch::cacheKey($job));

        if ($state === null) {
            abort(404, 'Translation job not found.');
        }

        return response()->json([
            'data' => $state,
        ]);
    }

    private function determineTargetLanguage(): ?string
    {
        $registry = app(TranslatableEntityRegistry::class);
        $definition = $registry->findByKey('blog_post');

        if ($definition === null) {
            return null;
        }

        return collect($definition->targetLocales())->first();
    }

    /**
     * @return array<int, string>
     */
    private function blogDefinitionKeys(): array
    {
        return ['blog_category', 'blog_tag', 'blog_post'];
    }
}
