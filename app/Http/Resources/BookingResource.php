<?php

namespace App\Http\Resources;

use App\Enums\WheelOfFortuneType;

use App\Services\Pricing\CarPriceService;
use function round_money;

class BookingResource extends BaseJsonResource
{
    public function toArray($request): array
    {
        $priceService = app(CarPriceService::class);
        // număr de zile (inclusiv, ține cont de oră și Europe/Bucharest)
        $days = max(1, (int) $priceService->rentalDays($this->rental_start_date, $this->rental_end_date));

        $arr = [
            'id' => $this->id,
            'booking_number' => $this->booking_number,
            'customer_id' => $this->customer_id,
            'customer_name' => $this->customer_name,
            'customer_email' => $this->customer_email,
            'customer_phone' => $this->customer_phone,
            'customer_age' => $this->customer_age,
            'traffic_source_id' => $this->traffic_source_id !== null
                ? (int) $this->traffic_source_id
                : null,
            'tracking_campaign_id' => $this->tracking_campaign_id,
            'tracking_click_id' => $this->tracking_click_id,
            'car_id' => $this->car_id,
            'car_image' => $this->car_image,
            'car_name' => $this->car_name,
            'rental_start_date' => $this->rental_start_date,
            'rental_end_date' => $this->rental_end_date,
            'days' => $days,
            'total' => (float) $this->total,
            'sub_total' => (float) $this->sub_total,
            'total_services' => (float) $this->total_services,
            'advance_payment' => (float) $this->advance_payment,
            'price_per_day' => (float) $this->price_per_day,
            'with_deposit' => (bool) $this->with_deposit,
            'coupon_code' => $this->coupon_code,
            'coupon_type' => $this->coupon_type,
            'offers_discount' => (float) $this->offers_discount,
            'deposit_waived' => (bool) $this->deposit_waived,
            'applied_offers' => array_values($this->applied_offers ?? []),
            'tax_amount' => (float) $this->tax_amount,
            'wheel_of_fortune_prize_id' => $this->wheel_of_fortune_prize_id,
            'total_before_wheel_prize' => (float) ($this->total_before_wheel_prize ?? 0),
            'wheel_prize_discount' => (float) ($this->wheel_prize_discount ?? 0),
            'currency_id' => $this->currency_id,
            'note' => $this->note,
            'status' => $this->status,
            'created_at' => optional($this->created_at)->toISOString(),
            'updated_at' => optional($this->updated_at)->toISOString(),
        ];

        $extensionTotal = round_money((float) ($this->extension_total ?? 0));
        $extensionPaid = (bool) $this->extension_paid;
        $extensionPrice = $this->extension_price_per_day !== null
            ? round_money((float) $this->extension_price_per_day)
            : null;
        $extensionDays = (int) ($this->extension_days ?? 0);

        $remainingBalance = round_money(max(0, (float) $this->total - (float) $this->advance_payment));
        if ($extensionTotal > 0 && ! $extensionPaid) {
            $remainingBalance = round_money($remainingBalance + $extensionTotal);
        }

        $arr['remaining_balance'] = $remainingBalance;

        if ($this->extension_end_date) {
            $arr['extension'] = [
                'from' => optional($this->extension_base_end_date)->toISOString(),
                'to' => optional($this->extension_end_date)->toISOString(),
                'days' => $extensionDays,
                'price_per_day' => $extensionPrice,
                'total' => $extensionTotal,
                'paid' => $extensionPaid,
                'remaining_payment' => round_money($extensionPaid ? 0.0 : $extensionTotal),
            ];
        }

        $couponAmount = round_money((float) ($this->coupon_amount ?? 0.0));
        $couponType = $this->coupon_type;
        $couponTotal = $couponAmount;

        if ($couponType === 'per_day') {
            $couponAmountPerDay = round_money($couponAmount);
            $couponTotal = round_money($couponAmountPerDay * max(1, $days));

            $arr['coupon_amount'] = $couponAmountPerDay;
            $arr['coupon_amount_per_day'] = $couponAmountPerDay;
        } else {
            $arr['coupon_amount'] = $couponAmount;
        }

        $arr['coupon_total_discount'] = round_money($couponTotal);

        $inlineWheelPrize = null;
        $resource = $this->resource;
        if ($resource instanceof \Illuminate\Database\Eloquent\Model) {
            $inlineWheelPrize = $resource->getAttribute('wheel_prize');
        } elseif (is_array($resource)) {
            $inlineWheelPrize = $resource['wheel_prize'] ?? null;
        } elseif ($resource instanceof \ArrayAccess && $resource->offsetExists('wheel_prize')) {
            $inlineWheelPrize = $resource['wheel_prize'];
        }

        $prize = $this->wheelPrize;
        $wheel = $prize?->wheelOfFortune;
        $typeEnum = $wheel?->type instanceof WheelOfFortuneType
            ? $wheel->type
            : WheelOfFortuneType::tryFrom($wheel?->type);

        $wheelPrize = [
            'wheel_of_fortune_prize_id' => $prize?->id ?? $this->wheel_of_fortune_prize_id,
            'wheel_of_fortune_id' => $wheel?->id ?? $prize?->wheel_of_fortune_id,
            'title' => $wheel?->title,
            'type' => $typeEnum?->value ?? ($wheel?->type ?? null),
            'type_label' => $typeEnum?->label(),
            'amount' => $wheel?->amount,
            'description' => $wheel?->description,
            'discount_value' => $arr['wheel_prize_discount'],
            'discount_value_deposit' => null,
            'discount_value_casco' => null,
        ];

        if (is_array($inlineWheelPrize)) {
            $wheelPrize = array_merge($wheelPrize, $inlineWheelPrize);

            if (! array_key_exists('discount_value', $inlineWheelPrize) || $wheelPrize['discount_value'] === null) {
                $wheelPrize['discount_value'] = $arr['wheel_prize_discount'];
            }

            if (! array_key_exists('type_label', $inlineWheelPrize) || $wheelPrize['type_label'] === null) {
                $wheelPrize['type_label'] = $typeEnum?->label()
                    ?? WheelOfFortuneType::tryFrom($wheelPrize['type'] ?? null)?->label();
            }

            if (! array_key_exists('wheel_of_fortune_prize_id', $inlineWheelPrize) || $wheelPrize['wheel_of_fortune_prize_id'] === null) {
                $wheelPrize['wheel_of_fortune_prize_id'] = $prize?->id ?? $this->wheel_of_fortune_prize_id;
            }

            if (! array_key_exists('wheel_of_fortune_id', $inlineWheelPrize) || $wheelPrize['wheel_of_fortune_id'] === null) {
                $wheelPrize['wheel_of_fortune_id'] = $wheel?->id ?? $prize?->wheel_of_fortune_id;
            }

            $wheelPrize['discount_value_deposit'] = $wheelPrize['discount_value_deposit']
                ?? ($inlineWheelPrize['discount_value_deposit'] ?? null);
            $wheelPrize['discount_value_casco'] = $wheelPrize['discount_value_casco']
                ?? ($inlineWheelPrize['discount_value_casco'] ?? null);
        }

        $hasWheelPrize = false;
        foreach ($wheelPrize as $key => $value) {
            if (in_array($key, ['discount_value', 'discount_value_deposit', 'discount_value_casco'], true)) {
                if ($value > 0) {
                    $hasWheelPrize = true;
                    break;
                }

                continue;
            }

            if ($key === 'eligible') {
                continue;
            }

            if ($value !== null && $value !== '') {
                $hasWheelPrize = true;
                break;
            }
        }

        if ($hasWheelPrize) {
            $arr['wheel_prize'] = $wheelPrize;
        }

        if ($this->relationLoaded('services')) {
            $arr['services'] = NamedResource::collection($this->services);
        }
        if ($this->relationLoaded('car')) {
            $arr['car'] = CarResource::make($this->car);
        }

        if ($this->relationLoaded('trafficSource') && $this->trafficSource) {
            $arr['traffic_source'] = [
                'id' => $this->trafficSource->id,
                'name' => $this->trafficSource->name,
                'channel' => $this->trafficSource->channel,
                'campaign_id' => $this->trafficSource->campaign_id,
                'cost' => (float) $this->trafficSource->cost,
                'leads' => (int) $this->trafficSource->leads,
                'conversions' => (int) $this->trafficSource->conversions,
                'cost_per_lead' => $this->trafficSource->cost_per_lead,
            ];
        }

        return $this->sparse($arr);
    }
}
