<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Customer;
use App\Services\BookingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\Fluent\AssertableJson;
use Tests\Feature\Concerns\CreatesBookingTestFixtures;
use Tests\TestCase;

class BookingApiDocumentationTest extends TestCase
{
    use RefreshDatabase;
    use CreatesBookingTestFixtures;

    private function createCustomerToken(?Customer &$customer = null): string
    {
        $customer = Customer::create([
            'name' => 'Client Test',
            'email' => 'client@example.com',
            'phone' => '+40 723 555 111',
            'password' => Hash::make('password123'),
            'status' => 'active',
        ]);

        return $customer->createToken('api')->plainTextToken;
    }

    public function test_bookings_index_and_show_return_created_booking(): void
    {
        $fixtures = $this->createCarWithPricing();
        $serviceIds = array_map(fn ($service) => $service->id, $fixtures['services']);

        /** @var BookingService $service */
        $service = app(BookingService::class);

        $booking = $service->create([
            'car_id' => $fixtures['car']->id,
            'customer_name' => 'Maria Enache',
            'customer_email' => 'maria@example.com',
            'customer_phone' => '+40 723 000 000',
            'rental_start_date' => '2025-03-12 09:00:00',
            'rental_end_date' => '2025-03-16 09:00:00',
            'with_deposit' => true,
            'price_per_day' => 36,
            'total_services' => 0,
            'service_ids' => $serviceIds,
        ]);

        $index = $this->getJson('/api/bookings?limit=5&include=services,car');

        $index->assertOk()
            ->assertJsonPath('data.0.id', $booking->id)
            ->assertJsonPath('data.0.car_name', 'Dacia Jogger Expression')
            ->assertJsonPath('data.0.services.0.id', $fixtures['services'][0]->id)
            ->assertJson(fn (AssertableJson $json) => $json
                ->where('data.0.total_services', fn ($value) => (float) $value === (float) $booking->total_services)
                ->etc()
            );

        $show = $this->getJson("/api/bookings/{$booking->id}?include=services,car");

        $show->assertOk()
            ->assertJson(fn (AssertableJson $json) => $json
                ->where('data.id', $booking->id)
                ->where('data.total', fn ($value) => abs((float) $value - (float) $booking->total) < 0.0001)
                ->where('data.services.0.id', $fixtures['services'][0]->id)
                ->etc()
            );
    }

    public function test_quote_endpoint_returns_calculated_totals(): void
    {
        $fixtures = $this->createCarWithPricing();
        $serviceIds = array_map(fn ($service) => $service->id, $fixtures['services']);

        $payload = [
            'car_id' => $fixtures['car']->id,
            'rental_start_date' => '2025-03-12T09:00:00',
            'rental_end_date' => '2025-03-18T09:00:00',
            'with_deposit' => true,
            'service_ids' => $serviceIds,
            'coupon_type' => 'percentage',
            'coupon_amount' => 10,
        ];

        /** @var BookingService $service */
        $service = app(BookingService::class);
        $expected = $service->calculateQuote2($payload);

        $response = $this->postJson('/api/bookings/quote', $payload);

        $response->assertOk()->assertExactJson($expected);
    }

    public function test_availability_endpoint_detects_conflicts(): void
    {
        $fixtures = $this->createCarWithPricing();
        $serviceIds = array_map(fn ($service) => $service->id, $fixtures['services']);

        /** @var BookingService $service */
        $service = app(BookingService::class);
        $service->create([
            'car_id' => $fixtures['car']->id,
            'customer_name' => 'Overlap Client',
            'customer_email' => 'overlap@example.com',
            'customer_phone' => '+40 700 000 000',
            'rental_start_date' => '2025-05-01 09:00:00',
            'rental_end_date' => '2025-05-05 09:00:00',
            'with_deposit' => true,
            'price_per_day' => 36,
            'service_ids' => $serviceIds,
            'status' => Booking::ST_RESERVED,
        ]);

        $conflict = $this->postJson('/api/bookings/availability/check', [
            'car_id' => $fixtures['car']->id,
            'start_date' => '2025-05-02T09:00:00',
            'end_date' => '2025-05-04T09:00:00',
        ]);

        $conflict->assertOk()->assertExactJson(['available' => false]);

        $free = $this->postJson('/api/bookings/availability/check', [
            'car_id' => $fixtures['car']->id,
            'start_date' => '2025-05-10T09:00:00',
            'end_date' => '2025-05-12T09:00:00',
        ]);

        $free->assertOk()->assertExactJson(['available' => true]);
    }

    public function test_store_endpoint_creates_booking_and_links_customer(): void
    {
        $fixtures = $this->createCarWithPricing();
        $serviceIds = array_map(fn ($service) => $service->id, $fixtures['services']);
        $token = $this->createCustomerToken($customer);

        $payload = [
            'customer_name' => 'Client Test',
            'customer_email' => 'client@example.com',
            'customer_phone' => '+40 723 555 111',
            'car_id' => $fixtures['car']->id,
            'rental_start_date' => '2025-04-01T10:00:00',
            'rental_end_date' => '2025-04-05T10:00:00',
            'price_per_day' => 36,
            'with_deposit' => true,
            'service_ids' => $serviceIds,
            'total_services' => 0,
            'customer_id' => $customer->id,
        ];

        $response = $this->withToken($token)->postJson('/api/bookings', $payload);

        $response->assertCreated()
            ->assertJson(fn (AssertableJson $json) => $json
                ->where('message', 'Booking created')
                ->where('data.customer_id', $customer->id)
                ->etc()
            );

        $bookingId = $response->json('data.id');
        $created = Booking::findOrFail($bookingId);

        $expectedServicesTotal = array_sum(array_map(fn ($service) => (float) $service->price, $fixtures['services']));

        $this->assertEqualsWithDelta(36.0, (float) $created->price_per_day, 0.0001);
        $this->assertEqualsWithDelta($expectedServicesTotal, (float) $created->total_services, 0.0001);
        $this->assertGreaterThan(0.0, (float) $created->total);

        $responseData = $response->json('data');
        $this->assertEqualsWithDelta((float) $created->price_per_day, (float) ($responseData['price_per_day'] ?? 0), 0.0001);
        $this->assertEqualsWithDelta((float) $created->total, (float) ($responseData['total'] ?? 0), 0.0001);
        $this->assertEqualsWithDelta((float) $created->total_services, (float) ($responseData['total_services'] ?? 0), 0.0001);

        $this->assertDatabaseHas('dacars_bookings', [
            'id' => $bookingId,
            'customer_id' => $customer->id,
        ]);
    }

    public function test_customer_can_cancel_and_delete_booking(): void
    {
        $fixtures = $this->createCarWithPricing();
        $serviceIds = array_map(fn ($service) => $service->id, $fixtures['services']);
        $token = $this->createCustomerToken($customer);

        /** @var BookingService $service */
        $service = app(BookingService::class);
        $booking = $service->create([
            'car_id' => $fixtures['car']->id,
            'customer_id' => $customer->id,
            'customer_name' => $customer->name,
            'customer_email' => $customer->email,
            'customer_phone' => $customer->phone,
            'rental_start_date' => '2025-06-01 09:00:00',
            'rental_end_date' => '2025-06-04 09:00:00',
            'with_deposit' => true,
            'price_per_day' => 36,
            'service_ids' => $serviceIds,
        ]);

        $cancel = $this->withToken($token)->patchJson("/api/bookings/{$booking->id}/cancel");

        $cancel->assertOk()
            ->assertJsonPath('message', 'Rezervarea a fost anulata')
            ->assertJsonPath('data.status', Booking::ST_CANCELLED);

        $this->assertDatabaseHas('dacars_bookings', [
            'id' => $booking->id,
            'status' => Booking::ST_CANCELLED,
        ]);

        $delete = $this->withToken($token)->deleteJson("/api/bookings/{$booking->id}");

        $delete->assertOk()->assertExactJson(['deleted' => true]);

        $this->assertDatabaseMissing('dacars_bookings', ['id' => $booking->id]);
    }
}
