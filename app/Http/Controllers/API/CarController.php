<?php

namespace App\Http\Controllers\API;

use App\Http\Resources\CarResource;
use App\Models\Booking;
use App\Models\Car;
use App\Services\Pricing\CarPriceService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class CarController extends BaseCrudController
{
    protected string $model = Car::class;

    protected array $with = [];

    protected array $allowedIncludes = ['make', 'type', 'transmission', 'fuel', 'categories', 'colors', 'reviews'];

    protected array $filterable = ['status', 'make_id', 'vehicle_type_id', 'transmission_id', 'fuel_type_id', 'year', 'name_like', 'license_plate_like', 'vin_like'];

    protected ?string $resource = CarResource::class;

    protected string $cacheTag = 'cars';

    protected int $hardMaxLimit = PHP_INT_MAX;

    /** Validation handled by BaseCrudController */
    protected array $rulesStore = [];

    protected array $rulesUpdate = [];

    public function __construct()
    {
        $maxYear = (int) date('Y') + 1;

        $this->rulesStore = [
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'content' => 'nullable|string',
            'images' => 'nullable|string',
            'license_plate' => 'nullable|string|max:15',
            'make_id' => 'nullable|integer|exists:dacars_car_makes,id',
            'status' => 'nullable|string|max:20',
            'year' => "nullable|integer|min:1900|max:$maxYear",
            'mileage' => 'nullable|integer|min:0',
            'vehicle_type_id' => 'nullable|integer|exists:dacars_car_types,id',
            'transmission_id' => 'nullable|integer|exists:dacars_car_transmissions,id',
            'fuel_type_id' => 'nullable|integer|exists:dacars_car_fuels,id',
            'number_of_seats' => 'nullable|integer|min:1|max:20',
            'number_of_doors' => 'nullable|integer|min:1|max:10',
            'vin' => 'nullable|string|max:191',
            'deposit' => 'nullable|integer|min:0',
            'weight' => 'nullable|integer|min:0',
            'weight_front' => 'nullable|integer|min:0',
            'is_partner' => 'boolean',
            'partner_id' => 'nullable|integer|exists:users,id',
            'partner_percentage' => 'nullable|integer|min:0|max:100',
            'itp_expires_at' => 'nullable|date',
            'rovinieta_expires_at' => 'nullable|date',
            'insurance_expires_at' => 'nullable|date',
        ];

        $this->rulesUpdate = $this->rulesStore;
        $this->rulesUpdate['name'] = 'sometimes|string|max:255';
    }

    protected function baseQuery(Request $r): Builder
    {
        $language = $this->resolveLanguage($r);

        $q = parent::baseQuery($r)
            ->with([
                'make' => fn ($builder) => $builder->withLang($language),
                'type' => fn ($builder) => $builder->withLang($language),
                'transmission' => fn ($builder) => $builder->withLang($language),
                'fuel' => fn ($builder) => $builder->withLang($language),
                'categories' => function ($qc) use ($language) {
                    $qc->select('dacars_car_categories.id', 'dacars_car_categories.name', 'dacars_car_categories.is_default', 'dacars_car_categories.order')
                        ->withLang($language)
                        ->with(['prices' => fn ($qp) => $qp
                            ->select('id', 'category_id', 'days', 'days_end', 'price')
                            ->orderBy('days')])
                        ->with(['priceCalendar' => fn ($pc) => $pc
                            ->select('id', 'category_id', 'jan', 'feb', 'mar', 'apr', 'may', 'jun', 'jul', 'aug', 'sep', 'oct', 'nov', 'dec')]);
                },
            ])
            ->withPriceStats();

        $sort = $r->query('sort_by') ?? $r->query('sort');

        if ($sort === 'cheapest') {
            $q->orderByRaw('COALESCE(min_price, 999999999) ASC');
        } elseif ($sort === 'most_expensive') {
            $q->orderByRaw('COALESCE(max_price, 0) DESC');
        } else {
            $q->orderBy('weight_front')
                ->orderBy('weight')
                ->orderByDesc('id');
        }

        return $q;
    }

    /**
     * Override generic CRUD filtering so `name_like` fans out to specs and translated taxonomies.
     */
    protected function applyFilters(Builder $q, Request $r): Builder
    {
        $filters = $r->query('filters');
        $language = $this->resolveLanguage($r);

        $extract = static function (Request $request, ?array $filters, string $key) {
            $value = $request->query($key);

            if ($value !== null) {
                return $value;
            }

            if (is_array($filters) && array_key_exists($key, $filters)) {
                return $filters[$key];
            }

            return null;
        };

        foreach ($this->filterable as $key) {
            if ($key === 'name_like') {
                $value = $extract($r, $filters, 'name');

                if ($value === null || $value === '') {
                    $value = $extract($r, $filters, 'name_like');
                }

                if ($value !== null && $value !== '') {
                    $this->applyMultiWordSearch($q, (string) $value, $language);
                }

                continue;
            }

            if (str_ends_with($key, '_like')) {
                $column = substr($key, 0, -5);
                $value = $extract($r, $filters, $column);

                if ($value === null || $value === '') {
                    $value = $extract($r, $filters, $key);
                }

                if ($value !== null && $value !== '') {
                    $q->where($q->qualifyColumn($column), 'like', "%{$value}%");
                }

                continue;
            }

            $value = $extract($r, $filters, $key);

            if ($value !== null) {
                $q->where($q->qualifyColumn($key), $value);
            }
        }

        if ($sort = $r->query('sort')) {
            foreach (explode(',', $sort) as $piece) {
                $dir = str_starts_with($piece, '-') ? 'desc' : 'asc';
                $col = ltrim($piece, '-');
                $q->orderBy($q->qualifyColumn($col), $dir);
            }
        } else {
            $q->latest('id');
        }

        return $q;
    }

    /** Parsează un datetime din query (acceptă ISO, 'Y-m-d H:i', etc.) în TZ Europe/Bucharest */
    private function tryParseDt(string $value): ?Carbon
    {
        try {
            // Dacă vine fără timp, Carbon îl consideră 00:00; dacă vine cu timp, îl păstrează.
            return Carbon::parse($value, 'Europe/Bucharest');
        } catch (\Throwable $e) {
            return null;
        }
    }

    private function applyMultiWordSearch(Builder $q, string $search, ?string $language = null): void
    {
        $terms = array_filter(preg_split('/[\s,]+/u', trim($search)), fn ($t) => $t !== '');
        if (empty($terms)) {
            return;
        }

        $language = $language ?: app()->getLocale();

        foreach ($terms as $raw) {
            $needle = mb_strtolower($raw);
            $like = '%'.$needle.'%';

            $q->where(function (Builder $w) use ($like, $language) {
                // folosim LOWER(...) ca să fim case-insensitive indiferent de collation
                $w->whereRaw('LOWER(dacars_cars.name) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(COALESCE(dacars_cars.description, "")) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(COALESCE(dacars_cars.content, "")) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(dacars_cars.license_plate) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(COALESCE(dacars_cars.vin, "")) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(CAST(dacars_cars.year AS CHAR)) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(CAST(dacars_cars.number_of_seats AS CHAR)) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(CAST(dacars_cars.number_of_doors AS CHAR)) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(CAST(dacars_cars.mileage AS CHAR)) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(CAST(COALESCE(dacars_cars.deposit, 0) AS CHAR)) LIKE ?', [$like])
                    ->orWhereHas('translations', function (Builder $qt) use ($language, $like) {
                        $qt->where('lang_code', $language)
                            ->where(function (Builder $fields) use ($like) {
                                $fields->whereRaw('LOWER(dacars_cars_translations.name) LIKE ?', [$like])
                                    ->orWhereRaw('LOWER(COALESCE(dacars_cars_translations.description, "")) LIKE ?', [$like])
                                    ->orWhereRaw('LOWER(COALESCE(dacars_cars_translations.content, "")) LIKE ?', [$like]);
                            });
                    })
                    ->orWhereHas('make', fn (Builder $qq) => $qq->whereRaw('LOWER(dacars_car_makes.name) LIKE ?', [$like]))
                    ->orWhereHas('make.translations', function (Builder $qt) use ($language, $like) {
                        $qt->where('lang_code', $language)
                            ->whereRaw('LOWER(dacars_car_makes_translations.name) LIKE ?', [$like]);
                    })
                    ->orWhereHas('type', fn (Builder $qq) => $qq->whereRaw('LOWER(dacars_car_types.name) LIKE ?', [$like]))
                    ->orWhereHas('type.translations', function (Builder $qt) use ($language, $like) {
                        $qt->where('lang_code', $language)
                            ->whereRaw('LOWER(dacars_car_types_translations.name) LIKE ?', [$like]);
                    })
                    ->orWhereHas('transmission', fn (Builder $qq) => $qq->whereRaw('LOWER(dacars_car_transmissions.name) LIKE ?', [$like]))
                    ->orWhereHas('transmission.translations', function (Builder $qt) use ($language, $like) {
                        $qt->where('lang_code', $language)
                            ->whereRaw('LOWER(dacars_car_transmissions_translations.name) LIKE ?', [$like]);
                    })
                    ->orWhereHas('fuel', fn (Builder $qq) => $qq->whereRaw('LOWER(dacars_car_fuels.name) LIKE ?', [$like]))
                    ->orWhereHas('fuel.translations', function (Builder $qt) use ($language, $like) {
                        $qt->where('lang_code', $language)
                            ->whereRaw('LOWER(dacars_car_fuels_translations.name) LIKE ?', [$like]);
                    })
                    ->orWhereHas('categories', fn (Builder $qq) => $qq->whereRaw('LOWER(dacars_car_categories.name) LIKE ?', [$like]))
                    ->orWhereHas('categories.translations', function (Builder $qt) use ($language, $like) {
                        $qt->where('lang_code', $language)
                            ->whereRaw('LOWER(dacars_car_categories_translations.name) LIKE ?', [$like]);
                    })
                    ->orWhereHas('colors', fn (Builder $qq) => $qq->whereRaw('LOWER(dacars_car_colors.name) LIKE ?', [$like]))
                    ->orWhereHas('colors.translations', function (Builder $qt) use ($language, $like) {
                        $qt->where('lang_code', $language)
                            ->whereRaw('LOWER(dacars_car_colors_translations.name) LIKE ?', [$like]);
                    });
            });
        }
    }

    public function index(Request $r, ?string $lang = null)
    {
        $language = $this->resolveLanguage($r);
        $perPage = (int) $r->query('per_page', 100);
        $startDate = $r->query('pickup') ?? $r->query('start_date');
        $endDate = $r->query('dropoff') ?? $r->query('end_date');
        $annotateAvailability = $r->boolean('annotateAvailability');
        $search = trim((string) $r->query('search', ''));
        $status = trim((string) $r->query('status', ''));

        // ---- PATH cu limit (non-paginated)
        $limitParam = $r->query('limit');
        $useLimitPath = $r->has('limit') && $limitParam !== null && $limitParam !== '';

        if ($useLimitPath) {
            $limit = (int) $limitParam;
            $limit = $limit <= 0 ? 1 : $limit;
            $limit = min($limit, $this->hardMaxLimit);

            $parts = $r->query();
            ksort($parts);
            $tags = $this->cacheTags();
            $key = $this->cacheKey('index:limit', [$parts, $limit, $language], $tags);
            $ttl = now()->addMinutes(10);

            $items = $this->cacheRemember($key, $ttl, function () use ($r, $limit, $search, $status, $startDate, $endDate, $language) {
                $q = $this->applyFilters($this->baseQuery($r), $r);

                // multi-term search
                if ($search !== '') {
                    $this->applyMultiWordSearch($q, $search, $language);
                }

                if ($status) {
                    $q->where('status', $status);
                }

                $q->orderByDesc('weight_front');

                $items = $q->limit($limit)->get();

                return $this->applyLanguageToResult($items, $r);
            }, $tags);

            // adaugăm flagul available pt fiecare item
            $this->annotateAvailability($items, $startDate, $endDate);

            (new CarPriceService)->applyRatesToCars(
                $items, $startDate, $endDate, (float) config('dacars.casco_percentage', 20)
            );

            return $this->resource ? CarResource::collection($items) : response()->json($items);
        }

        // ---- PATH paginat
        $parts = $r->query();
        ksort($parts);
        $tags = $this->cacheTags();
        $key = $this->cacheKey('index', [$parts, $perPage, $language], $tags);
        $ttl = now()->addMinutes(10);

        $page = $this->cacheRemember($key, $ttl, function () use ($r, $perPage, $search, $startDate, $endDate, $language) {
            $q = $this->applyFilters($this->baseQuery($r), $r);
            $this->applyAvailabilityWindow($q, $startDate, $endDate);
            if ($search !== '') {
                $this->applyMultiWordSearch($q, $search, $language);
            }

            $page = $q->paginate($perPage)->appends($r->query());

            return $this->applyLanguageToResult($page, $r);
        }, $tags);

        // flag available pe fiecare mașină din pagină
        $this->annotateAvailability($page->getCollection(), $startDate, $endDate);

        (new CarPriceService)->applyRatesToCars(
            $page->getCollection(), $startDate, $endDate, (float) config('dacars.casco_percentage', 20)
        );

        return $this->resource ? $this->resource::collection($page) : response()->json($page);
    }

    /** Aplică filtrul de disponibilitate: exclude mașinile cu rezervări ce se suprapun pe [start, end) */
    private function applyAvailabilityWindow(Builder $q, ?string $startDateTime, ?string $endDateTime): void
    {
        if (! $startDateTime || ! $endDateTime) {
            return;
        }

        $start = $this->tryParseDt($startDateTime);
        $end = $this->tryParseDt($endDateTime);

        if (! $start || ! $end || $start->gte($end)) {
            return;
        }

        $windowStart = $start->copy()->startOfDay();
        $windowEnd = $end->copy()->endOfDay();

        // Suprapunere pe intervale calendaristice (ignorăm orele)
        $q->whereDoesntHave('bookings', function ($b) use ($windowStart, $windowEnd) {
            $b->whereIn('status', Booking::OVERLAP_STATUSES)
                ->where(function ($w) use ($windowStart, $windowEnd) {
                    $w->whereBetween('rental_start_date', [$windowStart, $windowEnd])
                        ->orWhereBetween('rental_end_date', [$windowStart, $windowEnd])
                        ->orWhere(function ($qq) use ($windowStart, $windowEnd) {
                            $qq->where('rental_start_date', '<=', $windowStart)
                                ->where('rental_end_date', '>=', $windowEnd);
                        });
                });
        });
    }

    /**
     * Marchează fiecare mașină cu ->available (true/false) raportat la [start,end).
     * Dacă lipsesc datele, ne bazăm pe status-ul curent al mașinii.
     */
    private function annotateAvailability(iterable $cars, ?string $start, ?string $end): void
    {
        $collection = collect($cars);

        if ($collection->isEmpty()) {
            return;
        }

        // status-ul mașinii rămâne prima condiție de disponibilitate
        $collection->each(function ($car) {
            $car->available = $car->status === 'available';
        });

        if (! $start || ! $end) {
            return;
        }

        try {
            $s = Carbon::parse($start, 'Europe/Bucharest');
            $e = Carbon::parse($end, 'Europe/Bucharest');
        } catch (\Throwable $e) {
            return;
        }

        if ($s->gte($e)) {
            return;
        }

        $windowStart = $s->copy();
        $windowEnd = $e->copy();

        $ids = $collection
            ->filter(fn ($car) => $car->available && $car->id)
            ->pluck('id')
            ->values();

        if ($ids->isEmpty()) {
            return;
        }

        // overlap strict pe intervale [start, end) – ținem cont de ore
        $rentalStart = $windowStart->toDateTimeString();
        $rentalEnd = $windowEnd->toDateTimeString();

        $busyIds = Booking::query()
            ->whereIn('status', Booking::OVERLAP_STATUSES)
            ->whereIn('car_id', $ids)
            ->where(function ($query) use ($rentalStart, $rentalEnd) {
                $query
                    ->where(function (Builder $q) use ($rentalStart) {
                        $q->where('rental_start_date', '<=', $rentalStart)
                            ->where('rental_end_date', '>=', $rentalStart);
                    })
                    ->orWhere(function (Builder $q) use ($rentalEnd) {
                        $q->where('rental_start_date', '<=', $rentalEnd)
                            ->where('rental_end_date', '>=', $rentalEnd);
                    })
                    ->orWhere(function (Builder $q) use ($rentalStart, $rentalEnd) {
                        $q->where('rental_start_date', '>=', $rentalStart)
                            ->where('rental_end_date', '<=', $rentalEnd);
                    });
            })
            ->pluck('car_id')
            ->unique()
            ->all();

        if (empty($busyIds)) {
            return;
        }

        $collection->each(function ($car) use ($busyIds) {
            if (in_array($car->id, $busyIds, true)) {
                $car->available = false;
            }
        });
    }

    public function show(Request $r, int $id, ?string $lang = null)
    {
        $language = $this->resolveLanguage($r);
        $parts = $r->query();
        ksort($parts);
        $tags = $this->cacheTags();
        $key = $this->cacheKey('show', [$id, $parts, $language], $tags);
        $ttl = now()->addMinutes(10);

        $item = $this->cacheRemember($key, $ttl, function () use ($r, $id) {
            $item = $this->baseQuery($r)->findOrFail($id);

            return $this->applyLanguageToResult($item, $r);
        }, $tags);

        $col = collect([$item]);
        (new CarPriceService)->applyRatesToCars(
            $col,
            $r->query('pickup') ?? $r->query('start_date'),
            $r->query('dropoff') ?? $r->query('end_date'),
            (float) config('dacars.casco_percentage', 20)
        );

        return $this->resource ? $this->resource::make($item) : response()->json($item);
    }

    /**
     * GET /cars/{id}/info-for-booking?start_date=...&end_date=...
     * Returns: car data + availability + computed pricing (per-day & totals).
     * Keeps time (HH:mm) and Europe/Bucharest TZ.
     */
    public function infoForBooking(Request $r, int $id, ?string $lang = null)
    {
        $this->resolveLanguage($r);
        $r->validate([
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date'],
        ]);

        $startRaw = $r->query('start_date') ?? $r->query('pickup');
        $endRaw = $r->query('end_date') ?? $r->query('dropoff');

        $start = $startRaw ? Carbon::parse($startRaw, 'Europe/Bucharest') : null;
        $end = $endRaw ? Carbon::parse($endRaw, 'Europe/Bucharest') : null;

        // 1) Load car + relations + only available cars
        try {
            $car = $this->baseQuery($r)
                ->with([
                    'fuel:id,name',
                    'type:id,name',
                    'transmission:id,name',
                    'categories' => fn ($qc) => $qc->select('dacars_car_categories.id', 'name', 'is_default', 'order'),
                    'categories.prices' => fn ($qp) => $qp->select('id', 'category_id', 'days', 'days_end', 'price')
                        ->orderBy('days'),
                ])
                ->findOrFail($id);
        } catch (ModelNotFoundException $e) {
            throw new NotFoundHttpException(__('Car not found.'), $e);
        }

        $car = $this->applyLanguageToResult($car, $r);

        // 2) Check overlap with reserved bookings (time-aware)
        $hasOverlap = false;
        $statusAllowsBooking = $car->status === 'available';

        if ($start && $end && $statusAllowsBooking) {
            $hasOverlap = Booking::query()
                ->where('car_id', $car->id)
                ->whereIn('status', Booking::OVERLAP_STATUSES)
                ->where(function ($q) use ($start, $end) {
                    $q->where('rental_start_date', '<', $end->toDateTimeString())
                        ->where('rental_end_date', '>', $start->toDateTimeString());
                })
                ->exists();
        }

        $car->available = $statusAllowsBooking && ! $hasOverlap;

        // 3) Compute pricing only when available (or compute anyway if you prefer)
        $service = app(CarPriceService::class);
        $casco = (float) config('dacars.casco_percentage', 20);

        $service->applyRatesToCars(
            collect([$car]),
            $start?->toDateTimeString(),
            $end?->toDateTimeString(),
            $casco
        );

        // 4) Return resource + extra flags
        $payload = CarResource::make($car)->additional([
            'available' => (bool) $car->available,
        ]);

        return $payload;
    }
}
