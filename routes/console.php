<?php

use App\Jobs\UpdateCampaignCosts;
use App\Models\Booking;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('bookings:auto-complete', function (): int {
    $threshold = now()->subHours(4);

    $completed = 0;

    Booking::query()
        ->where('status', Booking::ST_RESERVED)
        ->where('rental_end_date', '<=', $threshold)
        ->orderBy('id')
        ->chunkById(100, function ($bookings) use (&$completed): void {
            foreach ($bookings as $booking) {
                $booking->forceFill(['status' => Booking::ST_COMPLETED])->save();
                $completed++;
            }
        });

    $this->components->info(sprintf('Completed %d overdue reservations.', $completed));

    return self::SUCCESS;
})->purpose('Completează automat rezervările depășite pentru a curăța rapoartele.');

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('bookings:auto-complete')
    ->everyFifteenMinutes()
    ->withoutOverlapping()
    ->runInBackground()
    ->name('bookings:auto-complete');

Schedule::job(UpdateCampaignCosts::class, 'default')
    ->dailyAt('02:00')
    ->withoutOverlapping()
    ->name('marketing:update-campaign-costs');
