<?php

namespace App\Http\Controllers\Analytics;

use App\Http\Controllers\Controller;
use App\Services\PredictiveAnalyticsService;

class PredictiveAnalyticsController extends Controller
{
    public function forecast(PredictiveAnalyticsService $service)
    {
        $data = $service->generateForecast();

        return response()->json($data['forecast'] ?? []);
    }

    public function recommendations(PredictiveAnalyticsService $service)
    {
        $data = $service->generateForecast();

        return response()->json($data['recommendations'] ?? []);
    }

    public function context(PredictiveAnalyticsService $service)
    {
        $data = $service->generateStrategicContext();

        return response()->json($data['context'] ?? []);
    }
}

