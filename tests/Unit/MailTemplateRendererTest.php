<?php

namespace Tests\Unit;

use App\Support\Mail\MailTemplateRenderer;
use PHPUnit\Framework\TestCase;

class TestMailTemplateRenderer extends MailTemplateRenderer
{
    public function __construct()
    {
        parent::__construct(__DIR__);
    }

    public function renderTemplate(string $template, array $context = []): string
    {
        return $this->renderString($template, $context);
    }
}

class MailTemplateRendererTest extends TestCase
{
    private TestMailTemplateRenderer $renderer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->renderer = new TestMailTemplateRenderer;
    }

    public function test_it_supports_greater_than_conditions(): void
    {
        $template = '{% if total_services_raw > 0 %}visible{% endif %}';

        $this->assertSame(
            'visible',
            trim($this->renderer->renderTemplate($template, ['total_services_raw' => 25]))
        );

        $this->assertSame(
            '',
            trim($this->renderer->renderTemplate($template, ['total_services_raw' => 0]))
        );
    }

    public function test_it_supports_less_than_or_equal_conditions(): void
    {
        $template = '{% if total_services_raw <= 0 %}hidden{% endif %}';

        $this->assertSame(
            'hidden',
            trim($this->renderer->renderTemplate($template, ['total_services_raw' => 0]))
        );

        $this->assertSame(
            '',
            trim($this->renderer->renderTemplate($template, ['total_services_raw' => 5]))
        );
    }
}
