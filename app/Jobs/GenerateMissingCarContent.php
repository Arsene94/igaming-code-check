<?php

namespace App\Jobs;

use App\Models\Car;
use App\Services\Cars\CarContentGenerator;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class GenerateMissingCarContent implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * Allow lengthy generation and translation workflows.
     */
    public int $timeout = 900;

    public function __construct(
        public readonly string $jobId,
        public readonly int $chunkSize = 25,
        public readonly int $exampleLimit = 5,
    ) {
        $this->onQueue(config('dacars.translation_queue', 'translations'));
    }

    public static function cacheKey(string $jobId): string
    {
        return 'car-content-batch:'.Str::lower($jobId);
    }

    public function handle(CarContentGenerator $generator): void
    {
        $cacheKey = self::cacheKey($this->jobId);

        $existing = Cache::get($cacheKey, []);

        $state = array_replace([
            'job_id' => $this->jobId,
            'queued_at' => $existing['queued_at'] ?? now()->toIso8601String(),
            'processed' => 0,
            'total' => 0,
            'generated' => 0,
            'skipped' => 0,
            'failed' => 0,
        ], $existing, [
            'job_id' => $this->jobId,
            'status' => 'running',
            'started_at' => now()->toIso8601String(),
        ]);

        Cache::put($cacheKey, $state, now()->addDay());

        $query = Car::query()
            ->where(function ($q) {
                $q->whereNull('content')->orWhereRaw("TRIM(content) = ''");
            })
            ->with(['make', 'type', 'transmission', 'fuel', 'categories', 'colors'])
            ->orderBy('id');

        $total = (clone $query)->count();
        $state['total'] = $total;
        Cache::put($cacheKey, $state, now()->addDay());

        if ($total === 0) {
            $state['status'] = 'completed';
            $state['finished_at'] = now()->toIso8601String();
            Cache::put($cacheKey, $state, now()->addDay());

            return;
        }

        $examples = $this->exampleContents($this->exampleLimit);

        $processed = 0;

        $query->chunkById($this->chunkSize, function (Collection $cars) use (&$state, $cacheKey, $generator, &$processed, $examples) {
            foreach ($cars as $car) {
                try {
                    $content = $generator->generate($car, $examples);

                    if ($content === null) {
                        $state['skipped']++;

                        continue;
                    }

                    $car->forceFill(['content' => $content]);
                    $car->save();
                    $state['generated']++;
                } catch (Throwable $e) {
                    Log::error('Failed to generate car content', [
                        'car_id' => $car->id,
                        'message' => $e->getMessage(),
                    ]);
                    $state['failed']++;
                }
            }

            $processed += $cars->count();
            $state['processed'] = $processed;

            Cache::put($cacheKey, $state, now()->addDay());
        });

        $state['status'] = 'completed';
        $state['finished_at'] = now()->toIso8601String();

        Cache::put($cacheKey, $state, now()->addDay());
    }

    public function failed(Throwable $exception): void
    {
        Cache::put(
            self::cacheKey($this->jobId),
            [
                'job_id' => $this->jobId,
                'status' => 'failed',
                'failed_at' => now()->toIso8601String(),
                'message' => $exception->getMessage(),
            ],
            now()->addDay()
        );
    }

    /**
     * @return array<int, string>
     */
    private function exampleContents(int $limit): array
    {
        return Car::query()
            ->whereNotNull('content')
            ->whereRaw("TRIM(content) <> ''")
            ->orderByDesc('updated_at')
            ->limit($limit)
            ->pluck('content')
            ->map(static fn ($content) => trim((string) $content))
            ->filter()
            ->values()
            ->all();
    }
}
