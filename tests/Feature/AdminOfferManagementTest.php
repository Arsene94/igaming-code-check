<?php

namespace Tests\Feature;

use App\Models\Offer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminOfferManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_create_offer_with_full_payload(): void
    {
        $admin = $this->makeAdmin();
        Sanctum::actingAs($admin);

        $startsAt = now()->addDays(2)->setSecond(0)->setMicrosecond(0);
        $endsAt = now()->addDays(10)->setSecond(0)->setMicrosecond(0);

        $payload = [
            'title' => 'Promo Early Booking 25%',
            'slug' => 'promo-early-booking-25',
            'description' => 'Reducere aplicată automat pentru rezervările confirmate din timp.',
            'discount_label' => 'Economisești 25%',
            'offer_type' => Offer::TYPE_PERCENTAGE_DISCOUNT,
            'offer_value' => '25',
            'benefits' => [
                'Reducere 25% la rezervările confirmate cu 21 de zile înainte',
                'Plată avans flexibilă',
            ],
            'features' => [
                'Anulare gratuită până la 7 zile înainte de ridicare',
                'Upgrade de clasă în funcție de disponibilitate',
            ],
            'icon' => 'calendar-star',
            'background_class' => 'bg-midnight',
            'text_class' => 'text-white',
            'primary_cta_label' => 'Rezervă acum',
            'primary_cta_url' => '/checkout',
            'status' => Offer::STATUS_SCHEDULED,
            'starts_at' => $startsAt->toIso8601String(),
            'ends_at' => $endsAt->toIso8601String(),
        ];

        $response = $this->postJson('/api/offers', $payload);

        $response
            ->assertCreated()
            ->assertJsonPath('data.title', 'Promo Early Booking 25%')
            ->assertJsonPath('data.status', Offer::STATUS_SCHEDULED)
            ->assertJsonPath('data.benefits', $payload['benefits'])
            ->assertJsonPath('data.features', $payload['features'])
            ->assertJsonPath('data.starts_at', $payload['starts_at'])
            ->assertJsonPath('data.ends_at', $payload['ends_at']);

        $offer = Offer::first();

        $this->assertNotNull($offer);
        $this->assertSame($admin->id, $offer->created_by);
        $this->assertSame($admin->id, $offer->updated_by);
        $this->assertSame($payload['benefits'], $offer->benefits);
        $this->assertSame($payload['features'], $offer->features);
        $this->assertTrue($offer->starts_at->isSameSecond($startsAt));
        $this->assertTrue($offer->ends_at->isSameSecond($endsAt));
    }

    public function test_admin_can_update_offer_and_tracks_editor(): void
    {
        $author = $this->makeAdmin(['first_name' => 'Autor']);
        $offer = Offer::factory()->create([
            'title' => 'Oferta standard',
            'status' => Offer::STATUS_DRAFT,
            'benefits' => ['Ridicare rapidă', 'Livrare la hotel'],
            'features' => ['Asigurare inclusă'],
            'created_by' => $author->id,
            'updated_by' => $author->id,
        ]);

        $editor = $this->makeAdmin(['first_name' => 'Editor']);
        Sanctum::actingAs($editor);

        $startsAt = now()->subDay()->setSecond(0)->setMicrosecond(0);
        $endsAt = now()->addWeek()->setSecond(0)->setMicrosecond(0);

        $payload = [
            'title' => 'Oferta premium cu extra beneficii',
            'status' => Offer::STATUS_PUBLISHED,
            'benefits' => ['Ridicare rapidă', 'Livrare la hotel', 'Protecție extinsă inclusă'],
            'features' => ['Asigurare completă', 'Șofer adițional gratuit'],
            'offer_type' => Offer::TYPE_FREE_SERVICE_UPGRADE,
            'offer_value' => 'SUV Premium',
            'primary_cta_label' => 'Rezervă premium',
            'primary_cta_url' => '/checkout-premium',
            'starts_at' => $startsAt->toIso8601String(),
            'ends_at' => $endsAt->toIso8601String(),
        ];

        $response = $this->putJson("/api/offers/{$offer->id}", $payload);

        $response
            ->assertOk()
            ->assertJsonPath('data.title', 'Oferta premium cu extra beneficii')
            ->assertJsonPath('data.status', Offer::STATUS_PUBLISHED)
            ->assertJsonPath('data.benefits', $payload['benefits'])
            ->assertJsonPath('data.features', $payload['features'])
            ->assertJsonPath('data.offer_type', Offer::TYPE_FREE_SERVICE_UPGRADE)
            ->assertJsonPath('data.offer_value', 'SUV Premium');

        $offer->refresh();

        $this->assertSame($author->id, $offer->created_by, 'Created by should remain original author.');
        $this->assertSame($editor->id, $offer->updated_by, 'Updated by should reflect the editor.');
        $this->assertSame($payload['benefits'], $offer->benefits);
        $this->assertSame($payload['features'], $offer->features);
        $this->assertTrue($offer->starts_at->isSameSecond($startsAt));
        $this->assertTrue($offer->ends_at->isSameSecond($endsAt));
    }

    private function makeAdmin(array $overrides = []): User
    {
        return User::create(array_merge([
            'first_name' => 'Test',
            'last_name' => 'Admin',
            'email' => Str::lower(Str::uuid().'@example.com'),
            'username' => 'admin_'.Str::random(6),
            'password' => Hash::make('secret123'),
            'super_user' => true,
        ], $overrides));
    }
}
