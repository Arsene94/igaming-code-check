<?php

namespace App\Support\Mail;

use App\Models\MailTemplateTranslation;
use Illuminate\Database\QueryException;
use Illuminate\Support\Str;
use RuntimeException;

class MailTemplateRenderer
{
    protected string $basePath;

    /**
     * Cache of translations keyed by "template|locale".
     *
     * @var array<string, string|null>
     */
    protected array $translationCache = [];

    protected ?string $currentLocale = null;

    protected string $sourceLocale;

    public function __construct(?string $basePath = null)
    {
        $this->basePath = $basePath ?: resource_path('emails');

        $configuredSource = null;

        if (function_exists('config')) {
            try {
                $configuredSource = config('dacars.translation_source_language');

                if (! is_string($configuredSource) || $configuredSource === '') {
                    $configuredSource = config('app.locale');
                }
            } catch (\Throwable $exception) {
                $configuredSource = null;
            }
        }

        if (! is_string($configuredSource) || $configuredSource === '') {
            $configuredSource = 'ro';
        }

        $this->sourceLocale = strtolower($configuredSource);
    }

    public function render(string $template, array $context = [], ?string $locale = null): string
    {
        $locale = $this->determineLocale($locale);
        $previousLocale = $this->currentLocale;

        if ($locale !== null) {
            $this->currentLocale = $locale;
        }

        $path = $this->resolvePath($template);

        if (! is_file($path)) {
            throw new RuntimeException("Mail template not found: {$template}");
        }

        $contents = $this->translatedContents($template) ?? file_get_contents($path);

        $result = $this->renderString($contents, $context);

        $this->currentLocale = $previousLocale;

        return $result;
    }

    public function extractContext(string $template, array $context = [], ?string $locale = null): array
    {
        $locale = $this->determineLocale($locale);
        $previousLocale = $this->currentLocale;

        if ($locale !== null) {
            $this->currentLocale = $locale;
        }

        $path = $this->resolvePath($template);

        if (! is_file($path)) {
            throw new RuntimeException("Mail template not found: {$template}");
        }

        $contents = $this->translatedContents($template) ?? file_get_contents($path);

        $result = $this->extractContextFromString($contents, $context);

        $this->currentLocale = $previousLocale;

        return $result;
    }

    protected function renderString(string $template, array $context): string
    {
        [$template, $inlineContext] = $this->extractInlineContext($template, $context);

        if ($inlineContext) {
            $context = array_replace_recursive($context, $inlineContext);
        }

        $template = $this->processIncludes($template, $context);
        [$template, $context] = $this->processSetStatements($template, $context);
        $template = $this->processForLoops($template, $context);
        $template = $this->processIfStatements($template, $context);

        return $this->replaceVariables($template, $context);
    }

    protected function extractContextFromString(string $template, array $context): array
    {
        [$template, $inlineContext] = $this->extractInlineContext($template, $context);

        if ($inlineContext) {
            $context = array_replace_recursive($context, $inlineContext);
        }

        // We only need to process set statements to capture any newly defined
        // variables; includes and control structures do not mutate the root
        // context outside of their local scope.
        [, $context] = $this->processSetStatements($template, $context);

        return $context;
    }

    protected function extractInlineContext(string $template, array $context): array
    {
        if (! preg_match('/^\s*\{#(.*?)#\}\s*/s', $template, $matches)) {
            return [$template, []];
        }

        $raw = trim($matches[1]);

        if ($raw === '' || $raw[0] !== '{') {
            return [$template, []];
        }

        $decoded = json_decode($raw, true);

        if (! is_array($decoded)) {
            return [$template, []];
        }

        $decoded = $this->resolveInlineContextValues($decoded, $context);
        $template = substr($template, strlen($matches[0]));

        return [$template, $decoded];
    }

    protected function resolveInlineContextValues(array $data, array $context): array
    {
        foreach ($data as $key => $value) {
            if (is_array($value)) {
                $data[$key] = $this->resolveInlineContextValues($value, $context);

                continue;
            }

            if (is_string($value)) {
                $data[$key] = $this->interpolateInlineValue($value, $context);
            }
        }

        return $data;
    }

    protected function interpolateInlineValue(string $value, array $context)
    {
        $value = preg_replace_callback('/@\{([^}]+)\}/', function ($matches) use ($context) {
            $resolved = $this->resolveValue($context, trim($matches[1]));

            return $this->stringifyResolvedValue($resolved);
        }, $value);

        if ($value !== '' && $value[0] === '@' && preg_match('/^@[A-Za-z0-9_.-]+$/', $value)) {
            $resolved = $this->resolveValue($context, substr($value, 1));

            if (is_array($resolved)) {
                return $resolved;
            }

            return $this->stringifyResolvedValue($resolved);
        }

        return $value;
    }

    protected function processIncludes(string $template, array $context): string
    {
        $pattern = '/\{%\s*include\s*[\"\']([^\"\']+)[\"\']\s*%\}/u';

        return preg_replace_callback($pattern, function ($matches) use ($context) {
            $included = $matches[1];

            return $this->render($included, $context);
        }, $template);
    }

    protected function processSetStatements(string $template, array $context): array
    {
        $pattern = '/\{%\s*set\s+([A-Za-z_][A-Za-z0-9_]*)\s*=\s*(.+?)\s*%\}/us';

        $result = preg_replace_callback($pattern, function ($matches) use (&$context) {
            $name = $matches[1];
            $expression = trim($matches[2]);

            [$value] = $this->evaluateExpression($expression, $context);
            $context[$name] = $value;

            return '';
        }, $template);

        return [$result, $context];
    }

    protected function processForLoops(string $template, array $context): string
    {
        $pattern = '/\{%\s*for\s+(\w+)\s+in\s+([\w\.]+)\s*%\}/u';
        $endPattern = '/\{%\s*(for|endfor)\b.*?%\}/u';
        $offset = 0;

        while (preg_match($pattern, $template, $matches, PREG_OFFSET_CAPTURE, $offset)) {
            [$matchText, $matchPos] = $matches[0];
            $varName = $matches[1][0];
            $collectionPath = $matches[2][0];

            $openTagEnd = $matchPos + strlen($matchText);
            $searchPos = $openTagEnd;
            $depth = 1;
            $endTagStart = null;
            $endTagEnd = null;

            while ($depth > 0 && preg_match($endPattern, $template, $innerMatch, PREG_OFFSET_CAPTURE, $searchPos)) {
                $tagType = $innerMatch[1][0];
                $tagPos = $innerMatch[0][1];
                $tagLength = strlen($innerMatch[0][0]);

                if ($tagType === 'for') {
                    $depth++;
                } else {
                    $depth--;
                    if ($depth === 0) {
                        $endTagStart = $tagPos;
                        $endTagEnd = $tagPos + $tagLength;
                        break;
                    }
                }

                $searchPos = $tagPos + $tagLength;
            }

            if ($depth !== 0 || $endTagStart === null || $endTagEnd === null) {
                $offset = $openTagEnd;

                continue;
            }

            $inner = substr($template, $openTagEnd, $endTagStart - $openTagEnd);

            $collection = $this->resolveValue($context, $collectionPath);
            if ($collection instanceof \Traversable) {
                $collection = iterator_to_array($collection, false);
            }

            if (! is_array($collection) || $collection === []) {
                $replacement = '';
            } else {
                $result = '';
                $count = count($collection);
                $index = 0;

                foreach ($collection as $item) {
                    $local = $context;
                    $local[$varName] = $item;
                    $local['loop'] = [
                        'index0' => $index,
                        'index' => $index + 1,
                        'first' => $index === 0,
                        'last' => $index === $count - 1,
                        'length' => $count,
                    ];

                    $result .= $this->renderString($inner, $local);
                    $index++;
                }

                $replacement = $result;
            }

            $template = substr($template, 0, $matchPos)
                .$replacement
                .substr($template, $endTagEnd);

            $offset = $matchPos + strlen($replacement);
        }

        return $template;
    }

    protected function processIfStatements(string $template, array $context): string
    {
        $openPattern = '/\{%\s*if\s+(.+?)\s*%\}/u';
        $tagPattern = '/\{%\s*(if|elseif|else|endif)\b(.*?)%\}/us';
        $offset = 0;

        while (preg_match($openPattern, $template, $matches, PREG_OFFSET_CAPTURE, $offset)) {
            $fullMatch = $matches[0][0];
            $matchPos = $matches[0][1];
            $condition = trim($matches[1][0]);
            $openTagEnd = $matchPos + strlen($fullMatch);
            $searchPos = $openTagEnd;
            $depth = 1;
            $endTagEnd = null;

            $branches = [[
                'condition' => $condition,
                'content' => '',
            ]];
            $currentBranch = 0;

            while (preg_match($tagPattern, $template, $tagMatch, PREG_OFFSET_CAPTURE, $searchPos)) {
                $tagFull = $tagMatch[0][0];
                $tagType = $tagMatch[1][0];
                $tagArgs = $tagMatch[2][0];
                $tagPos = $tagMatch[0][1];

                $branches[$currentBranch]['content'] .= substr($template, $searchPos, $tagPos - $searchPos);
                $searchPos = $tagPos + strlen($tagFull);

                if ($tagType === 'if') {
                    $depth++;
                    $branches[$currentBranch]['content'] .= $tagFull;

                    continue;
                }

                if ($tagType === 'elseif') {
                    if ($depth === 1) {
                        $branches[] = [
                            'condition' => trim($tagArgs),
                            'content' => '',
                        ];
                        $currentBranch = count($branches) - 1;
                    } else {
                        $branches[$currentBranch]['content'] .= $tagFull;
                    }

                    continue;
                }

                if ($tagType === 'else') {
                    if ($depth === 1) {
                        $branches[] = [
                            'condition' => null,
                            'content' => '',
                        ];
                        $currentBranch = count($branches) - 1;
                    } else {
                        $branches[$currentBranch]['content'] .= $tagFull;
                    }

                    continue;
                }

                if ($tagType === 'endif') {
                    $depth--;

                    if ($depth === 0) {
                        $endTagEnd = $searchPos;

                        break;
                    }

                    $branches[$currentBranch]['content'] .= $tagFull;
                }
            }

            if ($depth !== 0 || $endTagEnd === null) {
                $offset = $openTagEnd;

                continue;
            }

            $replacement = '';

            foreach ($branches as $branch) {
                if ($branch['condition'] === null) {
                    $replacement = $this->renderString($branch['content'], $context);

                    break;
                }

                if ($this->evaluateCondition($branch['condition'], $context)) {
                    $replacement = $this->renderString($branch['content'], $context);

                    break;
                }
            }

            $template = substr($template, 0, $matchPos)
                .$replacement
                .substr($template, $endTagEnd);

            $offset = $matchPos + strlen($replacement);
        }

        return $template;
    }

    protected function replaceVariables(string $template, array $context): string
    {
        $pattern = '/\{\{\s*(.+?)\s*\}\}/us';

        return preg_replace_callback($pattern, function ($matches) use ($context) {
            [$value, $isRaw] = $this->evaluateExpression($matches[1], $context);

            if ($value instanceof \Stringable) {
                $value = (string) $value;
            } elseif (is_bool($value)) {
                $value = $value ? '1' : '0';
            } elseif (is_scalar($value)) {
                $value = (string) $value;
            } else {
                $value = '';
            }

            return $isRaw ? $value : $this->escape($value);
        }, $template);
    }

    protected function evaluateExpression(string $expression, array $context): array
    {
        $expression = trim($expression);

        if ($expression === '') {
            return ['', false];
        }

        $concatenated = $this->splitConcatenation($expression);
        if (count($concatenated) > 1) {
            $result = '';
            $isRaw = false;

            foreach ($concatenated as $part) {
                [$value, $partRaw] = $this->evaluateExpression($part, $context);
                $result .= $this->stringifyResolvedValue($value);
                $isRaw = $isRaw || $partRaw;
            }

            return [$result, $isRaw];
        }

        [$primary, $filters] = $this->parseFilters($expression);
        $value = $this->evaluatePrimary($primary, $context);
        $isRaw = false;

        foreach ($filters as $filter) {
            $name = $filter['name'];
            $arguments = $filter['arguments'];

            if ($name === 'default') {
                $fallbackExpression = $arguments[0] ?? '';
                [$fallback, $fallbackRaw] = $this->evaluateExpression($fallbackExpression, $context);

                if ($this->isEmptyForDefault($value)) {
                    $value = $fallback;
                    $isRaw = $isRaw || $fallbackRaw;
                }
            } elseif ($name === 'raw') {
                $isRaw = true;
            }
        }

        return [$value, $isRaw];
    }

    protected function splitConcatenation(string $expression): array
    {
        $parts = [];
        $buffer = '';
        $length = strlen($expression);
        $depth = 0;
        $quote = null;

        for ($i = 0; $i < $length; $i++) {
            $char = $expression[$i];

            if ($quote !== null) {
                if ($char === $quote) {
                    $quote = null;
                }
                $buffer .= $char;

                continue;
            }

            if ($char === '\'' || $char === '"') {
                $quote = $char;
                $buffer .= $char;

                continue;
            }

            if ($char === '(') {
                $depth++;
                $buffer .= $char;

                continue;
            }

            if ($char === ')') {
                if ($depth > 0) {
                    $depth--;
                }
                $buffer .= $char;

                continue;
            }

            if ($char === '~' && $depth === 0) {
                $parts[] = trim($buffer);
                $buffer = '';

                continue;
            }

            $buffer .= $char;
        }

        if ($buffer !== '') {
            $parts[] = trim($buffer);
        }

        return $parts === [] ? [$expression] : $parts;
    }

    protected function parseFilters(string $expression): array
    {
        $length = strlen($expression);
        $segments = [];
        $buffer = '';
        $depth = 0;
        $quote = null;

        for ($i = 0; $i < $length; $i++) {
            $char = $expression[$i];

            if ($quote !== null) {
                if ($char === $quote) {
                    $quote = null;
                }
                $buffer .= $char;

                continue;
            }

            if ($char === '\'' || $char === '"') {
                $quote = $char;
                $buffer .= $char;

                continue;
            }

            if ($char === '(') {
                $depth++;
                $buffer .= $char;

                continue;
            }

            if ($char === ')') {
                if ($depth > 0) {
                    $depth--;
                }
                $buffer .= $char;

                continue;
            }

            if ($char === '|' && $depth === 0) {
                $segments[] = $buffer;
                $buffer = '';

                continue;
            }

            $buffer .= $char;
        }

        $segments[] = $buffer;

        $base = trim(array_shift($segments));
        $filters = [];

        foreach ($segments as $segment) {
            $segment = trim($segment);

            if ($segment === '') {
                continue;
            }

            if (str_contains($segment, '(')) {
                [$name, $arguments] = explode('(', $segment, 2);
                $name = trim($name);
                $arguments = rtrim($arguments, ')');
                $filters[] = [
                    'name' => $name,
                    'arguments' => $this->splitArguments($arguments),
                ];
            } else {
                $filters[] = [
                    'name' => $segment,
                    'arguments' => [],
                ];
            }
        }

        return [$base, $filters];
    }

    protected function splitArguments(string $arguments): array
    {
        $arguments = trim($arguments);

        if ($arguments === '') {
            return [];
        }

        $parts = [];
        $buffer = '';
        $length = strlen($arguments);
        $depth = 0;
        $quote = null;

        for ($i = 0; $i < $length; $i++) {
            $char = $arguments[$i];

            if ($quote !== null) {
                if ($char === $quote) {
                    $quote = null;
                }
                $buffer .= $char;

                continue;
            }

            if ($char === '\'' || $char === '"') {
                $quote = $char;
                $buffer .= $char;

                continue;
            }

            if ($char === '(') {
                $depth++;
                $buffer .= $char;

                continue;
            }

            if ($char === ')') {
                if ($depth > 0) {
                    $depth--;
                }
                $buffer .= $char;

                continue;
            }

            if ($char === ',' && $depth === 0) {
                $parts[] = trim($buffer);
                $buffer = '';

                continue;
            }

            $buffer .= $char;
        }

        if ($buffer !== '') {
            $parts[] = trim($buffer);
        }

        return $parts;
    }

    protected function evaluatePrimary(string $expression, array $context)
    {
        $expression = trim($expression);

        if ($expression === '') {
            return '';
        }

        if ((str_starts_with($expression, '"') && str_ends_with($expression, '"')) ||
            (str_starts_with($expression, "'") && str_ends_with($expression, "'"))) {
            return substr($expression, 1, -1);
        }

        if (is_numeric($expression)) {
            return $expression + 0;
        }

        if ($expression === 'true') {
            return true;
        }

        if ($expression === 'false') {
            return false;
        }

        if ($expression === 'null') {
            return null;
        }

        $normalized = $this->normalizeBracketNotation($expression);

        return $this->resolveValue($context, $normalized);
    }

    protected function normalizeBracketNotation(string $expression): string
    {
        $expression = preg_replace_callback(
            "/\['([^']+)'\]/u",
            static fn ($matches) => '.'.$matches[1],
            $expression
        );

        $expression = preg_replace_callback(
            '/\["([^"]+)"\]/u',
            static fn ($matches) => '.'.$matches[1],
            $expression
        );

        return preg_replace_callback(
            '/\[(\d+)\]/u',
            static fn ($matches) => '.'.$matches[1],
            $expression
        );
    }

    protected function isEmptyForDefault($value): bool
    {
        if ($value === null) {
            return true;
        }

        if ($value === '') {
            return true;
        }

        if (is_array($value)) {
            return count($value) === 0;
        }

        return false;
    }

    protected function stringifyResolvedValue($value): string
    {
        if (is_bool($value)) {
            return $value ? '1' : '0';
        }

        if (is_scalar($value)) {
            return (string) $value;
        }

        if ($value instanceof \Stringable) {
            return (string) $value;
        }

        return '';
    }

    protected function resolveValue(array $context, string $path)
    {
        $path = trim($path);
        if ($path === '') {
            return null;
        }

        if ($path === 'true') {
            return true;
        }
        if ($path === 'false') {
            return false;
        }
        if ($path === 'null') {
            return null;
        }

        if (array_key_exists($path, $context)) {
            return $context[$path];
        }

        $segments = explode('.', $path);
        $value = $context;
        foreach ($segments as $segment) {
            if (is_array($value) && array_key_exists($segment, $value)) {
                $value = $value[$segment];

                continue;
            }

            if (is_object($value)) {
                if (isset($value->{$segment})) {
                    $value = $value->{$segment};

                    continue;
                }
                $method = 'get'.Str::studly($segment);
                if (method_exists($value, $method)) {
                    $value = $value->{$method}();

                    continue;
                }
            }

            return null;
        }

        return $value;
    }

    protected function evaluateCondition(string $condition, array $context): bool
    {
        $condition = trim($condition);

        if (str_starts_with($condition, 'not ')) {
            $value = $this->resolveValue($context, trim(substr($condition, 4)));

            return ! $this->truthy($value);
        }

        if (preg_match('/^(.+?)(>=|<=|>|<)(.+)$/', $condition, $matches)) {
            $left = trim($matches[1]);
            $operator = $matches[2];
            $rightRaw = trim($matches[3]);

            $leftValue = $this->resolveValue($context, $left);
            $rightValue = $this->parseLiteral($rightRaw, $context);

            return match ($operator) {
                '>' => $leftValue > $rightValue,
                '<' => $leftValue < $rightValue,
                '>=' => $leftValue >= $rightValue,
                '<=' => $leftValue <= $rightValue,
            };
        }

        if (preg_match('/^(.+?)(==|!=)(.+)$/', $condition, $matches)) {
            $left = trim($matches[1]);
            $operator = $matches[2];
            $rightRaw = trim($matches[3]);

            $leftValue = $this->resolveValue($context, $left);
            $rightValue = $this->parseLiteral($rightRaw, $context);

            return $operator === '=='
                ? $leftValue == $rightValue
                : $leftValue != $rightValue;
        }

        $value = $this->resolveValue($context, $condition);

        return $this->truthy($value);
    }

    protected function parseLiteral(string $value, array $context)
    {
        $value = trim($value);

        if ($value === 'true') {
            return true;
        }
        if ($value === 'false') {
            return false;
        }
        if ($value === 'null') {
            return null;
        }

        if ((str_starts_with($value, '"') && str_ends_with($value, '"')) ||
            (str_starts_with($value, "'") && str_ends_with($value, "'"))) {
            return substr($value, 1, -1);
        }

        if (is_numeric($value)) {
            return $value + 0;
        }

        return $this->resolveValue($context, $value);
    }

    protected function truthy($value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        if (is_null($value)) {
            return false;
        }

        if (is_string($value)) {
            return trim($value) !== '';
        }

        if (is_numeric($value)) {
            return $value != 0;
        }

        if (is_array($value) || $value instanceof \Countable) {
            return count($value) > 0;
        }

        return (bool) $value;
    }

    protected function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    protected function resolvePath(string $template): string
    {
        $template = trim($template);

        if ($template === '' || str_contains($template, '..')) {
            throw new RuntimeException('Invalid template name.');
        }

        $template = str_replace('\\', '/', $template);

        $hasExtension = Str::endsWith($template, '.twig');
        $name = $hasExtension ? substr($template, 0, -5) : $template;

        $name = str_replace('.', '/', $name);
        $name = trim($name, '/');

        if ($name === '') {
            throw new RuntimeException('Invalid template name.');
        }

        $relative = $name.'.twig';

        return $this->basePath.DIRECTORY_SEPARATOR.$relative;
    }

    protected function determineLocale(?string $locale): ?string
    {
        $locale = $locale ?? $this->currentLocale;

        if ($locale === null) {
            return null;
        }

        $locale = strtolower(trim($locale));

        return $locale === '' ? null : $locale;
    }

    protected function normalizedTemplateKey(string $template): string
    {
        $template = trim($template);
        if ($template === '') {
            return $template;
        }

        $template = preg_replace('/\.twig$/', '', $template) ?? $template;
        $template = str_replace(['\\', '/'], '.', $template);

        return trim($template, '.');
    }

    protected function translatedContents(string $template): ?string
    {
        $locale = $this->currentLocale;

        if ($locale === null || $locale === '' || strtolower($locale) === $this->sourceLocale) {
            return null;
        }

        $key = $this->normalizedTemplateKey($template);

        if ($key === '') {
            return null;
        }

        $cacheKey = $key.'|'.$locale;

        if (array_key_exists($cacheKey, $this->translationCache)) {
            return $this->translationCache[$cacheKey];
        }

        try {
            $translated = MailTemplateTranslation::query()
                ->where('template', $key)
                ->where('lang_code', $locale)
                ->value('contents');
        } catch (QueryException $exception) {
            $translated = null;
        } catch (\Throwable $exception) {
            $translated = null;
        }

        $this->translationCache[$cacheKey] = $translated ?: null;

        return $this->translationCache[$cacheKey];
    }
}
