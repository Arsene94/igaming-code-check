<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Car;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminBookingExtensionTest extends TestCase
{
    use RefreshDatabase;

    private function createCar(): Car
    {
        return Car::create([
            'name' => 'Test Car',
            'status' => 'available',
            'deposit' => 100,
        ]);
    }

    private function createToken(): string
    {
        $user = User::create([
            'first_name' => 'Admin',
            'last_name' => 'User',
            'email' => 'admin@example.com',
            'username' => 'admin',
            'password' => Hash::make('password123'),
        ]);

        return $user->createToken('api')->plainTextToken;
    }

    public function test_admin_can_extend_booking_and_track_outstanding_balance(): void
    {
        $car = $this->createCar();

        $booking = Booking::create([
            'car_id' => $car->id,
            'car_name' => $car->name,
            'customer_name' => 'Test Client',
            'customer_email' => 'client@example.com',
            'customer_phone' => '+40 712 000 000',
            'rental_start_date' => '2025-03-10 09:00:00',
            'rental_end_date' => '2025-03-12 09:00:00',
            'price_per_day' => 50,
            'total' => 150,
            'sub_total' => 150,
            'total_services' => 0,
            'advance_payment' => 20,
            'total_before_wheel_prize' => 150,
            'status' => Booking::ST_RESERVED,
            'with_deposit' => true,
        ]);

        $token = $this->createToken();

        $response = $this->withToken($token)->postJson("/api/bookings/{$booking->id}/extend", [
            'extended_until' => '2025-03-14T09:00:00',
            'price_per_day' => 45,
            'paid' => false,
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('data.extension.total', 90)
            ->assertJsonPath('data.extension.days', 2)
            ->assertJsonPath('data.extension.price_per_day', 45)
            ->assertJsonPath('data.extension.paid', false)
            ->assertJsonPath('data.extension.remaining_payment', 90)
            ->assertJsonPath('data.remaining_balance', 220);

        $payload = $response->json('data');

        $this->assertSame('2025-03-14 09:00:00', Carbon::parse($payload['rental_end_date'])->toDateTimeString());
        $this->assertSame('2025-03-12 09:00:00', Carbon::parse($payload['extension']['from'])->toDateTimeString());
        $this->assertSame('2025-03-14 09:00:00', Carbon::parse($payload['extension']['to'])->toDateTimeString());

        $booking->refresh();
        $this->assertSame('2025-03-14 09:00:00', $booking->rental_end_date->format('Y-m-d H:i:s'));
        $this->assertEquals(90.0, (float) $booking->extension_total);
        $this->assertFalse($booking->extension_paid);
        $this->assertEquals(2, $booking->extension_days);

        $markPaid = $this->withToken($token)->postJson("/api/bookings/{$booking->id}/extend", [
            'extended_until' => '2025-03-14T09:00:00',
            'paid' => true,
        ]);

        $markPaid->assertOk()
            ->assertJsonPath('data.extension.paid', true)
            ->assertJsonPath('data.extension.remaining_payment', 0)
            ->assertJsonPath('data.remaining_balance', 130)
            ->assertJsonPath('data.extension.total', 90);

        $booking->refresh();
        $this->assertTrue($booking->extension_paid);
    }

    public function test_extension_defaults_to_booking_price_when_missing(): void
    {
        $car = $this->createCar();

        $booking = Booking::create([
            'car_id' => $car->id,
            'car_name' => $car->name,
            'customer_name' => 'Another Client',
            'customer_email' => 'another@example.com',
            'customer_phone' => '+40 723 000 001',
            'rental_start_date' => '2025-04-01 08:00:00',
            'rental_end_date' => '2025-04-03 08:00:00',
            'price_per_day' => 55,
            'total' => 110,
            'sub_total' => 110,
            'total_services' => 0,
            'advance_payment' => 50,
            'total_before_wheel_prize' => 110,
            'status' => Booking::ST_RESERVED,
            'with_deposit' => false,
        ]);

        $token = $this->createToken();

        $response = $this->withToken($token)->postJson("/api/bookings/{$booking->id}/extend", [
            'extended_until' => '2025-04-04T08:00:00',
            'paid' => true,
        ]);

        $response->assertOk()
            ->assertJsonPath('data.extension.price_per_day', 55)
            ->assertJsonPath('data.extension.total', 55)
            ->assertJsonPath('data.extension.paid', true)
            ->assertJsonPath('data.extension.remaining_payment', 0)
            ->assertJsonPath('data.remaining_balance', 60);

        $payload = $response->json('data');
        $this->assertSame('2025-04-04 08:00:00', Carbon::parse($payload['extension']['to'])->toDateTimeString());
        $this->assertSame('2025-04-03 08:00:00', Carbon::parse($payload['extension']['from'])->toDateTimeString());

        $booking->refresh();
        $this->assertEquals(55.0, (float) $booking->extension_total);
        $this->assertTrue($booking->extension_paid);
        $this->assertEquals(1, $booking->extension_days);
    }
}
