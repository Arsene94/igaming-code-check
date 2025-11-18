<?php

namespace Tests\Feature;

use App\Models\BlogCategory;
use App\Models\BlogPost;
use App\Models\BlogTag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class BlogPostImageUploadTest extends TestCase
{
    use RefreshDatabase;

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
            'name' => 'News',
            'description' => 'Latest updates',
        ]);
    }

    private function createAuthor(string $firstName = 'Mihai', string $lastName = 'Ionescu'): User
    {
        $unique = uniqid();

        return User::create([
            'first_name' => $firstName,
            'last_name' => $lastName,
            'email' => sprintf('author%s@example.com', $unique),
            'username' => 'author'.$unique,
            'password' => Hash::make('secret123'),
        ]);
    }

    private function buildMultipartBody(string $boundary, array $parts): string
    {
        $body = '';

        foreach ($parts as $part) {
            $body .= "--{$boundary}\r\n";
            $body .= sprintf('Content-Disposition: form-data; name="%s"', $part['name']);

            if (isset($part['filename'])) {
                $body .= sprintf('; filename="%s"', $part['filename']);
            }

            $body .= "\r\n";

            if (isset($part['mime'])) {
                $body .= sprintf("Content-Type: %s\r\n", $part['mime']);
            }

            $body .= "\r\n";
            $body .= $part['contents']."\r\n";
        }

        return $body."--{$boundary}--\r\n";
    }

    public function test_can_store_image_from_form_data_when_creating_blog_post(): void
    {
        Storage::fake('public');

        $token = $this->actingAsAdmin();
        $category = $this->createCategory();
        $author = $this->createAuthor();

        $file = UploadedFile::fake()->image('cover.jpg', 1200, 630);

        $response = $this->withToken($token)->post('/api/blog-posts', [
            'category_id' => $category->id,
            'author_id' => $author->id,
            'title' => 'Prima postare',
            'excerpt' => 'Un rezumat scurt',
            'image' => $file,
            'content' => '<p>Conținut blog</p>',
            'status' => 'published',
        ]);

        $response->assertCreated();

        $post = BlogPost::findOrFail($response->json('data.id'));

        Storage::disk('public')->assertExists($post->image);
        $this->assertSame(Storage::disk('public')->url($post->image), $response->json('data.image'));
        $this->assertDatabaseHas('blog_posts', [
            'id' => $post->id,
            'image' => $post->image,
        ]);
    }

    public function test_can_replace_existing_image_via_form_data_update(): void
    {
        Storage::fake('public');

        $token = $this->actingAsAdmin();
        $category = $this->createCategory();
        $author = $this->createAuthor('Maria', 'Popescu');

        Storage::disk('public')->put('blog/original.jpg', 'old-image');

        $post = BlogPost::create([
            'category_id' => $category->id,
            'author_id' => $author->id,
            'title' => 'Postare existentă',
            'excerpt' => 'Rezumat vechi',
            'image' => 'blog/original.jpg',
            'content' => '<p>Conținut vechi</p>',
            'status' => 'draft',
        ]);

        $newFile = UploadedFile::fake()->image('new-cover.jpg');

        $response = $this->withToken($token)->post("/api/blog-posts/{$post->id}", [
            '_method' => 'PUT',
            'title' => 'Postare actualizată',
            'image' => $newFile,
        ]);

        $response->assertOk();

        $post->refresh();

        Storage::disk('public')->assertMissing('blog/original.jpg');
        Storage::disk('public')->assertExists($post->image);
        $this->assertSame(Storage::disk('public')->url($post->image), $response->json('data.image'));
    }

    public function test_can_remove_existing_image_when_null_is_submitted(): void
    {
        Storage::fake('public');

        $token = $this->actingAsAdmin();
        $category = $this->createCategory();
        $author = $this->createAuthor('Irina', 'Georgescu');

        Storage::disk('public')->put('blog/original.jpg', 'old-image');

        $post = BlogPost::create([
            'category_id' => $category->id,
            'author_id' => $author->id,
            'title' => 'Postare existentă',
            'excerpt' => 'Rezumat vechi',
            'image' => 'blog/original.jpg',
            'content' => '<p>Conținut vechi</p>',
            'status' => 'draft',
        ]);

        $response = $this->withToken($token)->post("/api/blog-posts/{$post->id}", [
            '_method' => 'PUT',
            'image' => 'null',
        ]);

        $response->assertOk();

        $post->refresh();

        $this->assertNull($post->image);
        Storage::disk('public')->assertMissing('blog/original.jpg');
        $this->assertNull($response->json('data.image'));
    }

    public function test_put_multipart_request_is_parsed_and_persists_payload(): void
    {
        Storage::fake('public');

        $token = $this->actingAsAdmin();
        $category = $this->createCategory();
        $author = $this->createAuthor('Elena', 'Marin');

        $tagA = BlogTag::create([
            'name' => 'Tech',
            'description' => 'Tech news',
        ]);

        $tagB = BlogTag::create([
            'name' => 'Lifestyle',
            'description' => 'Lifestyle tips',
        ]);

        Storage::disk('public')->put('blog/original.jpg', 'old-image');

        $post = BlogPost::create([
            'category_id' => $category->id,
            'author_id' => $author->id,
            'title' => 'Postare existentă',
            'excerpt' => 'Rezumat vechi',
            'image' => 'blog/original.jpg',
            'content' => '<p>Conținut vechi</p>',
            'status' => 'draft',
        ]);

        $boundary = '----LaravelBoundary'.Str::random(16);
        $imageContents = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8/5+hHgAHggJ/P+WXBQAAAABJRU5ErkJggg==');

        $body = $this->buildMultipartBody($boundary, [
            ['name' => 'title', 'contents' => 'Postare PUT'],
            ['name' => 'excerpt', 'contents' => 'Rezumat nou'],
            ['name' => 'content', 'contents' => '<p>Conținut nou</p>'],
            ['name' => 'status', 'contents' => 'published'],
            ['name' => 'tag_ids[]', 'contents' => (string) $tagA->id],
            ['name' => 'tag_ids[]', 'contents' => (string) $tagB->id],
            ['name' => 'image', 'filename' => 'noua-imagine.png', 'mime' => 'image/png', 'contents' => $imageContents],
        ]);

        $response = $this->withToken($token)->call(
            'PUT',
            "/api/blog-posts/{$post->id}",
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => "multipart/form-data; boundary={$boundary}",
                'HTTP_CONTENT_TYPE' => "multipart/form-data; boundary={$boundary}",
                'HTTP_AUTHORIZATION' => 'Bearer '.$token,
                'HTTP_ACCEPT' => 'application/json',
            ],
            $body
        );

        $response->assertOk();

        $post->refresh();

        $this->assertSame('Postare PUT', $post->title);
        $this->assertSame('Rezumat nou', $post->excerpt);
        $this->assertSame('<p>Conținut nou</p>', $post->content);
        $this->assertSame('published', $post->status);
        $this->assertEqualsCanonicalizing([$tagA->id, $tagB->id], $post->tags()->pluck('blog_tags.id')->all());

        Storage::disk('public')->assertMissing('blog/original.jpg');
        Storage::disk('public')->assertExists($post->image);
        $this->assertSame($imageContents, Storage::disk('public')->get($post->image));

        $this->assertSame(Storage::disk('public')->url($post->image), $response->json('data.image'));
    }
}
