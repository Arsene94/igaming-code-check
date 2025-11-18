<?php

namespace App\Http\Requests\Analytics;

use Illuminate\Foundation\Http\FormRequest;

class StoreAnalyticsEventsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'visitor_uuid' => ['required', 'uuid'],
            'session_uuid' => ['nullable', 'uuid'],
            'country' => ['nullable', 'string', 'max:100'],
            'events' => ['required', 'array', 'min:1', 'max:50'],
            'events.*.type' => ['required', 'string', 'max:100'],
            'events.*.session_uuid' => ['nullable', 'uuid'],
            'events.*.page_url' => ['required', 'string', 'max:2048'],
            'events.*.referrer_url' => ['nullable', 'string', 'max:2048'],
            'events.*.occurred_at' => ['required', 'date'],
            'events.*.country' => ['nullable', 'string', 'max:100'],
            'events.*.metadata' => ['nullable', 'array'],
            'events.*.metadata.scroll_percentage' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'events.*.metadata.scroll_pixels' => ['nullable', 'numeric', 'min:0'],
            'events.*.metadata.duration_ms' => ['nullable', 'integer', 'min:0'],
            'events.*.metadata.page_time_ms' => ['nullable', 'integer', 'min:0'],
            'events.*.metadata.component_visible_ms' => ['nullable', 'integer', 'min:0'],
            'events.*.metadata.interaction_target' => ['nullable', 'string', 'max:255'],
            'events.*.metadata.interaction_label' => ['nullable', 'string', 'max:255'],
            'events.*.metadata.additional' => ['nullable', 'array'],
            'events.*.metadata.additional.duration_ms' => ['nullable', 'integer', 'min:0'],
            'events.*.metadata.additional.page_time_ms' => ['nullable', 'integer', 'min:0'],
            'events.*.metadata.additional.component_visible_ms' => ['nullable', 'integer', 'min:0'],
            'events.*.metadata.additional.car_id' => ['nullable', 'integer', 'min:0'],
            'events.*.metadata.additional.car_name' => ['nullable', 'string', 'max:255'],
            'events.*.metadata.additional.car_type' => ['nullable', 'string', 'max:100'],
            'events.*.metadata.additional.car_license_plate' => ['nullable', 'string', 'max:100'],
            'events.*.metadata.additional.section_additional' => ['nullable'],
            'events.*.device' => ['nullable', 'array'],
            'events.*.device.width' => ['nullable', 'integer', 'min:0'],
            'events.*.device.height' => ['nullable', 'integer', 'min:0'],
            'events.*.device.platform' => ['nullable', 'string', 'max:100'],
            'events.*.device.language' => ['nullable', 'string', 'max:12'],
            'events.*.user_agent' => ['nullable', 'string', 'max:1000'],
            'events.*.ip_address' => ['nullable', 'ip'],
        ];
    }

    public function messages(): array
    {
        return [
            'events.*.type.required' => 'The type field is required for each event entry.',
            'events.*.page_url.required' => 'Each event must include the originating page URL.',
            'events.*.occurred_at.required' => 'Each event must specify when it occurred.',
        ];
    }
}
