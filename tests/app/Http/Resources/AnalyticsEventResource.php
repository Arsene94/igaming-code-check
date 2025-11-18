<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;

class AnalyticsEventResource extends BaseJsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $metadata = $this->metadata ?? [];
        if (! is_array($metadata)) {
            $metadata = (array) $metadata;
        }

        $device = $this->device ?? [];
        if (! is_array($device)) {
            $device = (array) $device;
        }

        $durationMs = $this->extractInt($metadata, 'duration_ms');
        $pageTimeMs = $this->extractInt($metadata, 'page_time_ms');
        $componentVisibleMs = $this->extractInt($metadata, 'component_visible_ms');
        $carContext = $this->extractCarContext($metadata);

        $data = [
            'id' => $this->id,
            'visitor_uuid' => $this->visitor_uuid,
            'session_uuid' => $this->session_uuid,
            'event_type' => $this->event_type,
            'page_url' => $this->page_url,
            'referrer_url' => $this->referrer_url,
            'user_agent' => $this->user_agent,
            'ip_address' => $this->ip_address,
            'country' => $this->country,
            'metadata' => $metadata,
            'device' => $device,
            'occurred_at' => optional($this->occurred_at)->toISOString(),
            'created_at' => optional($this->created_at)->toISOString(),
            'updated_at' => optional($this->updated_at)->toISOString(),
            'scroll' => [
                'percentage' => $this->extractFloat($metadata, 'scroll_percentage'),
                'pixels' => $this->extractFloat($metadata, 'scroll_pixels'),
            ],
            'duration_ms' => $durationMs,
            'page_time_ms' => $pageTimeMs,
            'component_visible_ms' => $componentVisibleMs,
            'car' => $carContext,
        ];

        return $this->sparse($data);
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    private function extractInt(array $metadata, string $key): ?int
    {
        $value = data_get($metadata, $key);

        if ($value === null) {
            $value = data_get($metadata, "additional.{$key}");
        }

        if ($value === null || $value === '') {
            return null;
        }

        return is_numeric($value) ? (int) round((float) $value) : null;
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    private function extractFloat(array $metadata, string $key): ?float
    {
        $value = data_get($metadata, $key);

        if ($value === null) {
            $value = data_get($metadata, "additional.{$key}");
        }

        if ($value === null || $value === '') {
            return null;
        }

        return is_numeric($value) ? (float) $value : null;
    }

    /**
     * @param  array<string, mixed>  $metadata
     * @return array<string, mixed>|null
     */
    private function extractCarContext(array $metadata): ?array
    {
        $sources = [];

        $additional = data_get($metadata, 'additional');

        if (is_array($additional)) {
            $sources[] = $additional;

            $sectionAdditional = $additional['section_additional'] ?? null;

            if (is_array($sectionAdditional)) {
                $sources[] = $sectionAdditional;
            }
        }

        if ($sources === []) {
            return null;
        }

        $context = [];

        foreach (['car_id', 'car_name', 'car_type', 'car_license_plate'] as $field) {
            foreach ($sources as $source) {
                if (! array_key_exists($field, $source)) {
                    continue;
                }

                $value = $source[$field];

                if ($value === null || $value === '') {
                    continue;
                }

                $context[$field] = $value;

                break;
            }
        }

        if ($context === []) {
            return null;
        }

        if (isset($context['car_id']) && is_numeric($context['car_id'])) {
            $context['car_id'] = (int) $context['car_id'];
        }

        foreach (['car_name', 'car_type', 'car_license_plate'] as $field) {
            if (! isset($context[$field])) {
                continue;
            }

            $value = (string) $context[$field];
            $value = trim($value);

            if ($value === '') {
                unset($context[$field]);

                continue;
            }

            $context[$field] = $value;
        }

        return $context === [] ? null : $context;
    }
}
