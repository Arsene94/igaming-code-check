<?php

namespace App\Http\Middleware;

use App\Models\TrafficSource;
use App\Support\Marketing\AttributionResolver;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;

class TrackReferralSource
{
    public function handle(Request $request, Closure $next)
    {
        $record = $this->captureTrafficSource($request);

        if ($record) {
            AttributionResolver::storeTrackingMetadata($request, $record);
        }

        return $next($request);
    }

    private function captureTrafficSource(Request $request): ?TrafficSource
    {
        if (! Schema::hasTable('dacars_traffic_sources')) {
            return null;
        }

        $detected = $this->detectChannelData($request);

        if ($detected === null) {
            return null;
        }

        [$channelRaw, $nameRaw] = $detected;
        $campaignId = $this->stringValue($request, 'campaign_id');

        $channel = AttributionResolver::normalizeChannel($channelRaw);
        $name = AttributionResolver::normalizeName($nameRaw, $channel);

        if ($channel === null) {
            return null;
        }

        $record = null;

        if ($campaignId) {
            $record = TrafficSource::query()
                ->where('channel', $channel)
                ->where('campaign_id', $campaignId)
                ->first();
        }

        if (! $record) {
            $record = TrafficSource::query()
                ->where('channel', $channel)
                ->where('name', $name)
                ->first();
        }

        if (! $record) {
            $record = TrafficSource::query()
                ->where('channel', $channel)
                ->orderByDesc('updated_at')
                ->first();
        }

        $today = Carbon::today();

        if (! $record) {
            return TrafficSource::query()->create([
                'name' => $name,
                'channel' => $channel,
                'campaign_id' => $campaignId,
                'cost' => 0,
                'leads' => 1,
                'conversions' => 0,
                'start_date' => $today,
                'end_date' => $today,
            ]);
        }

        $updates = [];

        if (! $record->start_date || $record->start_date->gt($today)) {
            $updates['start_date'] = $today;
        }

        if (! $record->end_date || $record->end_date->lt($today)) {
            $updates['end_date'] = $today;
        }

        if (! AttributionResolver::hasTrackedSource($request, $record)) {
            $record->increment('leads');
            $record->refresh();
        } else {
            $record->touch();
        }

        if (! empty($updates)) {
            $record->fill($updates)->save();
            $record->refresh();
        }

        $changes = [];

        if ($campaignId && $record->campaign_id !== $campaignId) {
            $changes['campaign_id'] = $campaignId;
        }

        if ($name && $record->name !== $name) {
            $changes['name'] = $name;
        }

        if (! empty($changes)) {
            $record->forceFill($changes)->save();
            $record->refresh();
        }

        return $record;
    }

    private function detectChannelData(Request $request): ?array
    {
        $utmSource = $this->stringValue($request, 'utm_source');
        $utmCampaign = $this->stringValue($request, 'utm_campaign');
        $referrerDomain = $this->extractReferrerDomain($request);

        if (! $utmSource && ! $referrerDomain) {
            return ['direct', 'Trafic direct'];
        }

        $channel = $utmSource ?: $referrerDomain;
        $name = $utmCampaign ?: ($utmSource ?: $referrerDomain);

        return [$channel, $name];
    }

    private function stringValue(Request $request, string $key): ?string
    {
        $value = $request->query($key, $request->input($key));

        if ($value === null) {
            return null;
        }

        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    private function extractReferrerDomain(Request $request): ?string
    {
        $referrer = $request->headers->get('referer')
            ?? $request->headers->get('referrer')
            ?? $request->headers->get('origin');

        if (! $referrer) {
            return null;
        }

        $parsed = parse_url($referrer, PHP_URL_HOST);

        if (! $parsed) {
            return null;
        }

        return strtolower($parsed);
    }
}
