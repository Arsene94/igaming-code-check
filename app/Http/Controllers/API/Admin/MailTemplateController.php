<?php

namespace App\Http\Controllers\API\Admin;

use App\Http\Controllers\Controller;
use App\Services\Mail\BookingMailService;
use App\Services\Mail\MailTemplateEditor;
use App\Services\Mail\MailTemplateMetadata;
use Illuminate\Contracts\Filesystem\FileNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use InvalidArgumentException;
use RuntimeException;

class MailTemplateController extends Controller
{
    public function __construct(
        private readonly MailTemplateEditor $editor,
        private readonly MailTemplateMetadata $metadata,
        private readonly BookingMailService $bookingMailService,
    ) {}

    public function index(): JsonResponse
    {
        $templates = $this->editor->listTemplates();
        $keys = array_map(fn ($template) => $template['key'], $templates);
        $meta = $this->metadata->metadataForMany($keys);

        $data = array_map(function (array $template) use ($meta) {
            $key = $template['key'];
            $metaData = $meta[$key] ?? ['title' => null, 'subject' => null, 'attachments' => [], 'updated_at' => null];

            return array_merge($template, Arr::except($metaData, ['template', 'attachments']));
        }, $templates);

        return response()->json([
            'data' => $data,
        ]);
    }

    public function show(string $template): JsonResponse
    {
        try {
            $data = $this->editor->getTemplate($template);
            $meta = $this->metadata->metadataFor($template);
        } catch (InvalidArgumentException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
            ], 422);
        } catch (FileNotFoundException $exception) {
            return response()->json([
                'message' => 'Mail template not found.',
            ], 404);
        } catch (RuntimeException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
            ], 500);
        }

        try {
            $contextPreview = $this->bookingMailService->previewContextForTemplate($template);
            $variableCatalog = $this->bookingMailService->variableCatalogForTemplate($template, $contextPreview);
            $variableKeys = array_map(static fn (array $entry) => $entry['key'], $variableCatalog);
        } catch (\Throwable $exception) {
            $contextPreview = [];
            $variableCatalog = [];
            $variableKeys = [];
        }

        return response()->json([
            'data' => array_merge($data, Arr::except($meta, ['template']), [
                'example_context' => $contextPreview,
                'available_variables' => $variableKeys,
                'available_variable_details' => $variableCatalog,
            ]),
        ]);
    }

    public function update(Request $request, string $template): JsonResponse
    {
        $validated = $request->validate([
            'contents' => 'sometimes|string',
            'title' => 'sometimes|nullable|string|max:190',
            'subject' => 'sometimes|nullable|string|max:190',
        ]);

        if (! array_key_exists('contents', $validated)
            && ! array_key_exists('title', $validated)
            && ! array_key_exists('subject', $validated)) {
            return response()->json([
                'message' => 'No changes were provided.',
            ], 422);
        }

        try {
            if (array_key_exists('contents', $validated)) {
                $data = $this->editor->updateTemplate($template, $validated['contents']);
            } else {
                $data = $this->editor->getTemplate($template);
            }
            $metaPayload = Arr::only($validated, ['title', 'subject']);
            $meta = $metaPayload === []
                ? $this->metadata->metadataFor($template)
                : $this->metadata->updateMetadata($template, $metaPayload);
        } catch (InvalidArgumentException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
            ], 422);
        } catch (FileNotFoundException $exception) {
            return response()->json([
                'message' => 'Mail template not found.',
            ], 404);
        } catch (RuntimeException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
            ], 500);
        }

        return response()->json([
            'data' => array_merge($data, Arr::except($meta, ['template'])),
        ]);
    }

    public function storeAttachment(Request $request, string $template): JsonResponse
    {
        $max = (int) config('mail-templates.attachments.max_size_kb', 8192);

        $validated = $request->validate([
            'file' => 'required|file|max:'.$max,
            'with_deposit' => 'sometimes|nullable|boolean',
        ]);

        $withDeposit = null;
        if (array_key_exists('with_deposit', $validated) && ! is_null($validated['with_deposit'])) {
            $withDeposit = $request->boolean('with_deposit');
        }

        try {
            $attachment = $this->metadata->addAttachment($template, $validated['file'], $withDeposit);
            $attachments = $this->metadata->attachmentsForResponse($template);
        } catch (InvalidArgumentException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
            ], 422);
        } catch (FileNotFoundException $exception) {
            return response()->json([
                'message' => 'Mail template not found.',
            ], 404);
        } catch (RuntimeException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
            ], 500);
        }

        return response()->json([
            'data' => [
                'attachment' => $attachment,
                'attachments' => $attachments,
            ],
        ], 201);
    }

    public function destroyAttachment(string $template, string $attachment): JsonResponse
    {
        try {
            $this->editor->normalizeTemplateKey($template);
        } catch (InvalidArgumentException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
            ], 422);
        }

        $deleted = $this->metadata->deleteAttachment($template, $attachment);

        if (! $deleted) {
            return response()->json([
                'message' => 'Attachment not found.',
            ], 404);
        }

        return response()->json([
            'data' => [
                'attachments' => $this->metadata->attachmentsForResponse($template),
            ],
        ]);
    }
}
