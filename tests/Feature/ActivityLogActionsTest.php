<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ActivityLogActionsTest extends TestCase
{
    use RefreshDatabase;

    private function actingAsAdmin(): string
    {
        $user = User::create([
            'first_name' => 'Admin',
            'last_name' => 'Tester',
            'email' => 'admin'.uniqid().'@example.com',
            'username' => 'admin'.uniqid(),
            'password' => Hash::make('secret123'),
        ]);

        return $user->createToken('api')->plainTextToken;
    }

    public function test_actions_endpoint_returns_distinct_sorted_values(): void
    {
        Cache::flush();

        $token = $this->actingAsAdmin();

        ActivityLog::query()->delete();

        ActivityLog::create([
            'action' => ' booking.created ',
            'message' => 'Booking created',
        ]);

        ActivityLog::create([
            'action' => 'booking.cancelled',
            'message' => 'Booking cancelled',
        ]);

        ActivityLog::create([
            'action' => 'Fleet.Imported',
            'message' => 'Fleet import finished',
        ]);

        ActivityLog::create([
            'action' => 'fleet.imported',
            'message' => 'Fleet import duplicate',
        ]);

        ActivityLog::create([
            'action' => 'user.logged_in',
            'message' => 'User logged in',
        ]);

        ActivityLog::create([
            'action' => '   ',
            'message' => 'Empty action should be ignored',
        ]);

        $response = $this->withToken($token)->getJson('/api/activity-logs/actions');

        $response->assertOk();

        $expected = [
            'booking.cancelled',
            'booking.created',
            'Fleet.Imported',
            'user.logged_in',
        ];

        $this->assertSame($expected, $response->json('data'));
        $this->assertSame($expected, Cache::get('activity-logs.actions'));
    }

    public function test_actions_cache_is_invalidated_after_creating_new_log(): void
    {
        Cache::flush();

        $token = $this->actingAsAdmin();

        ActivityLog::query()->delete();

        ActivityLog::create([
            'action' => 'booking.created',
            'message' => 'Booking created',
        ]);

        $this->withToken($token)->getJson('/api/activity-logs/actions');
        $this->assertNotNull(Cache::get('activity-logs.actions'));

        $this->withToken($token)->postJson('/api/activity-logs', [
            'action' => 'account.deleted',
            'message' => 'Account deleted by admin',
        ])->assertCreated();

        $response = $this->withToken($token)->getJson('/api/activity-logs/actions');

        $response->assertOk();

        $this->assertSame([
            'account.deleted',
            'booking.created',
        ], $response->json('data'));
    }
}
