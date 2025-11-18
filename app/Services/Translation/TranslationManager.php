<?php

namespace App\Services\Translation;

use App\Jobs\TranslateContentJob;
use Illuminate\Database\Eloquent\Model;

class TranslationManager
{
    public function __construct(
        private readonly TranslatableEntityRegistry $registry,
        private readonly TranslationStateManager $stateManager,
    ) {}

    public function queueMissingTranslations(Model $model, bool $force = false): void
    {
        $definition = $this->registry->find($model::class);

        if (! $definition instanceof TranslatableEntityDefinition) {
            return;
        }

        $id = (int) $model->getKey();
        $data = $this->extractSourceData($model, $definition);

        if (! $this->hasTranslatableContent($data)) {
            return;
        }

        $hashes = $this->computeHashes($data);

        foreach ($definition->targetLocales() as $locale) {
            if (! $this->stateManager->needsTranslation($definition, $id, $locale, $hashes, $force)) {
                continue;
            }

            TranslateContentJob::dispatch($definition->key, $id, $locale, $force);
        }
    }

    /**
     * @param  array<int, string>|null  $locales
     */
    public function syncDefinition(TranslatableEntityDefinition $definition, ?array $locales = null, bool $force = false, int $chunk = 100): int
    {
        $locales = $locales === null
            ? $definition->targetLocales()
            : array_values($locales);

        $targetLocales = $definition->targetLocales();

        if ($locales !== $targetLocales) {
            $locales = array_values(array_intersect($targetLocales, $locales));
        }

        $locales = array_values(array_filter($locales, fn ($locale) => is_string($locale) && $locale !== ''));

        if ($locales === []) {
            return 0;
        }

        $modelClass = $definition->modelClass;
        $total = 0;

        $model = new $modelClass();
        $primaryKey = $model->getKeyName();

        $modelClass::query()->orderBy($primaryKey)->chunkById($chunk, function ($models) use ($definition, $locales, $force, &$total) {
            foreach ($models as $model) {
                $this->queueForModel($model, $definition, $locales, $force);
                $total++;
            }
        }, $primaryKey);

        return $total;
    }

    /**
     * @param  array<int, string>  $locales
     */
    private function queueForModel(Model $model, TranslatableEntityDefinition $definition, array $locales, bool $force = false): void
    {
        $id = (int) $model->getKey();
        $data = $this->extractSourceData($model, $definition);

        if (! $this->hasTranslatableContent($data)) {
            return;
        }

        $hashes = $this->computeHashes($data);

        foreach ($locales as $locale) {
            if (! $this->stateManager->needsTranslation($definition, $id, $locale, $hashes, $force)) {
                continue;
            }

            TranslateContentJob::dispatch($definition->key, $id, $locale, $force);
        }
    }

    /**
     * @return array<string, string>
     */
    public function extractSourceData(Model $model, TranslatableEntityDefinition $definition): array
    {
        $data = [];

        foreach ($definition->fields as $field) {
            $value = $model->getAttribute($field);
            $data[$field] = $this->normalizeValue($value);
        }

        return $data;
    }

    /**
     * @param  array<string, string>  $data
     * @return array<string, string>
     */
    public function computeHashes(array $data): array
    {
        $hashes = [];

        foreach ($data as $field => $value) {
            $hashes[$field] = sha1($value);
        }

        return $hashes;
    }

    /**
     * @param  array<string, string>  $data
     */
    public function hasTranslatableContent(array $data): bool
    {
        foreach ($data as $value) {
            if (trim($value) !== '') {
                return true;
            }
        }

        return false;
    }

    private function normalizeValue(mixed $value): string
    {
        if (is_string($value)) {
            return $value;
        }

        if (is_numeric($value) || $value === null) {
            return (string) ($value ?? '');
        }

        if (is_bool($value)) {
            return $value ? '1' : '0';
        }

        return json_encode($value, JSON_UNESCAPED_UNICODE) ?: '';
    }
}
