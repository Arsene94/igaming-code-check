<?php

namespace App\Http\Resources;

use App\Services\Pricing\CarPriceService;

class CarResource extends BaseJsonResource
{
    public function toArray($request): array
    {
        // folosim datele din query dacă există, altfel cele “decorate” de controller
        $start = $request->query('start_date') ?? $request->input('start_date') ?? $this->rental_start_date ?? null;
        $end = $request->query('end_date') ?? $request->input('end_date') ?? $this->rental_end_date ?? null;
        $priceService = app(CarPriceService::class);
        $days = max(1, (int) $priceService->rentalDays($start, $end));

        // citiri sigure (dacă a fost decorat în controller)
        $hasRate = isset($this->rental_rate);
        $hasRateCasco = isset($this->rental_rate_casco);
        $hasTotalDep = isset($this->total_deposit);
        $hasTotalCasco = isset($this->total_without_deposit);

        // fallback corect: dacă nu primim totalurile din controller, le compunem din rate * days
        $totalDeposit = $hasTotalDep
            ? $this->roundAmount($this->total_deposit)
            : ($hasRate && $days > 0 ? $this->roundAmount(((float) $this->rental_rate) * $days) : null);

        $totalWithoutDeposit = $hasTotalCasco
            ? $this->roundAmount($this->total_without_deposit)
            : ($hasRateCasco && $days > 0 ? $this->roundAmount(((float) $this->rental_rate_casco) * $days) : null);

        $arr = [
            'id' => $this->id,
            'name' => $this->name,
            'description' => $this->description,
            'content' => $this->content,
            'images' => $this->images_array,
            'image_preview' => $this->image_preview,
            'license_plate' => $this->license_plate,
            'make_id' => $this->make_id,
            'status' => $this->status,
            'year' => $this->year,
            'mileage' => $this->mileage,
            'vehicle_type_id' => $this->vehicle_type_id,
            'transmission_id' => $this->transmission_id,
            'fuel_type_id' => $this->fuel_type_id,
            'number_of_seats' => $this->number_of_seats,
            'number_of_doors' => $this->number_of_doors,
            'vin' => $this->vin,
            'deposit' => $this->deposit,
            'weight' => $this->weight,
            'weight_front' => $this->weight_front,
            'available' => $this->when(isset($this->available), (bool) $this->available),
            // base price: folosește atribute decorate sau fallback pe accessor
            'base_price' => $this->when(
                isset($this->base_price),
                $this->roundAmount($this->base_price),
                fn () => $this->roundAmount($this->basePrice() ?? 0)
            ),

            // rate / zi (dacă au fost decorate; altfel pot lipsi – frontendul știe fallback)
            'rental_rate' => $this->when($hasRate, $this->roundAmount($this->rental_rate)),
            'rental_rate_casco' => $this->when($hasRateCasco, $this->roundAmount($this->rental_rate_casco)),

            // days cu TZ
            'days' => $days,

            // totaluri – ia din controller dacă sunt, altfel calculează corect
            'total_deposit' => $this->when($totalDeposit !== null, $totalDeposit),
            'total_without_deposit' => $this->when($totalWithoutDeposit !== null, $totalWithoutDeposit),

            'is_partner' => (bool) $this->is_partner,
            'partner_id' => $this->partner_id,
            'partner_percentage' => $this->partner_percentage,
            'itp_expires_at' => optional($this->itp_expires_at)->toDateString(),
            'rovinieta_expires_at' => optional($this->rovinieta_expires_at)->toDateString(),
            'insurance_expires_at' => optional($this->insurance_expires_at)->toDateString(),
            'created_at' => optional($this->created_at)->toISOString(),
            'updated_at' => optional($this->updated_at)->toISOString(),
        ];

        if ($this->relationLoaded('make')) {
            $arr['make'] = NamedResource::make($this->make);
        }
        if ($this->relationLoaded('type')) {
            $arr['type'] = NamedResource::make($this->type);
        }
        if ($this->relationLoaded('transmission')) {
            $arr['transmission'] = NamedResource::make($this->transmission);
        }
        if ($this->relationLoaded('fuel')) {
            $arr['fuel'] = NamedResource::make($this->fuel);
        }

        if ($this->relationLoaded('categories')) {
            $arr['categories'] = NamedResource::collection($this->categories);
            $primary = $this->categories->sortByDesc('is_default')->sortBy('order')->first();
            if ($primary) {
                $arr['category'] = NamedResource::make($primary);
            }
        }

        if ($this->relationLoaded('colors')) {
            $arr['colors'] = NamedResource::collection($this->colors);
        }

        // meta cupon (opțional)
        $arr['coupon'] = $this->when($this->coupon_code ?? null, [
            'code' => $this->coupon_code,
            'discount_deposit' => $this->roundAmount($this->coupon_amount_deposit ?? 0),
            'discount_casco' => $this->roundAmount($this->coupon_amount_casco ?? 0),
        ]);

        return $this->sparse($arr);
    }

    private function roundAmount($value): int
    {
        return (int) round((float) $value, 0, PHP_ROUND_HALF_UP);
    }
}
