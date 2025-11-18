<?php

namespace App\Services\Translation;

use Illuminate\Database\Eloquent\Model;

final class TranslatableEntityDefinition
{
    /**
     * @param  class-string<Model>  $modelClass
     * @param  class-string<Model>  $translationModel
     * @param  array<int, string>  $fields
     * @param  array<int, string>  $htmlFields
     * @param  array<int, string>  $context
     */
    public function __construct(
        public readonly string $key,
        public readonly string $modelClass,
        public readonly string $translationModel,
        public readonly string $foreignKey,
        public readonly array $fields,
        public readonly array $htmlFields = [],
        public readonly array $context = [],
        public readonly bool $keyIsString = false,
    ) {}

    public function baseLocale(): string
    {
        return (string) config('dacars.translation_source_language', config('translation.default_locale', config('app.locale')));
    }

    /**
     * @return array<int, string>
     */
    public function targetLocales(): array
    {
        $locales = config('translation.supported_locales');

        if (! is_array($locales) || $locales === []) {
            $locales = (array) config('dacars.translation_languages', []);
        }

        $base = $this->baseLocale();

        return collect($locales)
            ->filter(fn ($locale) => strcasecmp((string) $locale, $base) !== 0)
            ->values()
            ->all();
    }

    public function isHtmlField(string $field): bool
    {
        if (in_array($field, $this->htmlFields, true)) {
            return true;
        }

        $hints = config('translation.html_field_hints', []);

        return in_array($field, $hints, true);
    }
}
