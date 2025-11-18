<?php

namespace App\Services;

use App\Support\OpenAi\OpenAiConfigurator;
use Illuminate\Support\Str;
use OpenAI\Laravel\Facades\OpenAI;

class TranslationService
{
    private const MODEL = 'gpt-4o-mini';

    public function translate(string $text, string $targetLang, bool $isHtml = false, array $context = []): string
    {
        $normalizedText = trim($text);
        if ($normalizedText === '') {
            return $normalizedText;
        }

        $settings = (array) config('translation.openai');

        $timeout = (int) ($settings['request_timeout'] ?? 60);
        $maxAttempts = max(1, (int) ($settings['max_attempts'] ?? 3));
        $retryDelay = max(0, (int) ($settings['retry_sleep_ms'] ?? 1500));

        if (OpenAiConfigurator::ensureConfigured($timeout) === null) {
            throw new \RuntimeException('OpenAI API key is not configured.');
        }

        $normalizedContext = array_values(array_filter(array_map(static function ($line) {
            if (! is_string($line)) {
                return null;
            }

            $line = trim($line);

            return $line === '' ? null : $line;
        }, $context)));

        if ($normalizedContext !== []) {
            $normalizedContext = array_values(array_unique($normalizedContext));
        }

        $systemPrompt = $this->buildSystemPrompt($targetLang, $isHtml, $normalizedContext);
        $attempt = 0;

        do {
            $attempt++;

            try {
                $response = OpenAI::chat()->create([
                    'model' => self::MODEL,
                    'messages' => [
                        ['role' => 'system', 'content' => $systemPrompt],
                        ['role' => 'user', 'content' => $normalizedText],
                    ],
                    'temperature' => 0.2,
                ]);

                $content = $response['choices'][0]['message']['content'] ?? '';

                return trim((string) $content);
            } catch (\Throwable $exception) {
                if ($attempt >= $maxAttempts || ! $this->shouldRetry($exception)) {
                    throw new \RuntimeException(
                        sprintf('Translation request failed after %d attempt(s): %s', $attempt, $exception->getMessage()),
                        0,
                        $exception
                    );
                }

                usleep($this->calculateBackoffDelay($retryDelay, $attempt));
            }
        } while ($attempt < $maxAttempts);

        throw new \RuntimeException('Translation request failed without a captured exception.');
    }

    private function buildSystemPrompt(string $targetLang, bool $isHtml, array $context = []): string
    {
        $language = Str::upper($targetLang);

        $prompt = [
            'You are a professional translator.',
            "Translate the following text into {$language}.",
            'Preserve placeholders such as :name, :count, {{ variable }}, {!! html !!}, and any other templating syntax.',
            'Never translate URLs, HTML attribute names, or values inside style/class attributes.',
            'Keep emoji, punctuation, and numeric values unchanged.',
        ];

        if ($isHtml) {
            $prompt[] = 'Treat the input as HTML. Preserve all tags, attributes, inline styles, and entity references exactly as provided while translating only visible text nodes.';
        } else {
            $prompt[] = 'Treat the input as plain text and maintain the original formatting.';
        }

        if ($context !== []) {
            $prompt[] = 'Context to guide tone and vocabulary:';

            foreach ($context as $line) {
                $prompt[] = '- '.$line;
            }
        }

        return implode(PHP_EOL, $prompt);
    }

    private function shouldRetry(\Throwable $exception): bool
    {
        $message = Str::lower($exception->getMessage());

        if (str_contains($message, 'timed out') || str_contains($message, 'timeout')) {
            return true;
        }

        if (str_contains($message, 'curl error 28')) {
            return true;
        }

        if ($exception instanceof \OpenAI\Exceptions\TransporterException) {
            return true;
        }

        return false;
    }

    private function calculateBackoffDelay(int $baseDelay, int $attempt): int
    {
        if ($baseDelay <= 0) {
            return 0;
        }

        $power = max(0, $attempt - 1);
        $multiplier = max(1, 1 << $power);
        $delayMilliseconds = $baseDelay * $multiplier;

        $delayMicroseconds = $delayMilliseconds * 1000;

        if ($delayMicroseconds > PHP_INT_MAX) {
            return PHP_INT_MAX;
        }

        return (int) $delayMicroseconds;
    }
}
