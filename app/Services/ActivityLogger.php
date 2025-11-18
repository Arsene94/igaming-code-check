<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\Car;
use App\Models\TrafficSource;
use App\Models\User;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;

class ActivityLogger
{
    /**
     * Persist a custom activity log entry.
     */
    public function log(string $action, ?string $message = null, array $context = [], array $extra = []): ActivityLog
    {
        $context = $this->sanitizeArray($context);

        $user = $this->resolveUser($extra['user_id'] ?? null);

        $message = $message ?? Str::headline($action);

        if (is_string($message)) {
            $message = Str::limit($message, 255, '…');
        }

        $payload = [
            'user_id' => $user?->getAuthIdentifier(),
            'user_name' => $user?->name ?? ($extra['user_name'] ?? null),
            'user_email' => $user?->email ?? ($extra['user_email'] ?? null),
            'action' => $action,
            'message' => $message,
            'subject_type' => $extra['subject_type'] ?? null,
            'subject_id' => $extra['subject_id'] ?? null,
            'subject_label' => $extra['subject_label'] ?? null,
            'context' => empty($context) ? null : $context,
            'ip_address' => $extra['ip_address'] ?? $this->resolveIp(),
            'user_agent' => $extra['user_agent'] ?? $this->resolveUserAgent(),
        ];

        $log = new ActivityLog($payload);

        if (isset($extra['performed_at'])) {
            $log->created_at = Carbon::parse($extra['performed_at']);
        }

        $log->save();

        return $log;
    }

    /**
     * Log the lifecycle event for a given model.
     */
    public function logModelEvent(Model $model, string $event): ?ActivityLog
    {
        if ($model instanceof ActivityLog || $model instanceof PersonalAccessToken || $model instanceof TrafficSource) {
            return null;
        }

        $normalizedEvent = Str::snake($event);

        if (! in_array($normalizedEvent, ['created', 'updated', 'deleted', 'restored', 'force_deleted'], true)) {
            return null;
        }

        $currentAttributes = $this->extractAuditableAttributes($model, $model->getAttributes());
        $originalAttributes = $this->extractAuditableAttributes($model, $model->getOriginal());

        if ($normalizedEvent === 'updated') {
            $changes = $this->computeAttributeDiff($originalAttributes, $currentAttributes);

            if (empty($changes)) {
                return null;
            }

            $changedKeys = array_keys($changes);

            $context = [
                'changes' => $changes,
                'before' => Arr::only($originalAttributes, $changedKeys),
                'after' => Arr::only($currentAttributes, $changedKeys),
            ];
        } elseif ($normalizedEvent === 'deleted' || $normalizedEvent === 'force_deleted') {
            $context = [
                'deleted' => $originalAttributes,
            ];
        } else {
            $context = [
                'attributes' => $currentAttributes,
            ];
        }

        $subjectType = $model::class;
        $subjectId = $model->getOriginal($model->getKeyName()) ?? $model->getKey();
        $subjectLabel = $this->guessSubjectLabel($model);

        $action = sprintf('%s.%s', Str::snake(class_basename($model)), $normalizedEvent);

        $messageDetails = null;

        $context = $this->sanitizeArray($context);

        if ($normalizedEvent === 'updated') {
            $messageDetails = $this->buildChangeSummary($context['changes'] ?? []);
        } elseif ($normalizedEvent === 'deleted' || $normalizedEvent === 'force_deleted') {
            $messageDetails = $this->buildAttributeSummary($context['deleted'] ?? []);
        } elseif ($normalizedEvent === 'created') {
            $messageDetails = $this->buildAttributeSummary($context['attributes'] ?? []);
        }

        if ($requestContext = $this->resolveRequestContext()) {
            $context['request'] = $this->sanitizeArray($requestContext);
        }

        $message = $this->buildMessage($model, $normalizedEvent, $subjectLabel, $messageDetails);

        return $this->log($action, $message, $context, [
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'subject_label' => $subjectLabel,
        ]);
    }

    private function buildMessage(Model $model, string $event, ?string $subjectLabel, ?string $details = null): string
    {
        $verb = match ($event) {
            'created' => 'a fost creat',
            'updated' => 'a fost actualizat',
            'deleted', 'force_deleted' => 'a fost șters',
            'restored' => 'a fost restaurat',
            default => $event,
        };

        if ($model instanceof Car) {
            $headlineParts = ['Car'];

            $licensePlate = $this->extractAttributeValue($model, 'license_plate');
            $name = $this->extractAttributeValue($model, 'name');
            $identifier = $model->getOriginal($model->getKeyName()) ?? $model->getKey();

            if ($name && $licensePlate) {
                $headlineParts[] = sprintf('%s – %s', $name, $licensePlate);
            } elseif ($name) {
                $headlineParts[] = (string) $name;
            } elseif ($licensePlate) {
                $headlineParts[] = (string) $licensePlate;
            }

            $headline = implode(' - ', $headlineParts);

            if ($identifier) {
                $headline .= sprintf(' (%s)', $identifier);
            }

            $message = sprintf('%s - %s', $headline, $verb);

            if ($details) {
                return sprintf('%s: %s', $message, $details);
            }

            return $message;
        }

        $entity = Str::headline(class_basename($model));

        $message = trim(sprintf('%s %s%s', $entity, $verb, $subjectLabel ? sprintf(' (%s)', $subjectLabel) : ''));

        if ($details) {
            return sprintf('%s: %s', $message, $details);
        }

        return $message;
    }

    private function resolveUser(?int $userId): ?Authenticatable
    {
        if ($userId) {
            return User::find($userId);
        }

        return Auth::user();
    }

    private function resolveIp(): ?string
    {
        try {
            return request()?->ip();
        } catch (\Throwable $e) {
            return null;
        }
    }

    private function resolveUserAgent(): ?string
    {
        try {
            return request()?->userAgent();
        } catch (\Throwable $e) {
            return null;
        }
    }

    private function guessSubjectLabel(Model $model): ?string
    {
        $descriptiveCandidates = [
            'name',
            'title',
            'label',
            'full_name',
            'display_name',
        ];

        $uniqueCandidates = [
            'license_plate',
            'registration_number',
            'slug',
            'email',
            'number',
            'code',
            'reference',
            'uuid',
            'id',
        ];

        $descriptive = $this->firstNonEmptyAttribute($model, $descriptiveCandidates);
        $unique = $this->firstNonEmptyAttribute($model, $uniqueCandidates, $descriptive);

        if ($descriptive && $unique && $descriptive !== $unique) {
            return sprintf('%s – %s', $descriptive, $unique);
        }

        return $descriptive ?? $unique;
    }

    private function extractAuditableAttributes(Model $model, array $attributes): array
    {
        foreach ($model->getHidden() as $hidden) {
            unset($attributes[$hidden]);
        }

        foreach ($attributes as $key => $value) {
            if ($this->shouldIgnoreField($key)) {
                unset($attributes[$key]);

                continue;
            }

            if ($value instanceof Model) {
                unset($attributes[$key]);

                continue;
            }
        }

        return $attributes;
    }

    private function computeAttributeDiff(array $original, array $current): array
    {
        $diffs = [];

        foreach ($current as $key => $newValue) {
            if ($this->shouldIgnoreField($key)) {
                continue;
            }

            $oldValue = $original[$key] ?? null;

            if ($this->valuesAreEquivalent($oldValue, $newValue)) {
                continue;
            }

            $diffs[$key] = [
                'from' => $oldValue,
                'to' => $newValue,
            ];
        }

        foreach ($original as $key => $oldValue) {
            if (array_key_exists($key, $current) || $this->shouldIgnoreField($key)) {
                continue;
            }

            $diffs[$key] = [
                'from' => $oldValue,
                'to' => null,
            ];
        }

        return $diffs;
    }

    private function valuesAreEquivalent(mixed $first, mixed $second): bool
    {
        return $this->normalizeComparisonValue($first) === $this->normalizeComparisonValue($second);
    }

    private function normalizeComparisonValue(mixed $value): string
    {
        if ($value === null) {
            return 'null';
        }

        if ($value instanceof \DateTimeInterface) {
            return 'datetime:'.$value->format('c');
        }

        if ($value instanceof \BackedEnum) {
            return 'enum:'.(string) $value->value;
        }

        if ($value instanceof \UnitEnum) {
            return 'enum:'.$value->name;
        }

        if ($value instanceof \Stringable) {
            return 'stringable:'.(string) $value;
        }

        if (is_bool($value)) {
            return 'bool:'.($value ? '1' : '0');
        }

        if (is_int($value) || is_float($value)) {
            return 'number:'.(string) $value;
        }

        if (is_string($value) && is_numeric($value)) {
            return 'number:'.(string) (0 + $value);
        }

        if (is_scalar($value)) {
            return 'scalar:'.(string) $value;
        }

        $json = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        if ($json === false) {
            return 'json:'.serialize($value);
        }

        return 'json:'.$json;
    }

    private function shouldIgnoreField(string $key): bool
    {
        return in_array($key, ['created_at', 'updated_at', 'deleted_at'], true);
    }

    private function sanitizeArray(array $data): array
    {
        $sensitiveKeys = [
            'password',
            'password_confirmation',
            'current_password',
            'remember_token',
            'two_factor_secret',
            'two_factor_recovery_codes',
            'access_token',
            'refresh_token',
            'token',
            'secret',
        ];

        foreach ($data as $key => $value) {
            if (is_array($value)) {
                $data[$key] = $this->sanitizeArray($value);

                continue;
            }

            if (in_array($key, $sensitiveKeys, true)) {
                $data[$key] = '***';
            }
        }

        return $data;
    }

    private function buildChangeSummary(array $changes): ?string
    {
        if (empty($changes)) {
            return null;
        }

        $parts = [];

        $counter = 0;

        foreach ($changes as $field => $values) {
            $from = $this->formatValue($values['from'] ?? null);
            $to = $this->formatValue($values['to'] ?? null);

            $parts[] = sprintf('%s: %s → %s', $field, $from, $to);

            if (++$counter >= 5) {
                break;
            }
        }

        return implode(', ', $parts);
    }

    private function buildAttributeSummary(array $attributes): ?string
    {
        if (empty($attributes)) {
            return null;
        }

        $parts = [];

        foreach ($attributes as $field => $value) {
            if (is_array($value) || is_object($value)) {
                continue;
            }

            $formatted = $this->formatValue($value);

            if ($formatted === 'null' || $formatted === '""') {
                continue;
            }

            $parts[] = sprintf('%s=%s', $field, $formatted);

            if (count($parts) >= 5) {
                break;
            }
        }

        if (empty($parts)) {
            return null;
        }

        return implode(', ', $parts);
    }

    private function resolveRequestContext(): ?array
    {
        try {
            $request = request();
        } catch (\Throwable $e) {
            return null;
        }

        if (! $request) {
            return null;
        }

        $route = $request->route();

        return array_filter([
            'method' => $request->getMethod(),
            'path' => $request->path(),
            'full_url' => $request->fullUrl(),
            'route_name' => is_object($route) ? $route->getName() : null,
            'route_action' => is_object($route) ? $route->getActionName() : null,
        ]);
    }

    private function formatValue(mixed $value): string
    {
        if ($value === null) {
            return 'null';
        }

        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d H:i:s');
        }

        if ($value instanceof \BackedEnum) {
            return (string) $value->value;
        }

        if ($value instanceof \UnitEnum) {
            return $value->name;
        }

        if ($value instanceof \Stringable) {
            return (string) $value;
        }

        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        if (is_numeric($value)) {
            return (string) (0 + $value);
        }

        if (is_scalar($value)) {
            $stringValue = (string) $value;

            if ($stringValue === '') {
                return '""';
            }

            return $stringValue;
        }

        return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    private function firstNonEmptyAttribute(Model $model, array $candidates, ?string $exclude = null): ?string
    {
        foreach ($candidates as $candidate) {
            $value = $this->extractAttributeValue($model, $candidate);

            if ($value === null || $value === '') {
                continue;
            }

            if (is_scalar($value)) {
                $stringValue = (string) $value;
            } else {
                $stringValue = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            }

            if ($exclude !== null && $stringValue === $exclude) {
                continue;
            }

            return $stringValue;
        }

        return null;
    }

    private function extractAttributeValue(Model $model, string $key): mixed
    {
        $value = $model->getAttribute($key);

        if ($value === null || $value === '') {
            $value = $model->getOriginal($key);
        }

        if ($value instanceof Model) {
            return null;
        }

        return $value;
    }
}
