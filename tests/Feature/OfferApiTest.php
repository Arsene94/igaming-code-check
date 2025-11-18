<?php

namespace Tests\Feature;

use App\Models\Offer;
use App\Models\OfferTranslation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class OfferApiTest extends TestCase
{
    use RefreshDatabase;

    private function createTokenUser(): string
    {
        $user = User::create([
            'first_name' => 'Test',
            'last_name' => 'User',
            'email' => 'user'.uniqid().'@example.com',
            'username' => 'user'.uniqid(),
            'password' => Hash::make('secret123'),
        ]);

        return $user->createToken('api')->plainTextToken;
    }

    public function test_public_listing_returns_only_active_published_offers(): void
    {
        Offer::factory()->published()->create([
            'title' => 'Oferta activă',
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addDays(2),
        ]);
        Offer::factory()->scheduled()->create([
            'title' => 'Oferta viitoare',
        ]);
        Offer::factory()->create([
            'title' => 'Oferta draft',
            'status' => Offer::STATUS_DRAFT,
        ]);
        Offer::factory()->create([
            'title' => 'Oferta arhivată',
            'status' => Offer::STATUS_ARCHIVED,
        ]);

        $response = $this->getJson('/api/offers?audience=public');

        $response->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', 'Oferta activă');
    }

    public function test_public_listing_returns_translated_content_when_lang_provided(): void
    {
        $offer = Offer::factory()->published()->create([
            'title' => 'Oferta activă',
            'description' => 'Descrierea în română',
            'discount_label' => 'Reducere',
            'primary_cta_label' => 'Rezervă acum',
        ]);

        OfferTranslation::create([
            'lang_code' => 'en',
            'dacars_offers_id' => $offer->id,
            'title' => 'Active offer',
            'description' => 'English description',
            'discount_label' => 'Discount',
            'primary_cta_label' => 'Book now',
        ]);

        $response = $this->getJson('/api/offers/en?audience=public');

        $response->assertOk()
            ->assertJsonPath('data.0.title', 'Active offer')
            ->assertJsonPath('data.0.description', 'English description')
            ->assertJsonPath('data.0.discount_label', 'Discount')
            ->assertJsonPath('data.0.primary_cta_label', 'Book now');
    }

    public function test_admin_audience_requires_authentication(): void
    {
        $response = $this->getJson('/api/offers?audience=admin');

        $response->assertUnauthorized();
    }

    public function test_admin_audience_lists_all_statuses_when_authenticated(): void
    {
        Offer::factory()->published()->create(['title' => 'Oferta publicată']);
        Offer::factory()->scheduled()->create(['title' => 'Oferta programată']);
        Offer::factory()->create([
            'title' => 'Oferta draft',
            'status' => Offer::STATUS_DRAFT,
        ]);

        $token = $this->createTokenUser();

        $response = $this->withToken($token)->getJson('/api/offers?audience=admin');

        $response->assertOk();
        $titles = collect($response->json('data'))->pluck('title');
        $this->assertTrue($titles->contains('Oferta publicată'));
        $this->assertTrue($titles->contains('Oferta programată'));
        $this->assertTrue($titles->contains('Oferta draft'));
    }

    public function test_admin_can_create_offer(): void
    {
        $token = $this->createTokenUser();

        $payload = [
            'title' => 'Early booking -15%',
            'slug' => 'early-booking',
            'description' => 'Rezervările confirmate cu minim 30 de zile înainte primesc reducere.',
            'discount_label' => 'Economisești 15%',
            'offer_type' => Offer::TYPE_PERCENTAGE_DISCOUNT,
            'offer_value' => '15',
            'benefits' => ['15% reducere pentru rezervări anticipate', '1 zi gratuită la minim 5'],
            'features' => ['Anulare gratuită', 'Upgrade disponibil'],
            'icon' => 'calendar',
            'background_class' => 'bg-berkeley',
            'text_class' => 'text-white',
            'primary_cta_label' => 'Rezervă acum',
            'primary_cta_url' => '/checkout',
            'status' => Offer::STATUS_SCHEDULED,
            'starts_at' => now()->addWeek()->toIso8601String(),
            'ends_at' => now()->addWeeks(2)->toIso8601String(),
        ];

        $response = $this->withToken($token)->postJson('/api/offers', $payload);

        $response->assertCreated()
            ->assertJsonPath('data.title', 'Early booking -15%')
            ->assertJsonPath('data.status', Offer::STATUS_SCHEDULED)
            ->assertJsonPath('data.offer_type', Offer::TYPE_PERCENTAGE_DISCOUNT)
            ->assertJsonPath('data.benefits.0', '15% reducere pentru rezervări anticipate');

        $this->assertDatabaseHas('dacars_offers', [
            'slug' => 'early-booking',
            'status' => Offer::STATUS_SCHEDULED,
            'offer_type' => Offer::TYPE_PERCENTAGE_DISCOUNT,
        ]);
    }

    public function test_admin_can_update_offer(): void
    {
        $token = $this->createTokenUser();
        $offer = Offer::factory()->create([
            'title' => 'Weekend fără garanție',
            'status' => Offer::STATUS_DRAFT,
        ]);

        $payload = [
            'status' => Offer::STATUS_PUBLISHED,
            'features' => ['Asigurare inclusă', 'Șofer adițional gratuit'],
            'benefits' => ['Reducere 15% aplicată automat', 'Garanție eliminată pe perioada promoției'],
            'offer_type' => Offer::TYPE_DEPOSIT_WAIVER,
        ];

        $response = $this->withToken($token)->putJson("/api/offers/{$offer->id}", $payload);

        $response->assertOk()
            ->assertJsonPath('data.status', Offer::STATUS_PUBLISHED)
            ->assertJsonPath('data.features.0', 'Asigurare inclusă')
            ->assertJsonPath('data.benefits.0', 'Reducere 15% aplicată automat')
            ->assertJsonPath('data.offer_type', Offer::TYPE_DEPOSIT_WAIVER);

        $this->assertDatabaseHas('dacars_offers', [
            'id' => $offer->id,
            'status' => Offer::STATUS_PUBLISHED,
            'offer_type' => Offer::TYPE_DEPOSIT_WAIVER,
        ]);
    }

    public function test_admin_can_delete_offer(): void
    {
        $token = $this->createTokenUser();
        $offer = Offer::factory()->published()->create();

        $response = $this->withToken($token)->deleteJson("/api/offers/{$offer->id}");

        $response->assertOk()
            ->assertJsonPath('deleted', true);

        $this->assertDatabaseMissing('dacars_offers', [
            'id' => $offer->id,
        ]);
    }

    public function test_admin_can_manage_offer_translations(): void
    {
        $token = $this->createTokenUser();
        $offer = Offer::factory()->published()->create();

        $listResponse = $this->withToken($token)->getJson("/api/offers/{$offer->id}/translations");
        $listResponse->assertOk();
        $initialCount = count($listResponse->json());

        $upsertResponse = $this->withToken($token)->putJson("/api/offers/{$offer->id}/translations/en", [
            'title' => 'Active offer',
            'description' => 'English description',
            'discount_label' => 'Discount',
            'primary_cta_label' => 'Book now',
        ]);

        $upsertResponse->assertOk()
            ->assertJsonPath('lang_code', 'en')
            ->assertJsonPath('title', 'Active offer');

        $this->assertDatabaseHas('dacars_offers_translations', [
            'dacars_offers_id' => $offer->id,
            'lang_code' => 'en',
        ]);

        $afterUpsert = $this->withToken($token)->getJson("/api/offers/{$offer->id}/translations");
        $afterUpsert->assertOk();
        $this->assertTrue(
            collect($afterUpsert->json())->pluck('lang_code')->contains('en'),
            'Expected translations list to contain the English variant.'
        );

        $deleteResponse = $this->withToken($token)->deleteJson("/api/offers/{$offer->id}/translations/en");
        $deleteResponse->assertOk()->assertJsonPath('deleted', true);

        $afterDelete = $this->withToken($token)->getJson("/api/offers/{$offer->id}/translations");
        $afterDelete->assertOk();
        $this->assertFalse(
            collect($afterDelete->json())->pluck('lang_code')->contains('en'),
            'Expected translations list to exclude the English variant after deletion.'
        );

        $this->assertDatabaseMissing('dacars_offers_translations', [
            'dacars_offers_id' => $offer->id,
            'lang_code' => 'en',
        ]);
    }
}
