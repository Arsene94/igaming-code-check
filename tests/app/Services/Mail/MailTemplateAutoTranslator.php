<?php

namespace App\Services\Mail;

use App\Models\MailTemplateTranslation;
use App\Services\TranslationService;
use App\Support\OpenAi\OpenAiConfigurator;
use Illuminate\Filesystem\Filesystem;

class MailTemplateAutoTranslator
{
    private string $basePath;

    public function __construct(
        private readonly TranslationService $translator,
        private readonly Filesystem $files,
        ?string $basePath = null,
    ) {
        $this->basePath = $basePath ?? resource_path('emails');
    }

    /**
     * @param  array<int, string>|null  $overrideLanguages
     */
    public function maybeTranslate(string $template, string $contents, ?array $overrideLanguages = null): void
    {
        $templates = $this->collectTemplates($template, $contents);

        if ($templates === []) {
            return;
        }

        $hasTranslatableContent = false;
        foreach ($templates as $data) {
            if (! $this->shouldSkip($data['contents'])) {
                $hasTranslatableContent = true;
                break;
            }
        }

        if (! $hasTranslatableContent) {
            return;
        }

        if (OpenAiConfigurator::ensureConfigured() === null) {
            return;
        }

        $sourceLanguage = (string) config('dacars.translation_source_language', config('app.locale'));
        $targetLanguages = $overrideLanguages !== null
            ? $this->normalizeTargetLanguages($overrideLanguages, $sourceLanguage)
            : $this->prepareTargetLanguages($sourceLanguage);

        if ($targetLanguages === []) {
            return;
        }

        foreach ($templates as $data) {
            $contentsToTranslate = $data['contents'];

            if ($this->shouldSkip($contentsToTranslate)) {
                continue;
            }

            foreach ($targetLanguages as $lang) {
                try {
                    $translated = $this->translator->translate(
                        $contentsToTranslate,
                        $lang,
                        true,
                        [
                            'Mail template rendered with a Twig-like engine. Preserve Twig tags, JSON contexts, and include statements.',
                            sprintf('Template key: %s', $data['key']),
                        ]
                    );
                } catch (\Throwable $exception) {
                    report($exception);
                    continue;
                }

                if (trim($translated) === '') {
                    continue;
                }

                MailTemplateTranslation::query()->updateOrCreate(
                    ['template' => $data['key'], 'lang_code' => $lang],
                    ['contents' => $translated]
                );
            }
        }
    }

    private function shouldSkip(string $contents): bool
    {
        if (trim($contents) === '') {
            return true;
        }

        return ! (bool) preg_match('/\pL/u', $contents);
    }

    /**
     * @return array<int, array{key: string, contents: string}>
     */
    private function collectTemplates(string $template, string $contents): array
    {
        $collected = [];

        $this->collectRecursive($template, $contents, $collected);

        return array_values($collected);
    }

    /**
     * @param  array<string, array{key: string, contents: string}>  $collected
     */
    private function collectRecursive(string $template, string $contents, array &$collected): void
    {
        $normalizedKey = $this->normalizeTemplateKey($template);

        if ($normalizedKey === '' || isset($collected[$normalizedKey])) {
            return;
        }

        $collected[$normalizedKey] = ['key' => $normalizedKey, 'contents' => $contents];

        foreach ($this->extractIncludes($contents) as $includeKey) {
            if (isset($collected[$includeKey])) {
                continue;
            }

            $includeContents = $this->loadTemplate($includeKey);

            if ($includeContents === null) {
                continue;
            }

            $this->collectRecursive($includeKey, $includeContents, $collected);
        }
    }

    /**
     * @return array<int, string>
     */
    private function extractIncludes(string $contents): array
    {
        $pattern = '/\{\%\s*include\s+[\"\']([^\"\']+)[\"\'][^%]*\%\}/u';

        if (! preg_match_all($pattern, $contents, $matches)) {
            return [];
        }

        $includes = [];

        foreach ($matches[1] as $raw) {
            $normalized = $this->normalizeTemplateKey($raw);

            if ($normalized === '') {
                continue;
            }

            $includes[] = $normalized;
        }

        return array_values(array_unique($includes));
    }

    private function loadTemplate(string $template): ?string
    {
        $relative = str_replace('.', DIRECTORY_SEPARATOR, $template).'.twig';
        $path = $this->basePath.DIRECTORY_SEPARATOR.$relative;

        if (! $this->files->exists($path)) {
            return null;
        }

        try {
            return $this->files->get($path);
        } catch (\Throwable $exception) {
            return null;
        }
    }

    private function normalizeTemplateKey(string $template): string
    {
        $template = trim($template);

        if ($template === '' || str_contains($template, '..')) {
            return '';
        }

        $template = preg_replace('/\.twig$/', '', $template) ?? $template;
        $template = str_replace(['\\', '/'], '.', $template);

        return trim($template, '.');
    }

    /**
     * @return array<int, string>
     */
    private function prepareTargetLanguages(string $sourceLanguage): array
    {
        $targets = config('translation.supported_locales');

        if (! is_array($targets) || $targets === []) {
            $targets = config('dacars.translation_languages', []);
        }

        if (is_string($targets)) {
            $targets = array_filter(array_map('trim', explode(',', $targets)));
        }

        return $this->normalizeTargetLanguages((array) $targets, $sourceLanguage);
    }

    /**
     * @param  array<int, string>  $languages
     * @return array<int, string>
     */
    private function normalizeTargetLanguages(array $languages, string $sourceLanguage): array
    {
        $filtered = array_filter(array_map(static function ($lang) {
            if (! is_string($lang)) {
                return null;
            }

            $normalized = strtolower(trim($lang));

            return $normalized === '' ? null : $normalized;
        }, $languages));

        $filtered = array_filter($filtered, static fn ($lang) => strcasecmp($lang, $sourceLanguage) !== 0);

        return array_values(array_unique(array_map(static fn ($lang) => (string) $lang, $filtered)));
    }
}
