<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

use Illuminate\Contracts\Console\Kernel;

abstract class TestCase extends BaseTestCase
{
    use CreatesApplication;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ensureEnvironmentFile();
        $this->ensureContractTemplates();
    }

    public function createApplication()
    {
        $this->ensureEnvironmentFile();

        $app = require __DIR__.'/../bootstrap/app.php';
        $app->make(Kernel::class)->bootstrap();

        return $app;
    }

    private function ensureEnvironmentFile(): void
    {
        $path = dirname(__DIR__).DIRECTORY_SEPARATOR.'.env';

        if (file_exists($path)) {
            return;
        }

        $key = $_ENV['APP_KEY'] ?? getenv('APP_KEY') ?? 'base64:3s4z+6H3rx+lp/mZLrO6WtTnZPtP1w8KpJ5oQckV4p0=';
        $content = "APP_ENV=testing\nAPP_KEY={$key}\n";

        file_put_contents($path, $content);
    }

    private function ensureContractTemplates(): void
    {
        $directory = storage_path('app/public/contracts');

        if (! is_dir($directory)) {
            mkdir($directory, 0777, true);
        }

        foreach (['CuGarantie.pdf', 'FaraGarantie.pdf'] as $file) {
            $path = $directory.DIRECTORY_SEPARATOR.$file;

            if (file_exists($path)) {
                continue;
            }

            $pdf = new \setasign\Fpdi\Fpdi();
            $pdf->AddPage();
            $pdf->SetFont('Helvetica', '', 12);
            $pdf->Cell(0, 10, ucfirst(pathinfo($file, PATHINFO_FILENAME)).' template');

            file_put_contents($path, $pdf->Output('S'));
        }
    }
}
