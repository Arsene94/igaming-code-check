<?php

namespace Tests\Feature;

use App\Models\BlogCategory;
use App\Models\BlogPost;
use App\Models\Faq;
use App\Models\FaqCategory;
use App\Models\Offer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class BlogPostMetaAndRelationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_can_persist_social_meta_and_related_records(): void
    {
        $token = $this->actingAsAdmin();
        $category = $this->createCategory();
        $author = $this->createAuthor();
        $offerA = $this->createOffer('Reducere 15% Otopeni');
        $offerB = $this->createOffer('Upgrade SUV Premium');
        $faq = $this->createFaq('În cât timp predau mașina?', 'Predarea durează aproximativ 5 minute la terminalul Sosiri.');

        $payload = [
            'category_id' => $category->id,
            'author_id' => $author->id,
            'title' => 'Ghid social media pentru Otopeni',
            'excerpt' => 'Rezumat pentru share pe rețelele sociale.',
            'content' => '<p>Conținut complet pentru articol.</p>',
            'status' => 'published',
            'meta_title' => 'DaCars Otopeni – Predare în 5 minute',
            'meta_description' => 'Închirieri auto rapide lângă Aeroportul Henri Coandă, fără birocrație.',
            'og_type' => 'website',
            'og_title' => 'DaCars Otopeni – Închirieri auto rapide, predare în 5 minute',
            'og_description' => 'Predare ultrarapidă la terminalul Sosiri.',
            'og_image' => 'https://dacars.ro/static/og/otopeni-rent-a-car.jpg',
            'og_url' => 'https://dacars.ro/otopeni-rent-a-car-rapid',
            'twitter_card' => 'summary_large_image',
            'twitter_title' => 'DaCars Otopeni – Predare în 5 minute, fără birocrație',
            'twitter_description' => 'Închirieri auto rapide lângă Aeroportul Henri Coandă.',
            'twitter_image' => 'https://dacars.ro/static/og/otopeni-rent-a-car.jpg',
            'offer_ids' => [$offerA->id, $offerB->id],
            'faq_ids' => [$faq->id],
        ];

        $response = $this->withToken($token)->postJson('/api/blog-posts', $payload);

        $response->assertCreated()
            ->assertJsonPath('data.meta_title', $payload['meta_title'])
            ->assertJsonPath('data.og_url', $payload['og_url'])
            ->assertJsonPath('data.twitter_card', $payload['twitter_card']);

        $post = BlogPost::findOrFail($response->json('data.id'));
        $this->assertSame($payload['meta_title'], $post->meta_title);
        $this->assertSame($payload['og_title'], $post->og_title);
        $this->assertSame($payload['twitter_description'], $post->twitter_description);

        $this->assertDatabaseHas('blog_post_offer', [
            'blog_post_id' => $post->id,
            'offer_id' => $offerA->id,
        ]);
        $this->assertDatabaseHas('blog_post_offer', [
            'blog_post_id' => $post->id,
            'offer_id' => $offerB->id,
        ]);
        $this->assertDatabaseHas('blog_post_faq', [
            'blog_post_id' => $post->id,
            'faq_id' => $faq->id,
        ]);

        $offerIds = collect($response->json('data.offers'))->pluck('id')->all();
        $this->assertEqualsCanonicalizing([$offerA->id, $offerB->id], $offerIds);

        $faqIds = collect($response->json('data.faqs'))->pluck('id')->all();
        $this->assertEquals([$faq->id], $faqIds);
    }

    private function actingAsAdmin(): string
    {
        $user = User::create([
            'first_name' => 'Ana',
            'last_name' => 'Pop',
            'email' => 'admin'.uniqid().'@example.com',
            'username' => 'admin'.uniqid(),
            'password' => Hash::make('secret123'),
        ]);

        return $user->createToken('api')->plainTextToken;
    }

    private function createCategory(): BlogCategory
    {
        return BlogCategory::create([
            'name' => 'Travel Guides',
            'description' => 'Itinerarii și recomandări pentru vacanțe auto.',
        ]);
    }

    private function createAuthor(): User
    {
        $unique = uniqid();

        return User::create([
            'first_name' => 'Mihai',
            'last_name' => 'Ionescu',
            'email' => sprintf('author%s@example.com', $unique),
            'username' => 'author'.$unique,
            'password' => Hash::make('secret123'),
        ]);
    }

    private function createOffer(string $title): Offer
    {
        $slug = Str::slug($title.'-'.Str::random(6));

        return Offer::create([
            'title' => $title,
            'slug' => $slug,
            'description' => 'Ofertă disponibilă pentru clienții care ridică mașina din Otopeni.',
            'discount_label' => '-15%',
            'offer_type' => Offer::TYPE_PERCENTAGE_DISCOUNT,
            'status' => Offer::STATUS_PUBLISHED,
        ]);
    }

    private function createFaq(string $question, string $answer): Faq
    {
        $category = FaqCategory::create([
            'name' => 'Ridicare mașină',
            'description' => 'Întrebări frecvente despre predare și preluare.',
            'status' => 'published',
        ]);

        return Faq::create([
            'question' => $question,
            'answer' => $answer,
            'category_id' => $category->id,
            'status' => 'published',
        ]);
    }
}
