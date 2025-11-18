<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Collection;
use Illuminate\Testing\Fluent\AssertableJson;
use Tests\TestCase;

class AdminAuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_register_creates_user_and_token(): void
    {
        $payload = [
            'first_name' => 'Jane',
            'last_name'  => 'Doe',
            'email'      => 'admin@example.com',
            'username'   => 'admin',
            'password'   => 'password123',
        ];

        $response = $this->postJson('/api/auth/register', $payload);

        $response->assertCreated()
            ->assertJsonStructure([
                'token',
                'user' => [
                    'id', 'first_name', 'last_name', 'email', 'username',
                    'super_user', 'manage_supers', 'roles', 'permissions',
                    'last_login', 'created_at', 'updated_at',
                ],
            ])
            ->assertJsonPath('user.email', 'admin@example.com');

        $this->assertDatabaseHas('users', [
            'email' => 'admin@example.com',
            'username' => 'admin',
        ]);

        $token = $response->json('token');
        $this->assertNotEmpty($token);

        $this->withToken($token)
            ->getJson('/api/auth/me')
            ->assertOk()
            ->assertJsonStructure([
                'user' => [
                    'id', 'first_name', 'last_name', 'email', 'username',
                    'super_user', 'manage_supers', 'roles', 'permissions',
                    'last_login', 'created_at', 'updated_at',
                ],
            ])
            ->assertJsonPath('user.email', 'admin@example.com');
    }

    public function test_login_with_email_returns_token_and_updates_last_login(): void
    {
        $user = User::create([
            'first_name' => 'Test',
            'last_name'  => 'User',
            'email'      => 'jane@example.com',
            'username'   => 'jane',
            'password'   => Hash::make('secret123'),
        ]);

        $response = $this->postJson('/api/auth/login', [
            'login'    => 'jane@example.com',
            'password' => 'secret123',
        ]);

        $response->assertOk()
            ->assertJsonStructure([
                'token',
                'user' => [
                    'id', 'first_name', 'last_name', 'email', 'username',
                    'super_user', 'manage_supers', 'roles', 'permissions',
                    'last_login', 'created_at', 'updated_at',
                ],
            ])
            ->assertJsonPath('user.email', 'jane@example.com');

        $this->assertNotNull($user->fresh()->last_login);
    }

    public function test_me_includes_permissions_from_roles(): void
    {
        $user = User::create([
            'first_name' => 'Role',
            'last_name'  => 'Member',
            'email'      => 'role@example.com',
            'username'   => 'role-member',
            'password'   => Hash::make('secret123'),
        ]);

        $permission = Permission::create([
            'name'  => 'users.view',
            'group' => 'users',
        ]);

        $role = Role::create([
            'slug'        => 'operations-manager',
            'name'        => 'Operations Manager',
            'description' => 'Manages users',
            'is_default'  => 0,
            'created_by'  => $user->id,
            'updated_by'  => $user->id,
        ]);

        $role->permissions()->attach($permission->id);
        $user->assignRole($role);

        $token = $user->createToken('api')->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/auth/me')
            ->assertOk()
            ->assertJson(fn (AssertableJson $json) =>
                $json->where('user.email', 'role@example.com')
                    ->where('user.roles.0', 'operations-manager')
                    ->where('user.permissions', function ($permissions) {
                        if ($permissions instanceof Collection) {
                            return $permissions->contains('users.view');
                        }

                        $values = is_array($permissions) ? $permissions : (array) $permissions;

                        return in_array('users.view', $values, true);
                    })
                    ->etc()
            );
    }

    public function test_logout_revokes_current_token(): void
    {
        $user = User::create([
            'first_name' => 'Token',
            'last_name'  => 'Owner',
            'email'      => 'token@example.com',
            'username'   => 'token-owner',
            'password'   => Hash::make('logout123'),
        ]);

        $token = $user->createToken('api')->plainTextToken;

        $this->withToken($token)
            ->postJson('/api/auth/logout')
            ->assertOk()
            ->assertJsonPath('message', 'OK');

        $this->assertSame(0, $user->tokens()->count());
    }
}
