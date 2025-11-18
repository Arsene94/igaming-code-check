<?php

namespace Tests\Feature\Analytics;

use App\Models\AnalyticsEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Tests\TestCase;

class AnalyticsEventIngestionTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_stores_multiple_events_and_generates_session_when_missing(): void
    {
        Carbon::setTestNow('2025-02-14 10:00:00');

        $payload = [
            'visitor_uuid' => '11111111-2222-3333-4444-555555555555',
            'country' => 'ro',
            'events' => [
                [
                    'type' => 'page_view',
                    'occurred_at' => '2025-02-14T09:58:00+00:00',
                    'page_url' => 'https://dacars.ro/',
                    'metadata' => [
                        'duration_ms' => 3200,
                    ],
                    'device' => [
                        'width' => 1280,
                        'height' => 720,
                        'platform' => 'windows',
                        'language' => 'ro-RO',
                    ],
                ],
                [
                    'type' => 'scroll',
                    'occurred_at' => '2025-02-14T09:58:30+00:00',
                    'page_url' => 'https://dacars.ro/',
                    'metadata' => [
                        'scroll_percentage' => 90,
                        'scroll_pixels' => 2800,
                    ],
                ],
            ],
        ];

        $response = $this->postJson('/api/analytics/events', $payload);

        $response->assertCreated()
            ->assertJsonPath('stored', 2)
            ->assertJsonPath('visitor_uuid', $payload['visitor_uuid'])
            ->assertJsonStructure(['session_uuid']);

        $sessionUuid = $response->json('session_uuid');
        $this->assertTrue(Str::isUuid($sessionUuid));

        $this->assertDatabaseCount('dacars_analytics_events', 2);
        $this->assertDatabaseHas('dacars_analytics_events', [
            'visitor_uuid' => $payload['visitor_uuid'],
            'event_type' => 'page_view',
            'session_uuid' => $sessionUuid,
            'country' => 'RO',
        ]);
        $this->assertDatabaseHas('dacars_analytics_events', [
            'visitor_uuid' => $payload['visitor_uuid'],
            'event_type' => 'scroll',
            'metadata->scroll_percentage' => 90,
            'country' => 'RO',
        ]);
    }

    public function test_it_validates_payload(): void
    {
        $response = $this->postJson('/api/analytics/events', []);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['visitor_uuid', 'events']);
    }

    public function test_it_normalizes_metadata_durations_and_component_payload(): void
    {
        Carbon::setTestNow('2025-02-14 11:00:00');

        $payload = [
            'visitor_uuid' => '77777777-6666-5555-4444-333333333333',
            'session_uuid' => '11111111-aaaa-bbbb-cccc-333333333333',
            'events' => [
                [
                    'type' => 'component_view',
                    'occurred_at' => '2025-02-14T10:55:00+00:00',
                    'page_url' => 'https://dacars.ro/flota',
                    'country' => 'de',
                    'metadata' => [
                        'duration_ms' => '2500',
                        'additional' => [
                            'page_time_ms' => '4800',
                            'component_visible_ms' => '1750',
                            'section_additional' => json_encode([
                                'car_id' => 42,
                                'car_name' => 'Dacia Jogger',
                            ]),
                        ],
                    ],
                ],
            ],
        ];

        $this->postJson('/api/analytics/events', $payload)->assertCreated();

        $event = AnalyticsEvent::firstOrFail();

        $this->assertSame(2500, data_get($event->metadata, 'duration_ms'));
        $this->assertSame(4800, data_get($event->metadata, 'additional.page_time_ms'));
        $this->assertSame(1750, data_get($event->metadata, 'additional.component_visible_ms'));
        $this->assertIsArray(data_get($event->metadata, 'additional.section_additional'));
        $this->assertSame('Dacia Jogger', data_get($event->metadata, 'additional.section_additional.car_name'));
        $this->assertSame('DE', $event->country);
    }

    public function test_it_persists_custom_car_view_metadata(): void
    {
        Carbon::setTestNow('2025-02-14 12:30:00');

        $payload = [
            'visitor_uuid' => '99999999-1111-2222-3333-444444444444',
            'events' => [
                [
                    'type' => 'custom:car_view',
                    'occurred_at' => '2025-02-14T12:25:00+00:00',
                    'page_url' => 'https://dacars.ro/cars',
                    'metadata' => [
                        'interaction_target' => '  car-card:90  ',
                        'interaction_label' => '  Vezi masina  ',
                        'additional' => [
                            'car_id' => '90',
                            'car_name' => '  Tesla Model S  ',
                            'car_type' => ' electric ',
                            'car_license_plate' => '  B-90-TES  ',
                        ],
                    ],
                ],
            ],
        ];

        $this->postJson('/api/analytics/events', $payload)->assertCreated();

        $event = AnalyticsEvent::firstOrFail();

        $this->assertSame('car-card:90', data_get($event->metadata, 'interaction_target'));
        $this->assertSame('Vezi masina', data_get($event->metadata, 'interaction_label'));
        $this->assertSame(90, data_get($event->metadata, 'additional.car_id'));
        $this->assertSame('Tesla Model S', data_get($event->metadata, 'additional.car_name'));
        $this->assertSame('electric', data_get($event->metadata, 'additional.car_type'));
        $this->assertSame('B-90-TES', data_get($event->metadata, 'additional.car_license_plate'));
    }
}
