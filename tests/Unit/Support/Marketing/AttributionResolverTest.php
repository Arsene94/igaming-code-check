<?php

namespace Tests\Unit\Support\Marketing;

use App\Support\Marketing\AttributionResolver;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class AttributionResolverTest extends TestCase
{
    #[Test]
    public function it_normalizes_social_channels_to_canonical_names(): void
    {
        $this->assertSame('facebook', AttributionResolver::normalizeChannel('m.facebook.com'));
        $this->assertSame('facebook', AttributionResolver::normalizeChannel('l.facebook.com'));
        $this->assertSame('facebook', AttributionResolver::normalizeChannel('fb'));
        $this->assertSame('instagram', AttributionResolver::normalizeChannel('https://www.instagram.com/dacars'));
        $this->assertSame('instagram', AttributionResolver::normalizeChannel('ig'));
        $this->assertSame('tiktok', AttributionResolver::normalizeChannel('tt'));
    }

    #[Test]
    public function it_handles_direct_and_google_channels(): void
    {
        $this->assertSame('direct', AttributionResolver::normalizeChannel('Trafic direct'));
        $this->assertSame('google', AttributionResolver::normalizeChannel('google.com'));
    }
}

