<?php

namespace App\Services\Offers;

use App\Models\Offer;
use Illuminate\Support\Arr;

class OfferPricingService
{
    /**
     * Apply offers to the current pricing snapshot.
     *
     * @return array{
     *     rate_deposit: float,
     *     rate_casco: float,
     *     sub_deposit: float,
     *     sub_casco: float,
     *     total_services: float,
     *     discount_deposit: float,
     *     discount_casco: float,
     *     fixed_discount_deposit: float,
     *     fixed_discount_casco: float,
     *     charged_days: int,
     *     deposit_waived: bool,
     *     applied_offers: array<int, array<string, mixed>>
     * }
     */
    public function apply(array $requestedOffers, array $context): array
    {
        $days = max(0, (int) ($context['days'] ?? 0));
        $rateDeposit = (float) ($context['rate_deposit'] ?? 0.0);
        $rateCasco = (float) ($context['rate_casco'] ?? 0.0);
        $subDeposit = (float) ($context['sub_deposit'] ?? 0.0);
        $subCasco = (float) ($context['sub_casco'] ?? 0.0);
        $totalServices = (float) ($context['total_services'] ?? 0.0);

        $ids = collect($requestedOffers)
            ->map(fn ($item) => is_array($item) ? Arr::get($item, 'id') : null)
            ->filter(fn ($id) => $id !== null && $id !== '' && is_numeric($id))
            ->map(fn ($id) => (int) $id)
            ->values()
            ->unique();

        if ($ids->isEmpty()) {
            return [
                'rate_deposit' => $rateDeposit,
                'rate_casco' => $rateCasco,
                'sub_deposit' => $subDeposit,
                'sub_casco' => $subCasco,
                'total_services' => $totalServices,
                'discount_deposit' => 0.0,
                'discount_casco' => 0.0,
                'fixed_discount_deposit' => 0.0,
                'fixed_discount_casco' => 0.0,
                'charged_days' => $days,
                'deposit_waived' => false,
                'applied_offers' => [],
            ];
        }

        $offers = Offer::query()
            ->with('translations')
            ->whereIn('id', $ids)
            ->where('status', Offer::STATUS_PUBLISHED)
            ->active()
            ->get()
            ->keyBy('id');

        $applied = [];
        $depositWaived = false;
        $discountDeposit = 0.0;
        $discountCasco = 0.0;
        $fixedDeposit = 0.0;
        $fixedCasco = 0.0;
        $chargedDays = $days;

        foreach ($requestedOffers as $rawOffer) {
            if (! is_array($rawOffer)) {
                continue;
            }

            $id = Arr::get($rawOffer, 'id');
            $offer = $offers->get((int) $id);
            if (! $offer) {
                continue;
            }

            $summary = [
                'id' => $offer->id,
                'title' => $offer->getTitleTranslatedAttribute(),
                'offer_type' => $offer->offer_type,
                'offer_value' => $offer->offer_value,
                'discount_label' => $offer->getDiscountLabelTranslatedAttribute(),
            ];

            switch ($offer->offer_type) {
                case Offer::TYPE_PERCENTAGE_DISCOUNT:
                    $percent = $this->extractNumber($offer->offer_value);
                    if ($percent > 0) {
                        $percent = min($percent, 100);
                        $amountDep = $subDeposit * ($percent / 100);
                        $amountCasco = $subCasco * ($percent / 100);
                        $subDeposit = max(0, $subDeposit - $amountDep);
                        $subCasco = max(0, $subCasco - $amountCasco);
                        $discountDeposit += $amountDep;
                        $discountCasco += $amountCasco;
                        $summary['discount_percent'] = $percent;
                        $summary['percent_discount_deposit'] = $amountDep;
                        $summary['percent_discount_casco'] = $amountCasco;
                    }
                    break;

                case Offer::TYPE_FIXED_DISCOUNT:
                    $amount = $this->extractNumber($offer->offer_value);
                    if ($amount > 0) {
                        $fixedDeposit += $amount;
                        $fixedCasco += $amount;
                        $summary['fixed_discount_deposit'] = $amount;
                        $summary['fixed_discount_casco'] = $amount;
                    }
                    break;

                case Offer::TYPE_FREE_DAY_BONUS:
                    $bonusDays = (int) floor($this->extractNumber($offer->offer_value));
                    if ($bonusDays > 0 && $chargedDays > 0) {
                        $appliedDays = min($bonusDays, $chargedDays);
                        $amountDep = $rateDeposit * $appliedDays;
                        $amountCasco = $rateCasco * $appliedDays;
                        $subDeposit = max(0, $subDeposit - $amountDep);
                        $subCasco = max(0, $subCasco - $amountCasco);
                        $discountDeposit += $amountDep;
                        $discountCasco += $amountCasco;
                        $chargedDays = max(0, $chargedDays - $appliedDays);
                        $summary['free_days'] = $appliedDays;
                        $summary['percent_discount_deposit'] = ($summary['percent_discount_deposit'] ?? 0) + $amountDep;
                        $summary['percent_discount_casco'] = ($summary['percent_discount_casco'] ?? 0) + $amountCasco;
                    }
                    break;

                case Offer::TYPE_FREE_SERVICE_UPGRADE:
                    if ($offer->offer_value) {
                        $summary['included_service'] = $offer->offer_value;
                    }
                    break;

                case Offer::TYPE_DEPOSIT_WAIVER:
                    $depositWaived = true;
                    break;
            }

            $applied[] = array_filter($summary, fn ($value) => $value !== null && $value !== '');
        }

        return [
            'rate_deposit' => $rateDeposit,
            'rate_casco' => $rateCasco,
            'sub_deposit' => $subDeposit,
            'sub_casco' => $subCasco,
            'total_services' => $totalServices,
            'discount_deposit' => $discountDeposit,
            'discount_casco' => $discountCasco,
            'fixed_discount_deposit' => $fixedDeposit,
            'fixed_discount_casco' => $fixedCasco,
            'charged_days' => $chargedDays,
            'deposit_waived' => $depositWaived,
            'applied_offers' => $applied,
        ];
    }

    protected function extractNumber(?string $value): float
    {
        if ($value === null) {
            return 0.0;
        }

        $value = trim($value);
        if ($value === '') {
            return 0.0;
        }

        if (is_numeric($value)) {
            return (float) $value;
        }

        if (preg_match('/-?\d+(?:[\.,]\d+)?/', $value, $matches)) {
            return (float) str_replace(',', '.', $matches[0]);
        }

        return 0.0;
    }
}
