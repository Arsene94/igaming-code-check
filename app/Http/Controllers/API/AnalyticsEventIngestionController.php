<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Http\Requests\Analytics\StoreAnalyticsEventsRequest;
use App\Models\AnalyticsEvent;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

class AnalyticsEventIngestionController extends Controller
{
    public function store(StoreAnalyticsEventsRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $defaultUserAgent = $request->header('User-Agent');
        $ipAddress = $request->ip();

        $sessionUuid = $validated['session_uuid'] ?? Str::uuid()->toString();

        $events = collect($validated['events'])
            ->map(function (array $event) use ($validated, $defaultUserAgent, $ipAddress, $sessionUuid) {
                $occurredAt = Carbon::parse($event['occurred_at'])->toImmutable();
                $metadata = $this->normalizeMetadata($event['metadata'] ?? null);
                $device = $this->normalizeDevice($event['device'] ?? null);
                $country = $this->normalizeCountry($event['country'] ?? ($validated['country'] ?? null));

                return [
                    'visitor_uuid' => $validated['visitor_uuid'],
                    'session_uuid' => $event['session_uuid'] ?? $sessionUuid,
                    'event_type' => $event['type'],
                    'page_url' => $event['page_url'],
                    'referrer_url' => $event['referrer_url'] ?? null,
                    'user_agent' => $event['user_agent'] ?? $defaultUserAgent,
                    'ip_address' => $event['ip_address'] ?? $ipAddress,
                    'country' => $country,
                    'metadata' => $metadata,
                    'device' => $device,
                    'occurred_at' => $occurredAt,
                ];
            });

        $events->each(fn (array $event) => AnalyticsEvent::create($event));

        return response()->json([
            'stored' => $events->count(),
            'visitor_uuid' => $validated['visitor_uuid'],
            'session_uuid' => $sessionUuid,
        ], 201);
    }

    /**
     * @param  array<string, mixed>|null  $metadata
     * @return array<string, mixed>|null
     */
    private function normalizeMetadata(?array $metadata): ?array
    {
        if ($metadata === null) {
            return null;
        }

        $metadata = $this->castFloatFields($metadata, ['scroll_percentage', 'scroll_pixels']);
        $metadata = $this->castIntegerFields($metadata, ['duration_ms', 'page_time_ms', 'component_visible_ms']);
        $metadata = $this->normalizeStringFields($metadata, [
            'interaction_target' => 255,
            'interaction_label' => 255,
        ]);

        if (isset($metadata['additional'])) {
            if (is_object($metadata['additional'])) {
                $metadata['additional'] = (array) $metadata['additional'];
            }

            if (is_array($metadata['additional'])) {
                $metadata['additional'] = $this->castIntegerFields(
                    $metadata['additional'],
                    ['duration_ms', 'page_time_ms', 'component_visible_ms']
                );

                if (isset($metadata['additional']['car_id']) && is_numeric($metadata['additional']['car_id'])) {
                    $metadata['additional']['car_id'] = (int) $metadata['additional']['car_id'];
                }

                $metadata['additional'] = $this->normalizeStringFields($metadata['additional'], [
                    'car_name' => 255,
                    'car_type' => 100,
                    'car_license_plate' => 100,
                ]);

                if (isset($metadata['additional']['section_additional'])) {
                    $metadata['additional']['section_additional'] = $this->normalizeSectionAdditional(
                        $metadata['additional']['section_additional']
                    );
                }
            }
        }

        return $metadata;
    }

    /**
     * @param  array<string, mixed>|null  $device
     * @return array<string, mixed>|null
     */
    private function normalizeDevice(?array $device): ?array
    {
        if ($device === null) {
            return null;
        }

        foreach (['width', 'height'] as $field) {
            if (! array_key_exists($field, $device)) {
                continue;
            }

            $value = $device[$field];

            if ($value === null || $value === '') {
                $device[$field] = null;

                continue;
            }

            if (is_numeric($value)) {
                $device[$field] = (int) round((float) $value);
            } else {
                $device[$field] = null;
            }
        }

        return $device;
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<int, string>  $fields
     * @return array<string, mixed>
     */
    private function castIntegerFields(array $data, array $fields): array
    {
        foreach ($fields as $field) {
            if (! array_key_exists($field, $data)) {
                continue;
            }

            $value = $data[$field];

            if ($value === null || $value === '') {
                $data[$field] = null;

                continue;
            }

            if (is_numeric($value)) {
                $data[$field] = (int) round((float) $value);
            } else {
                $data[$field] = null;
            }
        }

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<int, string>  $fields
     * @return array<string, mixed>
     */
    private function castFloatFields(array $data, array $fields): array
    {
        foreach ($fields as $field) {
            if (! array_key_exists($field, $data)) {
                continue;
            }

            $value = $data[$field];

            if ($value === null || $value === '') {
                $data[$field] = null;

                continue;
            }

            if (is_numeric($value)) {
                $data[$field] = (float) $value;
            } else {
                $data[$field] = null;
            }
        }

        return $data;
    }

    private function normalizeSectionAdditional(mixed $value): mixed
    {
        if (is_string($value)) {
            $decoded = json_decode($value, true);

            if (json_last_error() === JSON_ERROR_NONE) {
                $value = $decoded;
            }
        }

        if (is_object($value)) {
            $value = (array) $value;
        }

        if (is_array($value)) {
            $value = $this->castIntegerFields($value, ['duration_ms', 'page_time_ms', 'component_visible_ms']);

            if (isset($value['car_id']) && is_numeric($value['car_id'])) {
                $value['car_id'] = (int) $value['car_id'];
            }

            $value = $this->normalizeStringFields($value, [
                'car_name' => 255,
                'car_type' => 100,
                'car_license_plate' => 100,
            ]);
        }

        return $value;
    }

    private function normalizeCountry(mixed $country): ?string
    {
        if (! is_string($country)) {
            return null;
        }

        $normalized = trim($country);

        if ($normalized === '') {
            return null;
        }

        if (mb_strlen($normalized) === 2) {
            $normalized = mb_strtoupper($normalized);
        }

        return mb_substr($normalized, 0, 100);
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, int|null>  $definitions
     * @return array<string, mixed>
     */
    private function normalizeStringFields(array $data, array $definitions): array
    {
        foreach ($definitions as $field => $maxLength) {
            if (! array_key_exists($field, $data)) {
                continue;
            }

            $value = $data[$field];

            if ($value === null) {
                continue;
            }

            if (! is_string($value)) {
                continue;
            }

            $value = trim($value);

            if ($value === '') {
                $data[$field] = null;

                continue;
            }

            if ($maxLength !== null) {
                $value = mb_substr($value, 0, $maxLength);
            }

            $data[$field] = $value;
        }

        return $data;
    }
}
