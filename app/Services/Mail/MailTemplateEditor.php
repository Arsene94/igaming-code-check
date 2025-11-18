<?php

namespace App\Services\Mail;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Filesystem\FileNotFoundException;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Str;
use InvalidArgumentException;
use SplFileInfo;

class MailTemplateEditor
{
    protected string $basePath;

    public function __construct(
        private readonly Filesystem $files,
        private readonly MailTemplateAutoTranslator $autoTranslator,
        ?string $basePath = null,
    ) {
        $this->basePath = $basePath ?? resource_path('emails');
    }

    public function normalizeTemplateKey(string $key): string
    {
        return $this->normalizeKey($key);
    }

    /**
     * @throws FileNotFoundException
     */
    public function assertTemplateExists(string $key): string
    {
        $normalized = $this->normalizeKey($key);
        $path = $this->resolvePath($normalized);

        if (! $this->files->exists($path)) {
            throw new FileNotFoundException("Mail template not found at path {$path}.");
        }

        return $normalized;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listTemplates(): array
    {
        if (! $this->files->isDirectory($this->basePath)) {
            return [];
        }

        $templates = [];

        foreach ($this->files->allFiles($this->basePath) as $file) {
            if (! $file instanceof SplFileInfo) {
                continue;
            }

            if ($file->getExtension() !== 'twig') {
                continue;
            }

            $templates[] = $this->templateMetadataFromFile($file);
        }

        usort($templates, fn ($a, $b) => strcmp($a['key'], $b['key']));

        return $templates;
    }

    /**
     * @return array<string, mixed>
     *
     * @throws FileNotFoundException
     */
    public function getTemplate(string $key): array
    {
        $path = $this->resolvePath($key);

        if (! $this->files->exists($path)) {
            throw new FileNotFoundException("Mail template not found at path {$path}.");
        }

        $contents = $this->files->get($path);

        return array_merge(
            $this->metadataFromPath($this->normalizeKey($key), $path),
            ['contents' => $contents]
        );
    }

    /**
     * @return array<string, mixed>
     *
     * @throws FileNotFoundException
     */
    public function updateTemplate(string $key, string $contents): array
    {
        $normalizedKey = $this->normalizeKey($key);
        $path = $this->resolvePath($normalizedKey);

        if (! $this->files->exists($path)) {
            throw new FileNotFoundException("Mail template not found at path {$path}.");
        }

        $this->files->put($path, $contents);
        clearstatcache(true, $path);

        $this->autoTranslator->maybeTranslate($normalizedKey, $contents);

        return $this->getTemplate($normalizedKey);
    }

    protected function templateMetadataFromFile(SplFileInfo $file): array
    {
        $path = $file->getPathname();
        $relative = $this->relativeFromPath($path);
        $key = $this->keyFromRelative($relative);

        return $this->metadataFromPath($key, $path);
    }

    protected function metadataFromPath(string $key, string $path): array
    {
        $relative = $this->relativeFromPath($path);

        $updatedAt = null;
        try {
            $timestamp = $this->files->lastModified($path);
            $updatedAt = CarbonImmutable::createFromTimestamp($timestamp)->toIso8601String();
        } catch (\Throwable $e) {
            $updatedAt = null;
        }

        return [
            'key' => $key,
            'path' => $relative,
            'name' => $this->humanizeKey($key),
            'updated_at' => $updatedAt,
        ];
    }

    protected function resolvePath(string $key): string
    {
        $normalizedKey = $this->normalizeKey($key);
        $relative = str_replace('.', DIRECTORY_SEPARATOR, $normalizedKey).'.twig';
        $relative = ltrim($relative, DIRECTORY_SEPARATOR);

        $path = $this->basePath.DIRECTORY_SEPARATOR.$relative;

        return str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $path);
    }

    protected function normalizeKey(string $key): string
    {
        $key = trim(str_replace(['\\', '/'], '.', $key));

        if ($key === '') {
            throw new InvalidArgumentException('Template key is required.');
        }

        if (str_contains($key, '..')) {
            throw new InvalidArgumentException('Invalid template key.');
        }

        if (! preg_match('/^[A-Za-z0-9_.-]+$/', $key)) {
            throw new InvalidArgumentException('Invalid template key.');
        }

        return $key;
    }

    protected function keyFromRelative(string $relative): string
    {
        $relative = preg_replace('/\.twig$/', '', $relative) ?? $relative;
        $relative = trim($relative, '/');

        return str_replace('/', '.', $relative);
    }

    protected function relativeFromPath(string $path): string
    {
        $normalizedBase = str_replace('\\', '/', $this->basePath);
        $normalizedPath = str_replace('\\', '/', $path);

        if (Str::startsWith($normalizedPath, $normalizedBase.'/')) {
            return substr($normalizedPath, strlen($normalizedBase) + 1);
        }

        return $normalizedPath;
    }

    protected function humanizeKey(string $key): string
    {
        return (string) Str::of($key)
            ->replace('.', ' / ')
            ->replace(['-', '_'], ' ')
            ->title();
    }
}
