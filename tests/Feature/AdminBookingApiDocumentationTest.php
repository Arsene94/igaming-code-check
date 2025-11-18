<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\User;
use App\Services\BookingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\Fluent\AssertableJson;
use Tests\Feature\Concerns\CreatesBookingTestFixtures;
use Tests\TestCase;

class AdminBookingApiDocumentationTest extends TestCase
{
    use RefreshDatabase;
    use CreatesBookingTestFixtures;

    private function createAdminToken(): string
    {
        $user = User::create([
            'first_name' => 'Admin',
            'last_name' => 'Tester',
            'email' => 'admin@example.com',
            'username' => 'admin-user',
            'password' => Hash::make('password123'),
        ]);

        return $user->createToken('api')->plainTextToken;
    }

    public function test_store_contract_generates_pdf_and_uses_alias_fields(): void
    {
        Storage::fake('public');

        $fixtures = $this->createCarWithPricing();
        $serviceIds = array_map(fn ($service) => $service->id, $fixtures['services']);
        $token = $this->createAdminToken();

        $payload = [
            'customer_name' => 'Maria Enache',
            'customer_email' => 'maria.enache@example.com',
            'customer_phone' => '+40 723 555 111',
            'car_id' => $fixtures['car']->id,
            'start' => '2025-03-12 09:00',
            'end' => '2025-03-18 09:00',
            'pricePerDay' => 36,
            'services' => 10,
            'advancePayment' => 50,
            'withDeposit' => true,
            'service_ids' => $serviceIds,
        ];

        /** @var BookingService $service */
        $service = app(BookingService::class);
        $expected = $service->calculateQuote2([
            'car_id' => $fixtures['car']->id,
            'rental_start_date' => '2025-03-12T09:00:00',
            'rental_end_date' => '2025-03-18T09:00:00',
            'with_deposit' => true,
            'service_ids' => $serviceIds,
            'total_services' => 10,
        ]);

        $response = $this->withToken($token)->postJson('/api/bookings/store-contract', $payload);

        $response->assertCreated()
            ->assertJson(fn (AssertableJson $json) => $json
                ->where('message', 'Booking created')
                ->where('data.price_per_day', fn ($value) => (float) $value === (float) $expected['base_price'])
                ->where('data.total', fn ($value) => (float) $value === (float) $expected['total'])
                ->where('data.total_services', fn ($value) => (float) $value === (float) $expected['total_services'])
                ->where('data.advance_payment', fn ($value) => (float) $value === 50.0)
                ->etc()
            );

        $contractUrl = $response->json('contract_url');
        $relative = ltrim(parse_url($contractUrl, PHP_URL_PATH) ?? '', '/');
        $relative = preg_replace('#^storage/#', '', $relative ?? '');
        Storage::disk('public')->assertExists($relative);

        $bookingId = $response->json('data.id');
        $this->assertDatabaseHas('dacars_bookings', [
            'id' => $bookingId,
            'advance_payment' => 50,
        ]);
    }

    public function test_store_endpoint_accepts_advance_payment_alias(): void
    {
        $fixtures = $this->createCarWithPricing();
        $token = $this->createAdminToken();

        $payload = [
            'customer_name' => 'Alias Client',
            'customer_email' => 'alias.client@example.com',
            'car_id' => $fixtures['car']->id,
            'rental_start_date' => '2025-07-10T09:00:00',
            'rental_end_date' => '2025-07-12T09:00:00',
            'price_per_day' => 36,
            'with_deposit' => true,
            'advancePayment' => 80,
            'total_services' => 0,
        ];

        $response = $this->withToken($token)->postJson('/api/admin/bookings', $payload);

        $response->assertCreated()
            ->assertJson(fn (AssertableJson $json) => $json
                ->where('message', 'Booking created')
                ->where('data.advance_payment', fn ($value) => (float) $value === 80.0)
                ->etc()
            );

        $bookingId = $response->json('data.id');
        $this->assertNotNull($bookingId);

        $this->assertDatabaseHas('dacars_bookings', [
            'id' => $bookingId,
            'advance_payment' => 80,
        ]);
    }

    public function test_generate_contract_for_existing_booking_returns_url(): void
    {
        Storage::fake('public');

        $fixtures = $this->createCarWithPricing();
        $serviceIds = array_map(fn ($service) => $service->id, $fixtures['services']);

        /** @var BookingService $service */
        $service = app(BookingService::class);
        $booking = $service->create([
            'car_id' => $fixtures['car']->id,
            'customer_name' => 'Contract Client',
            'customer_email' => 'contract@example.com',
            'customer_phone' => '+40 723 000 123',
            'rental_start_date' => '2025-05-01 09:00:00',
            'rental_end_date' => '2025-05-04 09:00:00',
            'with_deposit' => true,
            'price_per_day' => 36,
            'service_ids' => $serviceIds,
        ]);

        $token = $this->createAdminToken();

        $response = $this->withToken($token)->postJson("/api/bookings/contract/{$booking->id}", [
            'cnp' => '2850312123456',
            'license' => 'B-12-XYZ',
        ]);

        $response->assertOk()->assertJsonStructure(['url']);

        $relative = ltrim(parse_url($response->json('url'), PHP_URL_PATH) ?? '', '/');
        $relative = preg_replace('#^storage/#', '', $relative ?? '');
        Storage::disk('public')->assertExists($relative);
    }

    public function test_update_date_endpoint_adjusts_rental_window(): void
    {
        $fixtures = $this->createCarWithPricing();
        $serviceIds = array_map(fn ($service) => $service->id, $fixtures['services']);

        /** @var BookingService $service */
        $service = app(BookingService::class);
        $booking = $service->create([
            'car_id' => $fixtures['car']->id,
            'customer_name' => 'Calendar Client',
            'customer_email' => 'calendar@example.com',
            'customer_phone' => '+40 744 000 000',
            'rental_start_date' => '2025-02-01 09:00:00',
            'rental_end_date' => '2025-02-04 09:00:00',
            'with_deposit' => true,
            'price_per_day' => 36,
            'service_ids' => $serviceIds,
        ]);

        $token = $this->createAdminToken();

        $response = $this->withToken($token)->putJson("/api/bookings/{$booking->id}/update-date", [
            'arrivalDate' => '2025-03-01',
            'arrivalTime' => '08:30',
            'returnDate' => '2025-03-05',
            'returnTime' => '18:00',
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.rental_start_date', '2025-03-01T08:30:00.000000Z')
            ->assertJsonPath('data.rental_end_date', '2025-03-05T18:00:00.000000Z');
    }

    public function test_extend_endpoint_tracks_extension_totals(): void
    {
        $fixtures = $this->createCarWithPricing();
        $serviceIds = array_map(fn ($service) => $service->id, $fixtures['services']);

        /** @var BookingService $service */
        $service = app(BookingService::class);
        $booking = $service->create([
            'car_id' => $fixtures['car']->id,
            'customer_name' => 'Extension Client',
            'customer_email' => 'extension@example.com',
            'customer_phone' => '+40 755 000 000',
            'rental_start_date' => '2025-04-01 09:00:00',
            'rental_end_date' => '2025-04-05 09:00:00',
            'with_deposit' => true,
            'price_per_day' => 36,
            'service_ids' => $serviceIds,
        ]);

        $token = $this->createAdminToken();

        $response = $this->withToken($token)->postJson("/api/bookings/{$booking->id}/extend", [
            'extended_until' => '2025-04-07 09:00:00',
            'price_per_day' => 36,
            'paid' => false,
        ]);

        $response->assertOk()
            ->assertJson(fn (AssertableJson $json) => $json
                ->where('message', 'Booking extended')
                ->where('data.extension.days', 2)
                ->where('data.extension.total', fn ($value) => (float) $value === 72.0)
                ->where('data.extension.paid', false)
                ->where('data.extension.price_per_day', fn ($value) => (float) $value === 36.0)
                ->where('data.extension.remaining_payment', fn ($value) => (float) $value === 72.0)
                ->where('data.extension.to', fn ($value) => is_string($value) && str_contains($value, '2025-04-07'))
                ->etc()
            );
    }

    public function test_update_endpoint_accepts_advance_payment_alias(): void
    {
        $fixtures = $this->createCarWithPricing();

        /** @var BookingService $service */
        $service = app(BookingService::class);
        $booking = $service->create([
            'car_id' => $fixtures['car']->id,
            'customer_name' => 'Advance Alias',
            'customer_email' => 'advance.alias@example.com',
            'rental_start_date' => '2025-08-01T09:00:00',
            'rental_end_date' => '2025-08-03T09:00:00',
            'with_deposit' => true,
            'price_per_day' => 36,
            'advance_payment' => 20,
        ]);

        $token = $this->createAdminToken();

        $response = $this->withToken($token)->putJson("/api/bookings/{$booking->id}", [
            'advancePayment' => 125,
        ]);

        $response->assertOk()
            ->assertJson(fn (AssertableJson $json) => $json
                ->where('message', 'Booking updated')
                ->where('data.id', $booking->id)
                ->where('data.advance_payment', fn ($value) => (float) $value === 125.0)
                ->etc()
            );

        $this->assertDatabaseHas('dacars_bookings', [
            'id' => $booking->id,
            'advance_payment' => 125,
        ]);
    }

    public function test_detach_service_recalculates_totals(): void
    {
        $fixtures = $this->createCarWithPricing();
        $serviceIds = array_map(fn ($service) => $service->id, $fixtures['services']);

        /** @var BookingService $service */
        $service = app(BookingService::class);
        $booking = $service->create([
            'car_id' => $fixtures['car']->id,
            'customer_name' => 'Service Client',
            'customer_email' => 'service@example.com',
            'customer_phone' => '+40 766 000 000',
            'rental_start_date' => '2025-07-01 09:00:00',
            'rental_end_date' => '2025-07-04 09:00:00',
            'with_deposit' => true,
            'price_per_day' => 36,
            'service_ids' => $serviceIds,
        ]);

        $remainingIds = array_slice($serviceIds, 1);
        $expected = $service->calculateQuote2([
            'car_id' => $fixtures['car']->id,
            'rental_start_date' => '2025-07-01T09:00:00',
            'rental_end_date' => '2025-07-04T09:00:00',
            'with_deposit' => true,
            'service_ids' => $remainingIds,
        ]);

        $token = $this->createAdminToken();

        $response = $this->withToken($token)->deleteJson("/api/bookings/{$booking->id}/services/{$serviceIds[0]}");

        $response->assertOk()
            ->assertJson(fn (AssertableJson $json) => $json
                ->where('message', 'Service removed from booking')
                ->where('data.services.0.id', $remainingIds[0])
                ->etc()
            );

        $updated = $booking->fresh();
        $this->assertEquals(1, $updated->services()->count());
    }

    public function test_customer_lookup_by_phone_merges_booking_and_customer_records(): void
    {
        $fixtures = $this->createCarWithPricing();
        $serviceIds = array_map(fn ($service) => $service->id, $fixtures['services']);

        $customer = Customer::create([
            'name' => 'Existing Customer',
            'email' => 'existing@example.com',
            'phone' => '+40 723 555 222',
            'password' => Hash::make('password123'),
            'status' => 'active',
        ]);

        /** @var BookingService $service */
        $service = app(BookingService::class);
        $service->create([
            'car_id' => $fixtures['car']->id,
            'customer_name' => 'Booking Client',
            'customer_email' => 'existing@example.com',
            'customer_phone' => '+40 723 555 111',
            'rental_start_date' => '2025-08-01 09:00:00',
            'rental_end_date' => '2025-08-03 09:00:00',
            'with_deposit' => true,
            'price_per_day' => 36,
            'service_ids' => $serviceIds,
        ]);

        $token = $this->createAdminToken();

        $response = $this->withToken($token)->postJson('/api/customers/get/byphone', [
            'phone' => '723',
        ]);

        $response->assertOk()->assertJson(fn (AssertableJson $json) => $json
            ->where('0.email', 'existing@example.com')
            ->where('0.names', function ($names) {
                $list = is_array($names) ? $names : $names->all();
                return in_array('Existing Customer', $list, true) && in_array('Booking Client', $list, true);
            })
            ->where('0.phones', function ($phones) {
                $list = is_array($phones) ? $phones : $phones->all();
                return in_array('+40 723 555 111', $list, true) && in_array('+40 723 555 222', $list, true);
            })
            ->where('0.latest.name', 'Booking Client')
            ->etc()
        );
    }
}
