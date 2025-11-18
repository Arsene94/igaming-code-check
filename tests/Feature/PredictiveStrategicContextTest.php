<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PredictiveStrategicContextTest extends TestCase
{
    use RefreshDatabase;

    /** @test */
    public function it_returns_fallback_context_when_no_data_exists(): void
    {
        config(['services.openai.key' => '']);

        $response = $this->getJson('/api/analytics/predictive/context');

        $response
            ->assertOk()
            ->assertJsonStructure([
                'rezumat',
                'oportunitati',
                'riscuri',
                'actiuni',
            ]);

        $this->assertStringContainsString(
            'Nu există suficiente date istorice',
            $response->json('rezumat')
        );

        $this->assertIsArray($response->json('oportunitati'));
        $this->assertSame('Oportunități cheie', $response->json('oportunitati.0'));
        $this->assertGreaterThanOrEqual(4, count($response->json('oportunitati')));

        $this->assertIsArray($response->json('riscuri'));
        $this->assertSame('Riscuri anticipate', $response->json('riscuri.0'));
        $this->assertGreaterThanOrEqual(4, count($response->json('riscuri')));

        $this->assertIsArray($response->json('actiuni'));
        $this->assertSame('Acțiuni recomandate', $response->json('actiuni.0'));
        $this->assertCount(6, $response->json('actiuni'));
    }
}
