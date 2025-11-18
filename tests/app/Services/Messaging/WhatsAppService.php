<?php

namespace App\Services\Messaging;

use App\Models\Booking;
use App\Services\Pricing\CarPriceService;
use Carbon\Carbon;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class WhatsAppService
{
    public function sendBookingRequestNotification(Booking $booking): void
    {
        if (! config('services.whatsapp.enabled')) {
            return;
        }

        $token = (string) config('services.whatsapp.token');
        $businessAccountId = (string) config('services.whatsapp.business_account_id');
        $phoneNumberId = (string) config('services.whatsapp.phone_number_id');
//        $recipient = (string) config('services.whatsapp.recipient');
        $recipients = ['40723817551', '40767350695', '40758244114', '40720694782'];
        if ($token === '' || $businessAccountId === '' || $phoneNumberId === '') {
            Log::warning('WhatsApp notification skipped due to missing configuration.', [
                'token' => $token !== '',
                'business_account_id' => $businessAccountId !== '',
                'phone_number_id' => $phoneNumberId !== '',
//                'recipient' => $recipient !== '',
            ]);

            return;
        }

        $booking->loadMissing(['car', 'services']);



        $endpoint = sprintf(
            'https://graph.facebook.com/%s/%s/messages',
            config('services.whatsapp.api_version', 'v21.0'),
            $phoneNumberId
        );

        try {
            foreach ($recipients as $recipient) {
                $payload = $this->buildPayload($booking, $recipient);
                $response = Http::withToken($token)
                    ->acceptJson()
                    ->post($endpoint, $payload);
                if ($response->failed()) {
                    Log::warning('WhatsApp notification failed to send.', [
                        'booking_id' => $booking->id,
                        'status' => $response->status(),
                        'body' => $response->json() ?? $response->body(),
                    ]);
                }
            }

        } catch (Throwable $exception) {
            Log::error('WhatsApp notification encountered an exception.', [
                'booking_id' => $booking->id,
                'message' => $exception->getMessage(),
            ]);
        }
    }

    protected function buildPayload(Booking $booking, string $recipient): array
    {
        $parameters = $this->bookingParameters($booking);

        return [
            'messaging_product' => 'whatsapp',
            'to' => $recipient,
            'type' => 'template',
            'template' => [
                'name' => config('services.whatsapp.template', 'geo_booked_car'),
                'language' => [
                    'code' => config('services.whatsapp.language_code', 'ro'),
                ],
                'components' => [
                    [
                        'type' => 'body',
                        'parameters' => $parameters,
                    ],
                ],
            ],
        ];
    }

    protected function bookingParameters(Booking $booking): array
    {
        $currency = strtoupper($booking->currency_id ?: 'EUR');
        $start = $booking->rental_start_date ? Carbon::parse($booking->rental_start_date) : null;
        $end = $booking->rental_end_date ? Carbon::parse($booking->rental_end_date) : null;
        $dateRange = $start && $end
            ? sprintf('%s - %s', $start->format('d-m-Y H:i'), $end->format('d-m-Y H:i'))
            : '';

        $services = $booking->services instanceof Collection
            ? $booking->services
            : collect($booking->services);

        $serviceNames = $services
            ->filter()
            ->map(function ($service) {
                if (is_object($service) && isset($service->name)) {
                    return trim((string) $service->name);
                }

                return trim((string) Arr::get((array) $service, 'name', ''));
            })
            ->filter()
            ->values();

        $servicesText = $serviceNames->isNotEmpty()
            ? $serviceNames->join(', ')
            : 'Fara';

        $guarantee = ($booking->deposit_waived ?? false)
            ? 'Fara garantie'
            : ($booking->with_deposit ? 'Cu garantie' : 'Fara garantie');

        $pricePerDay = $this->formatMoney((float) ($booking->price_per_day ?? 0), $currency);
        $total = $this->formatMoney((float) ($booking->total ?? 0), $currency);
        $priceService = app(CarPriceService::class);
        $days = max(1, (int) $priceService->rentalDays($booking->rental_start_date, $booking->rental_end_date));

        return [
            $this->textParameter($booking->customer_name ?? ''),
            $this->textParameter($booking->customer_phone ?? ''),
            $this->textParameter($dateRange),
            $this->textParameter($booking->car?->license_plate ?? ''),
            $this->textParameter($guarantee),
            $this->textParameter($pricePerDay),
            $this->textParameter((string) $days),
            $this->textParameter($total),
            $this->textParameter($servicesText),
        ];
    }

    protected function formatMoney(float $amount, string $currency): string
    {
        $label = $currency === 'EUR' ? 'EURO' : $currency;

        return number_format($amount, 2, '.', ' ').' '.$label;
    }

    protected function textParameter(string $value): array
    {
        return [
            'type' => 'text',
            'text' => $value,
        ];
    }
}



