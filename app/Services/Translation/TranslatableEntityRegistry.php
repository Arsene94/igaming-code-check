<?php

namespace App\Services\Translation;

use Illuminate\Database\Eloquent\Model;

class TranslatableEntityRegistry
{
    /**
     * @var array<class-string<Model>, TranslatableEntityDefinition>
     */
    private array $byModel = [];

    /**
     * @var array<class-string<Model>, TranslatableEntityDefinition>
     */
    private array $byTranslationModel = [];

    /**
     * @var array<string, TranslatableEntityDefinition>
     */
    private array $byKey = [];

    /**
     * @return array<int, TranslatableEntityDefinition>
     */
    public function all(): array
    {
        $this->bootIfNecessary();

        return array_values($this->byKey);
    }

    public function find(string $modelClass): ?TranslatableEntityDefinition
    {
        $this->bootIfNecessary();

        return $this->byModel[$modelClass] ?? null;
    }

    public function findByTranslationModel(string $translationModel): ?TranslatableEntityDefinition
    {
        $this->bootIfNecessary();

        return $this->byTranslationModel[$translationModel] ?? null;
    }

    public function findByKey(string $key): ?TranslatableEntityDefinition
    {
        $this->bootIfNecessary();

        return $this->byKey[$key] ?? null;
    }

    private function bootIfNecessary(): void
    {
        if ($this->byKey !== []) {
            return;
        }

        $definitions = [];

        foreach (config('translation.models', []) as $key => $config) {
            $definition = $this->makeDefinition((string) $key, $config);
            $definitions[] = $definition;
            $this->byModel[$definition->modelClass] = $definition;
            $this->byTranslationModel[$definition->translationModel] = $definition;
        }

        usort($definitions, fn (TranslatableEntityDefinition $a, TranslatableEntityDefinition $b) => strcmp($a->key, $b->key));

        $this->byKey = [];
        foreach ($definitions as $definition) {
            $this->byKey[$definition->key] = $definition;
        }
    }

    /**
     * @param  array<string, mixed>  $config
     */
    private function makeDefinition(string $key, array $config): TranslatableEntityDefinition
    {
        $model = $config['model'] ?? null;
        $translationModel = $config['translation_model'] ?? null;
        $foreignKey = $config['foreign_key'] ?? null;
        $fields = $config['fields'] ?? [];
        $htmlFields = $config['html_fields'] ?? [];
        $context = $config['context'] ?? [];
        $keyIsString = (bool) ($config['key_is_string'] ?? false);

        if (! is_string($model) || ! class_exists($model)) {
            throw new \InvalidArgumentException("Invalid translatable model for definition [{$key}].");
        }

        if (! is_string($translationModel) || ! class_exists($translationModel)) {
            throw new \InvalidArgumentException("Invalid translation model for definition [{$key}].");
        }

        if (! is_string($foreignKey) || $foreignKey === '') {
            throw new \InvalidArgumentException("Invalid foreign key for definition [{$key}].");
        }

        if (! is_array($fields) || $fields === []) {
            throw new \InvalidArgumentException("Fields are required for definition [{$key}].");
        }

        return new TranslatableEntityDefinition(
            $key,
            $model,
            $translationModel,
            $foreignKey,
            array_values($fields),
            array_values($htmlFields),
            array_values($context),
            $keyIsString,
        );
    }
}
