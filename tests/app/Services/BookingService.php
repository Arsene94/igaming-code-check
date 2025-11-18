<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\Car;
use App\Models\Coupon;
use App\Models\Service;
use App\Services\Offers\OfferPricingService;
use App\Services\Pricing\CarPriceService;
use App\Services\Pricing\WheelPrizeCalculator;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

use function days_inclusive;
use function parseDateTimeFlexible;
use function round_money;
use function round_up;

class BookingService
{
    public function checkAvailability(int $carId, $start, $end): bool
    {

        return ! Booking::forCarBetween($carId, $start, $end)->exists();
    }

    public function computeTotals(
        float $pricePerDay,
        int $days,
        float $totalServices = 0.0,
        float $coupon = 0.0,
        ?float $taxRate = null,
        float $wheelPrizeDiscount = 0.0,
        float $offersDiscount = 0.0,
        ?float $overrideSubTotal = null
    ): array {
        $pricePerDay = round_money(max(0, $pricePerDay));
        $sub = $overrideSubTotal !== null
            ? round_money(max(0, $overrideSubTotal))
            : round_money($pricePerDay * max(1, $days));

        $coupon = round_money(max(0, $coupon));
        $totalServices = round_money(max(0, $totalServices));
        $offersDiscount = round_money(max(0, $offersDiscount));

        $taxRate = $taxRate ?? (float) config('tax.rate', 0); // ex. 0.19
        $tax = round_money($sub * $taxRate);

        $totalBeforeWheel = round_money(max(0, $sub + $tax + $totalServices - $coupon - $offersDiscount));
        $wheelPrizeDiscount = round_money(min(max(0, $wheelPrizeDiscount), $totalBeforeWheel));
        $total = round_money(max(0, $totalBeforeWheel - $wheelPrizeDiscount));

        return [
            'sub_total' => $sub,
            'tax_amount' => $tax,
            'total_before_wheel_prize' => $totalBeforeWheel,
            'wheel_prize_discount' => $wheelPrizeDiscount,
            'total' => $total,
        ];
    }

    public function calculateQuote2(array $payload): array
    {
        /** @var CarPriceService $priceService */
        $priceService = app(CarPriceService::class);
        $cascoPercent = (float) config('dacars.casco_percentage', 20.0);
        [$startDate, $endDate] = $this->normalizeRentalInterval($payload);
        $car_id = $payload['car_id'];
        $car = Car::query()->find($car_id);
        $days = max(1, (int) $priceService->rentalDays($startDate, $endDate));

        $bookingStart = $startDate ? parseDateTimeFlexible($startDate) : null;
        $bookingEnd = $endDate ? parseDateTimeFlexible($endDate) : null;
        $customerEmail = $payload['email'] ?? null;
        $subTotalDiscount = 0;
        $totalDiscount = 0;
        $advancePayment = $payload['advance_payment'] ?? 0;
        $booking = isset($payload['booking_id']) ? Booking::find($payload['booking_id']) : null;
        $keepOldPrice = $payload['keep_old_price'] ?? 0;
        $discount = 0;
        if ($booking) {
            if ($keepOldPrice) {
                $base_price = $booking->with_deposit ? $booking->price_per_day : $booking->price_per_day * (1 - $cascoPercent / 100);
                $base_price_casco = $booking->with_deposit ? $booking->price_per_day * (1 + $cascoPercent / 100) : $booking->price_per_day;
            } else {
                $priceService->applyRatesToCars([$car], $startDate, $endDate);
                $base_price = $car->rental_rate;
                $base_price_casco = $car->rental_rate_casco;
            }
        } else {

            $priceService->applyRatesToCars([$car], $startDate, $endDate);
            $base_price = $car->rental_rate;
            $base_price_casco = $car->rental_rate_casco;

        }
        $subTotal = $payload['with_deposit'] ? $base_price * $days : $base_price_casco * $days;

        $total = $subTotal;
        $couponType = $payload['coupon_type'] ?? null;
        $couponAmount = $payload['coupon_amount'] ?? null;
        $couponCode = $payload['coupon_code'] ?? null;
        $rental_rate = $base_price;
        $rental_rate_casco = $base_price_casco;

            if ($couponType === 'fixed_per_day') {
                $rental_rate = $couponAmount;
                $rental_rate_casco = $couponAmount;
                $subTotalDiscount = $payload['with_deposit'] ? $rental_rate * $days : $rental_rate_casco * $days;
                $totalDiscount = $subTotalDiscount;

            } elseif ($couponType === 'per_day') {
                $rental_rate = $base_price - $couponAmount;
                $rental_rate_casco = $base_price_casco - $couponAmount;

                $subTotalDiscount = $payload['with_deposit'] ? $rental_rate * $days : $rental_rate_casco * $days;
                $totalDiscount = $subTotalDiscount;
            } elseif ($couponType === 'days') {
                $rental_rate = $base_price;
                $rental_rate_casco = $base_price_casco;
                $discountDays = $days - $couponAmount;
                $subTotalDiscount = $payload['with_deposit'] ? $rental_rate * $discountDays : $rental_rate_casco * $discountDays;
                $totalDiscount = $subTotalDiscount;
            } elseif ($couponType === 'from_total') {
                $totalDiscount = $subTotal - $couponAmount;
                $subTotalDiscount = $totalDiscount;
                $rental_rate = $payload['with_deposit'] ? $totalDiscount / $days : ($totalDiscount / $days) * (1 - $cascoPercent / 100);
                $rental_rate_casco = $payload['with_deposit'] ? ($totalDiscount / $days) * (1 + $cascoPercent / 100) : $totalDiscount / $days;
            } elseif ($couponType === 'percentage') {
                $rental_rate = $base_price - ($base_price * $couponAmount / 100);
                $rental_rate_casco = $base_price_casco - ($base_price_casco * $couponAmount / 100);

                $subTotalDiscount = $payload['with_deposit'] ? $rental_rate * $days : $rental_rate_casco * $days;
                $totalDiscount = $subTotalDiscount;
            } elseif ($couponType === 'code') {
                if ($couponType === 'code' && $couponCode) {
                    $coupon = Coupon::active()->where('code', $couponCode)->first();

                    if ($coupon) {
                        if (! $coupon->passesDateWindow($bookingStart, $bookingEnd)) {
                            throw ValidationException::withMessages([
                                'coupon_code' => 'Cuponul nu este valabil pentru perioada selectată.',
                            ]);
                        }

                        if (! $coupon->isValid()) {
                            throw ValidationException::withMessages([
                                'coupon_code' => 'Cuponul a expirat sau nu mai este activ.',
                            ]);
                        }

                        if ($coupon->limited_to_email) {
                            $limitedEmail = strtolower(trim($coupon->limited_to_email));

                            if ($limitedEmail === '' || $customerEmail === null || $limitedEmail !== $customerEmail) {
                                throw ValidationException::withMessages([
                                    'coupon_code' => 'Emailul din cupon nu coincide cu cel din cererea de rezervare.',
                                ]);
                            }
                        }

                        ['discount' => $discount, 'newSubtotal' => $subTotalDiscount] = $coupon->applyTo(
                            $subTotal,
                            $bookingStart,
                            $bookingEnd
                        );
                        $totalDiscount = $subTotalDiscount;
                    }
                }
            }

        $serviceContext = $this->resolveServices($payload);
        $serviceIds = $serviceContext['ids'];
        $totalServices = $serviceContext['total'];

        $couponTotal = 0.0;
        if ($subTotal > 0 && $subTotalDiscount > 0 && $subTotalDiscount <= $subTotal) {
            $couponTotal = max(0.0, $subTotal - $subTotalDiscount);
        } elseif (isset($discount) && is_numeric($discount)) {
            $couponTotal = max(0.0, (float) $discount);
        }

        $total = $total + $totalServices - $advancePayment;
        $totalDiscount = $totalDiscount !== 0 ? $totalDiscount + $totalServices - $advancePayment : 0;
        $payload = [
            'days' => $days,
            'with_deposit' => $payload['with_deposit'],
            'base_price' => $payload['with_deposit']
                ? round_up($base_price)
                : round_up($base_price_casco),
            'rental_rate' => $payload['with_deposit']
                ? round_up($rental_rate)
                : round_up($rental_rate_casco),
            'advance_payment' => $advancePayment,
            'total_services' => round_money($totalServices),
            'service_ids' => $serviceIds,
            'discount' => [
                'coupon_code' => $payload['coupon_code'] ?? null,
                'discount' => isset($discount) && $discount !== null ? max(0.0, (float) $discount) : $couponTotal,
                'subtotal' => $subTotalDiscount,
                'coupon_amount' => $couponAmount,
                'total' => $totalDiscount,
            ],
            'subtotal' => $subTotal,
            'total_before_wheel_prize' => $total,
            'total' => $total,
            'coupon_total_discount' => $couponTotal,
        ];

        return $payload;
    }

    public function calculateQuote(array $payload): array
    {
        /** @var CarPriceService $priceService */
        $priceService = app(CarPriceService::class);
        $cascoPercent = (float) config('dacars.casco_percentage', 20.0);
        [$startDate, $endDate] = $this->normalizeRentalInterval($payload);
        $days = max(1, (int) $priceService->rentalDays($startDate, $endDate));

        $existingBooking = $this->resolveExistingBooking($payload);

        if ($existingBooking) {
            $payload = $this->injectBookingDefaults($payload, $existingBooking);
        }

        $useDeposit = (bool) ($payload['with_deposit'] ?? false);

        $couponInput = $this->normalizeCouponInput($payload);
        $couponType = $couponInput['type'];
        $couponValue = $couponInput['value'];
        $couponCode = $couponInput['code'];

        $customerEmail = $this->normalizeEmail($payload['customer_email'] ?? null);
        $keepOldPrice = (bool) ($payload['keep_old_price'] ?? false);

        $originalPrice = (float) ($payload['original_price_per_day'] ?? 0);
        $originalWithDeposit = $this->normalizeBoolean($payload['original_with_deposit'] ?? null);

        $base = $this->resolveBaseRates(
            $payload,
            $priceService,
            $cascoPercent,
            $days,
            $keepOldPrice,
            $couponType,
            $originalPrice,
            $originalWithDeposit,
            $startDate,
            $endDate,
            $existingBooking
        );

        $days = $base['days'];
        $rateDeposit = $base['rate_deposit'];
        $rateCasco = $base['rate_casco'];
        $originalRateDeposit = $base['original_rate_deposit'];
        $originalRateCasco = $base['original_rate_casco'];
        $calendarRateDeposit = $base['calendar_rate_deposit'];
        $calendarRateCasco = $base['calendar_rate_casco'];
        $priceCalendarRateDeposit = $base['price_calendar_rate_deposit'];
        $priceCalendarRateCasco = $base['price_calendar_rate_casco'];
        $existingBookingRateDeposit = $base['existing_booking_rate_deposit'];
        $existingBookingRateCasco = $base['existing_booking_rate_casco'];

        if ($originalPrice > 0.0) {
            $convertedOriginal = $this->convertOriginalPrice(
                $payload,
                $originalPrice,
                $originalWithDeposit,
                $useDeposit,
                $cascoPercent
            );

            if ($convertedOriginal['deposit'] !== null) {
                $originalRateDeposit = $convertedOriginal['deposit'];
            }

            if ($convertedOriginal['casco'] !== null) {
                $originalRateCasco = $convertedOriginal['casco'];
            }
        }

        $subtotalDeposit = round_money($days * $rateDeposit);
        $subtotalCasco = round_money($days * $rateCasco);
        $baseSubtotalDeposit = round_money($days * $originalRateDeposit);
        $baseSubtotalCasco = round_money($days * $originalRateCasco);

        $manualResult = $this->applyManualCoupon(
            $couponType,
            $couponValue,
            $days,
            $useDeposit,
            $cascoPercent,
            [
                'rate_deposit' => $rateDeposit,
                'rate_casco' => $rateCasco,
                'original_rate_deposit' => $originalRateDeposit,
                'original_rate_casco' => $originalRateCasco,
                'subtotal_deposit' => $subtotalDeposit,
                'subtotal_casco' => $subtotalCasco,
                'base_subtotal_deposit' => $baseSubtotalDeposit,
                'base_subtotal_casco' => $baseSubtotalCasco,
                'price_calendar_rate_deposit' => $priceCalendarRateDeposit,
                'price_calendar_rate_casco' => $priceCalendarRateCasco,
                'existing_booking_rate_deposit' => $existingBookingRateDeposit,
                'existing_booking_rate_casco' => $existingBookingRateCasco,
                'keep_old_price' => $keepOldPrice,
            ]
        );

        $rateDeposit = $manualResult['rate_deposit'];
        $rateCasco = $manualResult['rate_casco'];
        $subtotalDeposit = $manualResult['subtotal_deposit'];
        $subtotalCasco = $manualResult['subtotal_casco'];
        $couponDiscount = $manualResult['coupon_discount'];
        $couponDiscountDeposit = $manualResult['coupon_discount_deposit'];
        $couponDiscountCasco = $manualResult['coupon_discount_casco'];
        $baseSubtotalDeposit = $manualResult['base_subtotal_deposit'];
        $baseSubtotalCasco = $manualResult['base_subtotal_casco'];

        $bookingStart = $startDate ? parseDateTimeFlexible($startDate) : null;
        $bookingEnd = $endDate ? parseDateTimeFlexible($endDate) : null;

        if ($couponType === 'code' && $couponCode) {
            $coupon = Coupon::active()->where('code', $couponCode)->first();

            if ($coupon) {
                if (! $coupon->passesDateWindow($bookingStart, $bookingEnd)) {
                    throw ValidationException::withMessages([
                        'coupon_code' => 'Cuponul nu este valabil pentru perioada selectată.',
                    ]);
                }

                if (! $coupon->isValid()) {
                    throw ValidationException::withMessages([
                        'coupon_code' => 'Cuponul a expirat sau nu mai este activ.',
                    ]);
                }

                if ($coupon->limited_to_email) {
                    $limitedEmail = strtolower(trim($coupon->limited_to_email));

                    if ($limitedEmail === '' || $customerEmail === null || $limitedEmail !== $customerEmail) {
                        throw ValidationException::withMessages([
                            'coupon_code' => 'Emailul din cupon nu coincide cu cel din cererea de rezervare.',
                        ]);
                    }
                }

                ['discount' => $discDeposit, 'newSubtotal' => $newDeposit] = $coupon->applyTo(
                    $subtotalDeposit,
                    $bookingStart,
                    $bookingEnd
                );

                ['discount' => $discCasco, 'newSubtotal' => $newCasco] = $coupon->applyTo(
                    $subtotalCasco,
                    $bookingStart,
                    $bookingEnd
                );

                $subtotalDeposit = round_money($newDeposit);
                $subtotalCasco = round_money($newCasco);

                $couponDiscountDeposit = round_money($couponDiscountDeposit + $discDeposit);
                $couponDiscountCasco = round_money($couponDiscountCasco + $discCasco);
                $couponDiscount = round_money($couponDiscount + ($useDeposit ? $discDeposit : $discCasco));
            }
        }

        $couponTotalsDeposit = round_money(max(0, $couponDiscountDeposit));
        $couponTotalsCasco = round_money(max(0, $couponDiscountCasco));

        $serviceContext = $this->resolveServices($payload, $existingBooking);
        $serviceIds = $serviceContext['ids'];
        $totalServices = $serviceContext['total'];

        /** @var OfferPricingService $offerService */
        $offerService = app(OfferPricingService::class);
        $offerResult = $offerService->apply($payload['applied_offers'] ?? [], [
            'days' => $days,
            'rate' => $rateDeposit,
            'subtotal' => $subtotalDeposit,
            'total_services' => $totalServices,
        ]);

        $subtotalDeposit = round_money($offerResult['sub_deposit']);
        $subtotalCasco = round_money($offerResult['sub_casco']);
        $offerPercentDeposit = round_money($offerResult['discount_deposit']);
        $offerPercentCasco = round_money($offerResult['discount_casco']);
        $offerFixedDeposit = round_money($offerResult['fixed_discount_deposit']);
        $offerFixedCasco = round_money($offerResult['fixed_discount_casco']);
        $depositWaived = (bool) $offerResult['deposit_waived'];
        $appliedOffers = $offerResult['applied_offers'];

        if (! in_array($couponType, ['code', 'per_day', 'fixed_per_day'], true)) {
            $subtotalDepositAfterCoupon = round_money(max(0, $subtotalDeposit - $couponTotalsDeposit));
            $subtotalCascoAfterCoupon = round_money(max(0, $subtotalCasco - $couponTotalsCasco));
        } else {
            $subtotalDepositAfterCoupon = $subtotalDeposit;
            $subtotalCascoAfterCoupon = $subtotalCasco;
        }

        $totalDeposit = round_money($subtotalDepositAfterCoupon + $totalServices);
        $totalCasco = round_money($subtotalCascoAfterCoupon + $totalServices);

        $fixedAppliedDeposit = round_money(min($offerFixedDeposit, $totalDeposit));
        $fixedAppliedCasco = round_money(min($offerFixedCasco, $totalCasco));

        $totalDeposit = round_money(max(0, $totalDeposit - $fixedAppliedDeposit));
        $totalCasco = round_money(max(0, $totalCasco - $fixedAppliedCasco));

        $offerDiscountDeposit = round_money($offerPercentDeposit + $fixedAppliedDeposit);
        $offerDiscountCasco = round_money($offerPercentCasco + $fixedAppliedCasco);

        /** @var WheelPrizeCalculator $wheelCalculator */
        $wheelCalculator = app(WheelPrizeCalculator::class);
        $wheelDetails = $wheelCalculator->resolve($payload);

        $wheelBaseDeposit = round_money(max(0, $totalDeposit + $couponTotalsDeposit));
        $wheelBaseCasco = round_money(max(0, $totalCasco + $couponTotalsCasco));

        $totalDepositBeforeWheel = $totalDeposit;
        $totalCascoBeforeWheel = $totalCasco;

        $wheelDiscountDeposit = round_money(min(
            $wheelCalculator->discountForTotal($wheelDetails, $wheelBaseDeposit, $rateDeposit, $days),
            $totalDepositBeforeWheel
        ));

        $wheelDiscountCasco = round_money(min(
            $wheelCalculator->discountForTotal($wheelDetails, $wheelBaseCasco, $rateCasco, $days),
            $totalCascoBeforeWheel
        ));

        $totalDepositFinal = round_money(max(0, $totalDepositBeforeWheel - $wheelDiscountDeposit));
        $totalCascoFinal = round_money(max(0, $totalCascoBeforeWheel - $wheelDiscountCasco));

        $pricePerDay = $useDeposit ? $rateDeposit : $rateCasco;
        $subTotalOutput = $useDeposit ? $subtotalDeposit : $subtotalCasco;
        $totalBeforeWheel = $useDeposit ? $totalDepositBeforeWheel : $totalCascoBeforeWheel;
        $wheelDiscount = $useDeposit ? $wheelDiscountDeposit : $wheelDiscountCasco;
        $total = $useDeposit ? $totalDepositFinal : $totalCascoFinal;
        $offerDiscountTotal = $useDeposit ? $offerDiscountDeposit : $offerDiscountCasco;
        $offerFixedForTotals = $useDeposit ? $fixedAppliedDeposit : $fixedAppliedCasco;

        $this->hydrateOfferMetadata(
            $appliedOffers,
            $offerFixedDeposit,
            $offerFixedCasco,
            $fixedAppliedDeposit,
            $fixedAppliedCasco,
            $useDeposit
        );

        if ($couponType === 'per_day') {
            $couponAmountForResponse = $manualPerDayAmount ?? round_money(max(0, $couponValue));
        } else {
            $couponAmountForResponse = $keepOldPrice ? $couponValue : $couponDiscount;
        }
        $couponTotalForTotals = in_array($couponType, ['code', 'per_day', 'fixed_per_day'], true)
            ? 0.0
            : $couponDiscount;

        $couponAmountForResponse = round_money(max(0, $couponAmountForResponse));
        $couponDiscount = round_money(max(0, $couponDiscount));
        $couponTotalForTotals = round_money(max(0, $couponTotalForTotals));
        $couponTotalsDeposit = round_money($couponTotalsDeposit);
        $couponTotalsCasco = round_money($couponTotalsCasco);

        if ($couponType !== 'code' && $couponAmountForResponse <= 0.0) {
            $couponCode = null;
        }

        $wheelMeta = $this->formatWheelPrize(
            $wheelDetails,
            $wheelDiscount,
            $wheelDiscountDeposit,
            $wheelDiscountCasco
        );

        return [
            'days' => $days,
            'with_deposit' => $useDeposit,
            'price_per_day' => round_money($pricePerDay),
            'base_price' => round_money($calendarRateDeposit),
            'base_price_casco' => round_money($calendarRateCasco),
            'rental_rate' => round_money($rateDeposit),
            'rental_rate_casco' => round_money($rateCasco),
            'sub_total' => round_money($subTotalOutput),
            'sub_total_casco' => round_money($subtotalCasco),
            'discount' => $couponDiscount,
            'coupon_amount' => $couponAmountForResponse,
            'coupon_code' => $couponCode,
            'coupon_type' => $couponType,
            'coupon_total_discount' => $couponTotalForTotals,
            'coupon_total_discount_details' => [
                'deposit' => $couponTotalsDeposit,
                'casco' => $couponTotalsCasco,
            ],
            'total_services' => round_money($totalServices),
            'service_ids' => $serviceIds,
            'total' => round_money($total),
            'total_casco' => round_money($totalCascoFinal),
            'total_before_wheel_prize' => round_money($totalBeforeWheel),
            'wheel_prize_discount' => round_money($wheelDiscount),
            'wheel_prize' => $wheelMeta,
            'offers_discount' => round_money($offerDiscountTotal),
            'offer_fixed_discount' => round_money($offerFixedForTotals),
            'applied_offers' => $appliedOffers,
            'deposit_waived' => $depositWaived,
        ];
    }

    protected function resolveExistingBooking(array $payload): ?Booking
    {
        if (isset($payload['booking']) && $payload['booking'] instanceof Booking) {
            return $payload['booking'];
        }

        if (isset($payload['existing_booking']) && $payload['existing_booking'] instanceof Booking) {
            return $payload['existing_booking'];
        }

        $id = null;
        foreach (['booking_id', 'existing_booking_id', 'reservation_id', 'bookingId'] as $key) {
            if (! array_key_exists($key, $payload)) {
                continue;
            }

            $value = $payload[$key];

            if ($value instanceof Booking) {
                return $value;
            }

            if (is_numeric($value)) {
                $id = (int) $value;

                break;
            }
        }

        if ($id !== null && $id > 0) {
            return Booking::query()
                ->select(['id', 'price_per_day', 'with_deposit'])
                ->find($id);
        }

        return null;
    }

    protected function resolveCouponTotalDiscount(array $pricing): float
    {
        $baseSubtotal = isset($pricing['subtotal']) ? (float) $pricing['subtotal'] : 0.0;
        $discountSubtotal = isset($pricing['discount']['subtotal'])
            ? (float) $pricing['discount']['subtotal']
            : 0.0;

        if ($baseSubtotal > 0.0 && $discountSubtotal > 0.0 && $discountSubtotal <= $baseSubtotal) {
            return round_money($baseSubtotal - $discountSubtotal);
        }

        if (array_key_exists('coupon_total_discount', $pricing)) {
            return round_money(max(0, (float) $pricing['coupon_total_discount']));
        }

        if (isset($pricing['discount']['discount'])) {
            return round_money(max(0, (float) $pricing['discount']['discount']));
        }

        return 0.0;
    }

    protected function injectBookingDefaults(array $payload, Booking $booking): array
    {
        $allowDepositOverride = false;

        if (array_key_exists('allow_deposit_override', $payload)) {
            $allowDepositOverride = filter_var(
                $payload['allow_deposit_override'],
                FILTER_VALIDATE_BOOLEAN,
                FILTER_NULL_ON_FAILURE
            ) ?? false;

            unset($payload['allow_deposit_override']);
        }

        if (! $allowDepositOverride) {
            $payload['with_deposit'] = (bool) $booking->with_deposit;
        }

        if (! array_key_exists('coupon_type', $payload)) {
            $payload['coupon_type'] = $booking->coupon_type;
        }

        if (! array_key_exists('coupon_amount', $payload)) {
            $payload['coupon_amount'] = (float) $booking->coupon_amount;
        }

        if (! array_key_exists('coupon_code', $payload)) {
            $payload['coupon_code'] = $booking->coupon_code;
        }

        if (! array_key_exists('total_services', $payload)) {
            $payload['total_services'] = round_money((float) $booking->total_services);
        }

        if (! array_key_exists('service_ids', $payload)) {
            $payload['service_ids'] = $this->pluckServiceIdsFromBooking($booking);
        }

        if (! array_key_exists('applied_offers', $payload)) {
            $payload['applied_offers'] = $booking->applied_offers ?? [];
        }

        if (! array_key_exists('offers_discount', $payload)) {
            $payload['offers_discount'] = (float) ($booking->offers_discount ?? 0);
        }

        if (! array_key_exists('wheel_prize_discount', $payload)) {
            $payload['wheel_prize_discount'] = (float) ($booking->wheel_prize_discount ?? 0);
        }

        if (! array_key_exists('wheel_of_fortune_prize_id', $payload)) {
            $payload['wheel_of_fortune_prize_id'] = $booking->wheel_of_fortune_prize_id;
        }

        if (! array_key_exists('wheel_prize', $payload)) {
            $payload['wheel_prize'] = $booking->getAttribute('wheel_prize');
        }

        return $payload;
    }

    protected function pluckServiceIdsFromBooking(Booking $booking): array
    {
        if ($booking->relationLoaded('services')) {
            $ids = $booking->services->pluck('id');
        } else {
            $ids = $booking->services()->pluck('dacars_services.id');
        }

        return $ids
            ->filter(static fn ($id) => $id !== null)
            ->map(static fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    protected function normalizeRentalInterval(array $payload): array
    {
        $start = $payload['rental_start_date'] ?? $payload['start_date'] ?? null;
        $end = $payload['rental_end_date'] ?? $payload['end_date'] ?? null;

        $start = is_string($start) ? trim($start) : null;
        $end = is_string($end) ? trim($end) : null;

        return [$start ?: null, $end ?: null];
    }

    protected function normalizeCouponInput(array $payload): array
    {
        $type = $payload['coupon_type'] ?? null;
        $value = round_money((float) ($payload['coupon_amount'] ?? 0));
        $code = $payload['coupon_code'] ?? null;

        if (is_string($code)) {
            $code = trim($code);
        }

        if ($code === '') {
            $code = null;
        }

        if ($type === null && $code !== null) {
            $type = 'code';
        }

        if ($type !== null && $type !== 'code' && $value < 0) {
            $value = 0.0;
        }

        return [
            'type' => $type,
            'value' => $value,
            'code' => $code,
        ];
    }

    protected function normalizeEmail(?string $email): ?string
    {
        if ($email === null) {
            return null;
        }

        $normalized = strtolower(trim($email));

        return $normalized === '' ? null : $normalized;
    }

    protected function normalizeBoolean($value): ?bool
    {
        if ($value === null) {
            return null;
        }

        if (is_bool($value)) {
            return $value;
        }

        $filtered = filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);

        return $filtered ?? null;
    }

    protected function adjustDaysForAlignedTimes(?string $startDate, ?string $endDate, int $days): int
    {
        if ($days <= 1 || ! $startDate || ! $endDate) {
            return $days;
        }

        $start = parseDateTimeFlexible($startDate);
        $end = parseDateTimeFlexible($endDate);

        if ($start && $end && $start->format('H:i:s') === $end->format('H:i:s')) {
            return max(1, $days - 1);
        }

        return $days;
    }

    protected function deriveBaseRatesFromExistingBooking(
        Booking $booking,
        float $cascoPercent,
        float $fallbackDeposit,
        float $fallbackCasco
    ): array {
        $storedRate = round_money((float) ($booking->price_per_day ?? 0.0));

        if ($storedRate <= 0) {
            return [
                'deposit' => $fallbackDeposit,
                'casco' => $fallbackCasco,
            ];
        }

        $factor = 1 - ($cascoPercent / 100.0);
        $safeFactor = max($factor, 0.0001);
        $withDeposit = (bool) ($booking->with_deposit ?? false);

        if ($withDeposit) {
            $depositRate = $storedRate;
            $cascoRate = round_money($storedRate / $safeFactor);
        } else {
            $cascoRate = $storedRate;
            $depositRate = round_money(max(0, $storedRate * $factor));
        }

        return [
            'deposit' => $depositRate,
            'casco' => $cascoRate,
        ];
    }

    protected function resolveBaseRates(
        array $payload,
        CarPriceService $priceService,
        float $cascoPercent,
        int $days,
        bool $keepOldPrice,
        ?string $couponType,
        float $originalPrice,
        ?bool $originalWithDeposit,
        ?string $startDate,
        ?string $endDate,
        ?Booking $existingBooking
    ): array {
        $manualDeposit = $keepOldPrice ? $payload['base_price'] ?? null : null;
        $manualCasco = $keepOldPrice ? $payload['base_price_casco'] ?? null : null;

        $car = Car::query()
            ->with([
                'categories:id,name,is_default,order',
                'categories.prices:id,category_id,days,days_end,price',
                'categories.priceCalendar',
            ])
            ->findOrFail($payload['car_id']);

        $priceService->applyRatesToCars(
            [$car],
            $startDate,
            $endDate,
            $cascoPercent
        );

        $calendarDays = (int) ($car->days ?? $days);
        $calendarRateDeposit = round_money((float) ($car->rental_rate ?? 0));
        $calendarRateCasco = round_money((float) ($car->rental_rate_casco ?? 0));
        $rawCalendarRateDeposit = $calendarRateDeposit;
        $rawCalendarRateCasco = $calendarRateCasco;
        $existingBookingRateDeposit = null;
        $existingBookingRateCasco = null;

        if ($existingBooking) {
            $calendarRates = $this->deriveBaseRatesFromExistingBooking(
                $existingBooking,
                $cascoPercent,
                $calendarRateDeposit,
                $calendarRateCasco
            );

            $calendarRateDeposit = $calendarRates['deposit'];
            $calendarRateCasco = $calendarRates['casco'];
            $existingBookingRateDeposit = $calendarRates['deposit'];
            $existingBookingRateCasco = $calendarRates['casco'];
        }

        $rateDeposit = $calendarRateDeposit;
        $rateCasco = $calendarRateCasco;
        $originalRateDeposit = $calendarRateDeposit;
        $originalRateCasco = $calendarRateCasco;
        $days = $calendarDays;

        $hasManualDeposit = is_numeric($manualDeposit);
        $hasManualCasco = is_numeric($manualCasco);

        if ($keepOldPrice && ($hasManualDeposit || $hasManualCasco)) {
            $days = $this->adjustDaysForAlignedTimes($startDate, $endDate, $calendarDays);
            $factor = 1 - ($cascoPercent / 100.0);
            $safeFactor = max($factor, 0.0001);

            if ($hasManualDeposit) {
                $rateDeposit = $originalRateDeposit = round_money((float) $manualDeposit);
            }

            if ($hasManualCasco) {
                $rateCasco = $originalRateCasco = round_money((float) $manualCasco);
            }

            if (! $hasManualDeposit && $hasManualCasco) {
                $rateDeposit = $originalRateDeposit = round_money(max(0, $rateCasco * $factor));
            } elseif ($hasManualDeposit && ! $hasManualCasco) {
                $rateCasco = $originalRateCasco = round_money($rateDeposit / $safeFactor);
            }

            if ($originalPrice > 0 && $couponType !== 'per_day') {
                $effective = $originalWithDeposit;

                if ($effective === null) {
                    $effective = $this->inferOriginalWithDeposit([
                        'base_price' => $manualDeposit,
                        'base_price_casco' => $manualCasco,
                    ], $originalPrice);
                }

                if ($effective !== null) {
                    if ($effective) {
                        $rateDeposit = $originalRateDeposit = round_money($originalPrice);
                        $rateCasco = $originalRateCasco = round_money($originalPrice / $safeFactor);
                    } else {
                        $rateCasco = $originalRateCasco = round_money($originalPrice);
                        $rateDeposit = $originalRateDeposit = round_money(max(0, $originalPrice * $factor));
                    }
                }
            }
        }

        return [
            'days' => $days,
            'rate_deposit' => round_money($rateDeposit),
            'rate_casco' => round_money($rateCasco),
            'original_rate_deposit' => round_money($originalRateDeposit),
            'original_rate_casco' => round_money($originalRateCasco),
            'calendar_rate_deposit' => $calendarRateDeposit,
            'calendar_rate_casco' => $calendarRateCasco,
            'price_calendar_rate_deposit' => $rawCalendarRateDeposit,
            'price_calendar_rate_casco' => $rawCalendarRateCasco,
            'existing_booking_rate_deposit' => $existingBookingRateDeposit,
            'existing_booking_rate_casco' => $existingBookingRateCasco,
        ];
    }

    protected function convertOriginalPrice(
        array $payload,
        float $originalPrice,
        ?bool $originalWithDeposit,
        bool $useDeposit,
        float $cascoPercent
    ): array {
        $factor = 1 - ($cascoPercent / 100.0);
        $safeFactor = max($factor, 0.0001);

        $effective = $originalWithDeposit;

        if ($effective === null) {
            $effective = $this->inferOriginalWithDeposit($payload, $originalPrice);
        }

        if ($effective === null) {
            $effective = $useDeposit;
        }

        if ($effective) {
            return [
                'deposit' => round_money($originalPrice),
                'casco' => round_money($originalPrice / $safeFactor),
            ];
        }

        return [
            'deposit' => round_money(max(0, $originalPrice * $factor)),
            'casco' => round_money($originalPrice),
        ];
    }

    protected function applyManualCoupon(
        ?string $couponType,
        float $couponValue,
        int $days,
        bool $useDeposit,
        float $cascoPercent,
        array $state
    ): array {
        $rateDeposit = $state['rate_deposit'];
        $rateCasco = $state['rate_casco'];
        $originalDeposit = $state['original_rate_deposit'];
        $originalCasco = $state['original_rate_casco'];
        $subtotalDeposit = $state['subtotal_deposit'];
        $subtotalCasco = $state['subtotal_casco'];
        $baseSubtotalDeposit = $state['base_subtotal_deposit'];
        $baseSubtotalCasco = $state['base_subtotal_casco'];
        $priceCalendarRateDeposit = $state['price_calendar_rate_deposit'] ?? null;
        $priceCalendarRateCasco = $state['price_calendar_rate_casco'] ?? null;
        $existingBookingRateDeposit = $state['existing_booking_rate_deposit'] ?? null;
        $existingBookingRateCasco = $state['existing_booking_rate_casco'] ?? null;
        $keepOldPrice = (bool) ($state['keep_old_price'] ?? false);

        $couponDiscount = 0.0;
        $couponDiscountDeposit = 0.0;
        $couponDiscountCasco = 0.0;
        $manualPerDayAmount = null;

        switch ($couponType) {
            case 'fixed_per_day':
                $rateDeposit = round_money(max(0, $originalDeposit - $couponValue));
                $rateCasco = round_money(max(0, $originalCasco - $couponValue));
                $subtotalDeposit = round_money($days * $rateDeposit);
                $subtotalCasco = round_money($days * $rateCasco);
                $couponDiscountDeposit = round_money(max(0, $baseSubtotalDeposit - $subtotalDeposit));
                $couponDiscountCasco = round_money(max(0, $baseSubtotalCasco - $subtotalCasco));
                $couponDiscount = $useDeposit ? $couponDiscountDeposit : $couponDiscountCasco;
                break;

            case 'per_day':
                $manualPerDayAmount = round_money(max(0, $couponValue));
                $referenceDeposit = $keepOldPrice
                    ? ($existingBookingRateDeposit ?? $originalDeposit)
                    : ($priceCalendarRateDeposit ?? $originalDeposit);
                $referenceCasco = $keepOldPrice
                    ? ($existingBookingRateCasco ?? $originalCasco)
                    : ($priceCalendarRateCasco ?? $originalCasco);

                $referenceDeposit = round_money((float) $referenceDeposit);
                $referenceCasco = round_money((float) $referenceCasco);

                $baseSubtotalDeposit = round_money($days * $referenceDeposit);
                $baseSubtotalCasco = round_money($days * $referenceCasco);

                $rateDeposit = round_money(max(0, $referenceDeposit - $couponValue));
                $rateCasco = round_money(max(0, $referenceCasco - $couponValue));
                $subtotalDeposit = round_money($days * $rateDeposit);
                $subtotalCasco = round_money($days * $rateCasco);
                $couponDiscountDeposit = round_money(max(0, $baseSubtotalDeposit - $subtotalDeposit));
                $couponDiscountCasco = round_money(max(0, $baseSubtotalCasco - $subtotalCasco));
                $couponDiscount = round_money($couponValue * $days);
                break;

            case 'days':
                $couponDiscountDeposit = round_money($rateDeposit * $couponValue);
                $couponDiscountCasco = round_money($rateCasco * $couponValue);
                $couponDiscount = $useDeposit ? $couponDiscountDeposit : $couponDiscountCasco;
                break;

            case 'from_total':
                $couponDiscount = round_money($couponValue);
                if ($useDeposit) {
                    $couponDiscountDeposit = $couponDiscount;
                } else {
                    $couponDiscountCasco = $couponDiscount;
                }
                break;

            case 'percentage':
                $percent = max(0.0, min($couponValue, 100.0));
                $couponDiscountDeposit = round_money(min($subtotalDeposit, $subtotalDeposit * ($percent / 100)));
                $couponDiscountCasco = round_money(min($subtotalCasco, $subtotalCasco * ($percent / 100)));
                $couponDiscount = $useDeposit ? $couponDiscountDeposit : $couponDiscountCasco;
                break;
        }

        return [
            'rate_deposit' => $rateDeposit,
            'rate_casco' => $rateCasco,
            'subtotal_deposit' => $subtotalDeposit,
            'subtotal_casco' => $subtotalCasco,
            'coupon_discount' => $couponDiscount,
            'coupon_discount_deposit' => $couponDiscountDeposit,
            'coupon_discount_casco' => $couponDiscountCasco,
            'base_subtotal_deposit' => $baseSubtotalDeposit,
            'base_subtotal_casco' => $baseSubtotalCasco,
        ];
    }

    protected function resolveServices(array $payload, ?Booking $existingBooking = null): array
    {
        $serviceIds = $payload['service_ids'] ?? [];

        if (! is_array($serviceIds)) {
            $serviceIds = [];
        }

        $serviceIds = array_values(array_filter(
            array_unique(array_map(
                static fn ($id) => is_numeric($id) ? (int) $id : null,
                array_filter($serviceIds, static fn ($id) => $id !== null)
            )),
            static fn ($id) => $id !== null
        ));

        if ($serviceIds === [] && $existingBooking) {
            $serviceIds = $this->pluckServiceIdsFromBooking($existingBooking);
        }

        if ($serviceIds !== []) {
            $total = Service::query()->whereIn('id', $serviceIds)->sum('price');
        } else {
            $total = $existingBooking
                ? (float) $existingBooking->total_services
                : (float) ($payload['total_services'] ?? 0);
        }

        return [
            'ids' => $serviceIds,
            'total' => round_money((float) $total),
        ];
    }

    protected function hydrateOfferMetadata(
        array &$appliedOffers,
        float $offerFixedDeposit,
        float $offerFixedCasco,
        float $fixedAppliedDeposit,
        float $fixedAppliedCasco,
        bool $useDeposit
    ): void {
        $scaleDeposit = $offerFixedDeposit > 0 ? ($fixedAppliedDeposit > 0 ? $fixedAppliedDeposit / $offerFixedDeposit : 0.0) : 1.0;
        $scaleCasco = $offerFixedCasco > 0 ? ($fixedAppliedCasco > 0 ? $fixedAppliedCasco / $offerFixedCasco : 0.0) : 1.0;

        foreach ($appliedOffers as &$meta) {
            if (! is_array($meta)) {
                $meta = [];

                continue;
            }

            $percentDeposit = round_money((float) ($meta['percent_discount_deposit'] ?? 0.0));
            $percentCasco = round_money((float) ($meta['percent_discount_casco'] ?? 0.0));
            $fixedDeposit = round_money((float) ($meta['fixed_discount_deposit'] ?? 0.0));
            $fixedCasco = round_money((float) ($meta['fixed_discount_casco'] ?? 0.0));

            $appliedFixedDeposit = round_money($fixedDeposit * ($offerFixedDeposit > 0 ? $scaleDeposit : 0.0));
            $appliedFixedCasco = round_money($fixedCasco * ($offerFixedCasco > 0 ? $scaleCasco : 0.0));

            $discountDeposit = round_money($percentDeposit + $appliedFixedDeposit);
            $discountCasco = round_money($percentCasco + $appliedFixedCasco);

            $meta['percent_discount_deposit'] = $percentDeposit;
            $meta['percent_discount_casco'] = $percentCasco;
            $meta['fixed_discount_deposit'] = $fixedDeposit;
            $meta['fixed_discount_casco'] = $fixedCasco;
            $meta['fixed_discount_deposit_applied'] = $appliedFixedDeposit;
            $meta['fixed_discount_casco_applied'] = $appliedFixedCasco;
            $meta['discount_amount_deposit'] = $discountDeposit;
            $meta['discount_amount_casco'] = $discountCasco;
            $meta['discount_amount'] = $useDeposit ? $discountDeposit : $discountCasco;
        }

        unset($meta);
    }

    protected function formatWheelPrize(array $wheelDetails, float $wheelDiscount, float $depositDiscount, float $cascoDiscount): ?array
    {
        $meta = $wheelDetails['metadata'] ?? [];
        $meta['discount_value'] = $wheelDiscount;
        $meta['discount_value_deposit'] = $depositDiscount;
        $meta['discount_value_casco'] = $cascoDiscount;

        $hasPrize = false;
        foreach ($meta as $key => $value) {
            if (in_array($key, ['discount_value', 'discount_value_deposit', 'discount_value_casco'], true)) {
                if ($value > 0) {
                    $hasPrize = true;
                    break;
                }

                continue;
            }

            if ($value !== null && $value !== '') {
                $hasPrize = true;
                break;
            }
        }

        return $hasPrize ? $meta : null;
    }

    private function inferOriginalWithDeposit(array $payload, float $originalPrice): ?bool
    {
        $tolerance = 0.01;

        if (array_key_exists('base_price', $payload) && is_numeric($payload['base_price'])) {
            if (abs((float) $payload['base_price'] - $originalPrice) <= $tolerance) {
                return true;
            }
        }

        if (array_key_exists('base_price_casco', $payload) && is_numeric($payload['base_price_casco'])) {
            if (abs((float) $payload['base_price_casco'] - $originalPrice) <= $tolerance) {
                return false;
            }
        }

        return null;
    }

    public function create(array $data, ?bool $admin = false): Booking
    {
        $start = $this->resolveBookingDateTime(
            $data['rental_start_date'] ?? null,
            $data['rental_start_time'] ?? null,
            'rental_start_date'
        );
        $end = $this->resolveBookingDateTime(
            $data['rental_end_date'] ?? null,
            $data['rental_end_time'] ?? null,
            'rental_end_date'
        );

        $startFormatted = $start->format('Y-m-d H:i:s');
        $endFormatted = $end->format('Y-m-d H:i:s');

        if ($end->lte($start)) {
            throw ValidationException::withMessages([
                'rental_end_date' => 'End date must be after start date.',
            ]);
        }

        if (!$admin && ! $this->checkAvailability((int) $data['car_id'], $start, $end)) {
            throw ValidationException::withMessages([
                'car_id' => 'Car not available in the selected interval.',
            ]);
        }

        // fallback nume/poză mașină
        $car = Car::query()->select('id', 'name', 'images')->find($data['car_id']);
        if ($car) {
            $data['car_name'] = $data['car_name'] ?? $car->name;

            $carImage = $data['car_image'] ?? null;
            if (! is_string($carImage) || trim($carImage) === '') {
                $normalizedImage = $this->resolvePrimaryCarImage($car->images ?? null);
                if ($normalizedImage !== null) {
                    $data['car_image'] = $normalizedImage;
                } else {
                    unset($data['car_image']);
                }
            }
        }

        $serviceIds = $this->extractServiceIds($data);
        $pricing = null;
        $wheelPrizeMeta = null;

        $pricingContext = $data['_pricing_context'] ?? [];
        unset($data['_pricing_context']);

        $data['rental_start_date'] = $startFormatted;
        $data['rental_end_date'] = $endFormatted;

        $quotePayload = [
            'car_id' => $data['car_id'],
            'rental_start_date' => $startFormatted,
            'rental_end_date' => $endFormatted,
            'advance_payment' => $data['advance_payment'] ?? 0,
            'with_deposit' => $data['with_deposit'] ?? false,
            'coupon_type' => $data['coupon_type'] ?? null,
            'coupon_amount' => $data['coupon_amount'] ?? null,
            'coupon_code' => $data['coupon_code'] ?? null,
            'total_services' => $data['total_services'] ?? 0,
            'service_ids' => $serviceIds ?? [],
            'wheel_prize_discount' => $data['wheel_prize_discount'] ?? null,
            'wheel_of_fortune_prize_id' => $data['wheel_of_fortune_prize_id'] ?? null,
            'wheel_prize' => $pricingContext['wheel_prize'] ?? ($data['wheel_prize'] ?? null),
            'applied_offers' => $pricingContext['applied_offers'] ?? ($data['applied_offers'] ?? []),
            'keep_old_price' => $pricingContext['keep_old_price'] ?? false,
            'base_price' => $pricingContext['base_price'] ?? ($data['base_price'] ?? null),
            'base_price_casco' => $pricingContext['base_price_casco'] ?? ($data['base_price_casco'] ?? null),
            'original_price_per_day' => $pricingContext['original_price_per_day'] ?? ($data['original_price_per_day'] ?? null),
            'original_with_deposit' => $pricingContext['original_with_deposit'] ?? ($data['original_with_deposit'] ?? null),
            'customer_email' => $data['customer_email'] ?? null,
        ];

        $pricing = $this->calculateQuote2($quotePayload);
        $wheelPrizeMeta = $pricing['wheel_prize'] ?? null;

        $couponTotalDiscount = $this->resolveCouponTotalDiscount($pricing);
        $effectiveSubtotal = (float) ($pricing['discount']['subtotal'] ?? 0.0);
        if ($effectiveSubtotal <= 0.0) {
            $effectiveSubtotal = (float) ($pricing['subtotal'] ?? 0.0);
        }
        $effectiveDays = max(1, (int) ($pricing['days'] ?? 1));
        $effectiveRate = $effectiveSubtotal > 0.0
            ? round_money($effectiveSubtotal / $effectiveDays)
            : (float) ($pricing['base_price'] ?? 0.0);

        $data['with_deposit'] = $pricing['with_deposit'];
        $data['price_per_day'] = $effectiveRate;
        $data['sub_total'] = $pricing['subtotal'];
        $data['total_services'] = $pricing['total_services'];
        $data['coupon_amount'] = $pricing['coupon_amount'] ?? 0;
        $data['coupon_code'] = $pricing['coupon_code'] ?? null;
        $data['offers_discount'] = $pricing['offers_discount'] ?? 0;
        $data['applied_offers'] = $pricing['applied_offers'] ?? null;
        $data['deposit_waived'] = $pricing['deposit_waived'] ?? false;

        if ($data['coupon_amount'] <= 0 || ($data['coupon_type'] === 'code' && empty($data['coupon_code']))) {
            $data['coupon_type'] = null;
        }

        $totals = $this->computeTotals(
            $effectiveRate,
            $pricing['days'],
            $pricing['total_services'],
            $couponTotalDiscount,
            null,
            $pricing['wheel_prize_discount'] ?? 0,
            $pricing['offer_fixed_discount'] ?? 0,
            $pricing['subtotal']
        );

        $data['sub_total'] = $totals['sub_total'];
        $data['tax_amount'] = $totals['tax_amount'];
        $data['total_before_wheel_prize'] = $totals['total_before_wheel_prize'];
        $data['wheel_prize_discount'] = $totals['wheel_prize_discount'];
        $data['total'] = $totals['total'];

        $pricingPrizeId = $pricing['wheel_prize']['wheel_of_fortune_prize_id'] ?? null;
        if ($pricingPrizeId) {
            $data['wheel_of_fortune_prize_id'] = $pricingPrizeId;
        }

        if (! array_key_exists('status', $data) || $data['status'] === null || $data['status'] === '') {
            $data['status'] = Booking::ST_PENDING;
        }

        unset($data['wheel_prize']);

        $data['currency_id'] = $this->normalizeCurrency($data['currency_id'] ?? null);

        $persistable = $this->filterOfferFieldsForPersistence($data);

        return DB::transaction(function () use ($persistable, $serviceIds, $pricing, $wheelPrizeMeta) {
            $booking = Booking::query()->create($persistable);

            if ($serviceIds !== null) {
                $booking->services()->sync($serviceIds);
                $booking->load('services');
            }

            if (is_array($pricing['applied_offers'] ?? null)) {
                $booking->setAttribute('applied_offers', $pricing['applied_offers']);
                $booking->syncOriginalAttribute('applied_offers');
            }

            if (is_array($wheelPrizeMeta)) {
                $booking->setAttribute('wheel_prize', $wheelPrizeMeta);
                $booking->syncOriginalAttribute('wheel_prize');
            }

            return $booking;
        });
    }

    public function extend(Booking $booking, string $extendedUntil, ?float $pricePerDay, bool $paid): Booking
    {
        $tz = config('app.timezone', 'Europe/Bucharest');
        $target = parseDateTimeFlexible($extendedUntil, $tz);

        if (! $target) {
            throw ValidationException::withMessages([
                'extended_until' => 'Invalid extension date supplied.',
            ]);
        }

        $target = CarbonImmutable::instance($target);

        $currentEnd = CarbonImmutable::parse($booking->rental_end_date);
        $baseEnd = $booking->extension_base_end_date
            ? CarbonImmutable::parse($booking->extension_base_end_date)
            : $currentEnd;

        if (! $booking->extension_base_end_date && $target->lte($currentEnd)) {
            throw ValidationException::withMessages([
                'extended_until' => 'Extension date must be after the current rental end.',
            ]);
        }

        if ($booking->extension_base_end_date && $target->lt($baseEnd)) {
            throw ValidationException::withMessages([
                'extended_until' => 'Extension date cannot be before the original rental end.',
            ]);
        }

        if ($target->gt($currentEnd)) {
            $overlap = Booking::forCarBetween(
                (int) $booking->car_id,
                $booking->rental_start_date,
                $target
            )
                ->where('id', '!=', $booking->id)
                ->exists();

            if ($overlap) {
                throw ValidationException::withMessages([
                    'extended_until' => 'Car not available for the requested extension interval.',
                ]);
            }
        }

        $start = CarbonImmutable::parse($booking->rental_start_date);
        $priceService = app(CarPriceService::class);

        $baseDays = max(1, $priceService->rentalDays($start, $baseEnd));
        $newDays = max(1, $priceService->rentalDays($start, $target));
        $extensionDaysRaw = $newDays - $baseDays;
        $extensionDays = max(0, $extensionDaysRaw);

        if ($target->gt($baseEnd) && $extensionDays === 0) {
            $extensionDays = 1;
        }

        if ($extensionDays <= 0) {
            throw ValidationException::withMessages([
                'extended_until' => 'Extension must add at least one rental day.',
            ]);
        }

        $resolvedPrice = $pricePerDay ?? ($booking->extension_price_per_day ?? $booking->price_per_day);

        if ($resolvedPrice === null || $resolvedPrice <= 0) {
            throw ValidationException::withMessages([
                'price_per_day' => 'Extension price per day must be greater than zero.',
            ]);
        }

        $resolvedPrice = round_money($resolvedPrice);
        $extensionTotal = round_money($resolvedPrice * $extensionDays);

        $baseForPersist = $booking->extension_base_end_date
            ? $booking->extension_base_end_date
            : $currentEnd;

        return DB::transaction(function () use ($booking, $target, $resolvedPrice, $extensionTotal, $paid, $extensionDays, $baseForPersist) {
            $booking->forceFill([
                'extension_base_end_date' => $baseForPersist,
                'extension_end_date' => $target,
                'extension_price_per_day' => $resolvedPrice,
                'extension_total' => $extensionTotal,
                'extension_paid' => $paid,
                'extension_days' => $extensionDays,
                'rental_end_date' => $target,
            ])->save();

            return $booking->refresh();
        });
    }

    public function update(Booking $booking, array $data, bool $skipAvailabilityCheck = false, ?bool $admin = false): Booking
    {
        // dacă se schimbă intervalul/mașina → re-validează disponibilitatea
        $start = isset($data['rental_start_date']) ? CarbonImmutable::parse($data['rental_start_date']) : $booking->rental_start_date;
        $end = isset($data['rental_end_date']) ? CarbonImmutable::parse($data['rental_end_date']) : $booking->rental_end_date;
        $carId = isset($data['car_id']) ? (int) $data['car_id'] : (int) $booking->car_id;

        if ($end->lte($start)) {
            throw ValidationException::withMessages(['rental_end_date' => 'End date must be after start date.']);
        }

        if (! $skipAvailabilityCheck) {
            $overlap = Booking::forCarBetween($carId, $start, $end)
                ->where('id', '!=', $booking->id)
                ->exists();

            if (!$admin && $overlap) {
                throw ValidationException::withMessages(['car_id' => 'Car not available in the selected interval.']);
            }
        }

        $serviceIds = $this->extractServiceIds($data);

        $pricingContext = [];
        if (isset($data['_pricing_context']) && is_array($data['_pricing_context'])) {
            $pricingContext = $data['_pricing_context'];
        }

        if (array_key_exists('currency_id', $data)) {
            $data['currency_id'] = $this->normalizeCurrency(
                $data['currency_id'],
                $booking->currency_id
            );
        }
        unset($data['_pricing_context']);

        $pricing = null;
        $wheelPrizeMeta = null;

        $resolvedCouponType = array_key_exists('coupon_type', $data)
            ? $data['coupon_type']
            : $booking->coupon_type;

        if (
            $resolvedCouponType
            && $resolvedCouponType !== 'code'
            && ! array_key_exists('coupon_amount', $data)
        ) {
            $restoredCouponValue = $this->restoreManualCouponValue($booking, (string) $resolvedCouponType);

            if ($restoredCouponValue !== null) {
                $data['coupon_amount'] = $restoredCouponValue;
            }
        }

        $recalcKeys = [
            'price_per_day',
            'total_services',
            'coupon_amount',
            'coupon_type',
            'coupon_code',
            'rental_start_date',
            'rental_end_date',
            'wheel_prize_discount',
            'wheel_of_fortune_prize_id',
            'with_deposit',
            'applied_offers',
            'keep_old_price',
            'base_price',
            'base_price_casco',
            'original_price_per_day',
            'original_with_deposit',
        ];

        $needsRecalc = (bool) array_intersect($recalcKeys, array_keys($data));
        if (! $needsRecalc) {
            $contextKeys = [
                'keep_old_price',
                'base_price',
                'base_price_casco',
                'original_price_per_day',
                'original_with_deposit',
            ];

            foreach ($contextKeys as $contextKey) {
                if (array_key_exists($contextKey, $pricingContext)) {
                    $needsRecalc = true;

                    break;
                }
            }
        }

        if ($needsRecalc) {
            $keepOldPriceFlag = $pricingContext['keep_old_price'] ?? ($data['keep_old_price'] ?? null);
            if (array_key_exists('keep_old_price', $data)) {
                unset($data['keep_old_price']);
            }

            $keepOldPrice = false;
            if ($keepOldPriceFlag !== null) {
                $filtered = filter_var($keepOldPriceFlag, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
                $keepOldPrice = $filtered ?? (bool) $keepOldPriceFlag;
            }

            $basePrice = $pricingContext['base_price'] ?? ($data['base_price'] ?? null);
            $basePriceCasco = $pricingContext['base_price_casco'] ?? ($data['base_price_casco'] ?? null);
            $originalPricePerDay = $pricingContext['original_price_per_day'] ?? ($data['original_price_per_day'] ?? null);
            $originalWithDeposit = $pricingContext['original_with_deposit'] ?? ($data['original_with_deposit'] ?? null);

            if (! $keepOldPrice) {
                $basePrice = null;
                $basePriceCasco = null;
                $originalPricePerDay = null;
                $originalWithDeposit = null;
            }

            unset($data['base_price'], $data['base_price_casco'], $data['original_price_per_day'], $data['original_with_deposit']);

            $quotePayload = [
                'car_id' => $data['car_id'] ?? $booking->car_id,
                'rental_start_date' => $data['rental_start_date'] ?? $booking->rental_start_date,
                'rental_end_date' => $data['rental_end_date'] ?? $booking->rental_end_date,
                'with_deposit' => $data['with_deposit'] ?? $booking->with_deposit,
                'coupon_type' => array_key_exists('coupon_type', $data)
                    ? $data['coupon_type']
                    : $booking->coupon_type,
                'coupon_amount' => $data['coupon_amount'] ?? $booking->coupon_amount,
                'coupon_code' => array_key_exists('coupon_code', $data)
                    ? $data['coupon_code']
                    : $booking->coupon_code,
                'total_services' => $data['total_services'] ?? $booking->total_services,
                'service_ids' => $serviceIds ?? [],
                'wheel_prize_discount' => $data['wheel_prize_discount'] ?? $booking->wheel_prize_discount,
                'wheel_of_fortune_prize_id' => $data['wheel_of_fortune_prize_id'] ?? $booking->wheel_of_fortune_prize_id,
                'wheel_prize' => $data['wheel_prize'] ?? null,
                'applied_offers' => $data['applied_offers'] ?? ($booking->applied_offers ?? []),
                'customer_email' => $data['customer_email'] ?? $booking->customer_email,
                'keep_old_price' => $keepOldPrice,
                'base_price' => $basePrice,
                'base_price_casco' => $basePriceCasco,
                'original_price_per_day' => $originalPricePerDay,
                'original_with_deposit' => $originalWithDeposit,
                'existing_booking' => $booking,
                'allow_deposit_override' => array_key_exists('with_deposit', $data),
            ];

            $pricing = $this->calculateQuote($quotePayload);
            $wheelPrizeMeta = $pricing['wheel_prize'] ?? null;

            $data['with_deposit'] = $pricing['with_deposit'];
            $data['price_per_day'] = $pricing['price_per_day'];
            $data['sub_total'] = $pricing['sub_total'];
            $data['total_services'] = $pricing['total_services'];
            $data['coupon_amount'] = $pricing['coupon_amount'];
            $data['coupon_code'] = $pricing['coupon_code'];
            $data['offers_discount'] = $pricing['offers_discount'];
            $data['applied_offers'] = $pricing['applied_offers'];
            $data['deposit_waived'] = $pricing['deposit_waived'];

            $couponTypeForCheck = $data['coupon_type'] ?? $booking->coupon_type;

            if (($data['coupon_amount'] ?? 0) <= 0 || ($couponTypeForCheck === 'code' && empty($data['coupon_code']))) {
                $data['coupon_type'] = null;
            }

            $totals = $this->computeTotals(
                $pricing['price_per_day'],
                $pricing['days'],
                $pricing['total_services'],
                $pricing['coupon_total_discount'],
                null,
                $pricing['wheel_prize_discount'],
                $pricing['offer_fixed_discount'],
                $pricing['sub_total']
            );

            $data['sub_total'] = $totals['sub_total'];
            $data['tax_amount'] = $totals['tax_amount'];
            $data['total_before_wheel_prize'] = $totals['total_before_wheel_prize'];
            $data['wheel_prize_discount'] = $totals['wheel_prize_discount'];
            $data['total'] = $totals['total'];

            $pricingPrizeId = $pricing['wheel_prize']['wheel_of_fortune_prize_id'] ?? null;
            if ($pricingPrizeId) {
                $data['wheel_of_fortune_prize_id'] = $pricingPrizeId;
            }

            unset($data['wheel_prize']);
        }

        $persistable = $this->filterOfferFieldsForPersistence($data);

        return DB::transaction(function () use ($booking, $persistable, $serviceIds, $pricing, $wheelPrizeMeta) {
            $booking->fill($persistable)->save();

            if ($serviceIds !== null) {
                $booking->services()->sync($serviceIds);
            }

            $updated = $booking->refresh();

            if ($serviceIds !== null) {
                $updated->load('services');
            }

            if (is_array($pricing) && is_array($pricing['applied_offers'] ?? null)) {
                $updated->setAttribute('applied_offers', $pricing['applied_offers']);
                $updated->syncOriginalAttribute('applied_offers');
            }

            if (is_array($wheelPrizeMeta)) {
                $updated->setAttribute('wheel_prize', $wheelPrizeMeta);
                $updated->syncOriginalAttribute('wheel_prize');
            }

            return $updated;
        });
    }

    private function resolveBookingDateTime(?string $dateValue, $timeValue, string $field): CarbonImmutable
    {
        $parsed = parseDateTimeFlexible($dateValue);

        if (! $parsed) {
            throw ValidationException::withMessages([
                $field => 'Invalid date provided.',
            ]);
        }

        $immutable = CarbonImmutable::instance($parsed);

        if ($timeValue !== null && $timeValue !== '') {
            $timeString = trim((string) $timeValue);

            if ($timeString !== '') {
                $parts = explode(':', $timeString);
                $hour = (int) ($parts[0] ?? 0);
                $minute = (int) ($parts[1] ?? 0);
                $second = (int) ($parts[2] ?? 0);

                $immutable = $immutable->setTime($hour, $minute, $second);
            }
        } else {
            $immutable = $immutable->setSecond(0);
        }

        return $immutable;
    }

    private function normalizeCurrency(mixed $currency, ?string $fallback = 'EUR'): string
    {
        if (is_string($currency)) {
            $normalized = strtoupper(trim($currency));

            if ($normalized !== '') {
                return $normalized;
            }
        }

        if (is_string($fallback)) {
            $fallbackNormalized = strtoupper(trim($fallback));

            if ($fallbackNormalized !== '') {
                return $fallbackNormalized;
            }
        }

        return 'EUR';
    }

    protected function extractServiceIds(array &$data): ?array
    {
        if (! array_key_exists('service_ids', $data)) {
            return null;
        }

        $raw = $data['service_ids'];
        unset($data['service_ids']);

        if ($raw === null) {
            return [];
        }

        if ($raw instanceof \Traversable) {
            $raw = iterator_to_array($raw, false);
        }

        if (! is_array($raw)) {
            return [];
        }

        $ids = [];

        foreach ($raw as $value) {
            if (is_numeric($value)) {
                $ids[] = (int) $value;
            }
        }

        if ($ids === []) {
            return [];
        }

        return array_values(array_unique($ids));
    }

    private function restoreManualCouponValue(Booking $booking, string $couponType): ?float
    {
        if ($booking->coupon_type !== $couponType) {
            return null;
        }

        $storedAmount = (float) ($booking->coupon_amount ?? 0.0);

        if ($storedAmount === 0.0) {
            return 0.0;
        }

        switch ($couponType) {
            case 'percentage':
                $subTotal = (float) ($booking->sub_total ?? 0.0);

                if ($subTotal <= 0.0) {
                    return null;
                }

                return round_up(($storedAmount / $subTotal) * 100, 2);

            case 'per_day':
                return round_money($storedAmount);

            case 'days':
                $rate = (float) ($booking->price_per_day ?? 0.0);

                if ($rate <= 0.0) {
                    return null;
                }

                return round_money($storedAmount / $rate);

            case 'fixed_per_day':
                $days = max(1, (int) ($booking->duration_days ?? 0));
                $currentRate = (float) ($booking->price_per_day ?? 0.0);

                if ($storedAmount > ($currentRate * $days)) {
                    return round_money($storedAmount / $days);
                }

                return round_money($storedAmount);

            case 'from_total':
                return round_money($storedAmount);
        }

        return null;
    }

    /**
     * Ensure we only persist offer-related columns when the database schema supports them.
     */
    private function filterOfferFieldsForPersistence(array $data): array
    {
        $columns = $this->bookingOfferColumns();

        if (! ($columns['offers_discount'] ?? false)) {
            unset($data['offers_discount']);
        }

        if (! ($columns['applied_offers'] ?? false)) {
            unset($data['applied_offers']);
        }

        if (! ($columns['deposit_waived'] ?? false)) {
            unset($data['deposit_waived']);
        }

        return $data;
    }

    private function resolvePrimaryCarImage($images): ?string
    {
        if ($images instanceof Collection) {
            $images = $images->all();
        }

        if (is_string($images) && trim($images) !== '') {
            return $images;
        }

        if (is_array($images)) {
            foreach ($images as $image) {
                if (is_string($image) && trim($image) !== '') {
                    return $image;
                }

                if (is_array($image)) {
                    $candidates = [
                        $image['url'] ?? null,
                        $image['path'] ?? null,
                        $image['src'] ?? null,
                    ];

                    foreach ($candidates as $candidate) {
                        if (is_string($candidate) && trim($candidate) !== '') {
                            return $candidate;
                        }
                    }
                }
            }
        }

        return null;
    }

    /**
     * Cache the availability of booking offer columns to avoid repeated schema introspection.
     *
     * @return array<string, bool>
     */
    private function bookingOfferColumns(): array
    {
        static $cached;

        if ($cached !== null) {
            return $cached;
        }

        $booking = new Booking;
        $connection = $booking->getConnectionName();
        $table = $booking->getTable();

        try {
            $schema = Schema::connection($connection);

            $cached = [
                'offers_discount' => $schema->hasColumn($table, 'offers_discount'),
                'applied_offers' => $schema->hasColumn($table, 'applied_offers'),
                'deposit_waived' => $schema->hasColumn($table, 'deposit_waived'),
            ];
        } catch (\Throwable $e) {
            $cached = [
                'offers_discount' => false,
                'applied_offers' => false,
                'deposit_waived' => false,
            ];
        }

        return $cached;
    }

}
