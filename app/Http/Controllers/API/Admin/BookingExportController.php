<?php

namespace App\Http\Controllers\API\Admin;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BookingExportController extends Controller
{
    /**
     * Export reserved and completed bookings as a CSV download.
     */
    public function __invoke(): StreamedResponse
    {
        $filename = 'bookings-' . now()->format('Ymd_His') . '.csv';

        $headers = [
            'Content-Type' => 'text/csv',
        ];

        return response()->streamDownload(function () {
            $handle = fopen('php://output', 'w');

            fputcsv($handle, ['name', 'phone', 'email']);

            Booking::query()
                ->select(['id', 'customer_name', 'customer_phone', 'customer_email'])
                ->whereIn('status', [Booking::ST_RESERVED, Booking::ST_COMPLETED])
                ->orderBy('id')
                ->chunkById(500, function ($bookings) use ($handle) {
                    foreach ($bookings as $booking) {
                        fputcsv($handle, [
                            (string) ($booking->customer_name ?? ''),
                            (string) ($booking->customer_phone ?? ''),
                            (string) ($booking->customer_email ?? ''),
                        ]);
                    }
                });

            fclose($handle);
        }, $filename, $headers);
    }
}
