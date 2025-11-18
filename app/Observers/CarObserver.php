<?php

namespace App\Observers;

use App\Models\Car;
use App\Services\Cars\CarContentGenerator;
use App\Services\Translation\TranslatableEntityRegistry;
use App\Services\Translation\TranslationManager;

class CarObserver
{
    private bool $generating = false;

    public function __construct(
        private readonly CarContentGenerator $generator,
        private readonly TranslatableEntityRegistry $registry,
        private readonly TranslationManager $translations,
    ) {}

    public function saved(Car $car): void
    {
        if ($this->generating) {
            return;
        }

        if (! $this->needsContent($car)) {
            return;
        }

        $definition = $this->registry->find(Car::class);

        if ($definition === null) {
            return;
        }

        $car->loadMissing('make', 'type', 'transmission', 'fuel', 'categories', 'colors');

        $examples = $this->exampleContents($car, 5);

        $content = $this->generator->generate($car, $examples);

        if (! is_string($content) || trim($content) === '') {
            return;
        }

        $this->generating = true;

        try {
            $car->forceFill(['content' => $content]);
            $car->saveQuietly();

            $fresh = $car->fresh();

            if ($fresh instanceof Car) {
                $this->translations->queueMissingTranslations($fresh, true);
            }
        } finally {
            $this->generating = false;
        }
    }

    private function needsContent(Car $car): bool
    {
        $content = $car->content;

        return ! is_string($content) || trim($content) === '';
    }

    /**
     * @return array<int, string>
     */
    private function exampleContents(Car $car, int $limit): array
    {
        return Car::query()
            ->whereKeyNot($car->getKey())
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
