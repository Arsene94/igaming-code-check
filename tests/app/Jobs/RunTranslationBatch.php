<?php

namespace App\Jobs;

use App\Services\Translation\TranslatableEntityRegistry;
use App\Services\Translation\TranslationManager;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Throwable;

class RunTranslationBatch implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * Allow lengthy translations without timing out.
     */
    public int $timeout = 900;

    public function __construct(
        public readonly string $language,
        public readonly string $jobId,
        public readonly int $chunkSize = 50,
        public readonly array $definitionKeys = [],
    ) {
        $this->onQueue(config('dacars.translation_queue', 'default'));
    }

    public static function cacheKey(string $jobId): string
    {
        return 'translation-batch:'.Str::lower($jobId);
    }

    public function handle(TranslatableEntityRegistry $registry, TranslationManager $manager): void
    {
        $cacheKey = self::cacheKey($this->jobId);
        $state = Cache::get($cacheKey, []);

        $state = array_replace($state, [
            'job_id' => $this->jobId,
            'status' => 'running',
            'language' => $this->language,
            'definitions' => $this->definitionKeys,
            'started_at' => now()->toIso8601String(),
        ]);

        Cache::put($cacheKey, $state, now()->addDay());

        $queued = 0;
        $definitions = [];

        $pendingDefinitions = $this->filterDefinitions($registry->all());

        foreach ($pendingDefinitions as $definition) {
            $count = $manager->syncDefinition($definition, [$this->language], false, $this->chunkSize);

            if ($count === 0) {
                continue;
            }

            $definitions[$definition->key] = $count;
            $queued += $count;
        }

        $summary = [
            'queued_records' => $queued,
            'definitions' => $definitions,
        ];

        $state = array_replace($state, [
            'job_id' => $this->jobId,
            'status' => 'completed',
            'finished_at' => now()->toIso8601String(),
            'summary' => $summary,
        ]);

        Cache::put($cacheKey, $state, now()->addDay());
    }

    public function failed(Throwable $exception): void
    {
        Cache::put(
            self::cacheKey($this->jobId),
            [
                'job_id' => $this->jobId,
                'status' => 'failed',
                'language' => $this->language,
                'definitions' => $this->definitionKeys,
                'failed_at' => now()->toIso8601String(),
                'message' => $exception->getMessage(),
            ],
            now()->addDay()
        );
    }

    /**
     * @param  array<int, \App\Services\Translation\TranslatableEntityDefinition>  $definitions
     * @return array<int, \App\Services\Translation\TranslatableEntityDefinition>
     */
    private function filterDefinitions(array $definitions): array
    {
        if ($this->definitionKeys === []) {
            return $definitions;
        }

        $allowed = array_map(static fn ($key) => strtolower((string) $key), $this->definitionKeys);

        return array_values(array_filter(
            $definitions,
            static fn ($definition) => in_array(strtolower($definition->key), $allowed, true)
        ));
    }
}
