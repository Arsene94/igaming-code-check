<?php

namespace Tests\Unit;

use App\Models\MailTemplateSetting;
use App\Services\Mail\MailTemplateMetadata;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MailTemplateMetadataTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_filters_attachments_based_on_with_deposit_flag(): void
    {
        Storage::fake('public');

        $template = 'booking.test';

        $attachments = [
            [
                'id' => 'general',
                'disk' => 'public',
                'path' => 'mail-template-attachments/general.pdf',
                'name' => 'General',
                'mime_type' => 'application/pdf',
                'with_deposit' => null,
            ],
            [
                'id' => 'with',
                'disk' => 'public',
                'path' => 'mail-template-attachments/with-deposit.pdf',
                'name' => 'With deposit',
                'mime_type' => 'application/pdf',
                'with_deposit' => true,
            ],
            [
                'id' => 'without',
                'disk' => 'public',
                'path' => 'mail-template-attachments/without-deposit.pdf',
                'name' => 'Without deposit',
                'mime_type' => 'application/pdf',
                'with_deposit' => false,
            ],
        ];

        foreach ($attachments as $attachment) {
            Storage::disk('public')->put($attachment['path'], 'pdf');
        }

        MailTemplateSetting::query()->create([
            'template' => $template,
            'attachments' => $attachments,
        ]);

        $metadata = app(MailTemplateMetadata::class);

        $allAttachments = $metadata->metadataForMail($template);
        $this->assertCount(3, $allAttachments['attachments']);

        $emptyFilterAttachments = $metadata->metadataForMail($template, '')['attachments'];
        $this->assertCount(3, $emptyFilterAttachments);

        $depositAttachments = $metadata->metadataForMail($template, true)['attachments'];
        $this->assertSame(
            [
                'mail-template-attachments/general.pdf',
                'mail-template-attachments/with-deposit.pdf',
            ],
            array_column($depositAttachments, 'path')
        );

        $stringDepositAttachments = $metadata->metadataForMail($template, '1')['attachments'];
        $this->assertSame(
            [
                'mail-template-attachments/general.pdf',
                'mail-template-attachments/with-deposit.pdf',
            ],
            array_column($stringDepositAttachments, 'path')
        );

        $noDepositAttachments = $metadata->metadataForMail($template, false)['attachments'];
        $this->assertSame(
            [
                'mail-template-attachments/general.pdf',
                'mail-template-attachments/without-deposit.pdf',
            ],
            array_column($noDepositAttachments, 'path')
        );

        $stringNoDepositAttachments = $metadata->metadataForMail($template, '0')['attachments'];
        $this->assertSame(
            [
                'mail-template-attachments/general.pdf',
                'mail-template-attachments/without-deposit.pdf',
            ],
            array_column($stringNoDepositAttachments, 'path')
        );

        $responseAttachments = $metadata->attachmentsForResponse($template);
        $this->assertSame(
            [null, true, false],
            array_map(static fn (array $attachment) => $attachment['with_deposit'], $responseAttachments)
        );
    }
}
