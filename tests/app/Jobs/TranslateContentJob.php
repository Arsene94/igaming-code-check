<?php

namespace App\Jobs;

use App\Services\Translation\TranslatableEntityDefinition;
use App\Services\Translation\TranslatableEntityRegistry;
use App\Services\Translation\TranslationManager;
use App\Services\TranslationService;
use App\Services\Translation\TranslationStateManager;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class TranslateContentJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 180;

    public int $tries = 3;

    public int $backoff = 30;

    public function __construct(
        public readonly string $definitionKey,
        public readonly int $modelId,
        public readonly string $language,
        public readonly bool $force = false,
    ) {
        $this->onQueue(config('dacars.translation_queue', 'translations'));
    }

    public function handle(
        TranslatableEntityRegistry $registry,
        TranslationManager $manager,
        TranslationStateManager $stateManager,
        TranslationService $translator,
    ): void {
        $definition = $registry->findByKey($this->definitionKey);

        if (! $definition instanceof TranslatableEntityDefinition) {
            return;
        }

        $language = strtolower($this->language);
        $baseLocale = strtolower($definition->baseLocale());

        if ($language === '' || $language === $baseLocale) {
            return;
        }

        $modelClass = $definition->modelClass;
        $model = $modelClass::query()->find($this->modelId);

        if (! $model) {
            return;
        }

        $data = $manager->extractSourceData($model, $definition);

        if (! $manager->hasTranslatableContent($data)) {
            return;
        }

        $hashes = $manager->computeHashes($data);

        if (! $stateManager->needsTranslation($definition, $this->modelId, $language, $hashes, $this->force)) {
            return;
        }

        $translatedFields = [];

        foreach ($definition->fields as $field) {
            $source = $data[$field] ?? '';
            $trimmed = trim($source);

            if ($trimmed === '') {
                $translatedFields[$field] = $source;
                continue;
            }

            try {
                $translatedFields[$field] = $translator->translate(
                    $source,
                    $language,
                    $definition->isHtmlField($field),
                    $this->buildContext($definition, $field)
                );
            } catch (\Throwable $exception) {
                $stateManager->recordFailure($definition, $this->modelId, $language, $exception->getMessage());
                Log::error('Translation failed', [
                    'definition' => $definition->key,
                    'model_id' => $this->modelId,
                    'language' => $language,
                    'field' => $field,
                    'message' => $exception->getMessage(),
                ]);
                throw $exception;
            }
        }

        $translationModel = $definition->translationModel;

        $translationModel::query()->updateOrCreate(
            [
                'lang_code' => $language,
                $definition->foreignKey => $model->getKey(),
            ],
            $translatedFields
        );

        $stateManager->recordSuccess($definition, $this->modelId, $language, $hashes);
    }

    /**
     * @return array<int, string>
     */
    private function buildContext(TranslatableEntityDefinition $definition, string $field): array
    {
        $context = [];

        $context[] = sprintf(
            'You are translating the "%s" field for %s records identified by the key "%s".',
            $field,
            class_basename($definition->modelClass),
            $definition->key,
        );

        foreach ($definition->context as $line) {
            if (! is_string($line)) {
                continue;
            }

            $trimmed = trim($line);

            if ($trimmed === '') {
                continue;
            }

            $context[] = $trimmed;
        }

        return array_values(array_unique($context));
    }
}
