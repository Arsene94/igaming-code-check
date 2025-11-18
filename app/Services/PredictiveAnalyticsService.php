<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\Car;
use App\Models\CarCashflow;
use App\Models\ServiceReport;
use App\Services\Pricing\CarPriceService;
use Carbon\Carbon;
use App\Support\OpenAi\OpenAiConfigurator;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use OpenAI\Exceptions\ErrorException;
use OpenAI\Laravel\Facades\OpenAI;
use Throwable;

class PredictiveAnalyticsService
{
    protected array $sellAnalysisPool = [];

    public function generateForecast(): array
    {
        [$history, $carMetrics] = $this->buildHistoricalSummary();

        $localForecast = $this->buildLocalForecast($history, $carMetrics);
        $localRecommendations = $this->buildCarLevelRecommendations($carMetrics);

        if ($history->isEmpty()) {
            return [
                'forecast' => $localForecast,
                'recommendations' => $localRecommendations,
            ];
        }

        $jsonSummary = $history->toJson(JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        $sellAnalysisJson = json_encode($this->sellAnalysisPool, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        if ($sellAnalysisJson === false) {
            $sellAnalysisJson = '[]';
        }

        $defaultPayload = [
            'forecast' => $localForecast,
            'recommendations' => $localRecommendations,
        ];

        $timeout = (int) config('services.openai.timeout', 60);
        $apiKey = OpenAiConfigurator::ensureConfigured($timeout);
        if ($apiKey === null) {
            return $defaultPayload;
        }

        $targetMonth = now()->addMonthNoOverflow()->format('Y-m');

        $prompt = <<<PROMPT
Ești un analist strategic pentru o companie românească de rent-a-car numită DaCars, situată lângă Aeroportul Henri Coandă (Otopeni).
Scopul tău este să livrezi un forecast și recomandări cu acuratețe minimă de 90%, folosind exclusiv datele furnizate și surse credibile (piață rent-a-car, diaspora, prețuri bilete avion).

Luna țintă pentru predicții: {$targetMonth}

Date disponibile:
1️⃣ Rezumat istoric pe ultimele 12 luni (venituri, ROI, utilizare, sezonalitate, anul fabricației etc.):
{$jsonSummary}

2️⃣ Lista vehiculelor actuale (pentru analiza deciziilor de vânzare/păstrare):
{$sellAnalysisJson}

Ține cont de:
- distribuția actuală a flotei pe categorii;
- performanța istorică individuală și pe categorie (utilizare, ROI, costuri);
- sezonalitatea anilor anteriori (vârfuri diaspora, sărbători, vacanțe);
- prețurile actuale ale biletelor de avion (proxy pentru fluxul de sosiri);
- concurența directă în zona Otopeni;
- nivelurile de preț curente și profitabilitatea pe categorie.

⚙️ **Guardrails numerice stricte:**
1. Nu returna `predicted_demand` mai mare decât:
   floor(numar_masini_categoria * 30 / durata_medie_zile_categoria * 1.1)
   — unde durata_medie_zile_categoria este durata medie istorică a închirierilor pentru acea categorie.
2. Dacă durata medie lipsește sau este incertă, aplică un factor conservator 0.85 asupra cererii brute estimate.
3. Dacă flota s-a modificat recent, ajustează cererea proporțional cu numărul real de mașini disponibile.
4. Menține consistența între cerere, ROI și gradul de utilizare (cererea ridicată trebuie să fie susținută de ROI pozitiv și utilizare peste medie).

📊 Scop:
Să oferi o predicție realistă pentru luna {$targetMonth}, cu acuratețe de minim 90%, și să recomanzi acțiuni de achiziție/vânzare profitabile și justificate economic.

📦 Returnează **EXCLUSIV** răspunsul în format JSON valid, cu structura:

{
  "forecast": [
    {
      "month": "YYYY-MM",
      "category": "nume categorie (ex: Compact, SUV, Economy, Premium)",
      "predicted_demand": număr concret de închirieri estimate (ex: 42),
      "confidence_level": "estimare % acuratețe bazată pe date istorice și sezonalitate (ex: 93%)",
      "analysis_factors": [
        "număr actual de mașini disponibile",
        "durată medie închirieri (zile)",
        "gradul mediu de utilizare istoric",
        "trend cerere anii anteriori",
        "evoluția prețurilor biletelor de avion",
        "context concurențial",
        "sezon (ex: creștere de +15% față de luna anterioară)"
      ]
    }
  ],
  "recommendations": {
    "buy": [
      "Marca Model An — ROI estimat X%, utilizare previzionată Y%, cost achiziție 10.000–12.000 €, cutie (manuală/automată), max Z km recomandați, vezi https://www.autovit.ro/autoturisme/skoda/octavia/de-la-2020?search%5Bfilter_float_mileage%3Afrom%5D=5000&search%5Bfilter_float_mileage%3Ato%5D=100000&search%5Bfilter_float_price%3Afrom%5D=10000&search%5Bfilter_float_price%3Ato%5D=12000&search%5Bfilter_float_year%3Ato%5D=2021/Bfilter_float_price:to%5D=12000&search%5Bfilter_enum_model%5D%5B0%5D=octavia&search%5Bfilter_float_year:from%5D=2020&search%5Bfilter_float_year:to%5D=2021&search%5Bfilter_float_rulaj_pana:from%5D=1&search%5Bfilter_float_rulaj_pana:to%5D=100000"
    ],
    "sell": [
      "Marca Model An (nr. înmatriculare) — utilizare U%, ROI R%, venit V €, cheltuieli C €, recomandare: VÂNZARE, preț optim estimat P €"
    ]
  }
}

Instrucțiuni suplimentare:
- Nu include alte câmpuri în afara celor din structura JSON.
- Răspunde doar în limba română, doar în JSON valid.
- Nu inventa vehicule noi sau categorii inexistente.
PROMPT;

        try {

            $response = OpenAI::chat()->create([
                'model' => 'gpt-4o-mini',
                'temperature' => 0.3,
                'top_p' => 0.9,
                'response_format' => ['type' => 'json_object'],
                'messages' => [
                    ['role' => 'system', 'content' => 'Ești un analist de date auto pentru DaCars (rent-a-car, Otopeni). Livrezi predicții cu acuratețe ≥90% și respecți strict schema JSON.'],
                    ['role' => 'user', 'content' => $prompt],
                ],
            ]);

            $content = Arr::get($response->toArray(), 'choices.0.message.content');

            $decoded = json_decode($content, true);

            if (! is_array($decoded)) {
                return $defaultPayload;
            }

            $sanitizedForecast = $this->sanitizeForecastList($decoded['forecast'] ?? []);

            return [
                'forecast' => $this->mergeForecasts($sanitizedForecast, $localForecast),
                'recommendations' => $this->mergeRecommendations(
                    $decoded['recommendations'] ?? [],
                    $localRecommendations
                ),
            ];
        } catch (ErrorException $exception) {
            Log::warning('Predictive forecast failed', [
                'message' => $exception->getErrorMessage(),
                'status' => $exception->getStatusCode(),
                'error_type' => $exception->getErrorType(),
                'error_code' => $exception->getErrorCode(),
            ]);

            return $defaultPayload;
        } catch (Throwable $e) {
            Log::warning('Predictive forecast failed', [
                'message' => $e->getMessage(),
            ]);

            return $defaultPayload;
        }
    }

    public function generateStrategicContext(): array
    {
        [$history, $carMetrics] = $this->buildHistoricalSummary();

        $localRecommendations = $this->buildCarLevelRecommendations($carMetrics);
        $fallback = [
            'context' => $this->buildLocalStrategicContext($history, $carMetrics, $localRecommendations),
        ];

        if ($history->isEmpty()) {
            return $fallback;
        }

        $timeout = (int) config('services.openai.timeout', 60);
        $apiKey = OpenAiConfigurator::ensureConfigured($timeout);
        if ($apiKey === null) {
            return $fallback;
        }

        $summaryJson = $history->toJson(JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        $carMetricsJson = $carMetrics->toJson(JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);

        $currentMonth = now()->format('Y-m');
        $nextMonth = now()->addMonthNoOverflow()->format('Y-m');

        $prompt = <<<PROMPT
Ești un analist strategic senior pentru compania românească de închirieri auto **DaCars**, cu sediul principal în proximitatea Aeroportului Internațional Henri Coandă (Otopeni).
Scopul tău este să construiești un **context strategic de management al flotei**, cu acuratețe minimă de 90%, pe baza datelor interne și a analizelor externe validate.

📅 Luna de referință pentru analiză: {$currentMonth}
📅 Luna țintă pentru proiecție: {$nextMonth}

Primești:
- **Date istorice agregate pentru flota DaCars (ultimele 12 luni)**: {$summaryJson}
- **Indicatori detaliați pe fiecare mașină din flotă**: {$carMetricsJson}

🔍 Obiectiv:
Elaborează o sinteză strategică, ancorată în realitatea pieței rent-a-car din România și diaspora, ținând cont de:
- distribuția actuală a flotei pe segmente/categorii și gradul de utilizare;
- performanțele economice (venituri, ROI, cheltuieli, durata medie de închiriere);
- sezonalitatea ultimilor ani și trendurile actuale ale cererii;
- prețurile curente din piața locală (Otopeni, București, Constanța) și piețe similare europene;
- prețurile biletelor de avion pe rutele principale din diaspora (UK, Italia, Spania, Germania → București/Otopeni) pentru a estima fluxul de români care se întorc acasă;
- schimbările recente de context economic (taxe, combustibil, evenimente sezoniere, inflație, sărbători).

⚙️ Reguli metodologice și guardrails:
1. **Nu inventa cifre sau trenduri.** Verifică logic corelarea dintre ROI, grad de utilizare și cerere istorică.
2. **Triangulează sursele:** combină {$summaryJson} și {$carMetricsJson} cu tendințele reale din piață și prețurile de zbor.
3. **Coerență numerică:** Rezultatele trebuie să fie compatibile cu valorile interne (de exemplu, un ROI mediu mare fără creștere în rezervări trebuie justificat prin scădere de costuri, nu prin cerere).
4. **Ipoteze prudente:** dacă lipsesc date externe (ex. prețuri actuale zboruri), aplică un factor de încredere conservator (ex. –15%) și menționează ipoteza în „rezumat”.
5. **Focus pe Otopeni:** prioritară analiza pentru flota și cererea generată de aeroport.
6. **Relevanță temporală:** evită date mai vechi de 12 luni și nu extrapola peste 30 de zile fără justificare clară.
7. **Limbă:** răspunde exclusiv în română.
8. **Acuratețe minimă 90%** — menționează nivelul de încredere în fiecare secțiune dacă este relevant.
9. **Nu face referire la vehicule individuale, plăcuțe sau VIN-uri.** Rămâi la concluzii despre segmente, categorii și strategia de business.
10. **Livrează între 3 și 5 oportunități și între 3 și 5 riscuri** ca elemente individuale într-un array; primul element trebuie să fie eticheta de secțiune (ex. „Oportunități cheie”).
11. **Formulează exact 5 acțiuni recomandate** ca elemente individuale într-un array după eticheta „Acțiuni recomandate”, concise și susținute de indicatori observați în piață (studii tarifare, prețurile biletelor, număr de zboruri, concurență locală).
12. **Nu menționa luni anterioare lui {$nextMonth};** dacă te referi la perioade viitoare, utilizează luna {$nextMonth} sau una ulterioară.

📦 Format de răspuns OBLIGATORIU (JSON valid, fără alte câmpuri sau text):

{
  "context": {
    "rezumat": "Text scurt (~150-180 cuvinte) cu cifre cheie (total rezervări, venituri, ROI mediu, utilizare medie, 1-3 observații notabile). Dacă există ipoteze prudente (ex: lipsă date zboruri), menționează explicit.",
    "oportunitati": [
      "Oportunități cheie",
      "Crește flota din segmentul 'Economic Plus' pentru a acoperi cererea suplimentară din diaspora.",
      "Optimizează tarifele weekend în funcție de dinamica rezervărilor și a zborurilor către Otopeni.",
      "Lansează parteneriate cu agenții de turism locale pentru pachete combinate zbor + închiriere."
    ],
    "riscuri": [
      "Riscuri anticipate",
      "Concurența agresivă în zona Otopeni poate reduce marjele dacă nu sunt diferențiate serviciile.",
      "Creșterea costurilor de operare (combustibil, mentenanță) poate eroda ROI-ul segmentelor premium.",
      "Volatilitatea zborurilor din diaspora poate provoca variații neașteptate ale cererii."
    ],
    "actiuni": [
      "Acțiuni recomandate",
      "Ajustează tarifele cu 10-15% pe segmentul 'Standard Premium' conform studiilor de piață recente.",
      "Redistribuie flota către segmentele cu grad ridicat de utilizare anticipat pe baza numărului de zboruri confirmate.",
      "Negociază discounturi la combustibil folosind volumele prognozate pentru sezonul următor.",
      "Lansează campanii promoționale dedicate diasporei cu 30 de zile înainte de luna {$nextMonth}.",
      "Monitorizează săptămânal tarifele concurenței directe și aliniază ofertele la dinamica pieței din Otopeni."
    ]
  }
}

🚫 NU adăuga alte câmpuri. NU include explicații, markdown sau text în afara JSON.
📊 Toate valorile și tendințele trebuie să fie coerente cu {$summaryJson} și {$carMetricsJson}.
PROMPT;

        try {
            $response = OpenAI::chat()->create([
                'model' => 'gpt-4o-mini',
                'temperature' => 0.35,
                'top_p' => 0.9,
                'response_format' => ['type' => 'json_object'],
                'messages' => [
                    ['role' => 'system', 'content' => 'Ești consultant strategic pentru compania de rent-a-car DaCars (Otopeni). Livrezi analize cu acuratețe ≥90% și urmezi strict formatul JSON.'],
                    ['role' => 'user', 'content' => $prompt],
                ],
            ]);

            $content = Arr::get($response->toArray(), 'choices.0.message.content');
            $decoded = json_decode($content ?? '', true);

            if (! is_array($decoded)) {
                return $fallback;
            }

            $context = $decoded['context'] ?? null;
            if (! is_array($context)) {
                return $fallback;
            }

            return [
                'context' => $this->normalizeStrategicContext($context, $fallback['context']),
            ];
        } catch (ErrorException $exception) {
            Log::warning('Strategic context generation failed', [
                'message' => $exception->getErrorMessage(),
                'status' => $exception->getStatusCode(),
                'error_type' => $exception->getErrorType(),
                'error_code' => $exception->getErrorCode(),
            ]);

            return $fallback;
        } catch (Throwable $e) {
            Log::warning('Strategic context generation failed', [
                'message' => $e->getMessage(),
            ]);

            return $fallback;
        }
    }

    protected function buildHistoricalSummary(): array
    {
        $end = Carbon::now()->endOfMonth();
        $start = (clone $end)->startOfMonth()->subMonths(11);

        $bookings = Booking::query()
            ->whereNotNull('car_id')
            ->whereBetween('rental_start_date', [$start, $end])
            ->get(['car_id', 'rental_start_date', 'rental_end_date', 'total']);

        if ($bookings->isEmpty()) {
            return [collect(), collect()];
        }

        $carIds = $bookings->pluck('car_id')->filter()->unique()->all();

        $cars = Car::query()
            ->with([
                'categories' => function ($query) {
                    $query->select('dacars_car_categories.id', 'name', 'is_default', 'order');
                },
                'make:id,name',
            ])
            ->whereIn('id', $carIds)
            ->get(['id', 'name', 'year', 'acquisition_cost', 'license_plate', 'mileage', 'make_id']);

        $carMeta = [];
        foreach ($cars as $car) {
            $primaryCategory = optional($car->primaryCategory())->name ?? 'Fără categorie';
            $carMeta[$car->id] = [
                'category' => $primaryCategory,
                'acquisition_cost' => $car->acquisition_cost !== null
                    ? (float) $car->acquisition_cost
                    : null,
                'name' => $car->name ?? 'Model fără nume',
                'year' => $car->year,
                'make' => optional($car->make)->name,
                'license_plate' => $car->license_plate,
                'mileage' => $car->mileage,
            ];
        }

        $buckets = [];
        $carStats = [];
        foreach ($bookings as $booking) {
            $carId = (int) $booking->car_id;
            if (! isset($carMeta[$carId])) {
                continue;
            }

            $month = Carbon::parse($booking->rental_start_date)->format('Y-m');
            $category = $carMeta[$carId]['category'];
            $key = $month.'|'.$category;

            if (! isset($buckets[$key])) {
                $buckets[$key] = [
                    'month' => $month,
                    'category' => $category,
                    'reservations' => 0,
                    'rental_days' => 0,
                    'revenue' => 0.0,
                    'cars' => [],
                    'acquisition_costs' => [],
                ];
            }
            $priceService = app(CarPriceService::class);

            $days = max(1, $priceService->rentalDays($booking->rental_start_date, $booking->rental_end_date));
            $buckets[$key]['reservations']++;
            $buckets[$key]['rental_days'] += $days;
            $buckets[$key]['revenue'] += (float) $booking->total;
            $buckets[$key]['cars'][$carId] = true;

            if (! isset($buckets[$key]['acquisition_costs'][$carId])) {
                $buckets[$key]['acquisition_costs'][$carId] = $carMeta[$carId]['acquisition_cost'];
            }

            if (! isset($carStats[$carId])) {
                $carStats[$carId] = [
                    'car_id' => $carId,
                    'name' => $carMeta[$carId]['name'],
                    'year' => $carMeta[$carId]['year'],
                    'category' => $carMeta[$carId]['category'],
                    'acquisition_cost' => $carMeta[$carId]['acquisition_cost'],
                    'make' => $carMeta[$carId]['make'],
                    'license_plate' => $carMeta[$carId]['license_plate'],
                    'mileage' => $carMeta[$carId]['mileage'],
                    'reservations' => 0,
                    'rental_days' => 0,
                    'revenue' => 0.0,
                    'expenses' => 0.0,
                ];
            }

            $carStats[$carId]['reservations']++;
            $carStats[$carId]['rental_days'] += $days;
            $carStats[$carId]['revenue'] += (float) $booking->total;
        }

        $expenseMap = [];
        if (! empty($carIds)) {
            $cashflows = CarCashflow::query()
                ->selectRaw("car_id, DATE_FORMAT(occurred_on, '%Y-%m') as month, SUM(CASE WHEN direction = 'expense' THEN total_amount ELSE 0 END) as expenses")
                ->whereIn('car_id', $carIds)
                ->whereNotNull('occurred_on')
                ->whereBetween('occurred_on', [$start, $end])
                ->groupBy('car_id', 'month')
                ->get();

            foreach ($cashflows as $flow) {
                $expenseMap[$flow->month][$flow->car_id] = (float) $flow->expenses;
            }
        }

        foreach ($expenseMap as $expensesByMonth) {
            foreach ($expensesByMonth as $carId => $amount) {
                if (isset($carStats[$carId])) {
                    $carStats[$carId]['expenses'] += $amount;
                }
            }
        }

        $summary = collect();

        foreach ($buckets as $bucket) {
            $carIdsForBucket = array_keys($bucket['cars']);
            $carCount = count($carIdsForBucket);
            $monthDate = Carbon::createFromFormat('Y-m', $bucket['month'])->startOfMonth();
            $daysInMonth = $monthDate->daysInMonth;
            $availableDays = $carCount * $daysInMonth;
            $utilization = $availableDays > 0
                ? round(($bucket['rental_days'] / $availableDays) * 100, 2)
                : 0.0;

            $expenses = 0.0;
            foreach ($carIdsForBucket as $carId) {
                $expenses += $expenseMap[$bucket['month']][$carId] ?? 0.0;
            }

            $acquisitionTotal = 0.0;
            foreach ($carIdsForBucket as $carId) {
                $acquisitionTotal += $bucket['acquisition_costs'][$carId] ?? 0.0;
            }

            $roi = null;
            if ($acquisitionTotal > 0.0) {
                $roi = round((($bucket['revenue'] - $expenses) / $acquisitionTotal) * 100, 2);
            }

            $summary->push([
                'month' => $bucket['month'],
                'category' => $bucket['category'],
                'reservations' => $bucket['reservations'],
                'utilization_rate' => $utilization,
                'revenue' => round($bucket['revenue'], 2),
                'expenses' => round($expenses, 2),
                'roi' => $roi,
            ]);
        }

        $summary = $summary->sortBy(['month', 'category'])->values();

        $totalPeriodDays = max(1, $start->diffInDays($end) + 1);

        $carMetrics = collect($carStats)
            ->map(function (array $stats) use ($totalPeriodDays) {
                $utilizationRate = $stats['rental_days'] > 0
                    ? min(1, $stats['rental_days'] / $totalPeriodDays)
                    : 0.0;

                $roi = null;
                if ($stats['acquisition_cost'] !== null && $stats['acquisition_cost'] > 0) {
                    $roi = round((($stats['revenue'] - $stats['expenses']) / $stats['acquisition_cost']) * 100, 2);
                }

                return [
                    'car_id' => $stats['car_id'],
                    'name' => $stats['name'],
                    'year' => $stats['year'],
                    'category' => $stats['category'],
                    'acquisition_cost' => $stats['acquisition_cost'],
                    'make' => $stats['make'],
                    'license_plate' => $stats['license_plate'],
                    'mileage' => $stats['mileage'],
                    'reservations' => $stats['reservations'],
                    'rental_days' => $stats['rental_days'],
                    'revenue' => round($stats['revenue'], 2),
                    'expenses' => round($stats['expenses'], 2),
                    'utilization_rate' => round($utilizationRate, 4),
                    'roi' => $roi,
                ];
            })
            ->values();

        return [$summary, $carMetrics];
    }

    protected function buildLocalForecast(Collection $history, Collection $carMetrics): array
    {
        if ($history->isEmpty()) {
            return [];
        }

        $forecastMonth = Carbon::now()->addMonthNoOverflow()->format('Y-m');
        $groupedHistory = $history->groupBy('category');
        $carsByCategory = $carMetrics->groupBy('category');

        $confidenceFloor = (float) config('services.predictive.demand_confidence_floor', 0.9);

        $forecast = [];

        foreach ($groupedHistory as $category => $entries) {
            $sortedEntries = $entries->sortBy('month')->values();
            $reservations = $sortedEntries->pluck('reservations');

            $overallAverage = max(0.0, (float) ($reservations->avg() ?? 0.0));
            $recentAverage = max(0.0, (float) ($sortedEntries->sortByDesc('month')->take(3)->pluck('reservations')->avg() ?? 0.0));
            $previousAverage = max(0.0, (float) ($sortedEntries->sortByDesc('month')->skip(3)->take(3)->pluck('reservations')->avg() ?? 0.0));

            if ($previousAverage <= 0.0) {
                $previousAverage = $overallAverage > 0.0 ? $overallAverage : $recentAverage;
            }

            $baseDemand = $recentAverage > 0.0
                ? $recentAverage
                : ($overallAverage > 0.0 ? $overallAverage : (float) ($sortedEntries->last()['reservations'] ?? 0.0));

            $trend = $previousAverage > 0.0
                ? ($recentAverage - $previousAverage) / $previousAverage
                : 0.0;
            $trend = $this->clamp($trend, -0.35, 0.45);

            $seasonality = $this->computeSeasonalityWeight($sortedEntries);
            $yearOverYear = $this->computeYearOverYearGrowth($sortedEntries);

            $categoryCars = $carsByCategory->get($category, collect());
            $carCount = max(1, (int) $categoryCars->count());
            $avgUtilization = (float) ($categoryCars->avg('utilization_rate') ?? 0.0);
            $avgRoi = (float) ($categoryCars
                ->pluck('roi')
                ->filter(fn ($value) => $value !== null)
                ->avg() ?? 0.0);

            $marketSignals = $this->resolveMarketSignals($category);
            $marketMultiplier = $this->calculateMarketMultiplier($marketSignals);
            $supplyAdjustment = $this->calculateSupplyAdjustment($avgUtilization, $carCount);

            $roiAdjustment = $avgRoi !== 0.0
                ? 1 + $this->clamp($avgRoi / 200, -0.15, 0.25)
                : 0.95;

            $trendMultiplier = 1 + $trend;
            $yearOverYearMultiplier = 1 + ($yearOverYear * 0.5);

            $predictedDemand = (float) $baseDemand
                * $trendMultiplier
                * $yearOverYearMultiplier
                * $seasonality
                * $marketMultiplier
                * $supplyAdjustment
                * $roiAdjustment;

            $predictedDemand = max(0, (int) round($predictedDemand));

            $confidence = $confidenceFloor
                + min(0.08, $reservations->sum() / 800)
                + min(0.05, $carCount / 40)
                - min(0.05, max(0, abs($trend) - 0.2));

            $confidence = max($confidenceFloor, min(0.98, $confidence));

            $forecast[] = [
                'month' => $forecastMonth,
                'category' => $category,
                'predicted_demand' => $predictedDemand,
                'confidence' => round($confidence, 3),
                'drivers' => [
                    'fleet_size' => $carCount,
                    'avg_utilization' => round($avgUtilization, 3),
                    'market_multiplier' => round($marketMultiplier, 3),
                    'seasonality_index' => round($seasonality, 3),
                ],
            ];
        }

        return $forecast;
    }

    protected function buildCarLevelRecommendations(Collection $carMetrics): array
    {
        if ($carMetrics->isEmpty()) {
            $this->sellAnalysisPool = [];

            return ['buy' => [], 'sell' => []];
        }

        $modestBudget = (float) config('services.predictive.modest_budget_ceiling', 25000);
        $highUtilizationThreshold = (float) config('services.predictive.high_utilization_threshold', 0.65);
        $lowUtilizationThreshold = (float) config('services.predictive.low_utilization_threshold', 0.35);

        $serviceReports = $this->collectServiceReportsForCars($carMetrics->pluck('car_id')->all());

        $this->sellAnalysisPool = $carMetrics
            ->map(function (array $car) use ($serviceReports) {
                $payload = [
                    'car_id' => $car['car_id'],
                    'make' => $car['make'],
                    'model' => $car['name'],
                    'year' => $car['year'],
                    'category' => $car['category'],
                    'license_plate' => $car['license_plate'],
                    'mileage' => $car['mileage'],
                    'reservations' => $car['reservations'],
                    'rental_days' => $car['rental_days'],
                    'utilization_rate' => $car['utilization_rate'],
                    'roi' => $car['roi'],
                    'revenue' => $car['revenue'],
                    'expenses' => $car['expenses'],
                    'acquisition_cost' => $car['acquisition_cost'],
                ];

                $carReports = $serviceReports[$car['car_id']] ?? [];
                if (! empty($carReports)) {
                    $payload['service_reports'] = $carReports;
                }

                return $payload;
            })
            ->values()
            ->all();

        $buyCandidates = $carMetrics
            ->filter(fn ($car) => $car['acquisition_cost'] !== null && $car['acquisition_cost'] <= $modestBudget)
            ->filter(fn ($car) => $car['roi'] !== null && $car['roi'] > 0)
            ->filter(fn ($car) => $car['utilization_rate'] >= $highUtilizationThreshold)
            ->sortByDesc('roi')
            ->take(3);

        if ($buyCandidates->isEmpty()) {
            $buyCandidates = $carMetrics
                ->filter(fn ($car) => $car['acquisition_cost'] !== null && $car['acquisition_cost'] <= $modestBudget)
                ->filter(fn ($car) => $car['roi'] !== null)
                ->sortByDesc('roi')
                ->take(3);
        }

        if ($buyCandidates->isEmpty()) {
            $buyCandidates = $carMetrics
                ->filter(fn ($car) => $car['roi'] !== null)
                ->sortByDesc('roi')
                ->take(3);
        }

        $sellCandidates = $carMetrics
            ->filter(fn ($car) => $car['utilization_rate'] <= $lowUtilizationThreshold || ($car['roi'] !== null && $car['roi'] < 5))
            ->sortBy(function ($car) {
                $roiScore = $car['roi'] ?? 9999;

                return ($roiScore * 1000) + ($car['utilization_rate'] * 100);
            })
            ->take(3);

        if ($sellCandidates->isEmpty()) {
            $sellCandidates = $carMetrics
                ->sortBy('utilization_rate')
                ->take(3);
        }

        return [
            'buy' => $buyCandidates
                ->values()
                ->map(fn ($car) => $this->formatBuyRecommendation($car))
                ->all(),
            'sell' => $sellCandidates
                ->values()
                ->map(fn ($car) => $this->formatSellRecommendation($car))
                ->all(),
        ];
    }

    protected function collectServiceReportsForCars(array $carIds): array
    {
        if ($carIds === []) {
            return [];
        }

        return ServiceReport::query()
            ->whereIn('car_id', $carIds)
            ->orderByDesc('serviced_at')
            ->get([
                'car_id',
                'serviced_at',
                'odometer_km',
                'mechanic_name',
                'oil_type',
                'work_performed',
                'observations',
            ])
            ->groupBy('car_id')
            ->map(function (Collection $reports) {
                return $reports->map(function (ServiceReport $report) {
                    return [
                        'serviced_at' => optional($report->serviced_at)->format('Y-m-d'),
                        'odometer_km' => $report->odometer_km,
                        'mechanic_name' => $report->mechanic_name,
                        'oil_type' => $report->oil_type,
                        'work_performed' => $report->work_performed,
                        'observations' => $report->observations,
                    ];
                })->all();
            })
            ->toArray();
    }

    protected function mergeRecommendations(array $primary, array $fallback): array
    {
        $fallbackBuy = $this->sanitizeRecommendationList($fallback['buy'] ?? [], true);
        $fallbackSell = $this->sanitizeRecommendationList($fallback['sell'] ?? [], true);

        $primaryBuy = $this->sanitizeRecommendationList($primary['buy'] ?? [], true);
        $primarySell = $this->sanitizeRecommendationList($primary['sell'] ?? [], true);

        return [
            'buy' => $this->mergeRecommendationLists($fallbackBuy, $primaryBuy),
            'sell' => $this->mergeRecommendationLists($fallbackSell, $primarySell),
        ];
    }

    protected function mergeForecasts(array $primary, array $fallback): array
    {
        $fallbackCollection = collect($fallback)
            ->mapWithKeys(fn ($item) => [$this->forecastKey($item) => $item]);

        if (empty($primary)) {
            return array_values($fallbackCollection->all());
        }

        $merged = [];
        $confidenceFloor = (float) config('services.predictive.demand_confidence_floor', 0.9);

        foreach ($primary as $item) {
            $key = $this->forecastKey($item);
            $fallbackItem = $fallbackCollection->get($key);

            if ($fallbackItem !== null) {
                $fallbackDemand = (int) ($fallbackItem['predicted_demand'] ?? 0);
                $primaryDemand = isset($item['predicted_demand']) ? (float) $item['predicted_demand'] : null;

                if ($primaryDemand !== null) {
                    $blended = (int) round(($fallbackDemand * 0.65) + ($primaryDemand * 0.35));
                } else {
                    $blended = $fallbackDemand;
                }

                $confidence = $fallbackItem['confidence'] ?? $confidenceFloor;
                $primaryConfidence = isset($item['confidence']) ? (float) $item['confidence'] : null;

                if ($primaryConfidence !== null) {
                    $confidence = max($confidence, $primaryConfidence);
                }

                $merged[$key] = [
                    'month' => $fallbackItem['month'],
                    'category' => $fallbackItem['category'],
                    'predicted_demand' => max(0, $blended),
                    'confidence' => round(min(0.98, max($confidenceFloor, $confidence)), 3),
                    'drivers' => $fallbackItem['drivers'] ?? ($item['drivers'] ?? null),
                ];

                $fallbackCollection->forget($key);
                continue;
            }

            if (! isset($item['predicted_demand'])) {
                continue;
            }

            $merged[$key] = [
                'month' => $item['month'],
                'category' => $item['category'],
                'predicted_demand' => max(0, (int) round($item['predicted_demand'])),
                'confidence' => round(max($confidenceFloor, (float) ($item['confidence'] ?? $confidenceFloor)), 3),
                'drivers' => $item['drivers'] ?? null,
            ];
        }

        foreach ($fallbackCollection as $key => $item) {
            $merged[$key] = $item;
        }

        return array_values($merged);
    }

    protected function buildLocalStrategicContext(Collection $history, Collection $carMetrics, array $recommendations): array
    {
        if ($history->isEmpty()) {
            return [
                'rezumat' => 'Nu există suficiente date istorice pentru a genera un context strategic. Adaugă rezervări și cashflow-uri pentru a activa analiza.',
                'oportunitati' => $this->formatNarrativeSection('Oportunități cheie', [
                    'Prioritizează colectarea datelor de rezervări și cashflow pe ultimele 12 luni pentru a fundamenta deciziile.',
                    'Stabilește KPI-uri pe categorii (cerere, utilizare, ROI) pentru a identifica rapid segmentele cu potențial.',
                    'Conectează rapoartele interne cu studiile de piață locale pentru a estima cererea în jurul aeroportului Otopeni.',
                ]),
                'riscuri' => $this->formatNarrativeSection('Riscuri anticipate', [
                    'Lipsa vizibilității financiare poate întârzia investițiile și optimizările de preț.',
                    'Deciziile bazate pe percepții și nu pe date pot genera supra- sau subdimensionarea flotei.',
                    'Ignorarea dinamicii zborurilor și a tarifelor concurenței din Otopeni poate conduce la strategii nealiniate pieței.',
                ]),
                'actiuni' => $this->formatNarrativeSection('Acțiuni recomandate', $this->enforceLineBoundaries([
                    'Centralizează înregistrările contabile și rapoartele de service pe fiecare categorie.',
                    'Configurează rapoarte lunare automate pentru rezervări, venituri și costuri operaționale.',
                    'Corelează datele interne cu statisticile de zboruri pentru a estima cererea pe segmente.',
                    'Analizează studiile tarifare din Otopeni pentru a defini repere de preț pe categorii.',
                    'Monitorizează concurența locală și ajustează ofertele promoționale înaintea perioadelor cu flux ridicat de diaspora.',
                    'Negociază contracte de combustibil ținând cont de volumele prognozate pentru sezonul de vârf.',
                ], $this->defaultActionLines(), 5, 5)),
            ];
        }

        $projectionMonth = Carbon::now()->addMonthNoOverflow()->startOfMonth();

        $totalRevenue = $history->sum('revenue');
        $totalReservations = (int) $history->sum('reservations');
        $averageUtilization = $history->avg('utilization_rate') ?? 0.0;
        $totalExpenses = $history->sum('expenses');

        $roiValues = $history
            ->pluck('roi')
            ->filter(fn ($value) => $value !== null);

        $averageRoi = $roiValues->isNotEmpty()
            ? $roiValues->avg()
            : null;

        $categoryByRevenue = $history
            ->groupBy('category')
            ->map(fn (Collection $items) => $items->sum('revenue'))
            ->sortDesc();

        $topCategory = $categoryByRevenue->keys()->first();

        $categoryStats = $history
            ->groupBy('category')
            ->map(function (Collection $items, $category) {
                $roiValues = $items->pluck('roi')->filter(fn ($value) => $value !== null);

                $recent = $items->sortByDesc('month');

                return [
                    'category' => $category,
                    'revenue' => $items->sum('revenue'),
                    'reservations' => (int) $items->sum('reservations'),
                    'avg_utilization' => $items->avg('utilization_rate') ?? 0.0,
                    'avg_roi' => $roiValues->isNotEmpty() ? $roiValues->avg() : null,
                    'recent_reservations' => (int) $recent->take(3)->sum('reservations'),
                    'previous_reservations' => (int) $recent->skip(3)->take(3)->sum('reservations'),
                ];
            });

        $latestMonth = $history
            ->sortByDesc('month')
            ->first();

        $peakMonth = $history
            ->sortByDesc('reservations')
            ->first();

        $buyList = $recommendations['buy'] ?? [];
        $sellList = $recommendations['sell'] ?? [];

        $rezumat = sprintf(
            'În ultimele 12 luni au fost înregistrate %d rezervări, generând venituri totale de %s și un grad mediu de utilizare de %s. ROI mediu %s%s.',
            $totalReservations,
            $this->formatMoney($totalRevenue, 0),
            $this->formatPercentage($averageUtilization, 1, true),
            $averageRoi !== null ? $this->formatPercentage($averageRoi, 1, true) : 'n/a',
            $topCategory ? sprintf(' Categoria cu cele mai mari venituri a fost %s.', $topCategory) : ''
        );

        if ($latestMonth) {
            $rezumat .= sprintf(
                ' Ultima lună analizată (%s) a avut venituri de %s și o utilizare de %s.',
                $latestMonth['month'],
                $this->formatMoney($latestMonth['revenue'], 0),
                $this->formatPercentage($latestMonth['utilization_rate'], 1, true)
            );
        }

        $opportunityLines = [];

        $growthCategory = $categoryStats
            ->filter(fn ($stat) => $stat['previous_reservations'] > 0 && $stat['recent_reservations'] > 0)
            ->map(function ($stat) {
                $growth = ($stat['recent_reservations'] - $stat['previous_reservations']) / max(1, $stat['previous_reservations']);

                return $stat + ['growth_ratio' => $growth];
            })
            ->sortByDesc('growth_ratio')
            ->first();

        if ($growthCategory && $growthCategory['growth_ratio'] > 0.05) {
            $opportunityLines[] = sprintf(
                "Crește flota în segmentul '%s' pentru a susține o creștere a rezervărilor de %s în ultimele luni.",
                $growthCategory['category'],
                $this->formatPercentage($growthCategory['growth_ratio'], 0)
            );
        }

        $topCategoryStat = $categoryStats
            ->sortByDesc('revenue')
            ->first();

        if ($topCategoryStat) {
            $opportunityLines[] = sprintf(
                "Valorifică segmentul '%s' (venituri %s, utilizare medie %s) prin suplimentarea capacității și pachete premium.",
                $topCategoryStat['category'],
                $this->formatMoney($topCategoryStat['revenue'], 0),
                $this->formatPercentage($topCategoryStat['avg_utilization'], 1, true)
            );
        }

        if ($peakMonth) {
            $marketingMonth = $this->projectedMonthLabel($peakMonth['month'] ?? null, $projectionMonth);
            $opportunityLines[] = sprintf(
                "Implementează campanii de marketing dedicate diasporei înainte de luna %s, când cererea a atins %d rezervări.",
                $marketingMonth,
                (int) $peakMonth['reservations']
            );
        }

        $opportunityLines = $this->enforceLineBoundaries($opportunityLines, $this->defaultOpportunityLines(), 3, 5);

        $riskLines = [];

        $underUtilCategory = $categoryStats
            ->sortBy('avg_utilization')
            ->first();

        if ($underUtilCategory && $underUtilCategory['avg_utilization'] < 55) {
            $riskLines[] = sprintf(
                "Segmentul '%s' este subutilizat (%s utilizare medie); pregătește scenarii de repoziționare sau reducere a flotei.",
                $underUtilCategory['category'],
                $this->formatPercentage($underUtilCategory['avg_utilization'], 1, true)
            );
        }

        $negativeRoiCategory = $categoryStats
            ->filter(fn ($stat) => $stat['avg_roi'] !== null && $stat['avg_roi'] < 0)
            ->sortBy('avg_roi')
            ->first();

        if ($negativeRoiCategory) {
            $riskLines[] = sprintf(
                "ROI negativ (%s) în segmentul '%s' indică presiune pe marjă; verifică costurile și politica de prețuri.",
                $this->formatPercentage($negativeRoiCategory['avg_roi'], 1, true),
                $negativeRoiCategory['category']
            );
        }

        $expenseRatio = $totalRevenue > 0 ? $totalExpenses / $totalRevenue : null;

        if ($expenseRatio !== null && $expenseRatio > 0.55) {
            $riskLines[] = sprintf(
                'Costurile operaționale reprezintă %s din venituri; creșterea prețurilor la combustibil poate reduce marjele.',
                $this->formatPercentage($expenseRatio, 0)
            );
        }

        $riskLines = $this->enforceLineBoundaries($riskLines, $this->defaultRiskLines(), 3, 5);

        $actionLines = [];

        if ($topCategoryStat) {
            $tariffDelta = min(0.2, max(0.08, ($topCategoryStat['avg_utilization'] ?? 0.0) + 0.08));
            $actionLines[] = sprintf(
                "Ajustează tarifele cu %s pe segmentul '%s' conform studiilor de prețuri din zona Otopeni.",
                $this->formatPercentage($tariffDelta, 0),
                $topCategoryStat['category']
            );
        }

        if ($underUtilCategory) {
            $actionLines[] = sprintf(
                "Redistribuie flota spre segmentul '%s' pentru a crește utilizarea și a valorifica cererea sezonieră.",
                $underUtilCategory['category']
            );
        }

        if ($peakMonth) {
            $marketingMonth = $this->projectedMonthLabel($peakMonth['month'] ?? null, $projectionMonth);
            $actionLines[] = sprintf(
                "Lansează oferte promoționale înainte de luna %s, sincronizate cu creșterea zborurilor către Otopeni.",
                $marketingMonth
            );
        }

        if (! empty($sellList)) {
            $actionLines[] = 'Redirecționează capitalul din vehiculele cu ROI scăzut către segmente validate de studiile de piață recente.';
        }

        $actionLines[] = 'Negociază contracte de combustibil și mentenanță utilizând volumele de zboruri prognozate pentru sezonul următor.';
        $actionLines[] = 'Monitorizează tarifele principalilor competitori din Otopeni și aliniază ofertele la dinamica prețurilor biletelor.';

        $actionLines = $this->enforceLineBoundaries($actionLines, $this->defaultActionLines(), 5, 5);

        return [
            'rezumat' => $rezumat,
            'oportunitati' => $this->formatNarrativeSection('Oportunități cheie', $opportunityLines),
            'riscuri' => $this->formatNarrativeSection('Riscuri anticipate', $riskLines),
            'actiuni' => $this->formatNarrativeSection('Acțiuni recomandate', $actionLines),
        ];
    }

    protected function normalizeStrategicContext(array $context, array $fallback): array
    {
        $rezumat = is_string($context['rezumat'] ?? null)
            ? trim($context['rezumat'])
            : $fallback['rezumat'];

        $opportunityLines = $this->collectNarrativeLines($context['oportunitati'] ?? null, 'Oportunități cheie');
        $opportunityFallbackPool = array_merge(
            $this->collectNarrativeLines($fallback['oportunitati'] ?? '', 'Oportunități cheie'),
            $this->defaultOpportunityLines()
        );
        $opportunityLines = $this->enforceLineBoundaries($opportunityLines, $opportunityFallbackPool, 3, 5);

        $riskLines = $this->collectNarrativeLines($context['riscuri'] ?? null, 'Riscuri anticipate');
        $riskFallbackPool = array_merge(
            $this->collectNarrativeLines($fallback['riscuri'] ?? '', 'Riscuri anticipate'),
            $this->defaultRiskLines()
        );
        $riskLines = $this->enforceLineBoundaries($riskLines, $riskFallbackPool, 3, 5);

        $actionLines = $this->collectNarrativeLines($context['actiuni'] ?? null, 'Acțiuni recomandate');
        $actionFallbackPool = array_merge(
            $this->collectNarrativeLines($fallback['actiuni'] ?? '', 'Acțiuni recomandate'),
            $this->defaultActionLines()
        );
        $actionLines = $this->enforceLineBoundaries($actionLines, $actionFallbackPool, 5, 5);

        return [
            'rezumat' => $rezumat,
            'oportunitati' => $this->formatNarrativeSection('Oportunități cheie', $opportunityLines),
            'riscuri' => $this->formatNarrativeSection('Riscuri anticipate', $riskLines),
            'actiuni' => $this->formatNarrativeSection('Acțiuni recomandate', $actionLines),
        ];
    }

    protected function sanitizeForecastList($items): array
    {
        return collect(Arr::wrap($items))
            ->filter(fn ($item) => is_array($item))
            ->map(function (array $item) {
                $month = isset($item['month']) ? trim((string) $item['month']) : null;
                $category = isset($item['category']) ? trim((string) $item['category']) : null;

                if ($month === null || $category === null) {
                    return null;
                }

                $predictedDemand = Arr::get($item, 'predicted_demand');
                $predictedDemand = is_numeric($predictedDemand)
                    ? (float) $predictedDemand
                    : null;

                $confidence = Arr::get($item, 'confidence');
                $confidence = is_numeric($confidence)
                    ? max(0.0, min(1.0, (float) $confidence))
                    : null;

                $drivers = Arr::get($item, 'drivers');

                return [
                    'month' => $month,
                    'category' => $category,
                    'predicted_demand' => $predictedDemand,
                    'confidence' => $confidence,
                    'drivers' => is_array($drivers) ? $drivers : null,
                ];
            })
            ->filter()
            ->values()
            ->all();
    }

    protected function sanitizeRecommendationList($items, bool $removeCategoryLikeEntries = false): array
    {
        return collect(Arr::wrap($items))
            ->filter(fn ($item) => is_string($item) && trim($item) !== '')
            ->map(fn ($item) => trim($item))
            ->reject(function (string $item) use ($removeCategoryLikeEntries) {
                if (! $removeCategoryLikeEntries) {
                    return false;
                }

                return $this->looksLikeCategoryName($item);
            })
            ->unique()
            ->values()
            ->all();
    }

    protected function formatNarrativeSection(string $title, array $lines): array
    {
        $cleanLines = collect($lines)
            ->filter(fn ($item) => is_string($item) && trim($item) !== '')
            ->map(fn ($item) => trim($item))
            ->values()
            ->all();

        if ($cleanLines === []) {
            return [$title];
        }

        return array_merge([$title], $cleanLines);
    }

    protected function projectedMonthLabel(?string $candidateMonth, Carbon $projectionMonth): string
    {
        if ($candidateMonth !== null && $candidateMonth !== '') {
            try {
                $candidate = Carbon::createFromFormat('Y-m', $candidateMonth)->startOfMonth();

                if ($candidate->greaterThanOrEqualTo($projectionMonth)) {
                    return $candidate->format('Y-m');
                }
            } catch (Throwable $exception) {
                // Fallback to projection month if parsing fails.
            }
        }

        return $projectionMonth->format('Y-m');
    }

    protected function defaultOpportunityLines(): array
    {
        return [
            'Monitorizează segmentele cu cerere peste medie și realocă rapid bugetul către categoriile profitabile.',
            'Optimizează mixul tarifar (weekend/long-term) pentru a crește valoarea medie pe rezervare.',
            'Extinde parteneriatele cu companii aeriene și agenții de turism pentru a captura fluxurile din diaspora.',
            'Dezvoltă pachete corporate pentru clienții business care tranzitează Otopeni.',
            'Lansează oferte early-booking pentru a securiza rezervări în perioadele cu cerere volatilă.',
        ];
    }

    protected function defaultRiskLines(): array
    {
        return [
            'Menține monitorizarea costurilor fixe și variabile pentru a evita eroziunea marjei brute.',
            'Piața aglomerată din Otopeni poate determina presiune pe prețuri; diferențiază serviciile adiționale.',
            'Volatilitatea cererii sezoniere poate genera intervale cu utilizare scăzută dacă nu sunt ajustate campaniile.',
            'Dependința de fluxurile din diaspora amplifică riscul în cazul unor restricții de călătorie.',
            'Întârzierile de mentenanță pot reduce disponibilitatea flotei în perioadele de vârf.',
        ];
    }

    protected function defaultActionLines(): array
    {
        return [
            "Ajustează prețurile cu 15% pe segmentul 'Standard Premium' pentru a reflecta benchmark-urile publicate pentru Otopeni.",
            "Redistribuie flota către segmentele 'Economic' și 'Compact' în funcție de prognozele de zboruri din diaspora.",
            'Negociază reduceri suplimentare la combustibil și mentenanță folosind volumele estimate pentru sezonul de vârf.',
            'Lansează oferte promoționale corelate cu prețurile crescute ale biletelor pe rutele UK/Italia/Spania → Otopeni.',
            'Analizează săptămânal tarifele concurenței directe din Otopeni și ajustează pachetele dinamice.',
            'Implementează rapoarte dedicate pentru monitorizarea numărului de zboruri și a gradului de ocupare anticipat.',
        ];
    }

    protected function collectNarrativeLines($value, string $title): array
    {
        if (is_string($value)) {
            return $this->parseNarrativeString($value, $title);
        }

        if (is_array($value)) {
            return collect($value)
                ->flatMap(function ($item) use ($title) {
                    if (! is_string($item)) {
                        return [];
                    }

                    return $this->parseNarrativeString($item, $title);
                })
                ->filter()
                ->values()
                ->all();
        }

        return [];
    }

    protected function parseNarrativeString(string $value, string $title): array
    {
        $segments = preg_split('/\r\n|\r|\n/', trim($value));
        if ($segments === false) {
            return [];
        }

        $lines = [];
        foreach ($segments as $index => $segment) {
            $line = trim($segment);
            if ($line === '') {
                continue;
            }

            if ($index === 0 && $this->lineMatchesTitle($line, $title)) {
                continue;
            }

            $lines[] = $line;
        }

        return $lines;
    }

    protected function lineMatchesTitle(string $line, string $title): bool
    {
        $normalize = static function (string $value): string {
            $trimmed = rtrim($value, ":\t\n\r\0\x0B ");

            if (function_exists('mb_strtolower')) {
                return mb_strtolower($trimmed);
            }

            return strtolower($trimmed);
        };

        return $normalize($line) === $normalize($title);
    }

    protected function enforceLineBoundaries(array $lines, array $fallbackPool, int $minLines, int $maxLines): array
    {
        $primary = collect($lines)
            ->filter(fn ($item) => is_string($item) && trim($item) !== '')
            ->map(fn ($item) => trim($item))
            ->unique()
            ->values()
            ->all();

        $fallbackCandidates = collect($fallbackPool)
            ->filter(fn ($item) => is_string($item) && trim($item) !== '')
            ->map(fn ($item) => trim($item))
            ->unique()
            ->reject(fn ($item) => in_array($item, $primary, true))
            ->values()
            ->all();

        while (count($primary) < $minLines && ! empty($fallbackCandidates)) {
            $primary[] = array_shift($fallbackCandidates);
        }

        if (count($primary) > $maxLines) {
            $primary = array_slice($primary, 0, $maxLines);
        }

        if (count($primary) < $minLines) {
            $allFallback = collect($fallbackPool)
                ->filter(fn ($item) => is_string($item) && trim($item) !== '')
                ->map(fn ($item) => trim($item))
                ->values()
                ->all();

            foreach ($allFallback as $candidate) {
                if (count($primary) >= $minLines) {
                    break;
                }

                if (! in_array($candidate, $primary, true)) {
                    $primary[] = $candidate;
                }
            }
        }

        return $primary;
    }

    protected function mergeRecommendationLists(array $fallback, array $primary): array
    {
        return collect(array_merge($fallback, $primary))
            ->unique()
            ->values()
            ->all();
    }

    protected function forecastKey(array $item): string
    {
        return ($item['month'] ?? 'unknown').'|'.($item['category'] ?? '');
    }

    protected function formatBuyRecommendation(array $car): string
    {
        $name = $this->formatCarName($car);
        $roi = $car['roi'] !== null
            ? $this->formatPercentage($car['roi'], 1, true)
            : 'n/a';
        $utilization = $this->formatPercentage($car['utilization_rate']);
        $cost = $this->formatMoney($car['acquisition_cost']);
        $maxMileage = number_format($this->determineRecommendedMileageCeiling($car), 0, ',', '.');
        $marketplaceLink = $this->buildMarketplaceLink($car);

        return sprintf(
            '%s — ROI %s, utilizare %s, cost achiziție %s, max %s km recomandați, vezi %s',
            $name,
            $roi,
            $utilization,
            $cost,
            $maxMileage,
            $marketplaceLink
        );
    }

    protected function formatSellRecommendation(array $car): string
    {
        $name = $this->formatCarName($car);
        $licensePlate = $this->formatLicensePlate($car['license_plate'] ?? null);
        if ($licensePlate !== '') {
            $name .= ' ('.$licensePlate.')';
        }
        $utilization = $this->formatPercentage($car['utilization_rate']);
        $roiLabel = $car['roi'] !== null
            ? 'ROI '.$this->formatPercentage($car['roi'], 1, true)
            : 'ROI indisponibil';
        $revenue = $this->formatMoney($car['revenue']);
        $expenses = $this->formatMoney($car['expenses']);

        return sprintf('%s — utilizare %s, %s, venit %s, cheltuieli %s', $name, $utilization, $roiLabel, $revenue, $expenses);
    }

    protected function formatCarName(array $car): string
    {
        $make = $car['make'] ?? null;
        $name = trim((string) ($car['name'] ?? ''));
        $year = $car['year'] ?? null;

        $composed = trim(($make ? $make.' ' : '').$name);

        if ($composed === '' || $this->looksLikeCategoryName($composed)) {
            if ($make) {
                $composed = $make;
            } elseif (! empty($car['license_plate'])) {
                $composed = 'Vehicul '.$this->formatLicensePlate($car['license_plate']);
            } else {
                $composed = 'Model necunoscut';
            }
        }

        if ($year) {
            $composed = trim($composed.' '.$year);
        }

        return $composed;
    }

    protected function looksLikeCategoryName(string $value): bool
    {
        $normalized = mb_strtolower(trim(preg_replace('/\s+/', ' ', $value)));

        if ($normalized === '') {
            return false;
        }

        if (preg_match('/^(model|segment|categorie)/', $normalized)) {
            return true;
        }

        $keywords = [
            'economic',
            'standard',
            'premium',
            'business',
            'suv',
            'luxury',
            'electric',
            'van',
            'family',
        ];

        $wordCount = str_word_count($normalized);
        $hasDigits = preg_match('/\d/', $normalized) === 1;

        foreach ($keywords as $keyword) {
            if (! str_contains($normalized, $keyword)) {
                continue;
            }

            if ($wordCount <= 3 && ! $hasDigits) {
                return true;
            }
        }

        return false;
    }

    protected function determineRecommendedMileageCeiling(array $car): int
    {
        $mileage = $car['mileage'] ?? null;

        if (! is_numeric($mileage) || $mileage <= 0) {
            return 120000;
        }

        $buffered = (int) $mileage + 20000;

        return max(60000, min(150000, $buffered));
    }

    protected function buildMarketplaceLink(array $car): string
    {
        $parts = collect([
            $car['make'] ?? null,
            $car['name'] ?? null,
            $car['year'] ?? null,
        ])
            ->filter(fn ($part) => is_string($part) && trim($part) !== '')
            ->map(fn ($part) => trim($part))
            ->values()
            ->all();

        if ($parts === []) {
            $parts[] = 'masina second hand';
        }

        $query = rawurlencode(implode(' ', $parts));

        return sprintf('https://www.autovit.ro/autoturisme?q=%s', $query);
    }

    protected function formatLicensePlate(?string $licensePlate): string
    {
        if (! is_string($licensePlate) || trim($licensePlate) === '') {
            return '';
        }

        return preg_replace('/\s+/', ' ', strtoupper(trim($licensePlate)));
    }

    protected function computeSeasonalityWeight(Collection $entries): float
    {
        if ($entries->isEmpty()) {
            return 1.0;
        }

        $latest = $entries->sortByDesc('month')->first();
        $average = (float) ($entries->avg('reservations') ?? 0.0);

        if ($latest === null || $average <= 0.0) {
            return 1.0;
        }

        $seasonality = (float) ($latest['reservations'] ?? 0.0) / $average;

        return $this->clamp($seasonality, 0.85, 1.25);
    }

    protected function computeYearOverYearGrowth(Collection $entries): float
    {
        if ($entries->count() < 4) {
            return 0.0;
        }

        $sorted = $entries->sortBy('month')->values();
        $firstWindow = (float) ($sorted->take(3)->avg('reservations') ?? 0.0);
        $lastWindow = (float) ($sorted->slice(-3)->avg('reservations') ?? 0.0);

        if ($firstWindow <= 0.0) {
            return 0.0;
        }

        $growth = ($lastWindow - $firstWindow) / $firstWindow;

        return $this->clamp($growth, -0.4, 0.5);
    }

    protected function resolveMarketSignals(string $category): array
    {
        $config = (array) config('services.predictive.market_factors', []);
        $default = $config['default'] ?? [];

        $normalizedCategory = mb_strtolower($category);
        $selected = [];

        foreach ($config as $key => $values) {
            if ($key === 'default') {
                continue;
            }

            if (str_contains($normalizedCategory, mb_strtolower($key))) {
                $selected = $values;
                break;
            }
        }

        $signals = array_merge([
            'flight_price_index' => 1.0,
            'competition_index' => 1.0,
            'economic_index' => 1.0,
            'price_sensitivity_index' => 1.0,
        ], $default, $selected);

        return [
            'flight_price_index' => (float) ($signals['flight_price_index'] ?? 1.0),
            'competition_index' => (float) ($signals['competition_index'] ?? 1.0),
            'economic_index' => (float) ($signals['economic_index'] ?? 1.0),
            'price_sensitivity_index' => (float) ($signals['price_sensitivity_index'] ?? 1.0),
        ];
    }

    protected function calculateMarketMultiplier(array $signals): float
    {
        $flightImpact = ($signals['flight_price_index'] - 1) * 0.35;
        $competitionImpact = (1 - $signals['competition_index']) * 0.30;
        $economicImpact = ($signals['economic_index'] - 1) * 0.25;
        $priceImpact = (1 - $signals['price_sensitivity_index']) * 0.20;

        return $this->clamp(1 + $flightImpact + $competitionImpact + $economicImpact + $priceImpact, 0.75, 1.4);
    }

    protected function calculateSupplyAdjustment(float $utilization, int $carCount): float
    {
        $target = 0.68;

        if ($carCount >= 20) {
            $target += 0.05;
        } elseif ($carCount <= 5) {
            $target -= 0.05;
        }

        $delta = $utilization - $target;

        return $this->clamp(1 + ($delta * 0.8), 0.75, 1.35);
    }

    protected function clamp(float $value, float $min, float $max): float
    {
        return max($min, min($max, $value));
    }

    protected function formatPercentage($value, int $decimals = 1, bool $alreadyPercent = false): string
    {
        if ($value === null) {
            return 'n/a';
        }

        $numeric = $alreadyPercent ? (float) $value : ((float) $value * 100);

        return number_format($numeric, $decimals, ',', '.').' %';
    }

    protected function formatMoney(?float $amount, int $decimals = 0): string
    {
        if ($amount === null) {
            return 'n/a';
        }

        return number_format($amount, $decimals, ',', '.').' €';
    }
}

