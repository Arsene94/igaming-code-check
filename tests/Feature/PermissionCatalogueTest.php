<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\Fluent\AssertableJson;
use Tests\TestCase;

class PermissionCatalogueTest extends TestCase
{
    use RefreshDatabase;

    public function test_grouped_permissions_endpoint_returns_permissions_grouped_by_category(): void
    {
        $user = User::create([
            'first_name' => 'Admin',
            'last_name' => 'User',
            'email' => 'admin@example.com',
            'username' => 'admin-user',
            'password' => Hash::make('secret123'),
        ]);

        $token = $user->createToken('api')->plainTextToken;

        Permission::create([
            'name' => 'bookings.view',
            'group' => 'bookings',
        ]);

        Permission::create([
            'name' => 'bookings.update',
            'group' => 'bookings',
        ]);

        Permission::create([
            'name' => 'cars.view',
            'group' => 'cars',
        ]);

        Permission::create([
            'name' => 'permissions.view',
            'group' => 'permissions',
        ]);

        $response = $this->withToken($token)->getJson('/api/permissions/grouped');

        $response->assertOk()
            ->assertJson(fn (AssertableJson $json) => $json->has(3)
                ->where('0.group', 'bookings')
                ->where('0.permissions', function ($permissions) {
                    $collection = collect($permissions);
                    $names = $collection->pluck('name')->sort()->values()->all();

                    return $names === ['bookings.update', 'bookings.view']
                        && $collection->every(fn ($permission) => ($permission['group'] ?? null) === 'bookings')
                        && $collection->every(fn ($permission) => is_int($permission['id'] ?? null));
                })
                ->where('1.group', 'cars')
                ->where('1.permissions', function ($permissions) {
                    if (count($permissions) !== 1) {
                        return false;
                    }

                    $permission = $permissions[0];

                    return ($permission['name'] ?? null) === 'cars.view'
                        && ($permission['group'] ?? null) === 'cars'
                        && is_int($permission['id'] ?? null);
                })
                ->where('2.group', 'permissions')
                ->where('2.permissions', function ($permissions) {
                    if (count($permissions) !== 1) {
                        return false;
                    }

                    $permission = $permissions[0];

                    return ($permission['name'] ?? null) === 'permissions.view'
                        && ($permission['group'] ?? null) === 'permissions'
                        && is_int($permission['id'] ?? null);
                })
            );
    }
}
