<?php

namespace App\Support\Marketing;

use App\Models\TrafficSource;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class AttributionResolver
{
    public static function resolveSessionId(Request $request): ?string
    {
        if (method_exists($request, 'hasSession') && $request->hasSession()) {
            $session = $request->session();
            if ($session && $session->isStarted()) {
                $id = (string) $session->getId();
                if ($id !== '') {
                    return $id;
                }
            }
        }

        foreach (['X-Analytics-Session', 'X-Session-Id', 'X-Client-Session', 'X-Visitor-Id'] as $header) {
            $value = $request->headers->get($header);
            if ($value) {
                $value = trim((string) $value);
                if ($value !== '') {
                    return $value;
                }
            }
        }

        $cookie = $request->cookies->get('dacars_tracking');
        if ($cookie) {
            $cookie = trim((string) $cookie);
            if ($cookie !== '') {
                return $cookie;
            }
        }

        return null;
    }

    public static function latestSource(?string $sessionId, ?string $ipAddress): ?TrafficSource
    {
        $request = request();

        if ($request instanceof Request) {
            return static::forRequest($request);
        }

        return null;
    }

    public static function forRequest(Request $request): ?TrafficSource
    {
        if (! Schema::hasTable('dacars_traffic_sources')) {
            return null;
        }

        $id = static::currentTrackingId($request);
        if ($id) {
            return TrafficSource::query()->find($id);
        }

        $channel = static::normalizeChannel(static::extractStoredValue($request, 'dacars_marketing.channel', 'dacars_source'));

        if ($channel === null) {
            $channel = static::normalizeChannel($request->query('utm_source'));
        }

        $nameSource = static::extractStoredValue($request, 'dacars_marketing.name', 'dacars_source_name');
        if ($nameSource === null) {
            $nameSource = $request->query('utm_campaign');
        }

        $name = static::normalizeName($nameSource, $channel);

        if ($channel && $name) {
            return TrafficSource::query()
                ->where('channel', $channel)
                ->where('name', $name)
                ->orderByDesc('updated_at')
                ->first();
        }

        if ($channel) {
            return TrafficSource::query()
                ->where('channel', $channel)
                ->orderByDesc('updated_at')
                ->first();
        }

        return null;
    }

    public static function storeTrackingMetadata(Request $request, TrafficSource $record): void
    {
        if (method_exists($request, 'hasSession') && $request->hasSession()) {
            $session = $request->session();
            if ($session) {
                $session->put('dacars_marketing.channel', $record->channel);
                $session->put('dacars_marketing.name', $record->name);
                $session->put('dacars_marketing.traffic_source_id', $record->getKey());
                if ($record->campaign_id) {
                    $session->put('dacars_marketing.campaign_id', $record->campaign_id);
                }
            }
        }

        Cookie::queue(Cookie::make('dacars_source', $record->channel, 60 * 24 * 30));
        Cookie::queue(Cookie::make('dacars_source_name', $record->name, 60 * 24 * 30));
        Cookie::queue(Cookie::make('dacars_source_id', (string) $record->getKey(), 60 * 24 * 30));

        if ($record->campaign_id) {
            Cookie::queue(Cookie::make('dacars_campaign_id', (string) $record->campaign_id, 60 * 24 * 30));
        }

        $ttclid = static::extractTrackingClickId($request);

        if ($ttclid) {
            if (isset($session)) {
                $session->put('dacars_marketing.ttclid', $ttclid);
            }

            Cookie::queue(Cookie::make('dacars_ttclid', $ttclid, 60 * 24 * 7));
        }
    }

    public static function registerConversion(?string $source, Request $request): void
    {
        if (! Schema::hasTable('dacars_traffic_sources')) {
            return;
        }

        $record = null;
        $trackingId = static::currentTrackingId($request);

        if ($trackingId) {
            $record = TrafficSource::query()->find($trackingId);
        }

        $channel = static::normalizeChannel($source);

        if (! $record && $channel) {
            $record = TrafficSource::query()
                ->where('channel', $channel)
                ->orderByDesc('updated_at')
                ->first();
        }

        if (! $record) {
            return;
        }

        $today = Carbon::today();

        $record->increment('conversions');
        $record->refresh();

        $updates = [];

        if (! $record->start_date || $record->start_date->gt($today)) {
            $updates['start_date'] = $today;
        }

        if (! $record->end_date || $record->end_date->lt($today)) {
            $updates['end_date'] = $today;
        }

        if (! empty($updates)) {
            $record->fill($updates)->save();
        }
    }

    public static function hasTrackedSource(Request $request, TrafficSource $record): bool
    {
        $id = static::currentTrackingId($request);

        return $id !== null && $id === (int) $record->getKey();
    }

    public static function currentTrackingId(Request $request): ?int
    {
        $id = null;

        if (method_exists($request, 'hasSession') && $request->hasSession()) {
            $session = $request->session();
            if ($session && $session->has('dacars_marketing.traffic_source_id')) {
                $id = static::toInt($session->get('dacars_marketing.traffic_source_id'));
            }
        }

        if ($id === null) {
            $cookieId = $request->cookies->get('dacars_source_id');
            if ($cookieId !== null) {
                $id = static::toInt($cookieId);
            }
        }

        return $id;
    }

    private static function extractTrackingClickId(Request $request): ?string
    {
        $candidates = [
            $request->input('tracking.ttclid'),
            $request->input('tracking.click_id'),
            $request->input('ttclid'),
            $request->query('ttclid'),
        ];

        foreach ($candidates as $candidate) {
            if ($candidate === null) {
                continue;
            }

            $candidate = trim((string) $candidate);

            if ($candidate !== '') {
                return $candidate;
            }
        }

        return null;
    }

    public static function normalizeChannel(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $normalized = trim(mb_strtolower($value));

        if ($normalized === '') {
            return null;
        }

        $normalized = preg_replace('#^https?://#', '', $normalized);
        $normalized = preg_replace('#^www\.#', '', $normalized);
        $normalized = Str::of($normalized)
            ->before('?')
            ->before('/')
            ->toString();

        if (str_contains($normalized, 'facebook')) {
            $normalized = 'facebook';
        } elseif (str_contains($normalized, 'instagram')) {
            $normalized = 'instagram';
        } elseif (str_contains($normalized, 'tiktok')) {
            $normalized = 'tiktok';
        } elseif (str_contains($normalized, 'google')) {
            $normalized = 'google';
        } elseif (str_contains($normalized, 'direct')) {
            $normalized = 'direct';
        } elseif (str_contains($normalized, '.')) {
            $segments = array_values(array_filter(explode('.', $normalized)));

            if (! empty($segments)) {
                $normalized = $segments[count($segments) - 1];
                if (count($segments) >= 2) {
                    $normalized = $segments[count($segments) - 2];
                }
            }
        }

        $normalized = preg_replace('/[^a-z0-9]+/', '-', $normalized);
        $normalized = trim((string) $normalized, '-');

        if ($normalized === '') {
            return null;
        }

        $aliases = [
            'fb' => 'facebook',
            'm' => 'facebook',
            'l' => 'facebook',
            'ig' => 'instagram',
            'insta' => 'instagram',
            'tt' => 'tiktok',
            'direct' => 'direct',
        ];

        if (array_key_exists($normalized, $aliases)) {
            $normalized = $aliases[$normalized];
        }

        return $normalized;
    }

    public static function normalizeName(?string $value, ?string $fallbackChannel = null): string
    {
        $value = trim((string) ($value ?? ''));

        if ($value === '') {
            if ($fallbackChannel) {
                return Str::headline(str_replace('-', ' ', $fallbackChannel));
            }

            return 'General';
        }

        if ($fallbackChannel && static::normalizeChannel($value) === $fallbackChannel) {
            return Str::headline(str_replace('-', ' ', $fallbackChannel));
        }

        return Str::limit($value, 191, '');
    }

    public static function summarizeCustomers(Collection $bookings): Collection
    {
        return $bookings->groupBy(function ($booking) {
            $customerId = $booking->customer_id ?? null;
            if ($customerId) {
                return 'id:'.$customerId;
            }

            $email = trim((string) ($booking->customer_email ?? ''));
            if ($email !== '') {
                return 'email:'.mb_strtolower($email);
            }

            return 'booking:'.$booking->id;
        })->map(function (Collection $group) {
            return [
                'bookings' => $group->count(),
                'revenue' => (float) $group->sum(fn ($booking) => (float) ($booking->total ?? 0)),
            ];
        });
    }

    private static function extractStoredValue(Request $request, string $sessionKey, string $cookieKey): ?string
    {
        if (method_exists($request, 'hasSession') && $request->hasSession()) {
            $session = $request->session();
            if ($session && $session->has($sessionKey)) {
                $value = trim((string) $session->get($sessionKey));
                if ($value !== '') {
                    return $value;
                }
            }
        }

        $cookie = $request->cookies->get($cookieKey);
        if ($cookie !== null) {
            $cookie = trim((string) $cookie);
            if ($cookie !== '') {
                return $cookie;
            }
        }

        return null;
    }

    private static function toInt($value): ?int
    {
        if ($value === null) {
            return null;
        }

        if (is_int($value)) {
            return $value;
        }

        if (is_numeric($value)) {
            return (int) $value;
        }

        return null;
    }
}
