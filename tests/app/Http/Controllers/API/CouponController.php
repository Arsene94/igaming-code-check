<?php

namespace App\Http\Controllers\API;

use App\Http\Resources\CarResource;
use App\Http\Resources\CouponResource;
use App\Models\Car;
use App\Models\Coupon;
use App\Models\Price;
use App\Services\Pricing\CarPriceService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CouponController extends BaseCrudController
{
    protected string $model = Coupon::class;

    protected array $filterable = ['code_like', 'type', 'is_unlimited', 'is_unlimited_expires'];

    protected ?string $resource = CouponResource::class;

    protected string $cacheTag = 'coupons';

    protected array $rulesStore = [
        'code' => 'required|string|max:20|unique:dacars_coupons,code',
        'type' => 'required|string|in:percent,percentage,percent_off,fixed',
        'value' => 'required|numeric|min:0',
        'is_unlimited_expires' => 'nullable|boolean',
        'expires_at' => 'nullable|date',
        'is_unlimited' => 'nullable|boolean',
        'limit' => 'nullable|integer|min:0',
        'used' => 'nullable|integer|min:0',
        'limited_to_email' => 'nullable|email|max:255',
        'is_date_valid' => 'nullable|boolean',
        'valid_start_date' => 'nullable|date',
        'valid_end_date' => 'nullable|date|after_or_equal:valid_start_date',
    ];

    protected array $rulesUpdate = [
        'code' => 'sometimes|string|max:20',
        'type' => 'sometimes|string|in:percent,percentage,percent_off,fixed',
        'value' => 'sometimes|numeric|min:0',
        'is_unlimited_expires' => 'nullable|boolean',
        'expires_at' => 'nullable|date',
        'is_unlimited' => 'nullable|boolean',
        'limit' => 'nullable|integer|min:0',
        'used' => 'nullable|integer|min:0',
        'limited_to_email' => 'nullable|email|max:255',
        'is_date_valid' => 'nullable|boolean',
        'valid_start_date' => 'nullable|date',
        'valid_end_date' => 'nullable|date|after_or_equal:valid_start_date',
    ];

    /** GET /coupons/validate?code=...&sub_total=120 */
    public function validateCode(Request $r)
    {
        $code = (string) $r->query('code', '');
        if ($code === '') {
            return response()->json(['valid' => false], 200);
        }

        $coupon = Coupon::where('code', $code)->first();
        if (! $coupon || ! $coupon->isValid()) {
            return response()->json(['valid' => false], 200);
        }

        $startParam = $r->query('start_date');
        $endParam = $r->query('end_date');
        $start = $startParam ? parseDateTimeFlexible((string) $startParam, 'Europe/Bucharest') : null;
        $end = $endParam ? parseDateTimeFlexible((string) $endParam, 'Europe/Bucharest') : null;

        if (($startParam || $endParam) && (! $start || ! $end)) {
            return response()->json(['valid' => false], 200);
        }

        if (! $coupon->passesDateWindow($start, $end)) {
            return response()->json(['valid' => false], 200);
        }

        $sub = (float) $r->query('sub_total', 0);

        return response()->json([
            'valid' => true,
            'amount' => $coupon->calculateDiscount($sub, $start, $end),
            'type' => $coupon->type,
            'value' => $coupon->value,
        ]);
    }

    /**
     * POST /coupons/validate
     * Body:
     * {
     *   "code":"uk10",
     *   "car_id":70,
     *   "start_date":"2025-09-08T03:50",
     *   "end_date":"2025-09-09T03:50"
     * }
     */
    public function applyToCar(Request $r)
    {
        $data = $r->validate([
            'code' => ['required', 'string'],
            'car_id' => ['required', 'integer', 'exists:dacars_cars,id'],
            'start_date' => ['required', 'string'],
            'end_date' => ['required', 'string'],
            'customer_email' => ['nullable', 'email'],
        ]);

        $tz = 'Europe/Bucharest';
        $start = parseDateTimeFlexible($data['start_date'], $tz);
        $end = parseDateTimeFlexible($data['end_date'], $tz);
        if (! $start || ! $end) {
            return response()->json(['message' => 'Invalid dates'], 422);
        }

        $coupon = Coupon::where('code', Str::upper($data['code']))->first();
        if (! $coupon || ! $coupon->isValid()) {
            return response()->json(['message' => 'Invalid or expired coupon', 'valid' => false], 200);
        }

        if (! $coupon->passesDateWindow($start, $end)) {
            return response()->json(['message' => 'Cuponul nu este valabil pentru perioada selectată.', 'valid' => false], 200);
        }

        if ($coupon->limited_to_email) {
            $customerEmail = strtolower(trim((string) ($data['customer_email'] ?? '')));
            if ($customerEmail === '' || strcasecmp($customerEmail, $coupon->limited_to_email) !== 0) {
                throw ValidationException::withMessages([
                    'coupon_code' => 'Emailul din cupon nu coincide cu cel din cererea de rezervare.',
                ]);
            }
        }

        $priceService = app(CarPriceService::class);
        $days = max(1, (int) $priceService->rentalDays($start, $end));
        if ($days <= 0) {
            $days = 1;
        }

        // Mașina + relații minime necesare pentru preț și resource
        $car = Car::query()
            ->with([
                'categories:id,name',
                'categories.prices:id,category_id,days,days_end,price',
                'type:id,name', 'transmission:id,name', 'fuel:id,name', 'make:id,name',
            ])
            ->where('status', 'available')
            ->findOrFail($data['car_id']);

        // 1) preț de bază / zi după nr. de zile
        $basePerDay = (float) $this->basePricePerDay($car, $days);
        $cascoPct = (float) config('dacars.casco_percentage', 20);
        $cascoPerDay = $basePerDay * (1 + $cascoPct / 100);

        // 2) totaluri nediscountate
        $subtotalDeposit = $basePerDay * $days;
        $subtotalCasco = $cascoPerDay * $days;

        // 3) aplicăm cuponul (pe total), apoi transformăm în preț/zi ca să rămână compatibil cu CarResource
        $depRes = $coupon->applyTo($subtotalDeposit, $start, $end);
        $casRes = $coupon->applyTo($subtotalCasco, $start, $end);

        $newTotalDeposit = $depRes['newSubtotal'];
        $newTotalCasco = $casRes['newSubtotal'];

        $newPerDay = $days > 0 ? $newTotalDeposit / $days : 0.0;
        $newPerDayCasco = $days > 0 ? $newTotalCasco / $days : 0.0;

        $roundedPerDay = $this->roundAmount($newPerDay);
        $roundedPerDayCasco = $this->roundAmount($newPerDayCasco);
        $roundedTotalDeposit = $this->roundAmount($roundedPerDay * $days);
        $roundedTotalCasco = $this->roundAmount($roundedPerDayCasco * $days);

        // 4) Decorăm modelul cu atributele pe care CarResource le citește deja
        $car->setAttribute('rental_rate', $roundedPerDay);
        $car->setAttribute('rental_rate_casco', $roundedPerDayCasco);
        $car->setAttribute('base_price', $this->roundAmount($basePerDay));
        $car->setAttribute('total_deposit', $roundedTotalDeposit);
        $car->setAttribute('total_without_deposit', $roundedTotalCasco);
        $car->setAttribute('rental_start_date', $start->toIso8601String());
        $car->setAttribute('rental_end_date', $end->toIso8601String());
        // opțional trimitem și meta despre cupon
        $car->setAttribute('coupon_code', $coupon->code);
        $car->setAttribute('coupon_amount_deposit', $this->roundAmount($depRes['discount']));
        $car->setAttribute('coupon_amount_casco', $this->roundAmount($casRes['discount']));

        // 5) Returnăm CarResource ca în restul aplicației (frontend-ul tău mapează exact aceste câmpuri)
        return CarResource::make($car);
    }

    private function roundAmount($value): int
    {
        return (int) round((float) $value, 0, PHP_ROUND_HALF_UP);
    }

    /** Prețul / zi în funcție de nr. de zile (alege cea mai specifică regulă din Price) */
    protected function basePricePerDay(Car $car, int $days): float
    {
        $catIds = $car->categories->pluck('id')->all();
        if (empty($catIds)) {
            return 0.0;
        }

        $row = Price::query()
            ->whereIn('category_id', $catIds)
            ->where('days', '<=', $days)
            ->where(function ($q) use ($days) {
                $q->whereNull('days_end')->orWhere('days_end', '>=', $days);
            })
            ->orderByDesc('days')  // cea mai specifică regulă primează
            ->first();

        return (float) ($row->price ?? 0.0);
    }
}
