<?php

namespace App\Http\Controllers\API\Admin;

use App\Http\Controllers\API\BookingController as BaseBookingController;
use App\Http\Requests\Bookings\ExtendBookingRequest;
use App\Http\Requests\Bookings\StoreBookingRequest;
use App\Http\Requests\Bookings\UpdateBookingRequest;
use App\Http\Resources\BookingResource;
use App\Models\Booking;
use App\Models\Customer;
use App\Services\BookingService;
use App\Services\Pricing\CarPriceService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use setasign\Fpdi\Fpdi;

use function round_money;

class BookingController extends BaseBookingController
{
    public function store(Request $r)
    {
        $this->normaliseAdvancePayment($r);

        $form = new StoreBookingRequest();
        $form->setContainer(app());
        $form->setRedirector(app('redirect'));

        $validated = Validator::make(
            $r->all(),
            $form->rules(),
            $form->messages(),
            $form->attributes()
        )->validate();

        $data = array_merge($validated, $r->only([
            'car_image',
            'car_name',
            'advance_payment',
            'coupon_type',
        ]));

        if (! isset($data['customer_id']) && auth('customers')->check()) {
            $customer = auth('customers')->user();
            $data['customer_id'] = $customer->id;
            $data['customer_name'] = $data['customer_name'] ?? $customer->name;
            $data['customer_email'] = $data['customer_email'] ?? $customer->email;
            $data['customer_phone'] = $data['customer_phone'] ?? $customer->phone;
        }

        unset($data['offers_discount'], $data['deposit_waived']);

        $wheelPrizeInput = $data['wheel_prize'] ?? $r->input('wheel_prize', []);
        if (! is_array($wheelPrizeInput)) {
            $wheelPrizeInput = [];
        }

        if (array_key_exists('applied_offers', $data)) {
            $appliedOffersInput = $data['applied_offers'];
        } elseif ($r->has('applied_offers')) {
            $appliedOffersInput = $r->input('applied_offers');
        } else {
            $appliedOffersInput = [];
        }
        if (! is_array($appliedOffersInput)) {
            $appliedOffersInput = [];
        }

        $wheelPrizeDiscount = array_key_exists('wheel_prize_discount', $data)
            ? $data['wheel_prize_discount']
            : $r->input('wheel_prize_discount', 0);
        $wheelPrizeId = array_key_exists('wheel_of_fortune_prize_id', $data)
            ? $data['wheel_of_fortune_prize_id']
            : $r->input('wheel_of_fortune_prize_id');

        unset($data['wheel_prize']);

        $serviceIds = $data['service_ids'] ?? $r->input('service_ids', []);
        if (! is_array($serviceIds)) {
            $serviceIds = [];
        }

        $keepOldPriceRequest = $r->boolean('keep_old_price');
        $manualBasePrice = $keepOldPriceRequest ? $r->input('base_price') : null;
        $manualBasePriceCasco = $keepOldPriceRequest ? $r->input('base_price_casco') : null;
        $manualOriginalPrice = $keepOldPriceRequest ? $r->input('original_price_per_day') : null;
        $manualOriginalWithDeposit = $keepOldPriceRequest ? $r->input('original_with_deposit') : null;

        $start = $this->prepareRentalDateTime(
            $data['rental_start_date'],
            $data['rental_start_time'] ?? $r->input('rental_start_time')
        );
        $end = $this->prepareRentalDateTime(
            $data['rental_end_date'],
            $data['rental_end_time'] ?? $r->input('rental_end_time')
        );

        /** @var BookingService $service */
        $service = app(BookingService::class);

        $withDeposit = array_key_exists('with_deposit', $data)
            ? (bool) $data['with_deposit']
            : $r->boolean('with_deposit');

        $quotePayload = [
            'car_id' => $data['car_id'],
            'rental_start_date' => $start,
            'rental_end_date' => $end,
            'advance_payment' => $data['advance_payment'] ?? 0,
            'with_deposit' => $withDeposit,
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
            'applied_offers' => $appliedOffersInput,
            'customer_email' => $data['customer_email'] ?? $r->input('customer_email'),
            'allow_deposit_override' => array_key_exists('with_deposit', $data),
        ];

        $pricing = $service->calculateQuote2($quotePayload);

        $pricingAssignments = $this->buildPricingAssignments($pricing, $appliedOffersInput, [
            'with_deposit' => (bool) $withDeposit,
            'price_per_day' => (float) ($data['price_per_day'] ?? 0),
            'sub_total' => (float) ($data['sub_total'] ?? 0),
            'total' => (float) ($data['total'] ?? 0),
            'total_services' => (float) ($data['total_services'] ?? 0),
            'total_before_wheel_prize' => (float) ($data['total_before_wheel_prize'] ?? 0),
            'wheel_prize_discount' => (float) $wheelPrizeDiscount,
            'advance_payment' => (float) ($data['advance_payment'] ?? 0),
            'coupon_amount' => (float) ($data['coupon_amount'] ?? 0),
            'coupon_code' => $data['coupon_code'] ?? null,
            'offers_discount' => $data['offers_discount'] ?? 0,
            'deposit_waived' => false,
            'wheel_of_fortune_prize_id' => $wheelPrizeId,
        ]);

        $data['with_deposit'] = $pricingAssignments['with_deposit'];
        $data['price_per_day'] = $pricingAssignments['price_per_day'];
        $data['sub_total'] = $pricingAssignments['sub_total'];
        $data['total'] = $pricingAssignments['total'];
        $data['total_services'] = $pricingAssignments['total_services'];
        $data['service_ids'] = $pricing['service_ids'] ?? $serviceIds;
        $data['advance_payment'] = $pricingAssignments['advance_payment'];
        $data['total_before_wheel_prize'] = $pricingAssignments['total_before_wheel_prize'];
        $data['wheel_prize_discount'] = $pricingAssignments['wheel_prize_discount'];
        $data['coupon_amount'] = $pricingAssignments['coupon_amount'];
        $data['coupon_code'] = $pricingAssignments['coupon_code'];
        $data['applied_offers'] = $pricingAssignments['applied_offers'];
        $data['offers_discount'] = $pricingAssignments['offers_discount'];
        $data['deposit_waived'] = $pricingAssignments['deposit_waived'];
        $data['wheel_of_fortune_prize_id'] = $pricingAssignments['wheel_of_fortune_prize_id'];

        if (($data['coupon_amount'] ?? 0) <= 0 || ($data['coupon_type'] === 'code' && empty($data['coupon_code']))) {
            $data['coupon_type'] = null;
        }

        $data['_pricing_context'] = [
            'keep_old_price' => $keepOldPriceRequest,
            'base_price' => $manualBasePrice,
            'base_price_casco' => $manualBasePriceCasco,
            'original_price_per_day' => $manualOriginalPrice,
            'original_with_deposit' => $manualOriginalWithDeposit,
            'wheel_prize' => $wheelPrizeInput,
            'applied_offers' => $appliedOffersInput,
        ];

        $shouldSendEmail = $r->boolean('send_email', true);

        $createBooking = function () use ($service, $data, $pricingAssignments) {
            return DB::transaction(function () use ($service, $data, $pricingAssignments) {
                $created = $service->create($data, true);

                $created->forceFill($pricingAssignments)->save();

                return $created->refresh();
            });
        };

        $booking = $shouldSendEmail
            ? $createBooking()
            : Booking::withoutEvents(fn () => $createBooking());

        $booking->loadMissing('services');

        $this->cacheFlush();

        return (new BookingResource($booking))
            ->additional(['message' => 'Booking created'])
            ->response()
            ->setStatusCode(201);
    }

    public function extend(ExtendBookingRequest $request, Booking $booking)
    {
        $validated = $request->validated();

        $extendedUntil = $validated['extended_until'];
        $pricePerDay = $validated['price_per_day'] ?? null;
        $paid = (bool) $validated['paid'];

        /** @var BookingService $service */
        $service = app(BookingService::class);

        $updated = $service->extend($booking, $extendedUntil, $pricePerDay, $paid);

        $updated->loadMissing('services');

        $this->cacheFlush();

        return (new BookingResource($updated))
            ->additional(['message' => 'Booking extended'])
            ->response()
            ->setStatusCode(200);
    }

    public function storeAndGenerateContract(Request $r)
    {
        try {
            if ($r->filled('start') && !$r->filled('rental_start_date')) {
                $r->merge(['rental_start_date' => $r->input('start')]);
            }
            if ($r->filled('end') && !$r->filled('rental_end_date')) {
                $r->merge(['rental_end_date' => $r->input('end')]);
            }
            if ($r->filled('pricePerDay') && !$r->filled('price_per_day')) {
                $r->merge(['price_per_day' => $r->input('pricePerDay')]);
            }
            if ($r->filled('services') && !$r->filled('total_services')) {
                $r->merge(['total_services' => $r->input('services')]);
            }
            if ($r->filled('advance') && !$r->filled('advance_payment')) {
                $r->merge(['advance_payment' => $r->input('advance')]);
            }
            if ($r->filled('advancePayment') && !$r->filled('advance_payment')) {
                $r->merge(['advance_payment' => $r->input('advancePayment')]);
            }
            if ($r->filled('withDeposit') && !$r->filled('with_deposit')) {
                $r->merge(['with_deposit' => $r->input('withDeposit')]);
            }

            $r->merge([
                'base_price'             => $r->input('price_per_day'),
                'base_price_casco'       => $r->input('price_per_day'),
                'original_price_per_day' => $r->input('price_per_day'),
                'original_with_deposit'  => $r->boolean('with_deposit'),
                'keep_old_price'         => true,
            ]);

            $shouldSendEmail = $r->boolean('send_email', true);

            $booking = $shouldSendEmail
                ? $this->persistBooking($r)
                : Booking::withoutEvents(fn () => $this->persistBooking($r));

            $service = app(CarPriceService::class);
            $days = $service->rentalDays($booking->rental_start_date, $booking->rental_end_date);
            $totals = app(BookingService::class)->computeTotals(
                $booking->price_per_day,
                $days,
                (float) $booking->total_services,
                (float) $booking->coupon_amount,
                null,
                (float) $booking->wheel_prize_discount
            );
            $booking->update(array_merge($totals, [
                'advance_payment' => (float) $r->input('advance_payment', 0),
            ]));
            $booking->refresh();

            $data = $this->contractDataFromBooking($booking, $r, $service);
            $url = $this->renderContract($data, (bool) $booking->with_deposit);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Eroare.',
                'error'   => $e->getMessage(),
            ], 500);
        }

        return (new BookingResource($booking))
            ->additional([
                'message' => 'Booking created',
                'contract_url' => $url,
            ])
            ->response()
            ->setStatusCode(201);
    }

    public function update(Request $r, int $id)
    {
        $booking = Booking::findOrFail($id);

        $this->normaliseAdvancePayment($r);

        $form = new UpdateBookingRequest();
        $form->setRouteResolver(fn () => $r->route());
        $validated = Validator::make(
            $r->all(),
            $form->rules(),
            $form->messages(),
            $form->attributes()
        )->validate();

        $data = array_merge($validated, $r->only([
            'car_image', 'car_name', 'advance_payment', 'coupon_type'
        ]));

        unset($data['offers_discount'], $data['deposit_waived']);

        $wheelPrizeInput = $data['wheel_prize'] ?? $r->input('wheel_prize', []);
        if (array_key_exists('applied_offers', $data)) {
            $appliedOffersInput = $data['applied_offers'];
        } elseif ($r->has('applied_offers')) {
            $appliedOffersInput = $r->input('applied_offers');
        } else {
            $appliedOffersInput = $booking->applied_offers ?? [];
        }
        if (! is_array($appliedOffersInput)) {
            $appliedOffersInput = [];
        }
        $wheelPrizeDiscount = array_key_exists('wheel_prize_discount', $data)
            ? $data['wheel_prize_discount']
            : $r->input('wheel_prize_discount', $booking->wheel_prize_discount);
        $wheelPrizeId = array_key_exists('wheel_of_fortune_prize_id', $data)
            ? $data['wheel_of_fortune_prize_id']
            : $r->input('wheel_of_fortune_prize_id', $booking->wheel_of_fortune_prize_id);

        unset($data['wheel_prize']);

        $carId = $data['car_id'] ?? $booking->car_id;
        $start = $data['rental_start_date'] ?? optional($booking->rental_start_date)->toDateTimeString();
        $end = $data['rental_end_date'] ?? optional($booking->rental_end_date)->toDateTimeString();
        $withDeposit = array_key_exists('with_deposit', $data)
            ? $data['with_deposit']
            : $booking->with_deposit;

        /** @var BookingService $service */
        $service = app(BookingService::class);

        $keepOldPriceRequest = $r->boolean('keep_old_price');
        $manualBasePrice = $keepOldPriceRequest ? $r->input('base_price') : null;
        $manualBasePriceCasco = $keepOldPriceRequest ? $r->input('base_price_casco') : null;
        $manualOriginalPrice = $keepOldPriceRequest ? $r->input('original_price_per_day') : null;
        $manualOriginalWithDeposit = $keepOldPriceRequest ? $r->input('original_with_deposit') : null;

        $serviceIds = $r->input('service_ids', []);
        if (! is_array($serviceIds)) {
            $serviceIds = [];
        }

        $quotePayload = [
            'car_id' => $carId,
            'rental_start_date' => $start,
            'rental_end_date' => $end,
            'advance_payment' => $data['advance_payment'] ?? $booking->advance_payment ?? 0,
            'with_deposit' => $withDeposit,
            'coupon_type' => array_key_exists('coupon_type', $data)
                ? $data['coupon_type']
                : $booking->coupon_type,
            'coupon_amount' => $data['coupon_amount'] ?? $booking->coupon_amount,
            'coupon_code' => array_key_exists('coupon_code', $data)
                ? $data['coupon_code']
                : $booking->coupon_code,
            'keep_old_price' => $keepOldPriceRequest,
            'base_price' => $manualBasePrice,
            'base_price_casco' => $manualBasePriceCasco,
            'total_services' => $data['total_services'] ?? $booking->total_services,
            'service_ids' => $serviceIds,
            'original_price_per_day' => $manualOriginalPrice,
            'original_with_deposit' => $manualOriginalWithDeposit,
            'wheel_prize_discount' => $wheelPrizeDiscount,
            'wheel_of_fortune_prize_id' => $wheelPrizeId,
            'wheel_prize' => $wheelPrizeInput,
            'applied_offers' => $appliedOffersInput,
            'customer_email' => $data['customer_email'] ?? $booking->customer_email,
            'allow_deposit_override' => array_key_exists('with_deposit', $data),
            'booking_id' => $booking->id,
        ];

        $pricing = $service->calculateQuote2($quotePayload);

        $pricingAssignments = $this->buildPricingAssignments($pricing, $appliedOffersInput, [
            'with_deposit' => (bool) $withDeposit,
            'price_per_day' => (float) ($data['base_price'] ?? $booking->price_per_day ?? 0),
            'sub_total' => (float) ($data['sub_total'] ?? $booking->sub_total ?? 0),
            'total' => (float) ($data['total'] ?? $booking->total ?? 0),
            'total_services' => (float) ($data['total_services'] ?? $booking->total_services ?? 0),
            'total_before_wheel_prize' => (float) ($data['total_before_wheel_prize']
                ?? $booking->total_before_wheel_prize ?? 0),
            'wheel_prize_discount' => (float) $wheelPrizeDiscount,
            'advance_payment' => (float) ($data['advance_payment'] ?? $booking->advance_payment ?? 0),
            'coupon_amount' => (float) ($data['coupon_amount'] ?? $booking->coupon_amount ?? 0),
            'coupon_code' => $data['coupon_code'] ?? $booking->coupon_code,
            'offers_discount' => $data['offers_discount'] ?? $booking->offers_discount ?? null,
            'deposit_waived' => (bool) ($data['deposit_waived'] ?? $booking->deposit_waived ?? false),
            'wheel_of_fortune_prize_id' => $wheelPrizeId,
        ]);

        $data['with_deposit'] = $pricingAssignments['with_deposit'];
        $data['price_per_day'] = $pricingAssignments['price_per_day'];
        $data['sub_total'] = $pricingAssignments['sub_total'];
        $data['total'] = $pricingAssignments['total'];
        $data['total_services'] = $pricingAssignments['total_services'];
        $data['service_ids'] = $pricing['service_ids'] ?? $serviceIds;
        $data['advance_payment'] = $pricingAssignments['advance_payment'];
        $data['total_before_wheel_prize'] = $pricingAssignments['total_before_wheel_prize'];
        $data['wheel_prize_discount'] = $pricingAssignments['wheel_prize_discount'];
        $data['coupon_amount'] = $pricingAssignments['coupon_amount'];
        $data['coupon_code'] = $pricingAssignments['coupon_code'];
        $data['applied_offers'] = $pricingAssignments['applied_offers'];
        $data['offers_discount'] = $pricingAssignments['offers_discount'];
        $data['deposit_waived'] = $pricingAssignments['deposit_waived'];
        $data['wheel_of_fortune_prize_id'] = $wheelPrizeId;
        if (($data['coupon_amount'] ?? 0) <= 0 || (isset($data['coupon_type']) && $data['coupon_type'] === 'code' && empty($data['coupon_code']))) {
            $data['coupon_type'] = null;
        }

        $data['_pricing_context'] = [
            'keep_old_price' => $keepOldPriceRequest,
            'base_price' => $manualBasePrice,
            'base_price_casco' => $manualBasePriceCasco,
            'original_price_per_day' => $manualOriginalPrice,
            'original_with_deposit' => $manualOriginalWithDeposit,
            'wheel_prize' => $wheelPrizeInput,
            'applied_offers' => $appliedOffersInput,
        ];

        $shouldSendEmail = $r->boolean('send_email', true);

        $updateBooking = function () use ($service, $booking, $data, $pricingAssignments) {
            return DB::transaction(function () use ($service, $booking, $data, $pricingAssignments) {
                $updated = $service->update($booking, $data, skipAvailabilityCheck: true, admin: true);

                $updated->forceFill($pricingAssignments)->save();

                return $updated->refresh();
            });
        };

        $booking = $shouldSendEmail
            ? $updateBooking()
            : Booking::withoutEvents(fn () => $updateBooking());

        $this->cacheFlush();

        return (new BookingResource($booking))
            ->additional(['message' => 'Booking updated']);
    }

    protected function normaliseAdvancePayment(Request $request): void
    {
        if ($request->filled('advance_payment')) {
            return;
        }

        if ($request->filled('advancePayment')) {
            $request->merge(['advance_payment' => $request->input('advancePayment')]);

            return;
        }

        if ($request->filled('advance')) {
            $request->merge(['advance_payment' => $request->input('advance')]);
        }
    }

    protected function buildPricingAssignments(array $pricing, array $appliedOffersInput, array $fallbacks): array
    {
        $discountDetails = [];

        if (isset($pricing['discount'])) {
            if (is_array($pricing['discount'])) {
                $discountDetails = $pricing['discount'];
            } elseif (is_numeric($pricing['discount'])) {
                $discountDetails = ['discount' => (float) $pricing['discount']];
            }
        }

        $pricingSubTotalBase = (float) ($pricing['sub_total']
            ?? $pricing['subtotal']
            ?? $fallbacks['sub_total']
            ?? 0);

        $discountSubtotalRaw = array_key_exists('subtotal', $discountDetails)
            ? (is_numeric($discountDetails['subtotal']) ? (float) $discountDetails['subtotal'] : null)
            : null;
        $discountTotalRaw = array_key_exists('total', $discountDetails)
            ? (is_numeric($discountDetails['total']) ? (float) $discountDetails['total'] : null)
            : null;
        $discountAmountRaw = array_key_exists('discount', $discountDetails)
            ? (is_numeric($discountDetails['discount']) ? (float) $discountDetails['discount'] : 0.0)
            : 0.0;
        $couponAmountRaw = array_key_exists('coupon_amount', $discountDetails)
            ? (is_numeric($discountDetails['coupon_amount']) ? (float) $discountDetails['coupon_amount'] : 0.0)
            : null;

        $hasMeaningfulDiscount = false;
        if (($discountSubtotalRaw !== null && $discountSubtotalRaw > 0.0)
            || ($discountTotalRaw !== null && $discountTotalRaw > 0.0)
            || $discountAmountRaw > 0.0) {
            $hasMeaningfulDiscount = true;
        } elseif ($couponAmountRaw !== null && $couponAmountRaw > 0.0 && $pricingSubTotalBase > 0.0) {
            if ($couponAmountRaw >= $pricingSubTotalBase) {
                $hasMeaningfulDiscount = true;
            }
        }

        if (! $hasMeaningfulDiscount) {
            $discountSubtotalRaw = null;
            $discountTotalRaw = null;
        }

        $pricePerDay = (float) ($pricing['rental_rate']
            ?? $pricing['price_per_day']
            ?? $pricing['base_price']
            ?? $fallbacks['price_per_day']
            ?? 0);
        $days = (int) ($pricing['days'] ?? 0);
        $totalServices = (float) ($pricing['total_services']
            ?? $fallbacks['total_services']
            ?? 0);
        $advancePayment = (float) ($pricing['advance_payment']
            ?? $fallbacks['advance_payment']
            ?? 0);
        $wheelPrizeDiscount = (float) ($pricing['wheel_prize_discount']
            ?? $fallbacks['wheel_prize_discount']
            ?? 0);

        $subTotal = (float) ($discountSubtotalRaw
            ?? $pricingSubTotalBase
            ?? 0);

        if ($subTotal <= 0.0 && $pricePerDay > 0.0) {
            $computedSubTotal = round_money($pricePerDay * max(1, $days));
            if ($computedSubTotal > 0.0) {
                $subTotal = $computedSubTotal;
            }
        }

        $totalBeforeWheel = $pricing['total_before_wheel_prize']
            ?? $pricing['total_before_wheel']
            ?? $fallbacks['total_before_wheel_prize']
            ?? null;

        $offersDiscountValue = $pricing['offers_discount'] ?? ($fallbacks['offers_discount'] ?? null);

        $couponBaseAmount = $couponAmountRaw ?? (float) ($pricing['coupon_amount']
            ?? $fallbacks['coupon_amount']
            ?? 0);
        $offersBaseAmount = (float) ($offersDiscountValue ?? 0);

        $computedBeforeWheel = round_money(max(
            0.0,
            $subTotal + $totalServices - max(0.0, $couponBaseAmount) - max(0.0, $offersBaseAmount)
        ));

        if ($totalBeforeWheel === null || $totalBeforeWheel <= 0.0) {
            $totalBeforeWheel = $computedBeforeWheel;
        }

        $totalBeforeWheel = (float) max(0, (float) $totalBeforeWheel);

        $pricingTotalBase = (float) ($pricing['total']
            ?? $fallbacks['total']
            ?? $totalBeforeWheel
            ?? 0);

        $total = $discountTotalRaw ?? $pricingTotalBase;
        $computedTotal = round_money(max(
            0.0,
            $computedBeforeWheel - max(0.0, $wheelPrizeDiscount)
        ));

        if ($total > 0.0 && $advancePayment > 0.0 && $computedTotal > 0.0) {
            $expectedWithAdvance = round_money($total + $advancePayment);

            if (abs($expectedWithAdvance - $computedTotal) <= 0.01) {
                $total = $computedTotal;
                $totalBeforeWheel = $computedBeforeWheel;
            }
        }

        if ($total <= 0.0) {
            if ($discountTotalRaw !== null && $discountTotalRaw <= 0.0) {
                $total = 0.0;
            } else {
                if ($computedTotal > 0.0) {
                    $total = $computedTotal;
                } elseif ($pricingTotalBase > 0.0) {
                    $total = $pricingTotalBase;
                }
            }
        }

        $total = (float) max(0, (float) $total);
        $totalBeforeWheel = (float) max(0, (float) $totalBeforeWheel);

        $couponAmount = max(0.0, (float) $couponBaseAmount);

        $couponCodeRaw = array_key_exists('coupon_code', $discountDetails) ? $discountDetails['coupon_code'] : null;
        $couponCode = $pricing['coupon_code']
            ?? $couponCodeRaw
            ?? $fallbacks['coupon_code']
            ?? null;

        return [
            'with_deposit' => (bool) ($pricing['with_deposit'] ?? $fallbacks['with_deposit'] ?? false),
            'price_per_day' => $pricePerDay,
            'sub_total' => $subTotal,
            'total' => $total,
            'total_services' => $totalServices,
            'total_before_wheel_prize' => $totalBeforeWheel,
            'wheel_prize_discount' => $wheelPrizeDiscount,
            'advance_payment' => $advancePayment,
            'coupon_amount' => $couponAmount,
            'coupon_code' => $couponCode,
            'applied_offers' => $pricing['applied_offers'] ?? $appliedOffersInput,
            'offers_discount' => $offersDiscountValue !== null ? (float) $offersDiscountValue : null,
            'deposit_waived' => (bool) ($pricing['deposit_waived']
                ?? $fallbacks['deposit_waived']
                ?? false),
            'wheel_of_fortune_prize_id' => $pricing['wheel_of_fortune_prize_id']
                ?? $fallbacks['wheel_of_fortune_prize_id']
                ?? null,
        ];
    }

    public function detachService(int $bookingId, int $serviceId)
    {
        $booking = Booking::with('services')->findOrFail($bookingId);

        $serviceId = (int) $serviceId;

        if (!$booking->services->contains('id', $serviceId)) {
            return response()->json([
                'message' => 'Service not attached to booking.',
            ], 404);
        }

        $remainingServiceIds = $booking->services
            ->pluck('id')
            ->filter(fn ($id) => (int) $id !== $serviceId)
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();

        $payload = [
            'service_ids' => $remainingServiceIds,
        ];

        if ($remainingServiceIds === []) {
            $payload['total_services'] = 0;
        }

        /** @var BookingService $service */
        $service = app(BookingService::class);

        $updated = $service->update($booking, $payload, skipAvailabilityCheck: true);

        $this->cacheFlush();

        return (new BookingResource($updated))
            ->additional(['message' => 'Service removed from booking']);
    }

    public function updateDate(int $id, Request $request)
    {
        $booking = Booking::findOrFail($id);
        $startDate = Carbon::parse($request->input('arrivalDate') . ' ' . $request->input('arrivalTime'));
        $endDate = Carbon::parse($request->input('returnDate') . ' ' . $request->input('returnTime'));
        $booking->update([
            'rental_start_date' => $startDate,
            'rental_end_date'   => $endDate,
        ]);
        $this->cacheFlush();
        return (new BookingResource($booking->refresh()))
            ->additional(['success' => true]);
    }

    public function generateContract(Request $r, ?Booking $booking = null)
    {
        $service = app(CarPriceService::class);

        $data = $booking
            ? $this->contractDataFromBooking($booking, $r, $service)
            : $this->contractDataFromInput($r, $service);

        $withDeposit = $booking
            ? (bool) $booking->with_deposit
            : $r->boolean('with_deposit');
        $url = $this->renderContract($data, $withDeposit);

        return response()->json(['url' => $url]);
    }

    public function getCustomerByPhone(Request $r)
    {
        $needle = trim((string) $r->input('phone', ''));
        if ($needle === '') {
            return response()->json([]);
        }

        $like = '%'.$needle.'%';

        $fromBookings = Booking::query()
            ->selectRaw('customer_email as email, customer_name as name, customer_phone as phone, created_at')
            ->whereNotNull('customer_phone')
            ->where('customer_phone', 'like', $like)
            ->get();

        $fromCustomers = Customer::query()
            ->selectRaw('email, name, phone, created_at')
            ->whereNotNull('phone')
            ->where('phone', 'like', $like)
            ->get();

        $all = $fromBookings->concat($fromCustomers);

        $NO_EMAIL_KEY = '__NO_EMAIL__';

        $grouped = $all
            ->groupBy(function ($row) use ($NO_EMAIL_KEY) {
                $email = trim((string) ($row->email ?? ''));
                return $email !== '' ? mb_strtolower($email) : $NO_EMAIL_KEY;
            })
            ->map(function (Collection $rows, string $key) use ($NO_EMAIL_KEY) {
                $emailValue = $key === $NO_EMAIL_KEY
                    ? null
                    : ($rows->pluck('email')->filter()->map(fn($e) => trim((string)$e))->first() ?? null);

                $names  = $rows->pluck('name')->filter()->map(fn ($v) => trim((string) $v))->unique()->values()->all();
                $phones = $rows->pluck('phone')->filter()->map(fn ($v) => trim((string) $v))->unique()->values()->all();

                $latest = $rows->sortByDesc(function ($row) {
                    return $row->created_at ? \Illuminate\Support\Carbon::parse($row->created_at) : now()->subYears(50);
                })->first();

                return [
                    'email'  => $emailValue,
                    'names'  => $names,
                    'phones' => $phones,
                    'latest' => [
                        'name'       => $latest?->name,
                        'phone'      => $latest?->phone,
                        'created_at' => optional($latest?->created_at)->toISOString(),
                    ],
                ];
            })
            ->values();

        return response()->json($grouped);
    }

    protected function contractDataFromBooking(Booking $booking, Request $r, CarPriceService $service): array
    {
        $booking->loadMissing('car.fuel');
        $days = $service->rentalDays(
            $booking->rental_start_date,
            $booking->rental_end_date
        );

        return [
            'booking_number'        => $booking->booking_number,
            'customer_name'         => $booking->customer_name,
            'cnp'                   => $r->input('cnp'),
            'license'               => $r->input('license'),
            'car_name'              => $booking->car->name,
            'license_plate'         => $booking->car->license_plate,
            'days'                  => $days,
            'start'                 => Carbon::parse($booking->rental_start_date)->format('d/m/Y'),
            'end'                   => Carbon::parse($booking->rental_end_date)->format('d/m/Y'),
            'price_per_day'         => (($booking->total - $booking->total_services) / $days) * 5,
            'total'                 => ($booking->total - $booking->total_services) * 5 ?? 0,
            'advance'               => $booking->advance_payment * 5 ?? 0,
            'services'              => $booking->total_services * 5 ?? 0,
            'balance'               => (($booking->total ?? 0) - ($booking->advance_payment ?? 0)) * 5 ?? 0,
            'deposit'               => (int) $r->input('deposit', $booking->car->deposit) * 5,
            'fuel'                  => $booking->car->fuel->name,
            'customer_name_footer'  => $booking->customer_name,
            'date_today'            => Carbon::parse($booking->rental_start_date)->format('d-m-Y'),
        ];
    }

    protected function contractDataFromInput(Request $r, CarPriceService $service): array
    {
        $days = $service->rentalDays(
            $r->input('start'),
            $r->input('end')
        );
        $car  = $r->input('car', []);

        return [
            'booking_number'        => $r->input('bookingNumber'),
            'customer_name'         => $r->input('name'),
            'cnp'                   => $r->input('cnp'),
            'license'               => $r->input('license'),
            'car_name'              => $car['name'] ?? '',
            'license_plate'         => $car['license_plate'] ?? '',
            'days'                  => $days,
            'start'                 => Carbon::parse($r->input('start'))->format('d/m/Y'),
            'end'                   => Carbon::parse($r->input('end'))->format('d/m/Y'),
            'price_per_day'         => number_format($r->input('pricePerDay') ?? 0, 2, '.', ''),
            'total'                 => (((int) $r->input('pricePerDay') * $days) + (int) $r->input('services')) * 5 ?? 0,
            'advance'               => (int) $r->input('advance') * 5 ?? 0,
            'services'              => (int) $r->input('services') * 5 ?? 0,
            'balance'               => (int) $r->input('balance') * 5 ?? 0,
            'deposit'               => (int) $r->input('deposit', $car['deposit'] ?? 0) * 5,
            'fuel'                  => $car['fuel']['name'] ?? '',
            'customer_name_footer'  => $r->input('name'),
            'date_today'            => Carbon::parse($r->input('start'))->format('d-m-Y'),
        ];
    }

    protected function renderContract(array $data, bool $withDeposit): string
    {
        $filePath = storage_path('app/public/contracts/' . ($withDeposit ? 'CuGarantie.pdf' : 'FaraGarantie.pdf'));
        $pdf = new Fpdi();
        $pageCount = $pdf->setSourceFile($filePath);

        for ($i = 1; $i <= $pageCount; $i++) {
            $pdf->AddPage();
            $tplId = $pdf->importPage($i);
            $pdf->useTemplate($tplId);

            if ($i === 1) {
                $pdf->SetFont('Times', 'B', 14);
                $pdf->SetTextColor(0,0,0);
                $pdf->SetXY(97,68.5);
                $pdf->Write(10, $data['booking_number']);

                $pdf->SetXY(42,126.5);
                $pdf->Write(10, $data['customer_name']);

                $pdf->SetXY(42,136.5);
                $pdf->Write(10, $data['cnp']);

                $pdf->SetXY(135,136.5);
                $pdf->Write(10, $data['license']);

                $pdf->SetFont('Times','B',12);
                $pdf->SetXY(72,151);
                $pdf->Write(10, $data['car_name']);

                $pdf->SetXY(152,151);
                $pdf->Write(10, $data['license_plate']);

                $pdf->SetXY(55,161);
                $pdf->Write(10, $data['days']);

                $pdf->SetXY(110,161);
                $pdf->Write(10, $data['start']);

                $pdf->SetXY(168,161);
                $pdf->Write(10, $data['end']);

                $pdf->SetXY(50,170.5);
                $pdf->Write(10, $data['price_per_day']);

                $pdf->SetXY(85,179.5);
                $pdf->Write(10, $data['total']);

                $pdf->SetXY(148,179.5);
                $pdf->Write(10, $data['advance']);

                $pdf->SetXY(20,189.5);
                $pdf->Write(10, $data['services']);

                $pdf->SetXY(90,189.5);
                $pdf->Write(10, $data['balance']);

                if ($withDeposit) {
                    $pdf->SetXY(165,189.5);
                    $pdf->Write(10, $data['deposit']);
                    $pdf->SetXY(68,199);
                    $pdf->Write(10, 'X');
                } else {
                    $pdf->SetXY(106,199);
                    $pdf->Write(10, 'X');
                }
            }

            if ($i === $pageCount) {
                $pdf->SetFont('Arial','B',12);
                $pdf->SetTextColor(0,0,0);
                $pdf->SetXY(32,136.3);
                $pdf->Write(10, $data['fuel']);

                $pdf->SetFont('Arial','B',10);
                $pdf->SetXY(45,212);
                $pdf->Write(10, $data['customer_name_footer']);

                $pdf->SetFont('Arial','B',12);
                $pdf->SetXY(35,217);
                $pdf->Write(10, $data['date_today']);
            }
        }

        $output = $pdf->Output('contract.pdf', 'S');
        $path = 'contracts/generated/' . Str::uuid() . '.pdf';
        Storage::disk('public')->put($path, $output);

        return Storage::url($path);
    }
}
