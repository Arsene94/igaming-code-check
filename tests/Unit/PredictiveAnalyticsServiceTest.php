<?php

namespace Tests\Unit;

use App\Services\PredictiveAnalyticsService;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Tests\TestCase;

class PredictiveAnalyticsServiceTest extends TestCase
{
    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_sanitize_recommendation_list_filters_category_names(): void
    {
        $service = $this->service();

        $result = $service->exposeSanitizeRecommendationList([
            'Economic Plus',
            'Ford Focus 2021 — ROI 12 %',
        ], true);

        $this->assertSame([
            'Ford Focus 2021 — ROI 12 %',
        ], $result);
    }

    public function test_merge_forecasts_blends_ai_with_local_results(): void
    {
        $service = $this->service();

        $merged = $service->exposeMergeForecasts([
            [
                'month' => '2025-10',
                'category' => 'SUV',
                'predicted_demand' => 120,
                'confidence' => 0.88,
            ],
        ], [
            [
                'month' => '2025-10',
                'category' => 'SUV',
                'predicted_demand' => 100,
                'confidence' => 0.92,
                'drivers' => ['fleet_size' => 5],
            ],
        ]);

        $this->assertCount(1, $merged);
        $this->assertSame(107, $merged[0]['predicted_demand']);
        $this->assertSame(0.92, $merged[0]['confidence']);
        $this->assertSame(['fleet_size' => 5], $merged[0]['drivers']);
    }

    public function test_build_local_forecast_reflects_market_drivers(): void
    {
        Carbon::setTestNow(Carbon::create(2025, 9, 10));

        $service = $this->service();

        $history = new Collection([
            ['month' => '2025-06', 'category' => 'Economic', 'reservations' => 40],
            ['month' => '2025-07', 'category' => 'Economic', 'reservations' => 42],
            ['month' => '2025-08', 'category' => 'Economic', 'reservations' => 48],
            ['month' => '2025-09', 'category' => 'Economic', 'reservations' => 50],
        ]);

        $carMetrics = new Collection([
            [
                'category' => 'Economic',
                'utilization_rate' => 0.72,
                'roi' => 18.5,
            ],
            [
                'category' => 'Economic',
                'utilization_rate' => 0.7,
                'roi' => 16.1,
            ],
        ]);

        $forecast = $service->exposeBuildLocalForecast($history, $carMetrics);

        $this->assertCount(1, $forecast);
        $this->assertSame('2025-10', $forecast[0]['month']);
        $this->assertSame('Economic', $forecast[0]['category']);
        $this->assertGreaterThanOrEqual(55, $forecast[0]['predicted_demand']);
        $this->assertSame(0.98, $forecast[0]['confidence']);
        $this->assertSame(2, $forecast[0]['drivers']['fleet_size']);
        $this->assertGreaterThan(1, $forecast[0]['drivers']['market_multiplier']);
    }

    public function test_sell_analysis_pool_contains_all_cars(): void
    {
        $service = $this->service();

        $carMetrics = new Collection([
            [
                'car_id' => 1,
                'make' => 'Dacia',
                'name' => 'Logan',
                'year' => 2020,
                'category' => 'Economic',
                'license_plate' => 'B 12 DAC',
                'mileage' => 80000,
                'reservations' => 42,
                'rental_days' => 120,
                'utilization_rate' => 0.35,
                'roi' => 8.2,
                'revenue' => 5200,
                'expenses' => 1800,
                'acquisition_cost' => 9500,
            ],
            [
                'car_id' => 2,
                'make' => 'Ford',
                'name' => 'Focus',
                'year' => 2018,
                'category' => 'Compact',
                'license_plate' => 'IF 34 FCS',
                'mileage' => 120000,
                'reservations' => 18,
                'rental_days' => 60,
                'utilization_rate' => 0.12,
                'roi' => -2.5,
                'revenue' => 2100,
                'expenses' => 900,
                'acquisition_cost' => 11000,
            ],
        ]);

        $recommendations = $service->exposeBuildCarLevelRecommendations($carMetrics);

        $this->assertSame(['buy', 'sell'], array_keys($recommendations));

        $pool = $service->exposeSellAnalysisPool();

        $this->assertCount(2, $pool);
        $this->assertSame('B 12 DAC', $pool[0]['license_plate']);
        $this->assertSame('IF 34 FCS', $pool[1]['license_plate']);
    }

    private function service(): PredictiveAnalyticsServiceForTest
    {
        return new PredictiveAnalyticsServiceForTest();
    }
}

class PredictiveAnalyticsServiceForTest extends PredictiveAnalyticsService
{
    public function exposeSanitizeRecommendationList($items, bool $remove = false): array
    {
        return $this->sanitizeRecommendationList($items, $remove);
    }

    public function exposeMergeForecasts(array $primary, array $fallback): array
    {
        return $this->mergeForecasts($primary, $fallback);
    }

    public function exposeBuildLocalForecast(Collection $history, Collection $carMetrics): array
    {
        return $this->buildLocalForecast($history, $carMetrics);
    }

    public function exposeBuildCarLevelRecommendations(Collection $carMetrics): array
    {
        return $this->buildCarLevelRecommendations($carMetrics);
    }

    public function exposeSellAnalysisPool(): array
    {
        return $this->sellAnalysisPool;
    }
}
