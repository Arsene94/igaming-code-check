<?php

namespace App\Jobs;

use App\Models\TrafficDailyPerformance;
use App\Models\TrafficSource;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;

class UpdateCampaignCosts implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function handle(): void
    {
        $sources = TrafficSource::query()
            ->whereNotNull('campaign_id')
            ->get();

        foreach ($sources as $source) {
            if ($source->channel === 'facebook') {
                $this->updateFromFacebook($source);
            } elseif ($source->channel === 'tiktok') {
                $this->updateFromTikTok($source);
            }
        }
    }

    private function updateFromFacebook(TrafficSource $source): void
    {
        $token = config('services.whatsapp.token');

        if (! $token) {
            return;
        }

        $url = sprintf('https://graph.facebook.com/v20.0/%s/insights', $source->campaign_id);

        $response = Http::get($url, [
            'fields' => 'spend,actions',
            'time_range' => [
                'since' => now()->subDay()->toDateString(),
                'until' => now()->toDateString(),
            ],
            'access_token' => $token,
        ]);

        if (! $response->ok()) {
            return;
        }

        $data = $response->json('data.0');

        if (! is_array($data)) {
            return;
        }

        $spend = (float) ($data['spend'] ?? 0);

        if ($spend <= 0) {
            return;
        }

        $source->forceFill([
            'cost' => (float) $source->cost + $spend,
        ])->save();
    }

    private function updateFromTikTok(TrafficSource $source): void
    {
        $token = config('services.tiktok.access_token');
        $advertiserId = config('services.tiktok.advertiser_id');

        if (! $token || ! $advertiserId || ! $source->campaign_id) {
            return;
        }

        $url = 'https://business-api.tiktok.com/open_api/v1.3/report/integrated/get/';

        $response = Http::withHeaders([
            'Access-Token' => $token,
            'Content-Type' => 'application/json',
        ])->post($url, [
            'advertiser_id' => $advertiserId,
            'report_type' => 'BASIC',
            'data_level' => 'CAMPAIGN',
            'dimensions' => ['campaign_id', 'stat_time_day'],
            'metrics' => ['spend', 'conversions', 'cpa'],
            'filtering' => [[
                'field_name' => 'campaign_id',
                'filter_type' => 'IN',
                'filter_value' => [$source->campaign_id],
            ]],
            'start_date' => now()->subDay()->toDateString(),
            'end_date' => now()->toDateString(),
            'page_size' => 50,
        ]);

        if (! $response->ok()) {
            logger()->warning(
                sprintf('TikTok API error for campaign %s', $source->campaign_id),
                $response->json() ?: ['status' => $response->status()]
            );

            return;
        }

        $rows = $response->json('data.list', []);

        if (! is_array($rows)) {
            return;
        }

        $totalSpendDelta = 0.0;

        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }

            $dimensions = $row['dimensions'] ?? [];
            $metrics = $row['metrics'] ?? [];
            $date = $dimensions['stat_time_day'] ?? null;

            if (! $date) {
                continue;
            }

            $spend = (float) ($metrics['spend'] ?? 0);
            $reportedConversions = (int) round((float) ($metrics['conversions'] ?? 0));
            $cpl = $reportedConversions > 0
                ? round($spend / max(1, $reportedConversions), 2)
                : 0.0;

            $existing = TrafficDailyPerformance::query()
                ->where('traffic_source_id', $source->getKey())
                ->whereDate('date', $date)
                ->first();

            $previousSpend = $existing?->spend ?? 0.0;

            $payload = [
                'spend' => $spend,
                'conversions' => $reportedConversions,
                'cpl' => $cpl,
                'metadata' => [
                    'metrics' => $metrics,
                    'dimensions' => $dimensions,
                ],
            ];

            if ($existing) {
                $existing->fill($payload)->save();
            } else {
                TrafficDailyPerformance::query()->create(array_merge($payload, [
                    'traffic_source_id' => $source->getKey(),
                    'date' => $date,
                ]));
            }

            $totalSpendDelta += $spend - $previousSpend;
        }

        if ($totalSpendDelta !== 0.0) {
            $newCost = max(0, (float) $source->cost + $totalSpendDelta);

            $source->forceFill([
                'cost' => round($newCost, 2),
            ])->save();
        }
    }
}
