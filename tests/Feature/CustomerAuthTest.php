<?php

namespace Tests\Feature;

use App\Models\Customer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CustomerAuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_can_register_and_use_token(): void
    {
        $payload = [
            'name'     => 'Client Name',
            'email'    => 'client@example.com',
            'password' => 'secret123',
            'phone'    => '0712345678',
        ];

        $response = $this->postJson('/api/customer/register', $payload);

        $response->assertCreated()
            ->assertJsonStructure([
                'token',
                'customer' => [
                    'id', 'name', 'email', 'phone', 'status',
                    'confirmed_at', 'created_at', 'updated_at',
                ],
            ])
            ->assertJsonPath('customer.email', 'client@example.com');

        $token = $response->json('token');
        $this->assertNotEmpty($token);

        $this->withToken($token)
            ->getJson('/api/customer/me')
            ->assertOk()
            ->assertJsonPath('data.email', 'client@example.com');
    }

    public function test_customer_login_returns_token(): void
    {
        Customer::create([
            'name'     => 'Existing Client',
            'email'    => 'existing@example.com',
            'password' => Hash::make('password999'),
            'status'   => 'published',
        ]);

        $response = $this->postJson('/api/customer/login', [
            'email'    => 'existing@example.com',
            'password' => 'password999',
        ]);

        $response->assertOk()
            ->assertJsonStructure([
                'token',
                'customer' => [
                    'id', 'name', 'email', 'phone', 'status',
                    'confirmed_at', 'created_at', 'updated_at',
                ],
            ])
            ->assertJsonPath('customer.email', 'existing@example.com');
    }

    public function test_customer_logout_revokes_token(): void
    {
        $customer = Customer::create([
            'name'     => 'Logout Client',
            'email'    => 'logout@example.com',
            'password' => Hash::make('logoutpass'),
            'status'   => 'published',
        ]);

        $token = $customer->createToken('customer')->plainTextToken;

        $this->withToken($token)
            ->postJson('/api/customer/logout')
            ->assertOk()
            ->assertJsonPath('message', 'OK');

        $this->assertSame(0, $customer->tokens()->count());
    }

    public function test_customer_verify_marks_record_confirmed(): void
    {
        $customer = Customer::create([
            'name'     => 'Verify Me',
            'email'    => 'verify@example.com',
            'password' => Hash::make('verifypass'),
            'status'   => 'published',
            'email_verify_token' => 'verify-token',
        ]);

        $this->postJson('/api/customer/verify', ['token' => 'verify-token'])
            ->assertOk()
            ->assertJsonPath('message', 'Email verified');

        $customer->refresh();

        $this->assertNull($customer->email_verify_token);
        $this->assertNotNull($customer->confirmed_at);
    }
}
