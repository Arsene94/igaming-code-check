<?php

namespace Tests\Unit\Services;

use App\Models\Booking;
use App\Models\Car;
use App\Models\Service as ExtraService;
use App\Services\Messaging\WhatsAppService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WhatsAppServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_sends_booking_request_notification(): void
    {
        config()->set('services.whatsapp', [
            'enabled' => false,
            'token' => 'test-token',
            'business_account_id' => '987654321',
            'phone_number_id' => '123',
            'recipient' => '40723817551',
            'template' => 'geo_booked_car',
            'language_code' => 'ro',
            'api_version' => 'v21.0',
        ]);

        $car = Car::create([
            'name' => 'Test Car',
            'status' => 'available',
            'license_plate' => 'B-99-XYZ',
        ]);

        $booking = Booking::withoutEvents(function () use ($car) {
            return Booking::create([
                'customer_name' => 'John Doe',
                'customer_phone' => '0712345678',
                'car_id' => $car->id,
                'car_name' => 'Test Car',
                'rental_start_date' => '2025-01-01 10:00:00',
                'rental_end_date' => '2025-01-03 10:00:00',
                'price_per_day' => 100,
                'total' => 200,
                'sub_total' => 200,
                'with_deposit' => true,
                'currency_id' => 'EUR',
                'status' => Booking::ST_PENDING,
            ]);
        });

        $service = ExtraService::create([
            'name' => 'Scaun copil',
            'status' => 'published',
        ]);

        $booking->services()->attach($service->id);

        Http::fake();

        config()->set('services.whatsapp.enabled', true);

        /** @var WhatsAppService $serviceInstance */
        $serviceInstance = app(WhatsAppService::class);
        $serviceInstance->sendBookingRequestNotification($booking->fresh());

        Http::assertSentCount(1);

        Http::assertSent(function ($request) {
            $data = $request->data();

            return $request->url() === 'https://graph.facebook.com/v21.0/123/messages'
                && $data['messaging_product'] === 'whatsapp'
                && $data['to'] === '40723817551'
                && $data['template']['name'] === 'geo_booked_car'
                && $data['template']['language']['code'] === 'ro'
                && $data['template']['components'][0]['parameters'] === [
                    ['type' => 'text', 'text' => 'John Doe'],
                    ['type' => 'text', 'text' => '0712345678'],
                    ['type' => 'text', 'text' => '01-01-2025 10:00 - 03-01-2025 10:00'],
                    ['type' => 'text', 'text' => 'B-99-XYZ'],
                    ['type' => 'text', 'text' => 'Cu garantie'],
                    ['type' => 'text', 'text' => '100.00 EURO'],
                    ['type' => 'text', 'text' => '2'],
                    ['type' => 'text', 'text' => '200.00 EURO'],
                    ['type' => 'text', 'text' => 'Scaun copil'],
                ];
        });
    }
}
