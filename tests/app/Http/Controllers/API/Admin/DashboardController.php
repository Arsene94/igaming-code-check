<?php

namespace App\Http\Controllers\API\Admin;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Services\Pricing\CarPriceService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

use function round_money;

class DashboardController extends Controller
{
    public function getWidgetActivity(Request $request, string $period = 'azi')
    {
        $limit = max(1, (int) $request->integer('paginate', 20));
        $tz    = config('app.timezone', 'Europe/Bucharest');

        $day = $this->resolveDayFromPeriod($period, $tz);

        $reservations = Booking::query()
            ->whereIn('status', [Booking::ST_RESERVED, Booking::ST_COMPLETED])
            ->with([
                'car:id,name,license_plate',
                'customer:id,name,email,phone',
                // Încărcăm TOATE serviciile, dar selectăm doar câmpurile necesare
                'services' => function ($q) {
                    $q->select('dacars_services.id', 'dacars_services.name');
                },
            ])
            ->select([
                'id',
                'booking_number',
                'flight_number',
                'customer_name',
                'customer_phone',
                'note',
                'status',
                'car_id',
                'customer_id',
                'rental_start_date',
                'rental_end_date',
                'total',
                'sub_total',
                'total_services',
                'advance_payment',
                'price_per_day',
                'coupon_amount',
                'coupon_type',
                'with_deposit',
                'note',
                'extension_base_end_date',
                'extension_end_date',
                'extension_days',
                'extension_price_per_day',
                'extension_total',
                'extension_paid',
                DB::raw("TIME(rental_start_date) AS start_hour_group"),
                DB::raw("TIME(rental_end_date)   AS end_hour_group"),
            ])
            ->where(function ($q) use ($day) {
                $q->whereDate('rental_start_date', $day)
                    ->orWhereDate('rental_end_date', $day);
            })
            ->orderByRaw('TIME(rental_start_date) ASC')
            ->orderByRaw('TIME(rental_end_date) ASC')
            ->paginate($limit);

        // adaugă numele serviciului scaun copil + days + lista simplă de servicii
        foreach ($reservations->items() as $res) {
            // child seat (id = 1)
            $res->setAttribute(
                'child_seat_service_name',
                optional($res->services->firstWhere('id', 1))->name
            );
            $priceService = app(CarPriceService::class);

            // days (inclusiv, ține cont de ore)
            $res->setAttribute(
                'days',
                (int) max(1, $priceService->rentalDays($res->rental_start_date, $res->rental_end_date))
            );

            // servicii ca array simplu { id, name }[]
            $res->setAttribute(
                'services_list',
                $res->services
                    ->map(fn ($s) => ['id' => (int) $s->id, 'name' => (string) $s->name])
                    ->values()
                    ->all()
            );

            $extensionTotal = round_money((float) ($res->extension_total ?? 0));
            $extensionPaid = (bool) $res->extension_paid;
            $extensionPrice = $res->extension_price_per_day !== null
                ? round_money((float) $res->extension_price_per_day)
                : null;
            $extensionDays = (int) ($res->extension_days ?? 0);

            $remainingBalance = round_money(max(0, (float) ($res->total ?? 0) - (float) ($res->advance_payment ?? 0)));
            if ($extensionTotal > 0 && ! $extensionPaid) {
                $remainingBalance = round_money($remainingBalance + $extensionTotal);
            }

            $res->setAttribute('remaining_balance', $remainingBalance);

            if ($res->extension_end_date) {
                $res->setAttribute('extension', [
                    'from' => optional($res->extension_base_end_date)->toIso8601String(),
                    'to' => optional($res->extension_end_date)->toIso8601String(),
                    'days' => $extensionDays,
                    'price_per_day' => $extensionPrice,
                    'total' => $extensionTotal,
                    'paid' => $extensionPaid,
                    'remaining_payment' => round_money($extensionPaid ? 0.0 : $extensionTotal),
                ]);
            }
        }

        // Ore distincte (HH:mm) pentru ziua selectată
        $hours = collect($reservations->items())
            ->flatMap(function ($r) use ($day) {
                $out = [];

                $startStr = (string) $r->rental_start_date;
                if (Str::substr($startStr, 0, 10) === $day) {
                    $out[] = Str::substr((string) $r->start_hour_group, 0, 5);
                }

                $endStr = (string) $r->rental_end_date;
                if (Str::substr($endStr, 0, 10) === $day) {
                    $out[] = Str::substr((string) $r->end_hour_group, 0, 5);
                }

                return $out;
            })
            ->filter()
            ->unique()
            ->sort()
            ->values()
            ->all();

        return response()->json([
            'day'    => $day,
            'period' => $period,
            'hours'  => $hours,
            // fiecare item are acum: child_seat_service_name, days, services_list: {id,name}[]
            'data'   => $reservations->items(),
            'pagination' => [
                'current_page' => $reservations->currentPage(),
                'per_page'     => $reservations->perPage(),
                'total'        => $reservations->total(),
                'last_page'    => $reservations->lastPage(),
                'from'         => $reservations->firstItem(),
                'to'           => $reservations->lastItem(),
            ],
        ]);
    }

    protected function resolveDayFromPeriod(string $period, string $tz): string
    {
        $p = strtolower(trim($period));
        $map = [
            'azi' => 0, 'today' => 0,
            'maine' => 1, 'tomorrow' => 1,
            '2zile' => 2, '2days' => 2,
            '3zile' => 3, '3days' => 3,
            '4zile' => 4, '4days' => 4,
            '5zile' => 5, '5days' => 5,
        ];
        $daysToAdd = $map[$p] ?? 0;
        return now($tz)->copy()->addDays($daysToAdd)->toDateString();
    }
}
