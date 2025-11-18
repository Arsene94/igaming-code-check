<?php

namespace App\Http\Controllers\API\Admin;

use App\Http\Controllers\Controller;
use App\Models\MailTemplateSetting;
use App\Models\MailTemplateSettingTranslation;
use App\Models\MailTemplateTranslation;
use App\Services\Mail\MailTemplateEditor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use InvalidArgumentException;

class MailTemplateTranslationController extends Controller
{
    public function __construct(private readonly MailTemplateEditor $editor) {}

    public function index(string $template): JsonResponse
    {
        $normalized = $this->normalizeTemplate($template);
        if (! $normalized) {
            return response()->json([]);
        }

        $setting = MailTemplateSetting::query()
            ->where('template', $normalized)
            ->first();

        $metadata = $setting
            ? MailTemplateSettingTranslation::query()
                ->where('mail_template_setting_id', $setting->id)
                ->get()
            : collect();

        $contents = MailTemplateTranslation::query()
            ->where('template', $normalized)
            ->get();

        $merged = $this->mergeTranslations($metadata, $contents);

        return response()->json(array_values($merged));
    }

    public function upsert(Request $request, string $template, string $lang): JsonResponse
    {
        $normalized = $this->normalizeTemplate($template);
        if (! $normalized) {
            return response()->json(['message' => 'Invalid template.'], 422);
        }

        $setting = MailTemplateSetting::query()->firstOrCreate(['template' => $normalized]);

        $validated = $request->validate([
            'title' => 'sometimes|nullable|string|max:190',
            'subject' => 'sometimes|nullable|string|max:190',
            'contents' => 'sometimes|nullable|string',
        ]);

        $payload = Arr::only($validated, ['title', 'subject']);

        $metadataTranslation = null;
        if ($payload !== []) {
            $metadataTranslation = MailTemplateSettingTranslation::query()->updateOrCreate(
                ['lang_code' => $lang, 'mail_template_setting_id' => $setting->id],
                $payload
            );
        } else {
            $metadataTranslation = MailTemplateSettingTranslation::query()
                ->where('lang_code', $lang)
                ->where('mail_template_setting_id', $setting->id)
                ->first();
        }

        $contentTranslation = null;
        if (array_key_exists('contents', $validated)) {
            $contentValue = $validated['contents'];
            if ($contentValue === null || $contentValue === '') {
                MailTemplateTranslation::query()
                    ->where('template', $normalized)
                    ->where('lang_code', $lang)
                    ->delete();
            } else {
                $contentTranslation = MailTemplateTranslation::query()->updateOrCreate(
                    ['template' => $normalized, 'lang_code' => $lang],
                    ['contents' => $contentValue]
                );
            }
        } else {
            $contentTranslation = MailTemplateTranslation::query()
                ->where('template', $normalized)
                ->where('lang_code', $lang)
                ->first();
        }

        return response()->json([
            'lang_code' => $lang,
            'title' => $metadataTranslation?->title,
            'subject' => $metadataTranslation?->subject,
            'contents' => $contentTranslation?->contents,
        ]);
    }

    public function destroy(string $template, string $lang): JsonResponse
    {
        $normalized = $this->normalizeTemplate($template);
        if (! $normalized) {
            return response()->json(['deleted' => true]);
        }

        $setting = MailTemplateSetting::query()->where('template', $normalized)->first();

        if ($setting) {
            MailTemplateSettingTranslation::query()
                ->where('lang_code', $lang)
                ->where('mail_template_setting_id', $setting->id)
                ->delete();
        }

        MailTemplateTranslation::query()
            ->where('template', $normalized)
            ->where('lang_code', $lang)
            ->delete();

        return response()->json(['deleted' => true]);
    }

    private function normalizeTemplate(string $template): ?string
    {
        try {
            return $this->editor->normalizeTemplateKey($template);
        } catch (InvalidArgumentException $exception) {
            return null;
        }
    }

    private function mergeTranslations($metadata, $contents): array
    {
        $translations = [];

        foreach ($metadata as $row) {
            $current = $translations[$row->lang_code] ?? [
                'lang_code' => $row->lang_code,
                'title' => null,
                'subject' => null,
                'contents' => null,
            ];

            $current['title'] = $row->title;
            $current['subject'] = $row->subject;

            $translations[$row->lang_code] = $current;
        }

        foreach ($contents as $row) {
            $current = $translations[$row->lang_code] ?? [
                'lang_code' => $row->lang_code,
                'title' => null,
                'subject' => null,
                'contents' => null,
            ];

            $current['contents'] = $row->contents;

            $translations[$row->lang_code] = $current;
        }

        return $translations;
    }
}
