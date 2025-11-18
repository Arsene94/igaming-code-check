<?php

namespace App\Http\Controllers\API\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\RunTranslationBatch;
use App\Support\OpenAi\OpenAiConfigurator;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class TranslationController extends Controller
{
    public function translateAll(string $lang): JsonResponse
    {
        $validator = Validator::make([
            'lang' => $lang,
        ], [
            'lang' => ['required', 'string', 'max:12', 'regex:/^[A-Za-z0-9_-]+$/'],
        ]);

        if ($validator->fails()) {
            throw new ValidationException($validator);
        }

        if (! OpenAiConfigurator::hasApiKey()) {
            abort(422, 'OpenAI API key is not configured.');
        }

        $sourceLanguage = (string) config('dacars.translation_source_language', config('app.locale'));
        if (strcasecmp($lang, $sourceLanguage) === 0) {
            abort(422, 'Target language must differ from the source language.');
        }

        $language = strtolower($lang);
        $jobId = (string) Str::uuid();
        $cacheKey = RunTranslationBatch::cacheKey($jobId);

        Cache::put($cacheKey, [
            'job_id' => $jobId,
            'status' => 'queued',
            'language' => $language,
            'queued_at' => now()->toIso8601String(),
        ], now()->addDay());

        RunTranslationBatch::dispatch($language, $jobId);

        return response()->json([
            'data' => [
                'job_id' => $jobId,
                'status' => 'queued',
                'language' => $language,
                'status_url' => route('translations.status', ['lang' => $language, 'job' => $jobId]),
            ],
        ], 202);
    }

    public function status(string $lang, string $job): JsonResponse
    {
        $validator = Validator::make([
            'lang' => $lang,
            'job' => $job,
        ], [
            'lang' => ['required', 'string', 'max:12', 'regex:/^[A-Za-z0-9_-]+$/'],
            'job' => ['required', 'string', 'max:64', 'regex:/^[A-Fa-f0-9-]+$/'],
        ]);

        if ($validator->fails()) {
            throw new ValidationException($validator);
        }

        $state = Cache::get(RunTranslationBatch::cacheKey($job));

        if ($state === null) {
            abort(404, 'Translation job not found.');
        }

        if (isset($state['language']) && strcasecmp($state['language'], $lang) !== 0) {
            abort(404, 'Translation job not found for language.');
        }

        return response()->json(['data' => $state]);
    }
}
