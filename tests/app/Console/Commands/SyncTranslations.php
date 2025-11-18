<?php

namespace App\Console\Commands;

use App\Services\Translation\TranslatableEntityDefinition;
use App\Services\Translation\TranslatableEntityRegistry;
use App\Services\Translation\TranslationManager;
use Illuminate\Console\Command;

class SyncTranslations extends Command
{
    protected $signature = 'translations:sync {--model=* : Limit sync to specific translation definitions (use config keys).} {--language=* : Restrict sync to the given target languages.} {--force : Force retranslation even when content is unchanged.}';

    protected $description = 'Synchronise multilingual content using OpenAI translations.';

    public function handle(TranslatableEntityRegistry $registry, TranslationManager $manager): int
    {
        $definitions = $this->filteredDefinitions($registry);

        if ($definitions === []) {
            $this->warn('No translation definitions matched the provided options.');

            return self::SUCCESS;
        }

        $languages = $this->option('language');
        $force = (bool) $this->option('force');

        foreach ($definitions as $definition) {
            $this->syncDefinition($definition, $manager, $languages ?? [], $force);
        }

        $this->info('Translation sync queued. Jobs will run asynchronously.');

        return self::SUCCESS;
    }

    /**
     * @return array<int, TranslatableEntityDefinition>
     */
    private function filteredDefinitions(TranslatableEntityRegistry $registry): array
    {
        $filters = $this->option('model') ?? [];

        if ($filters === [] || $filters === null) {
            return $registry->all();
        }

        $normalized = collect($filters)
            ->flatMap(fn ($value) => explode(',', (string) $value))
            ->map(fn ($value) => strtolower(trim($value)))
            ->filter()
            ->values();

        if ($normalized->isEmpty()) {
            return $registry->all();
        }

        $allowed = $normalized->all();

        return array_values(array_filter(
            $registry->all(),
            fn (TranslatableEntityDefinition $definition) => in_array(strtolower($definition->key), $allowed, true)
        ));
    }

    private function syncDefinition(TranslatableEntityDefinition $definition, TranslationManager $manager, array $languages, bool $force): void
    {
        $allowedLanguages = collect($languages)
            ->map(fn ($value) => strtolower(trim((string) $value)))
            ->filter()
            ->unique()
            ->values()
            ->all();

        if ($allowedLanguages !== []) {
            $target = array_values(array_intersect($definition->targetLocales(), $allowedLanguages));

            if ($target === []) {
                $this->line("- Skipping {$definition->key}: no matching languages.");

                return;
            }
        } else {
            $target = null;
        }

        $count = $manager->syncDefinition($definition, $target, $force);

        $this->line(sprintf('- Queued %d records for %s', $count, $definition->key));
    }
}
