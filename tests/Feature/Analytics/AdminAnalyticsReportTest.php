<?php

namespace Tests\Feature\Analytics;

use App\Models\AnalyticsEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminAnalyticsReportTest extends TestCase
{
    use RefreshDatabase;

    private function authenticate(): string
    {
        $user = User::create([
            'first_name' => 'Analytics',
            'last_name' => 'Admin',
            'email' => 'analytics@example.com',
            'username' => 'analytics-admin',
            'password' => Hash::make('secret123'),
        ]);

        return $user->createToken('api')->plainTextToken;
    }

    public function test_admin_can_list_events_with_filters(): void
    {
        $token = $this->authenticate();
        Carbon::setTestNow('2025-02-14 09:00:00');

        AnalyticsEvent::create([
            'visitor_uuid' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeee1',
            'session_uuid' => '11111111-2222-3333-4444-555555555555',
            'event_type' => 'page_view',
            'page_url' => 'https://dacars.ro/',
            'country' => 'RO',
            'metadata' => [
                'duration_ms' => 1500,
                'page_time_ms' => 1800,
                'additional' => [
                    'component_visible_ms' => 900,
                ],
            ],
            'occurred_at' => '2025-02-14 08:50:00',
        ]);

        AnalyticsEvent::create([
            'visitor_uuid' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeee2',
            'session_uuid' => '66666666-7777-8888-9999-000000000000',
            'event_type' => 'scroll',
            'page_url' => 'https://dacars.ro/contact',
            'country' => 'DE',
            'metadata' => ['scroll_percentage' => 60],
            'occurred_at' => '2025-02-14 08:55:00',
        ]);

        $response = $this->withToken($token)
            ->getJson('/api/admin/analytics/events?event_type=page_view&country=RO');

        $response->assertOk()
            ->assertJsonPath('filters.event_type', 'page_view')
            ->assertJsonPath('filters.country', 'RO')
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.event_type', 'page_view')
            ->assertJsonPath('data.0.page_url', 'https://dacars.ro/')
            ->assertJsonPath('data.0.country', 'RO')
            ->assertJsonPath('data.0.duration_ms', 1500)
            ->assertJsonPath('data.0.page_time_ms', 1800)
            ->assertJsonPath('data.0.component_visible_ms', 900);
    }

    public function test_summary_endpoint_returns_aggregated_metrics(): void
    {
        $token = $this->authenticate();
        Carbon::setTestNow('2025-02-14 10:00:00');

        AnalyticsEvent::create([
            'visitor_uuid' => '11111111-2222-3333-4444-555555555555',
            'session_uuid' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',
            'event_type' => 'page_view',
            'page_url' => 'https://dacars.ro/',
            'country' => 'RO',
            'metadata' => ['duration_ms' => 2200],
            'occurred_at' => '2025-02-14 09:00:00',
        ]);

        AnalyticsEvent::create([
            'visitor_uuid' => '11111111-2222-3333-4444-555555555555',
            'session_uuid' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',
            'event_type' => 'page_view',
            'page_url' => 'https://dacars.ro/flota',
            'country' => 'RO',
            'metadata' => ['duration_ms' => 1800],
            'occurred_at' => '2025-02-14 09:10:00',
        ]);

        AnalyticsEvent::create([
            'visitor_uuid' => '99999999-8888-7777-6666-555555555555',
            'session_uuid' => 'ffffffff-eeee-dddd-cccc-bbbbbbbbbbbb',
            'event_type' => 'scroll',
            'page_url' => 'https://dacars.ro/',
            'country' => 'DE',
            'metadata' => ['scroll_percentage' => 75, 'scroll_pixels' => 2400],
            'occurred_at' => '2025-02-14 09:15:00',
        ]);

        $response = $this->withToken($token)
            ->getJson('/api/admin/analytics/reports/summary?from=2025-02-14T00:00:00Z&to=2025-02-14T23:59:59Z');

        $response->assertOk()
            ->assertJsonPath('totals.events', 3)
            ->assertJsonPath('totals.unique_visitors', 2)
            ->assertJsonPath('events_by_type.total_events', 3)
            ->assertJsonPath('events_by_type.items.0.type', 'page_view')
            ->assertJsonPath('events_by_type.items.0.total_events', 2)
            ->assertJsonPath('scroll.events', 1)
            ->assertJsonPath('countries.total_events', 3)
            ->assertJsonPath('countries.items.0.country', 'RO')
            ->assertJsonPath('countries.items.0.total_events', 2);

        $this->assertEqualsWithDelta(75.0, $response->json('scroll.average_percentage'), 0.01);
        $this->assertEqualsWithDelta(2 / 3, $response->json('events_by_type.items.0.share'), 0.0001);
        $this->assertEqualsWithDelta(2 / 3, $response->json('top_pages.0.share'), 0.0001);
        $this->assertEqualsWithDelta(2 / 3, $response->json('countries.items.0.share'), 0.0001);
    }

    public function test_admin_can_filter_events_by_car_context(): void
    {
        $token = $this->authenticate();
        Carbon::setTestNow('2025-02-14 13:00:00');

        AnalyticsEvent::create([
            'visitor_uuid' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeee10',
            'session_uuid' => '00000000-1111-2222-3333-444444444444',
            'event_type' => 'custom:car_view',
            'page_url' => 'https://dacars.ro/cars',
            'metadata' => [
                'interaction_target' => 'car-card:501',
                'interaction_label' => 'Dacia Spring',
                'additional' => [
                    'car_id' => 501,
                    'car_name' => 'Dacia Spring',
                    'car_type' => 'electric',
                    'car_license_plate' => 'B-501-SPR',
                ],
            ],
            'occurred_at' => '2025-02-14 12:45:00',
        ]);

        AnalyticsEvent::create([
            'visitor_uuid' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeee11',
            'session_uuid' => '55555555-6666-7777-8888-999999999999',
            'event_type' => 'component_view',
            'page_url' => 'https://dacars.ro/cars',
            'metadata' => [
                'interaction_target' => 'car-card:777',
                'additional' => [
                    'section_additional' => [
                        'car_id' => 777,
                        'car_name' => 'Volkswagen ID.4',
                        'car_license_plate' => 'CJ-77-ID4',
                    ],
                ],
            ],
            'occurred_at' => '2025-02-14 12:50:00',
        ]);

        AnalyticsEvent::create([
            'visitor_uuid' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeee12',
            'session_uuid' => 'aaaaaaaa-ffff-eeee-dddd-cccccccccccc',
            'event_type' => 'page_view',
            'page_url' => 'https://dacars.ro/blog',
            'occurred_at' => '2025-02-14 12:55:00',
        ]);

        $byId = $this->withToken($token)
            ->getJson('/api/admin/analytics/events?car_id=501');

        $byId->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.event_type', 'custom:car_view')
            ->assertJsonPath('data.0.car.car_id', 501)
            ->assertJsonPath('data.0.car.car_license_plate', 'B-501-SPR');

        $byLicense = $this->withToken($token)
            ->getJson('/api/admin/analytics/events?car_license_plate=cj-77-id4');

        $byLicense->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.event_type', 'component_view')
            ->assertJsonPath('data.0.car.car_id', 777)
            ->assertJsonPath('data.0.car.car_name', 'Volkswagen ID.4');

        $byTarget = $this->withToken($token)
            ->getJson('/api/admin/analytics/events?interaction_target=car-card:501');

        $byTarget->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.metadata.interaction_label', 'Dacia Spring');
    }

    public function test_countries_endpoint_returns_distribution(): void
    {
        $token = $this->authenticate();
        Carbon::setTestNow('2025-02-14 10:30:00');

        AnalyticsEvent::create([
            'visitor_uuid' => '11111111-aaaa-bbbb-cccc-000000000001',
            'session_uuid' => '11111111-aaaa-bbbb-cccc-000000000002',
            'event_type' => 'page_view',
            'page_url' => 'https://dacars.ro/',
            'country' => 'RO',
            'occurred_at' => '2025-02-14 10:00:00',
        ]);

        AnalyticsEvent::create([
            'visitor_uuid' => '11111111-aaaa-bbbb-cccc-000000000001',
            'session_uuid' => '11111111-aaaa-bbbb-cccc-000000000002',
            'event_type' => 'scroll',
            'page_url' => 'https://dacars.ro/',
            'country' => 'RO',
            'occurred_at' => '2025-02-14 10:05:00',
        ]);

        AnalyticsEvent::create([
            'visitor_uuid' => '99999999-aaaa-bbbb-cccc-000000000003',
            'session_uuid' => '99999999-aaaa-bbbb-cccc-000000000004',
            'event_type' => 'page_view',
            'page_url' => 'https://dacars.ro/contact',
            'country' => 'DE',
            'occurred_at' => '2025-02-14 10:10:00',
        ]);

        AnalyticsEvent::create([
            'visitor_uuid' => '88888888-aaaa-bbbb-cccc-000000000005',
            'session_uuid' => '88888888-aaaa-bbbb-cccc-000000000006',
            'event_type' => 'page_view',
            'page_url' => 'https://dacars.ro/',
            'occurred_at' => '2025-02-14 10:15:00',
        ]);

        $response = $this->withToken($token)
            ->getJson('/api/admin/analytics/reports/countries?from=2025-02-14T00:00:00Z&to=2025-02-14T23:59:59Z&limit=5');

        $response->assertOk()
            ->assertJsonPath('total_events', 4)
            ->assertJsonPath('items.0.country', 'RO')
            ->assertJsonPath('items.0.total_events', 2)
            ->assertJsonPath('items.1.country', 'DE')
            ->assertJsonPath('items.1.total_events', 1);

        $this->assertEqualsWithDelta(0.5, $response->json('items.0.share'), 0.0001);
        $this->assertEqualsWithDelta(0.25, $response->json('items.1.share'), 0.0001);
    }

    public function test_visitor_detail_returns_recent_events(): void
    {
        $token = $this->authenticate();
        Carbon::setTestNow('2025-02-14 12:00:00');

        AnalyticsEvent::create([
            'visitor_uuid' => '55555555-4444-3333-2222-111111111111',
            'session_uuid' => '11111111-aaaa-bbbb-cccc-222222222222',
            'event_type' => 'page_view',
            'page_url' => 'https://dacars.ro/',
            'country' => 'RO',
            'metadata' => ['duration_ms' => 2000],
            'occurred_at' => '2025-02-14 11:20:00',
        ]);

        AnalyticsEvent::create([
            'visitor_uuid' => '55555555-4444-3333-2222-111111111111',
            'session_uuid' => '11111111-aaaa-bbbb-cccc-222222222222',
            'event_type' => 'scroll',
            'page_url' => 'https://dacars.ro/',
            'country' => 'RO',
            'metadata' => ['scroll_percentage' => 50],
            'occurred_at' => '2025-02-14 11:25:00',
        ]);

        AnalyticsEvent::create([
            'visitor_uuid' => '55555555-4444-3333-2222-111111111111',
            'session_uuid' => '11111111-aaaa-bbbb-cccc-222222222222',
            'event_type' => 'component_view',
            'page_url' => 'https://dacars.ro/',
            'country' => 'DE',
            'metadata' => [
                'interaction_target' => 'car-card:123',
                'interaction_label' => 'Vezi detalii',
                'additional' => [
                    'duration_ms' => '1500',
                    'page_time_ms' => '5200',
                    'component_visible_ms' => '2750',
                    'section_additional' => [
                        'car_id' => 123,
                        'car_name' => 'Dacia Jogger',
                    ],
                ],
            ],
            'occurred_at' => '2025-02-14 11:27:00',
        ]);

        $response = $this->withToken($token)
            ->getJson('/api/admin/analytics/reports/visitors/55555555-4444-3333-2222-111111111111?from=2025-02-14T00:00:00Z&to=2025-02-14T23:59:59Z&limit=5');

        $response->assertOk()
            ->assertJsonPath('visitor_uuid', '55555555-4444-3333-2222-111111111111')
            ->assertJsonPath('totals.events', 3)
            ->assertJsonPath('pages.0.page_url', 'https://dacars.ro/')
            ->assertJsonPath('sessions.0.session_uuid', '11111111-aaaa-bbbb-cccc-222222222222')
            ->assertJsonPath('countries.0.country', 'RO')
            ->assertJsonPath('countries.0.total_events', 2)
            ->assertJsonPath('recent_events.0.event_type', 'component_view')
            ->assertJsonPath('recent_events.0.country', 'DE')
            ->assertJsonPath('recent_events.0.duration_ms', 1500)
            ->assertJsonPath('recent_events.0.page_time_ms', 5200)
            ->assertJsonPath('recent_events.0.component_visible_ms', 2750);

        $this->assertIsArray($response->json('recent_events.0.metadata.additional.section_additional'));
    }
}
