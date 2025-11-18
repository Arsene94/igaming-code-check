<?php

namespace App\Http\Controllers\API;

use App\Http\Requests\Bookings\StoreBookingRequest;
use App\Http\Resources\BookingResource;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\TrafficSource;
use App\Services\BookingService;
use App\Support\Marketing\AttributionResolver;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

use function parseDateTimeFlexible;

class BookingController extends BaseCrudController
{
    /** BaseCrud config */
    protected string $model = Booking::class;

    protected ?string $resource = BookingResource::class;

    protected array $with = [
        'customer:id,name,email,phone',
        'car:id,name,deposit,license_plate,transmission_id,fuel_type_id',
        'car.fuel:id,name',
        'car.transmission:id,name',
        'wheelPrize:id,wheel_of_fortune_id,name,phone,ip_address',
        'wheelPrize.wheelOfFortune:id,title,type,amount,description',
        'services:id,name',
    ];

    protected string $cacheTag = 'bookings';

    protected array $allowedIncludes = ['customer', 'car', 'services', 'wheelPrize', 'wheelPrize.wheelOfFortune', 'trafficSource'];

    protected array $filterable = [
        // simple equality filters handled by HandlesFiltering (if present in request)
        'customer_id', 'car_id',
        // `status` handled separately to allow comma-separated values
    ];

    /** keep empty: we validate with FormRequest rules inside store/update while preserving signature */
    protected array $rulesStore = [];

    protected array $rulesUpdate = [];

    /**
     * Only common bits here: default eager-loads and a safe default order.
     * (Don’t put request-bound filters here because `show()` uses baseQuery() too.)
     */
    protected function baseQuery(Request $r): Builder
    {
        return parent::baseQuery($r)
            ->with($this->with)
            ->orderByDesc('created_at')
            ->orderByDesc('id');
    }

    /**
     * Build query with both the generic trait filters + our custom ones (search, date windows, status CSV).
     */
    protected function buildFilteredQuery(Request $r): Builder
    {
        $q = $this->applyFilters($this->baseQuery($r), $r);

        // status (single or CSV)
        if ($r->filled('status')) {
            $statuses = $r->input('status');
            if (is_string($statuses)) {
                $statuses = array_filter(array_map('trim', explode(',', $statuses)));
            }
            $q->whereIn('status', (array) $statuses);
        }

        // search: booking_number, customer fields, car name, id (numeric)
        if ($r->filled('search')) {
            $term = trim((string) $r->input('search'));
            $q->where(function ($w) use ($term) {
                $w->where('booking_number', 'like', "%{$term}%")
                    ->orWhere('customer_name', 'like', "%{$term}%")
                    ->orWhere('customer_email', 'like', "%{$term}%")
                    ->orWhere('customer_phone', 'like', "%{$term}%")
                    ->orWhere('car_name', 'like', "%{$term}%");

                if (ctype_digit($term)) {
                    $w->orWhere('id', (int) $term);
                }
            })
                ->orWhereHas('car', function (Builder $q) use ($term) {
                    $q->where('name', 'like', "%{$term}%");
                    $q->orWhere('license_plate', 'like', "%{$term}%");
                });
        }

        // created_at window (your client: start_date / end_date) – inclusive day bounds
        $startCreated = $r->input('start_date');
        $endCreated = $r->input('end_date');
        if ($startCreated || $endCreated) {
            $start = $startCreated ? Carbon::parse($startCreated)->startOfDay() : null;
            $end = $endCreated ? Carbon::parse($endCreated)->endOfDay() : null;

            $q->when($start, fn ($qq) => $qq->where('created_at', '>=', $start))
                ->when($end, fn ($qq) => $qq->where('created_at', '<=', $end));
        }

        // backward-compat rental window (old params: from/to)
        if ($r->filled('from')) {
            $q->where('rental_start_date', '>=', Carbon::parse($r->input('from')));
        }
        if ($r->filled('to')) {
            $q->where('rental_end_date', '<=', Carbon::parse($r->input('to')));
        }

        return $q;
    }

    /** Return pricing details for a prospective booking. */
    public function quote(Request $r)
    {
        $this->hydrateRawJson($r);

        // Allow alternative keys `start_date` and `end_date` for convenience
        if (! $r->has('rental_start_date') && $r->has('start_date')) {
            $r->merge(['rental_start_date' => $r->input('start_date')]);
        }
        if (! $r->has('rental_end_date') && $r->has('end_date')) {
            $r->merge(['rental_end_date' => $r->input('end_date')]);
        }

        $data = $r->validate([
            'advance_payment' => ['nullable', 'numeric'],
            'car_id' => ['required', 'integer', 'exists:dacars_cars,id'],
            'rental_start_date' => ['required', 'date'],
            'rental_end_date' => ['required', 'date', 'after:rental_start_date'],
            'with_deposit' => ['nullable', 'boolean'],
            'coupon_type' => ['nullable', 'string', Rule::in([
                'per_day',
                'fixed_per_day',
                'days',
                'from_total',
                'percentage',
                'code',
            ])],
            'coupon_amount' => ['nullable', 'numeric'],
            'coupon_code' => ['nullable', 'string'],
            'customer_email' => ['nullable', 'email', 'max:255'],
            'service_ids' => ['nullable', 'array'],
            'service_ids.*' => ['integer', 'exists:dacars_services,id'],
            'total_services' => ['nullable', 'numeric', 'min:0'],
            'keep_old_price' => ['nullable', 'boolean'],
            'base_price' => ['nullable', 'numeric'],
            'base_price_casco' => ['nullable', 'numeric'],
            'original_price_per_day' => ['nullable', 'numeric'],
            'original_with_deposit' => ['nullable', 'boolean'],
            'wheel_prize_discount' => ['nullable', 'numeric', 'min:0'],
            'wheel_of_fortune_prize_id' => ['nullable', 'integer', 'exists:dacars_wheel_of_fortune_prizes,id'],
            'wheel_prize' => ['nullable', 'array'],
            'wheel_prize.prize_id' => ['nullable', 'integer', 'exists:dacars_wheel_of_fortune_prizes,id'],
            'wheel_prize.wheel_of_fortune_id' => ['nullable', 'integer', 'exists:dacars_wheel_of_fortunes,id'],
            'wheel_prize.discount_value' => ['nullable', 'numeric', 'min:0'],
            'applied_offers' => ['nullable', 'array'],
            'applied_offers.*.id' => ['required', 'integer', 'exists:dacars_offers,id'],
            'booking_id' => ['nullable', 'integer', 'exists:dacars_bookings,id'],
        ]);

        $payload = array_merge($data, [
            'keep_old_price' => $r->boolean('keep_old_price'),
            'base_price' => $r->input('base_price'),
            'base_price_casco' => $r->input('base_price_casco'),
            'original_price_per_day' => $r->input('original_price_per_day'),
            'original_with_deposit' => $r->input('original_with_deposit'),
            'customer_email' => $data['customer_email'] ?? null,
            'booking_id' => $r->input('booking_id'),
            'allow_deposit_override' => $r->has('with_deposit'),
        ]);

        /** @var BookingService $service */
        $service = app(BookingService::class);
        $quote = $service->calculateQuote2($payload);

        return response()->json($quote);
    }

    /**
     * Some clients forget to set the JSON content type header. In that case Laravel
     * doesn't populate the request payload, so we decode the raw body as a fallback.
     */
    protected function hydrateRawJson(Request $request): void
    {
        if ($request->request->count() > 0) {
            return;
        }

        $raw = trim((string) $request->getContent());

        if ($raw === '' || $raw[0] !== '{') {
            return;
        }

        $decoded = json_decode($raw, true);

        if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
            $request->merge($decoded);
        }
    }

    /**
     * Combine a rental date with an optional time while preserving existing timezone info.
     */
    protected function prepareRentalDateTime(string $date, ?string $time): string
    {
        $date = trim($date);

        if ($date === '') {
            return $date;
        }

        $parsed = parseDateTimeFlexible($date);
        $timeString = $time !== null ? trim((string) $time) : '';

        if (! $parsed) {
            if ($timeString === '') {
                return $date;
            }

            return trim($date.' '.$timeString);
        }

        if ($timeString !== '') {
            $parts = explode(':', $timeString);
            $hours = (int) ($parts[0] ?? 0);
            $minutes = (int) ($parts[1] ?? 0);
            $seconds = (int) ($parts[2] ?? 0);

            $parsed = $parsed->setTime($hours, $minutes, $seconds);
        }

        return $parsed->format('Y-m-d\TH:i:sP');
    }

    /* ---------------- GET ---------------- */

    public function index(Request $r, ?string $lang = null)
    {
        // ---- LIMIT (non-paginated)
        if ($limit = (int) $r->query('limit', 0)) {
            $limit = max(1, min($limit, $this->hardMaxLimit));

            $parts = $r->query();
            ksort($parts);
            $tags = $this->cacheTags();
            $key = $this->cacheKey('bookings:index:limit', [$parts, $limit], $tags);
            $ttl = now()->addMinutes(10);

            $items = $this->cacheRemember($key, $ttl, function () use ($r, $limit) {
                return $this->buildFilteredQuery($r)->limit($limit)->get();
            }, $tags);

            return $this->resource ? $this->resource::collection($items) : response()->json($items);
        }

        // ---- PAGINATED
        $perPage = max(1, (int) $r->query('per_page', 20));
        $parts = $r->query();
        ksort($parts);
        $tags = $this->cacheTags();
        $key = $this->cacheKey('bookings:index', [$parts, $perPage], $tags);
        $ttl = now()->addMinutes(10);

        $page = $this->cacheRemember($key, $ttl, function () use ($r, $perPage) {
            return $this->buildFilteredQuery($r)->paginate($perPage)->appends($r->query());
        }, $tags);

        return $this->resource ? $this->resource::collection($page) : response()->json($page);
    }

    // show() can be inherited from BaseCrudController (it uses baseQuery + caching).
    // Override only if you want special behavior.

    /* ---------------- WRITE ---------------- */

    /**
     * Handle booking creation logic so it can be reused when we also
     * need to generate a contract immediately after storing.
     */
    protected function persistBooking(Request $r): Booking
    {
        $rules = app(StoreBookingRequest::class)->rules();
        $data = validator($r->all(), $rules)->validate();
        $serviceIds = $data['service_ids'] ?? [];
        if (! is_array($serviceIds)) {
            $serviceIds = [];
        }
        $data['service_ids'] = $serviceIds;

        if (! isset($data['customer_id']) && auth('customers')->check()) {
            $cust = auth('customers')->user();
            $data['customer_id'] = $cust->id;
            $data['customer_name'] = $data['customer_name'] ?? $cust->name;
            $data['customer_email'] = $data['customer_email'] ?? $cust->email;
            $data['customer_phone'] = $data['customer_phone'] ?? $cust->phone;
        }

        $wheelPrizeInput = $data['wheel_prize'] ?? $r->input('wheel_prize', []);
        $wheelPrizeDiscount = $data['wheel_prize_discount'] ?? $r->input('wheel_prize_discount');
        $wheelPrizeId = $data['wheel_of_fortune_prize_id'] ?? $r->input('wheel_of_fortune_prize_id');

        $appliedOffers = $data['applied_offers'] ?? $r->input('applied_offers', []);
        if (! is_array($appliedOffers)) {
            $appliedOffers = [];
        }

        unset($data['wheel_prize']);

        $trafficSource = $this->resolveTrafficSource($r);
        if ($trafficSource) {
            $data['traffic_source_id'] = $trafficSource->getKey();
        }

        $trackingPayload = $r->input('tracking', []);
        if (! is_array($trackingPayload)) {
            $trackingPayload = [];
        }

        $trackingCampaignId = $trackingPayload['campaign_id'] ?? null;
        if (is_string($trackingCampaignId)) {
            $trackingCampaignId = trim($trackingCampaignId);
            if ($trackingCampaignId === '') {
                $trackingCampaignId = null;
            }
        }

        $trackingClickId = $trackingPayload['ttclid'] ?? $trackingPayload['click_id'] ?? null;
        if (is_string($trackingClickId)) {
            $trackingClickId = trim($trackingClickId);
            if ($trackingClickId === '') {
                $trackingClickId = null;
            }
        }

        if ($trackingCampaignId) {
            $data['tracking_campaign_id'] = $trackingCampaignId;
        } elseif (! empty($trafficSource?->campaign_id)) {
            $data['tracking_campaign_id'] = $trafficSource->campaign_id;
        }

        if ($trackingClickId) {
            $data['tracking_click_id'] = $trackingClickId;
        }

        /** @var BookingService $pricingService */
        $pricingService = app(BookingService::class);

        $keepOldPriceRequest = $r->boolean('keep_old_price');
        $manualBasePrice = $keepOldPriceRequest ? $r->input('base_price') : null;
        $manualBasePriceCasco = $keepOldPriceRequest ? $r->input('base_price_casco') : null;
        $manualOriginalPrice = $keepOldPriceRequest ? $r->input('original_price_per_day') : null;
        $manualOriginalWithDeposit = $keepOldPriceRequest ? $r->input('original_with_deposit') : null;

        $quotePayload = [
            'car_id' => $data['car_id'],
            'rental_start_date' => $this->prepareRentalDateTime(
                $data['rental_start_date'],
                $data['rental_start_time'] ?? null
            ),
            'rental_end_date' => $this->prepareRentalDateTime(
                $data['rental_end_date'],
                $data['rental_end_time'] ?? null
            ),
            'advance_payment' => $data['advance_payment'] ?? 0,
            'with_deposit' => $data['with_deposit'] ?? false,
            'coupon_type' => $data['coupon_type'] ?? null,
            'coupon_amount' => $data['coupon_amount'] ?? null,
            'coupon_code' => $data['coupon_code'] ?? null,
            'keep_old_price' => $keepOldPriceRequest,
            'base_price' => $manualBasePrice,
            'base_price_casco' => $manualBasePriceCasco,
            'total_services' => $data['total_services'] ?? 0,
            'service_ids' => $serviceIds,
            'original_price_per_day' => $manualOriginalPrice,
            'original_with_deposit' => $manualOriginalWithDeposit,
            'wheel_prize_discount' => $wheelPrizeDiscount,
            'wheel_of_fortune_prize_id' => $wheelPrizeId,
            'wheel_prize' => $wheelPrizeInput,
            'applied_offers' => $appliedOffers,
            'customer_email' => $data['customer_email'] ?? null,
        ];

        $pricing = $pricingService->calculateQuote2($quotePayload);

        $data['price_per_day'] = $pricing['rental_rate'];
        $data['sub_total'] = $pricing['subtotal'];
        $data['total'] = $pricing['total'];
        $data['total_before_wheel_prize'] = $pricing['total_before_wheel_prize'];
        $data['wheel_prize_discount'] = $pricing['wheel_prize_discount'] ?? null;
        $data['coupon_amount'] = $pricing['discount']['coupon_amount'];
        $data['coupon_code'] = $pricing['discount']['coupon_code'];
        $data['offers_discount'] = $pricing['offers_discount'] ?? null;
        $data['applied_offers'] = $pricing['applied_offers'] ?? null;
        $data['deposit_waived'] = false;
        $data['total_services'] = $pricing['total_services'];

        $pricingPrizeId = $pricing['wheel_prize']['wheel_of_fortune_prize_id'] ?? null;
        if ($pricingPrizeId) {
            $data['wheel_of_fortune_prize_id'] = $pricingPrizeId;
        }
        if ($data['coupon_amount'] <= 0 || ($data['coupon_type'] === 'code' && empty($data['coupon_code']))) {
            $data['coupon_type'] = null;
        }

        $data['_pricing_context'] = [
            'keep_old_price' => $keepOldPriceRequest,
            'base_price' => $manualBasePrice,
            'base_price_casco' => $manualBasePriceCasco,
            'original_price_per_day' => $manualOriginalPrice,
            'original_with_deposit' => $manualOriginalWithDeposit,
            'wheel_prize' => $wheelPrizeInput,
            'applied_offers' => $appliedOffers,
        ];

        /** @var BookingService $service */
        $service = app(BookingService::class);
        $booking = $service->create($data);
        AttributionResolver::registerConversion($trafficSource?->channel ?? null, $r);
        $this->cacheFlush();

        return $booking;
    }

    protected function resolveTrafficSource(Request $request): ?TrafficSource
    {
        $tracking = $request->input('tracking', []);

        if (! is_array($tracking)) {
            $tracking = [];
        }

        $channel = AttributionResolver::normalizeChannel($tracking['source'] ?? null) ?? 'direct';
        $campaignId = $tracking['campaign_id'] ?? null;

        if (is_string($campaignId)) {
            $campaignId = trim($campaignId);
            if ($campaignId === '') {
                $campaignId = null;
            }
        }

        $source = TrafficSource::query()->firstOrCreate(
            ['campaign_id' => $campaignId, 'channel' => $channel],
            [
                'name' => ucfirst($channel).' Campaign',
                'start_date' => now()->startOfMonth(),
            ]
        );

        $source->increment('leads');
        $source->refresh();

        $today = now()->toDateString();
        $updates = [];

        if (! $source->start_date || $source->start_date->gt($today)) {
            $updates['start_date'] = $today;
        }

        if (! $source->end_date || $source->end_date->lt($today)) {
            $updates['end_date'] = $today;
        }

        if (! empty($updates)) {
            $source->fill($updates)->save();
            $source->refresh();
        }

        return $source;
    }

    /**
     * Keep the exact signature to be compatible with BaseCrudController.
     * We still validate using your FormRequest rules and create via BookingService.
     */
    public function store(Request $r)
    {
        $booking = $this->persistBooking($r);

        return (new BookingResource($booking))
            ->additional(['message' => 'Booking created'])
            ->response()
            ->setStatusCode(201);
    }

    public function destroy(int $id)
    {
        $booking = Booking::findOrFail($id);

        $booking->delete();
        $this->cacheFlush();

        return response()->json(['deleted' => true]);
    }

    public function cancel(int $id)
    {
        $booking = Booking::findOrFail($id);
        $booking->update(['status' => Booking::ST_CANCELLED]);

        $this->cacheFlush();

        return (new BookingResource($booking->refresh()))
            ->additional(['message' => 'Rezervarea a fost anulata']);
    }

    public function availability(Request $r)
    {
        $r->validate([
            'car_id' => ['required', 'integer', 'exists:dacars_cars,id'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after:start_date'],
        ]);

        /** @var BookingService $service */
        $service = app(BookingService::class);

        $ok = $service->checkAvailability(
            (int) $r->integer('car_id'),
            $r->input('start_date'),
            $r->input('end_date')
        );

        return response()->json(['available' => $ok]);
    }
}
