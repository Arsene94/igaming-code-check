<?php

namespace App\Services\Mail;

use App\Models\MailTemplateSetting;
use Illuminate\Contracts\Filesystem\FileNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

class MailTemplateMetadata
{
    protected string $disk;

    protected string $directory;

    public function __construct(private readonly MailTemplateEditor $editor)
    {
        $this->disk = (string) config('mail-templates.attachments.disk', 'public');
        $this->directory = (string) config('mail-templates.attachments.directory', 'mail-template-attachments');
    }

    public function metadataFor(string $template): array
    {
        $normalized = $this->editor->normalizeTemplateKey($template);
        $record = $this->firstRecordForTemplate($normalized);

        return $this->formatRecord($normalized, $record);
    }

    /**
     * @param  array<int, string>  $templates
     * @return array<string, array<string, mixed>>
     */
    public function metadataForMany(array $templates): array
    {
        $normalized = array_map(fn ($template) => $this->editor->normalizeTemplateKey($template), $templates);
        $records = $this->recordsForTemplates($normalized);

        $response = [];
        foreach ($normalized as $key) {
            /** @var MailTemplateSetting|null $record */
            $record = $records[$key] ?? null;
            $response[$key] = $this->formatRecord($key, $record);
        }

        return $response;
    }

    public function updateMetadata(string $template, array $attributes): array
    {
        $normalized = $this->editor->normalizeTemplateKey($template);
        $record = $this->firstOrNewRecord($normalized);

        if (array_key_exists('title', $attributes)) {
            $record->title = $this->cleanValue($attributes['title']);
        }

        if (array_key_exists('subject', $attributes)) {
            $record->subject = $this->cleanValue($attributes['subject']);
        }

        $record->save();

        return $this->formatRecord($normalized, $record);
    }

    public function addAttachment(string $template, UploadedFile $file, ?bool $withDeposit = null): array
    {
        $normalized = $this->editor->normalizeTemplateKey($template);
        $this->ensureTemplateExists($normalized);

        $record = $this->firstOrCreateRecord($normalized);

        $id = (string) Str::uuid();
        $directory = trim($this->directory.'/'.str_replace('.', '/', $normalized), '/');
        $filename = $id.'_'.($file->getClientOriginalName() ?: $file->hashName());
        $path = $file->storeAs($directory, $filename, $this->disk);

        $attachment = [
            'id' => $id,
            'name' => $file->getClientOriginalName() ?: $filename,
            'disk' => $this->disk,
            'path' => $path,
            'size' => $file->getSize(),
            'mime_type' => $file->getClientMimeType() ?: $file->getMimeType() ?: 'application/octet-stream',
            'with_deposit' => $this->normalizeWithDepositValue($withDeposit),
        ];

        $current = $record->attachments ?? [];
        $current[] = $attachment;
        $record->attachments = array_values($current);
        $record->save();

        return $this->formatAttachmentForResponse($attachment);
    }

    public function deleteAttachment(string $template, string $attachmentId): bool
    {
        $normalized = $this->editor->normalizeTemplateKey($template);
        $record = $this->firstRecordForTemplate($normalized);

        if (! $record) {
            return false;
        }

        $attachments = $record->attachments ?? [];
        $updated = [];
        $removed = false;

        foreach ($attachments as $attachment) {
            if (($attachment['id'] ?? null) === $attachmentId) {
                $disk = $attachment['disk'] ?? $this->disk;
                $path = $attachment['path'] ?? null;
                if ($path && Storage::disk($disk)->exists($path)) {
                    Storage::disk($disk)->delete($path);
                }
                $removed = true;

                continue;
            }

            $updated[] = $attachment;
        }

        if ($removed) {
            $record->attachments = array_values($updated);
            $record->save();
        }

        return $removed;
    }

    public function attachmentsForResponse(string $template): array
    {
        $normalized = $this->editor->normalizeTemplateKey($template);
        $record = $this->firstRecordForTemplate($normalized);

        return $this->formatAttachmentsForResponse($record?->attachments ?? []);
    }

    public function metadataForMail(string $template, mixed $withDeposit = null): array
    {
        $normalized = $this->editor->normalizeTemplateKey($template);
        $record = $this->firstRecordForTemplate($normalized);
        $withDepositFlag = $this->normalizeWithDepositValue($withDeposit);
        $translated = $record?->translated();

        return [
            'subject' => $translated['subject'] ?? ($record?->subject ? (string) $record->subject : null),
            'attachments' => $this->formatAttachmentsForMail($record?->attachments ?? [], $withDepositFlag),
        ];
    }

    protected function firstRecordForTemplate(string $template): ?MailTemplateSetting
    {
        if (! $this->tableExists()) {
            return null;
        }

        try {
            return MailTemplateSetting::query()
                ->with('translations')
                ->where('template', $template)
                ->first();
        } catch (QueryException $exception) {
            return null;
        } catch (\Throwable $exception) {
            return null;
        }
    }

    /**
     * @param  array<int, string>  $templates
     * @return array<string, MailTemplateSetting|null>
     */
    protected function recordsForTemplates(array $templates): array
    {
        if (! $this->tableExists()) {
            return [];
        }

        try {
            return MailTemplateSetting::query()
                ->with('translations')
                ->whereIn('template', $templates)
                ->get()
                ->keyBy('template')
                ->all();
        } catch (QueryException $exception) {
            return [];
        } catch (\Throwable $exception) {
            return [];
        }
    }

    protected function firstOrNewRecord(string $template): MailTemplateSetting
    {
        if (! $this->tableExists()) {
            throw new RuntimeException('Mail template settings table is missing. Run migrations to enable editing.');
        }

        try {
            return MailTemplateSetting::query()->firstOrNew(['template' => $template]);
        } catch (QueryException $exception) {
            throw new RuntimeException('Mail template settings table is not accessible.');
        }
    }

    protected function firstOrCreateRecord(string $template): MailTemplateSetting
    {
        if (! $this->tableExists()) {
            throw new RuntimeException('Mail template settings table is missing. Run migrations to enable attachments.');
        }

        try {
            return MailTemplateSetting::query()->firstOrCreate(['template' => $template]);
        } catch (QueryException $exception) {
            throw new RuntimeException('Mail template settings table is not accessible.');
        }
    }

    protected function tableExists(): bool
    {
        try {
            $table = (new MailTemplateSetting)->getTable();

            return Schema::hasTable($table);
        } catch (\Throwable $exception) {
            return false;
        }
    }

    protected function formatRecord(string $template, ?MailTemplateSetting $record): array
    {
        $translated = $record?->translated();

        return [
            'template' => $template,
            'title' => $translated['title'] ?? $record?->title,
            'subject' => $translated['subject'] ?? $record?->subject,
            'attachments' => $this->formatAttachmentsForResponse($record?->attachments ?? []),
            'updated_at' => $record?->updated_at?->toIso8601String(),
        ];
    }

    protected function formatAttachmentsForResponse(array $attachments): array
    {
        return array_map(fn ($attachment) => $this->formatAttachmentForResponse($attachment), $attachments);
    }

    protected function formatAttachmentForResponse(array $attachment): array
    {
        $disk = $attachment['disk'] ?? $this->disk;
        $path = $attachment['path'] ?? null;
        $url = null;

        if ($path) {
            try {
                $url = Storage::disk($disk)->url($path);
            } catch (\Throwable $e) {
                $url = null;
            }
        }

        return [
            'id' => $attachment['id'] ?? null,
            'name' => $attachment['name'] ?? ($path ? basename($path) : null),
            'size' => $attachment['size'] ?? null,
            'mime_type' => $attachment['mime_type'] ?? null,
            'url' => $url,
            'with_deposit' => $this->normalizeWithDepositValue($attachment['with_deposit'] ?? null),
        ];
    }

    protected function formatAttachmentsForMail(array $attachments, ?bool $withDeposit = null): array
    {
        $usable = [];

        foreach ($attachments as $attachment) {
            $requiredDeposit = $this->normalizeWithDepositValue($attachment['with_deposit'] ?? null);

            if ($withDeposit !== null && $requiredDeposit !== null && $requiredDeposit !== $withDeposit) {
                continue;
            }

            $disk = $attachment['disk'] ?? $this->disk;
            $path = $attachment['path'] ?? null;

            if (! $path || ! Storage::disk($disk)->exists($path)) {
                continue;
            }

            $usable[] = [
                'disk' => $disk,
                'path' => $path,
                'name' => $attachment['name'] ?? basename($path),
                'mime_type' => $attachment['mime_type'] ?? null,
            ];
        }

        return $usable;
    }

    protected function normalizeWithDepositValue(mixed $value): ?bool
    {
        if (is_null($value)) {
            return null;
        }

        if (is_bool($value)) {
            return $value;
        }

        if ($value === '') {
            return null;
        }

        $filtered = filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);

        return $filtered;
    }

    protected function ensureTemplateExists(string $normalized): void
    {
        try {
            $this->editor->assertTemplateExists($normalized);
        } catch (FileNotFoundException $exception) {
            throw $exception;
        }
    }

    protected function cleanValue(mixed $value): ?string
    {
        if (is_null($value)) {
            return null;
        }

        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
