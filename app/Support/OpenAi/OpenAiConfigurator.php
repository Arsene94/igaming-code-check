<?php

namespace App\Support\OpenAi;

class OpenAiConfigurator
{
    public static function resolveApiKey(): string
    {
        $configured = (string) (config('openai.api_key') ?? '');
        if ($configured !== '') {
            return $configured;
        }

        return (string) (config('services.openai.key') ?? '');
    }

    public static function ensureConfigured(?int $timeout = null): ?string
    {
        $apiKey = static::resolveApiKey();

        if ($apiKey === '') {
            return null;
        }

        config(['openai.api_key' => $apiKey]);

        if ($timeout !== null) {
            config(['openai.request_timeout' => $timeout]);
        } elseif (config('openai.request_timeout') === null) {
            $defaultTimeout = (int) (config('services.openai.timeout') ?? 30);
            config(['openai.request_timeout' => $defaultTimeout]);
        }

        return $apiKey;
    }

    public static function hasApiKey(): bool
    {
        return static::resolveApiKey() !== '';
    }
}
