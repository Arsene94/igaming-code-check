<?php

use Carbon\Carbon;

if (! function_exists('parseDateTimeFlexible')) {
    function parseDateTimeFlexible(?string $value, ?string $tz = null): ?Carbon
    {
        if (!$value) return null;

        $tz = $tz ?: config('app.timezone', 'UTC');
        $decoded = urldecode(trim($value));
        $normalized = strtr($decoded, [
            '*' => ':', // pt. cazuri cu %2A
            'T' => ' ', // ISO "T"
        ]);

        foreach (['Y-m-d H:i','Y-m-d H:i:s','d-m-Y H:i','d.m.Y H:i','Y-m-d\TH:i','Y-m-d\TH:i:sP'] as $fmt) {
            try { return Carbon::createFromFormat($fmt, $normalized, $tz); } catch (\Throwable $e) {}
        }
        try { return Carbon::parse($normalized, $tz); } catch (\Throwable $e) { return null; }
    }
}

if (! function_exists('days_inclusive')) {
    function days_inclusive($start = null, $end = null, ?string $tz = null): int
    {
        $s = parseDateTimeFlexible($start, $tz);
        $e = parseDateTimeFlexible($end,   $tz);

        if (!$s || !$e) return 0;

        if ($e->lt($s)) {
            return 1;
        }

        $startDay = $s->copy()->startOfDay();
        $endDay = $e->copy()->startOfDay();

        return $startDay->diffInDays($endDay) + 1;
    }
}

if (! function_exists('date_range_inclusive')) {
    function date_range_inclusive($start, $end, ?string $tz = null): array
    {
        if (! $start || ! $end) return [];

        $tz   = $tz ?: config('app.timezone', 'UTC');
        $from = Carbon::parse($start, $tz)->startOfDay();
        $to   = Carbon::parse($end, $tz)->startOfDay();

        if ($to->lt($from)) return [];

        $dates = [];
        for ($d = $from->copy(); $d->lte($to); $d->addDay()) {
            $dates[] = $d->format('Y-m-d');
        }
        return $dates;
    }
}
