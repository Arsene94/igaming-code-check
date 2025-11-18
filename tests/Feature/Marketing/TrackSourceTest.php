<?php

namespace Tests\Feature\Marketing;

use App\Models\TrafficSource;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class TrackSourceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
    }

    public function test_it_creates_new_traffic_source_and_sets_cookies(): void
    {
        Carbon::setTestNow('2025-01-14 12:36:42');

        $payload = [
            'source' => 'Google',
            'medium' => 'cpc',
            'campaign' => 'promo-octombrie',
            'referrer' => 'https://www.google.com',
        ];

        $response = $this->postJson('/api/track-source', $payload);

        $response->assertOk()
            ->assertJsonPath('status', 'tracked')
            ->assertJsonPath('synced_at', Carbon::now()->toIso8601String());

        $sessionId = $response->json('session_id');
        $this->assertIsString($sessionId);
        $this->assertNotSame('', $sessionId);

        $source = TrafficSource::query()
            ->where('channel', 'google')
            ->firstOrFail();

        $this->assertSame('google', $source->channel);
        $this->assertSame('promo-octombrie', $source->name);
        $this->assertSame('promo-octombrie', $source->campaign_id);
        $this->assertSame(1, $source->leads);
        $this->assertTrue($source->start_date->isSameDay(Carbon::today()));
        $this->assertTrue($source->end_date->isSameDay(Carbon::today()));

        $cacheKey = 'marketing:session:'.sha1($sessionId);
        $this->assertSame($source->getKey(), Cache::get($cacheKey));

        $response->assertCookie('dacars_tracking', $sessionId, false);
        $response->assertCookie('dacars_source', 'google', false);
        $response->assertCookie('dacars_source_name', 'promo-octombrie', false);
        $response->assertCookie('dacars_source_id', (string) $source->getKey(), false);
        $response->assertCookie('dacars_campaign_id', 'promo-octombrie', false);
        $response->assertCookie('dacars_medium', 'cpc', false);
        $response->assertCookie('dacars_referrer', 'https://www.google.com', false);
    }

    public function test_it_does_not_duplicate_leads_for_same_session(): void
    {
        Carbon::setTestNow('2025-01-15 09:00:00');

        $source = TrafficSource::query()->create([
            'name' => 'Black Friday',
            'channel' => 'facebook',
            'campaign_id' => 'bf-2024',
            'cost' => 1500,
            'leads' => 2,
            'conversions' => 1,
            'start_date' => Carbon::parse('2025-01-10'),
            'end_date' => Carbon::parse('2025-01-12'),
        ]);

        $payload = [
            'source' => 'facebook',
            'medium' => 'paid social',
            'campaign' => 'bf-2024',
            'session_id' => 'sess-123',
        ];

        $this->postJson('/api/track-source', $payload)->assertOk();

        $source->refresh();
        $this->assertSame(3, $source->leads);
        $this->assertTrue($source->end_date->isSameDay(Carbon::today()));

        $this->postJson('/api/track-source', $payload)->assertOk();

        $source->refresh();
        $this->assertSame(3, $source->leads);
        $this->assertSame('bf-2024', $source->campaign_id);

        $cacheKey = 'marketing:session:'.sha1('sess-123');
        $this->assertSame($source->getKey(), Cache::get($cacheKey));
    }

    public function test_it_uses_medium_when_campaign_is_missing(): void
    {
        Carbon::setTestNow('2025-01-16 08:00:00');

        $payload = [
            'source' => 'tiktok',
            'medium' => 'paid_social',
            'referrer' => 'https://ads.tiktok.com/campaign/123',
        ];

        $this->postJson('/api/track-source', $payload)->assertOk();

        $source = TrafficSource::query()
            ->where('channel', 'tiktok')
            ->firstOrFail();

        $this->assertSame('tiktok', $source->channel);
        $this->assertSame('Paid Social', $source->name);
        $this->assertNull($source->campaign_id);
    }
}
