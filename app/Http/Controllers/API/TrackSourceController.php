<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Http\Requests\Tracking\TrackSourceRequest;
use App\Models\TrafficSource;
use App\Support\Marketing\AttributionResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class TrackSourceController extends Controller
{
    public function store(TrackSourceRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $source = $this->sanitizeString($validated['source']);
        $medium = $this->sanitizeNullableString($validated['medium'] ?? null, 100);
        $campaign = $this->sanitizeNullableString($validated['campaign'] ?? null, 191);
        $referrer = $this->sanitizeNullableString($validated['referrer'] ?? null, 2048);
        $sessionId = $this->resolveSessionId($request, $validated['session_id'] ?? null);

        $this->storeSessionIdentifier($request, $sessionId);
        $this->storeAuxiliaryMetadata($request, $sessionId, $medium, $referrer);

        if (! Schema::hasTable('dacars_traffic_sources')) {
            return $this->respondWithCookies([
                'session_id' => $sessionId,
                'status' => 'skipped',
            ]);
        }

        $channel = AttributionResolver::normalizeChannel($source) ?? 'direct';
        $nameSeed = $campaign ?? ($medium ? Str::headline($medium) : null);
        $name = AttributionResolver::normalizeName($nameSeed, $channel);

        $record = $this->findTrafficSource($channel, $campaign, $name);
        $cacheKey = $this->cacheKeyForSession($sessionId);
        $today = Carbon::today();

        if (! $record) {
            $record = TrafficSource::query()->create([
                'name' => $name,
                'channel' => $channel,
                'campaign_id' => $campaign,
                'cost' => 0,
                'leads' => 1,
                'conversions' => 0,
                'start_date' => $today,
                'end_date' => $today,
            ]);
            $record->refresh();
        } else {
            $alreadyTracked = $this->alreadyTracked($request, $record, $cacheKey);

            if (! $alreadyTracked) {
                $record->increment('leads');
            } else {
                $record->touch();
            }

            $record->refresh();
        }

        $this->synchroniseTrackingWindow($record, $today, $campaign);

        $now = Carbon::now();

        if ($cacheKey) {
            Cache::put($cacheKey, $record->getKey(), $now->copy()->addDays(30));
        }

        AttributionResolver::storeTrackingMetadata($request, $record);

        return $this->respondWithCookies([
            'session_id' => $sessionId,
            'status' => 'tracked',
            'synced_at' => $now->toIso8601String(),
        ]);
    }

    private function findTrafficSource(string $channel, ?string $campaign, string $name): ?TrafficSource
    {
        if ($campaign) {
            $record = TrafficSource::query()
                ->where('channel', $channel)
                ->where('campaign_id', $campaign)
                ->first();

            if ($record) {
                return $record;
            }
        }

        return TrafficSource::query()
            ->where('channel', $channel)
            ->where('name', $name)
            ->first();
    }

    private function alreadyTracked(TrackSourceRequest $request, TrafficSource $record, ?string $cacheKey): bool
    {
        if ($cacheKey) {
            $cached = Cache::get($cacheKey);

            if ($cached !== null && (int) $cached === (int) $record->getKey()) {
                return true;
            }
        }

        return AttributionResolver::hasTrackedSource($request, $record);
    }

    private function synchroniseTrackingWindow(TrafficSource $record, Carbon $today, ?string $campaign): void
    {
        $updates = [];

        if (! $record->start_date || $record->start_date->gt($today)) {
            $updates['start_date'] = $today;
        }

        if (! $record->end_date || $record->end_date->lt($today)) {
            $updates['end_date'] = $today;
        }

        if ($campaign && $record->campaign_id !== $campaign) {
            $updates['campaign_id'] = $campaign;
        }

        if (! empty($updates)) {
            $record->fill($updates)->save();
            $record->refresh();
        }
    }

    private function cacheKeyForSession(?string $sessionId): ?string
    {
        if ($sessionId === null || $sessionId === '') {
            return null;
        }

        return 'marketing:session:'.sha1($sessionId);
    }

    private function resolveSessionId(TrackSourceRequest $request, ?string $sessionId): string
    {
        $sessionId = $this->sanitizeNullableString($sessionId, 191)
            ?? AttributionResolver::resolveSessionId($request)
            ?? Str::uuid()->toString();

        return $sessionId;
    }

    private function storeSessionIdentifier(TrackSourceRequest $request, string $sessionId): void
    {
        Cookie::queue(Cookie::make('dacars_tracking', $sessionId, 60 * 24 * 30));

        if (method_exists($request, 'hasSession') && $request->hasSession()) {
            $session = $request->session();

            if ($session) {
                $session->put('dacars_tracking.session_id', $sessionId);
            }
        }
    }

    private function storeAuxiliaryMetadata(TrackSourceRequest $request, string $sessionId, ?string $medium, ?string $referrer): void
    {
        if (method_exists($request, 'hasSession') && $request->hasSession()) {
            $session = $request->session();

            if ($session) {
                $session->put('dacars_marketing.session_id', $sessionId);

                if ($medium) {
                    $session->put('dacars_marketing.medium', $medium);
                }

                if ($referrer) {
                    $session->put('dacars_marketing.referrer', $referrer);
                }
            }
        }

        if ($medium) {
            Cookie::queue(Cookie::make('dacars_medium', $medium, 60 * 24 * 30));
        }

        if ($referrer) {
            Cookie::queue(Cookie::make('dacars_referrer', $referrer, 60 * 24 * 7));
        }
    }

    private function sanitizeString(string $value, int $limit = 100): string
    {
        return Str::limit(trim($value), $limit, '');
    }

    private function sanitizeNullableString(?string $value, int $limit): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim($value);

        if ($value === '') {
            return null;
        }

        return Str::limit($value, $limit, '');
    }

    private function respondWithCookies(array $payload): JsonResponse
    {
        $response = response()->json($payload);

        foreach (Cookie::getQueuedCookies() as $queuedCookie) {
            $response->headers->setCookie($queuedCookie);
        }

        return $response;
    }
}
