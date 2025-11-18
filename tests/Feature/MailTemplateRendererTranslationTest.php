<?php

namespace Tests\Feature;

use App\Models\MailTemplateTranslation;
use App\Support\Mail\MailTemplateRenderer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MailTemplateRendererTranslationTest extends TestCase
{
    use RefreshDatabase;

    protected MailTemplateRenderer $renderer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->renderer = new MailTemplateRenderer(base_path('tests/Fixtures/emails'));
    }

    public function test_it_renders_default_template_when_no_translation_exists(): void
    {
        $html = $this->renderer->render('welcome', ['name' => 'Ana']);

        $this->assertStringContainsString('Salut Ana', $html);
        $this->assertStringContainsString('La revedere!', $html);
    }

    public function test_it_uses_translated_contents_for_requested_locale(): void
    {
        MailTemplateTranslation::query()->create([
            'template' => 'welcome',
            'lang_code' => 'en',
            'contents' => "<p>Hello {{ name }}</p>\n{% include 'partials/footer' %}\n",
        ]);

        MailTemplateTranslation::query()->create([
            'template' => 'partials.footer',
            'lang_code' => 'en',
            'contents' => "<p>Goodbye!</p>\n",
        ]);

        $html = $this->renderer->render('welcome', ['name' => 'Ana'], 'en');

        $this->assertStringContainsString('Hello Ana', $html);
        $this->assertStringContainsString('Goodbye!', $html);
        $this->assertStringNotContainsString('Salut', $html);
    }
}
