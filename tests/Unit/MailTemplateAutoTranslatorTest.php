<?php

namespace Tests\Unit;

use App\Services\Mail\MailTemplateAutoTranslator;
use App\Services\TranslationService;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

class MailTemplateAutoTranslatorTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_saves_translated_templates_for_each_language(): void
    {
        config(['services.openai.key' => 'test-key']);
        config(['dacars.translation_source_language' => 'ro']);
        config(['dacars.translation_languages' => ['en', 'de']]);

        $translator = Mockery::mock(TranslationService::class);
        $translator->shouldReceive('translate')
            ->once()
            ->with('Salutare {{ name }}', 'en', true)
            ->andReturn('Hello {{ name }}');
        $translator->shouldReceive('translate')
            ->once()
            ->with('Salutare {{ name }}', 'de', true)
            ->andReturn('Hallo {{ name }}');

        $service = new MailTemplateAutoTranslator($translator, app(Filesystem::class));
        $service->maybeTranslate('booking.request', 'Salutare {{ name }}');

        $this->assertDatabaseHas('mail_template_translations', [
            'template' => 'booking.request',
            'lang_code' => 'en',
            'contents' => 'Hello {{ name }}',
        ]);

        $this->assertDatabaseHas('mail_template_translations', [
            'template' => 'booking.request',
            'lang_code' => 'de',
            'contents' => 'Hallo {{ name }}',
        ]);
    }

    public function test_it_skips_when_openai_key_missing(): void
    {
        config(['services.openai.key' => '']);
        config(['dacars.translation_languages' => ['en']]);

        $translator = Mockery::mock(TranslationService::class);
        $translator->shouldReceive('translate')->never();

        $service = new MailTemplateAutoTranslator($translator, app(Filesystem::class));
        $service->maybeTranslate('booking.request', 'Salutare {{ name }}');

        $this->assertDatabaseCount('mail_template_translations', 0);
    }

    public function test_it_translates_included_templates(): void
    {
        config(['services.openai.key' => 'test-key']);
        config(['dacars.translation_source_language' => 'ro']);
        config(['dacars.translation_languages' => ['en']]);

        $basePath = storage_path('framework/testing/mail-templates');
        $files = app(Filesystem::class);
        $files->deleteDirectory($basePath);
        $files->ensureDirectoryExists($basePath.'/booking');
        $files->put($basePath.'/booking/base_email.twig', 'Rezervarea este confirmată!');

        $translator = Mockery::mock(TranslationService::class);
        $translator->shouldReceive('translate')
            ->once()
            ->with("{#\n{}\n#}{% include 'booking/base_email.twig' %}", 'en', true)
            ->andReturn("{#\n{}\n#}{% include 'booking/base_email.twig' %}");

        $translator->shouldReceive('translate')
            ->once()
            ->with('Rezervarea este confirmată!', 'en', true)
            ->andReturn('The reservation is confirmed!');

        $service = new MailTemplateAutoTranslator($translator, $files, $basePath);
        $service->maybeTranslate('booking.request', "{#\n{}\n#}{% include 'booking/base_email.twig' %}");

        $this->assertDatabaseHas('mail_template_translations', [
            'template' => 'booking.request',
            'lang_code' => 'en',
            'contents' => "{#\n{}\n#}{% include 'booking/base_email.twig' %}",
        ]);

        $this->assertDatabaseHas('mail_template_translations', [
            'template' => 'booking.base_email',
            'lang_code' => 'en',
            'contents' => 'The reservation is confirmed!',
        ]);

        $files->deleteDirectory($basePath);
    }
}
