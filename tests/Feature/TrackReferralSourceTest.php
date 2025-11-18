<?php

namespace Tests\Feature;

use App\Http\Middleware\TrackReferralSource;
use App\Models\TrafficSource;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class TrackReferralSourceTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_reuses_existing_channels_for_equivalent_referrers(): void
    {
        $middleware = app(TrackReferralSource::class);

        $firstRequest = Request::create('/', 'GET', [
            'utm_source' => 'm.facebook.com',
        ]);

        $middleware->handle($firstRequest, fn () => response()->noContent());

        $this->assertDatabaseHas('dacars_traffic_sources', [
            'channel' => 'facebook',
            'name' => 'Facebook',
            'leads' => 1,
        ]);

        $secondRequest = Request::create('/', 'GET');
        $secondRequest->headers->set('referer', 'https://l.facebook.com/path');

        $middleware->handle($secondRequest, fn () => response()->noContent());

        $this->assertSame(1, TrafficSource::query()->where('channel', 'facebook')->count());
        $this->assertSame(2, TrafficSource::query()->where('channel', 'facebook')->value('leads'));
        $this->assertSame('Facebook', TrafficSource::query()->where('channel', 'facebook')->value('name'));
    }
}

