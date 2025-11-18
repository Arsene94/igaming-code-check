<?php

namespace App\Http\Controllers\API\Admin;

use App\Http\Controllers\API\CarController as BaseCarController;
use App\Http\Requests\CarStoreRequest;
use App\Http\Requests\CarUpdateRequest;
use App\Jobs\GenerateMissingCarContent;
use App\Models\Car;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CarController extends BaseCarController
{
    protected array $rulesStore = [];

    protected array $rulesUpdate = [];

    public function __construct()
    {
        parent::__construct();

        $storeRequest = new CarStoreRequest;
        $storeRequest->setContainer(app())->setRedirector(app('redirect'));
        $this->rulesStore = $storeRequest->rules();

        $updateRequest = new CarUpdateRequest;
        $updateRequest->setContainer(app())->setRedirector(app('redirect'));
        $this->rulesUpdate = $updateRequest->rules();
    }

    public function store(Request $request)
    {
        try {
            if ($this->rulesStore) {
                Validator::make($request->all(), $this->rulesStore)->validate();
            }

            /** @var Car $car */
            $car = new $this->model;

            $payload = Arr::except($request->all(), ['_method', '_token']);
            unset($payload['images'], $payload['image_uploads']);

            $images = $this->resolveImagesPayload($request, null);
            if ($images !== null) {
                $payload['images'] = $images;
            }

            $car->fill($payload);
            $car->save();

            $synced = $this->syncCategoriesFromRequest($car, $request);
            if ($synced) {
                $car->loadMissing('categories');
            }

            $this->cacheFlush();

            $resourceClass = $this->resource();

            return $resourceClass
                ? $resourceClass::make($car)->response()->setStatusCode(201)
                : response()->json($car, 201);
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'A apărut o eroare la crearea mașinii.',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    public function update(Request $request, int $id)
    {
        try {
            if ($this->rulesUpdate) {
                Validator::make($request->all(), $this->rulesUpdate)->validate();
            }

            /** @var Car $car */
            $car = ($this->model)::findOrFail($id);

            $payload = Arr::except($request->all(), ['_method', '_token']);
            unset($payload['images'], $payload['image_uploads']);

            $images = $this->resolveImagesPayload($request, $car);
            if ($images !== null) {
                $payload['images'] = $images;
            }

            $car->fill($payload);
            $car->save();

            $synced = $this->syncCategoriesFromRequest($car, $request);
            if ($synced) {
                $car->loadMissing('categories');
            }

            $this->cacheFlush();

            $resourceClass = $this->resource();

            return $resourceClass
                ? $resourceClass::make($car)
                : response()->json($car);
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'A apărut o eroare la actualizarea mașinii.',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    public function syncCategories(Request $r, int $id)
    {
        $car = Car::findOrFail($id);
        $car->categories()->sync($r->integer('category_id') ? [$r->integer('category_id')] : (array) $r->input('category_ids', []));
        $this->cacheFlush();

        return response()->json(['ok' => true]);
    }

    public function syncColors(Request $r, int $id)
    {
        $car = Car::findOrFail($id);
        $car->colors()->sync((array) $r->input('color_ids', []));
        $this->cacheFlush();

        return response()->json(['ok' => true]);
    }

    public function generateMissingContent()
    {
        $jobId = (string) Str::uuid();

        Cache::put(
            GenerateMissingCarContent::cacheKey($jobId),
            [
                'job_id' => $jobId,
                'status' => 'queued',
                'queued_at' => now()->toIso8601String(),
            ],
            now()->addDay()
        );

        GenerateMissingCarContent::dispatch($jobId);

        return response()->json([
            'job_id' => $jobId,
            'status' => 'queued',
            'status_url' => route('cars.generate_content.status', ['job' => $jobId]),
        ], 202);
    }

    public function generateMissingContentStatus(string $jobId)
    {
        $state = Cache::get(GenerateMissingCarContent::cacheKey($jobId));

        if ($state === null) {
            return response()->json(['message' => 'Job not found'], 404);
        }

        return response()->json($state);
    }

    public function expiringDocuments(Request $request)
    {
        $withinDays = (int) $request->query('within_days', 7);
        if ($withinDays <= 0) {
            $withinDays = 7;
        }

        $perPage = (int) $request->query('per_page', 50);
        $perPage = max(1, min($perPage, 100));
        $page = max(1, (int) $request->query('page', 1));

        $tz = config('app.timezone', 'Europe/Bucharest');
        $start = Carbon::now($tz)->startOfDay();
        $end = (clone $start)->addDays($withinDays)->endOfDay();

        $cars = Car::query()
            ->where(function ($q) use ($start, $end) {
                $q->whereBetween('itp_expires_at', [$start, $end])
                    ->orWhereBetween('rovinieta_expires_at', [$start, $end])
                    ->orWhereBetween('insurance_expires_at', [$start, $end]);
            })
            ->get();

        $sorted = $cars
            ->map(function (Car $car) use ($start, $end) {
                $windowDates = collect([
                    $car->itp_expires_at,
                    $car->rovinieta_expires_at,
                    $car->insurance_expires_at,
                ])->filter(function ($date) use ($start, $end) {
                    if (! $date instanceof CarbonInterface) {
                        return false;
                    }

                    return $date->betweenIncluded($start, $end);
                })->map(fn (CarbonInterface $date) => $date->toDateString());

                $car->setAttribute('next_expiry', $windowDates->min() ?? '9999-12-31');

                return $car;
            })
            ->sortBy(function (Car $car) {
                $date = (string) $car->getAttribute('next_expiry');

                return $date.'|'.str_pad((string) $car->id, 10, '0', STR_PAD_LEFT);
            })
            ->values();

        $total = $sorted->count();
        $offset = ($page - 1) * $perPage;
        $pageItems = $sorted->slice($offset, $perPage)->values();

        $resourceClass = $this->resource();

        $data = $pageItems->map(function (Car $car) use ($resourceClass, $request) {
            $car->offsetUnset('next_expiry');

            if ($resourceClass) {
                return $resourceClass::make($car)->resolve($request);
            }

            return $car->toArray();
        });

        return response()->json([
            'data' => $data,
            'meta' => [
                'count' => $pageItems->count(),
                'current_page' => $page,
                'per_page' => $perPage,
                'total' => $total,
            ],
        ]);
    }

    private function syncCategoriesFromRequest(Car $car, Request $request): bool
    {
        $categoryIds = $this->extractCategoryIds($request);

        if ($categoryIds === null) {
            return false;
        }

        $car->categories()->sync($categoryIds);

        return true;
    }

    private function resolveImagesPayload(Request $request, ?Car $car): ?array
    {
        $files = $this->extractUploadedImages($request);
        $base64Uploads = $this->extractBase64Uploads($request);
        $hasExplicitImages = $this->requestHasImagesField($request);
        $clear = $this->wantsImagesCleared($request);

        if (! $hasExplicitImages && $files === [] && $base64Uploads === [] && ! $clear) {
            return null;
        }

        $existingImages = $car ? $car->imagesList() : [];
        $images = $clear ? [] : $existingImages;

        if ($hasExplicitImages) {
            $normalized = $this->normalizeImagesValue($request->input('images'));

            if ($normalized !== [] || $clear || $existingImages === []) {
                $images = $normalized;
            }
        }

        foreach ($files as $file) {
            $stored = $file->store('cars', 'public');

            if (is_string($stored) && $stored !== '') {
                $images[] = $stored;
            }
        }

        foreach ($base64Uploads as $upload) {
            $stored = $this->storeBase64ImageUpload($upload);

            if (is_string($stored) && $stored !== '') {
                $images[] = $stored;
            }
        }

        if ($images === []) {
            return [];
        }

        return array_values(array_unique($images));
    }

    /**
     * @return UploadedFile[]
     */
    private function extractUploadedImages(Request $request): array
    {
        return array_values(array_filter(
            Arr::wrap($request->file('images')),
            static fn ($file) => $file instanceof UploadedFile && $file->isValid()
        ));
    }

    private function extractBase64Uploads(Request $request): array
    {
        $raw = $request->input('image_uploads');

        if ($raw === null) {
            return [];
        }

        if (is_string($raw)) {
            $decoded = json_decode($raw, true);
            if (json_last_error() === JSON_ERROR_NONE) {
                $raw = $decoded;
            }
        }

        $uploads = [];

        foreach (Arr::wrap($raw) as $item) {
            if (! is_array($item)) {
                continue;
            }

            $data = $item['data'] ?? null;
            if (! is_string($data) || trim($data) === '') {
                continue;
            }

            $uploads[] = [
                'name' => isset($item['name']) ? (string) $item['name'] : '',
                'type' => isset($item['type']) ? (string) $item['type'] : '',
                'size' => $item['size'] ?? null,
                'data' => $data,
            ];
        }

        return $uploads;
    }

    private function requestHasImagesField(Request $request): bool
    {
        return $request->request->has('images') || $request->query->has('images');
    }

    private function normalizeImagesValue($value): array
    {
        if (is_string($value)) {
            $trimmed = trim($value);

            if ($trimmed === '' || strtolower($trimmed) === 'null') {
                return [];
            }
        }

        $tmp = new Car;
        $tmp->fill(['images' => $value]);

        return $tmp->imagesList();
    }

    private function wantsImagesCleared(Request $request): bool
    {
        $value = $request->input('images_clear');

        if ($value === null) {
            return false;
        }

        if (is_string($value)) {
            $value = strtolower($value);

            if (in_array($value, ['1', 'true', 'yes', 'on'], true)) {
                return true;
            }

            if (in_array($value, ['0', 'false', 'no', 'off'], true)) {
                return false;
            }
        }

        return (bool) $value;
    }

    private function storeBase64ImageUpload(array $upload): ?string
    {
        $data = $this->decodeBase64($upload['data'] ?? '');

        if ($data === null) {
            return null;
        }

        $extension = $this->guessExtensionForUpload($upload);
        $filename = $this->makeUploadFilename($upload['name'] ?? '', $extension);
        $path = 'cars/'.$filename;

        $stored = Storage::disk('public')->put($path, $data);

        return $stored ? $path : null;
    }

    private function decodeBase64(string $value): ?string
    {
        if ($value === '') {
            return null;
        }

        if (str_contains($value, ',')) {
            $value = explode(',', $value, 2)[1];
        }

        $value = preg_replace('/\s+/u', '', $value);

        if (! is_string($value) || $value === '') {
            return null;
        }

        $decoded = base64_decode($value, true);

        return $decoded === false ? null : $decoded;
    }

    private function guessExtensionForUpload(array $upload): ?string
    {
        $name = isset($upload['name']) ? (string) $upload['name'] : '';
        $ext = strtolower((string) pathinfo($name, PATHINFO_EXTENSION));
        $ext = $this->sanitizeExtension($ext);

        if ($ext !== null) {
            return $ext;
        }

        $mime = strtolower((string) ($upload['type'] ?? ''));
        $map = [
            'image/jpeg' => 'jpg',
            'image/jpg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            'image/gif' => 'gif',
            'image/svg+xml' => 'svg',
        ];

        return $map[$mime] ?? null;
    }

    private function sanitizeExtension(?string $extension): ?string
    {
        $extension = strtolower(trim((string) $extension));

        if ($extension === '') {
            return null;
        }

        $extension = preg_replace('/[^a-z0-9]+/u', '', $extension);

        return $extension === '' ? null : $extension;
    }

    private function makeUploadFilename(string $originalName, ?string $extension): string
    {
        $base = trim($originalName) !== ''
            ? Str::slug(pathinfo($originalName, PATHINFO_FILENAME))
            : '';

        if ($base === '') {
            $base = 'car-image';
        }

        $suffix = Str::uuid()->toString();
        $ext = $extension ? '.'.$extension : '';

        return $base.'-'.$suffix.$ext;
    }

    private function extractCategoryIds(Request $request): ?array
    {
        $hasSingle = $request->exists('category_id');
        $hasMultiple = $request->exists('category_ids');

        if (! $hasSingle && ! $hasMultiple) {
            return null;
        }

        $ids = collect();

        if ($hasSingle) {
            $single = $request->input('category_id');
            if ($single !== null && $single !== '') {
                $ids->push((int) $single);
            }
        }

        if ($hasMultiple) {
            $raw = $request->input('category_ids', []);
            $raw = is_array($raw) ? $raw : [$raw];
            foreach ($raw as $value) {
                if ($value === null || $value === '') {
                    continue;
                }

                $ids->push((int) $value);
            }
        }

        return $ids->unique()->values()->all();
    }
}
