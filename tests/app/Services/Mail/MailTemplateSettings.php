<?php

namespace App\Services\Mail;

use App\Models\MailBrandingSetting;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

class MailTemplateSettings
{
    private const CACHE_KEY = 'mail_template_settings';

    public function resolvedSite(): array
    {
        $defaults = config('mail-templates.site', []);
        $overrides = $this->storedSite();

        $merged = $this->mergeRecursive($defaults, $overrides);

        foreach ($this->listKeys() as $key) {
            if (array_key_exists($key, $overrides)) {
                $merged[$key] = $overrides[$key];
            }
        }

        return $merged;
    }

    public function resolvedColors(): array
    {
        $defaults = config('mail-templates.colors', []);

        return $this->mergeShallow($defaults, $this->storedColors());
    }

    public function storedSite(): array
    {
        return $this->settings()['site'];
    }

    public function storedColors(): array
    {
        return $this->settings()['colors'];
    }

    public function update(?array $site, ?array $colors): MailBrandingSetting
    {
        $record = MailBrandingSetting::query()->latest('id')->first();

        if (! $record) {
            $record = new MailBrandingSetting();
        }

        if (! is_null($site)) {
            $currentSite = $record->site ?? [];
            $mergedSite = array_replace_recursive($currentSite, $site);

            foreach ($this->listKeys() as $key) {
                if (array_key_exists($key, $site)) {
                    $mergedSite[$key] = $site[$key];
                }
            }

            $record->site = $mergedSite;
        }

        if (! is_null($colors)) {
            $currentColors = $record->colors ?? [];
            $record->colors = array_replace($currentColors, $colors);
        }

        $record->save();

        $this->forgetCache();

        return $record;
    }

    public function forgetCache(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    protected function settings(): array
    {
        if (! $this->tableExists()) {
            return $this->emptySettings();
        }

        if (Cache::has(self::CACHE_KEY)) {
            $cached = Cache::get(self::CACHE_KEY);

            if (is_array($cached) && array_key_exists('site', $cached) && array_key_exists('colors', $cached)) {
                return $cached;
            }

            Cache::forget(self::CACHE_KEY);
        }

        try {
            $record = MailBrandingSetting::query()->latest('updated_at')->first();
        } catch (QueryException $exception) {
            return $this->emptySettings();
        } catch (\Throwable $exception) {
            return $this->emptySettings();
        }

        $settings = [
            'site' => $record?->site ?? [],
            'colors' => $record?->colors ?? [],
        ];

        Cache::forever(self::CACHE_KEY, $settings);

        return $settings;
    }

    protected function tableExists(): bool
    {
        try {
            $table = (new MailBrandingSetting())->getTable();

            return Schema::hasTable($table);
        } catch (\Throwable $exception) {
            return false;
        }
    }

    protected function emptySettings(): array
    {
        return [
            'site' => [],
            'colors' => [],
        ];
    }

    protected function mergeRecursive(array $defaults, array $overrides = []): array
    {
        if (! $overrides) {
            return $defaults;
        }

        return array_replace_recursive($defaults, $overrides);
    }

    protected function mergeShallow(array $defaults, array $overrides = []): array
    {
        if (! $overrides) {
            return $defaults;
        }

        return array_replace($defaults, $overrides);
    }

    protected function listKeys(): array
    {
        return ['menu_items', 'footer_links', 'social_links'];
    }
}
