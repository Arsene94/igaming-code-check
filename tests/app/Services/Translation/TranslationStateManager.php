<?php

namespace App\Services\Translation;

use App\Models\TranslationState;
use Illuminate\Support\Arr;

class TranslationStateManager
{
    public function needsTranslation(TranslatableEntityDefinition $definition, int $id, string $language, array $hashes, bool $force = false): bool
    {
        $state = $this->getState($definition, $id, $language);

        if ($force) {
            return ! ($state?->is_manual ?? false);
        }

        if ($state === null) {
            return true;
        }

        if ($state->is_manual) {
            return false;
        }

        $stored = Arr::wrap($state->fields);

        foreach ($hashes as $field => $hash) {
            if (($stored[$field] ?? null) !== $hash) {
                return true;
            }
        }

        return false;
    }

    public function markManual(TranslatableEntityDefinition $definition, int $id, string $language): void
    {
        TranslationState::query()->updateOrCreate(
            $this->attributes($definition, $id, $language),
            ['is_manual' => true]
        );
    }

    public function recordSuccess(TranslatableEntityDefinition $definition, int $id, string $language, array $hashes): void
    {
        TranslationState::query()->updateOrCreate(
            $this->attributes($definition, $id, $language),
            [
                'fields' => $hashes,
                'is_manual' => false,
                'last_error' => null,
                'translated_at' => now(),
            ]
        );
    }

    public function clearManual(TranslatableEntityDefinition $definition, int $id, string $language): void
    {
        TranslationState::query()
            ->where($this->attributes($definition, $id, $language))
            ->delete();
    }

    public function recordFailure(TranslatableEntityDefinition $definition, int $id, string $language, string $message): void
    {
        TranslationState::query()->updateOrCreate(
            $this->attributes($definition, $id, $language),
            [
                'last_error' => $message,
            ]
        );
    }

    public function getState(TranslatableEntityDefinition $definition, int $id, string $language): ?TranslationState
    {
        return TranslationState::query()->where($this->attributes($definition, $id, $language))->first();
    }

    private function attributes(TranslatableEntityDefinition $definition, int $id, string $language): array
    {
        return [
            'translatable_type' => $definition->modelClass,
            'translatable_id' => $id,
            'language' => $language,
        ];
    }
}
