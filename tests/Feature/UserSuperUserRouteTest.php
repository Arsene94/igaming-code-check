<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class UserSuperUserRouteTest extends TestCase
{
    use RefreshDatabase;

    public function test_super_user_can_promote_another_user(): void
    {
        $super = $this->createUser([
            'email' => 'super@example.com',
            'super_user' => true,
        ]);

        $target = $this->createUser([
            'email' => 'target@example.com',
            'super_user' => false,
        ]);

        Sanctum::actingAs($super);

        $response = $this->postJson('/api/users/' . $target->id . '/super');

        $response->assertStatus(200);
        $this->assertTrue($target->fresh()->super_user);
        $response->assertJsonPath('data.super_user', true);
    }

    public function test_user_with_manage_supers_can_demote_super_user(): void
    {
        $manager = $this->createUser([
            'email' => 'manager@example.com',
            'manage_supers' => true,
            'super_user' => false,
        ]);

        $this->givePermission($manager, 'users.update');

        $target = $this->createUser([
            'email' => 'demote@example.com',
            'super_user' => true,
        ]);

        Sanctum::actingAs($manager);

        $response = $this->deleteJson('/api/users/' . $target->id . '/super');

        $response->assertStatus(200);
        $this->assertFalse($target->fresh()->super_user);
        $response->assertJsonPath('data.super_user', false);
    }

    public function test_user_without_manage_supers_cannot_modify_super_status(): void
    {
        $user = $this->createUser([
            'email' => 'no-manage@example.com',
            'manage_supers' => false,
            'super_user' => false,
        ]);

        $this->givePermission($user, 'users.update');

        $target = $this->createUser([
            'email' => 'should-not-change@example.com',
            'super_user' => false,
        ]);

        Sanctum::actingAs($user);

        $response = $this->postJson('/api/users/' . $target->id . '/super');

        $response->assertStatus(403);
        $this->assertFalse($target->fresh()->super_user);
    }

    protected function createUser(array $attributes = []): User
    {
        return User::create(array_merge([
            'first_name' => 'Test',
            'last_name' => 'User',
            'email' => (string) Str::uuid() . '@example.com',
            'password' => Hash::make('password'),
        ], $attributes));
    }

    protected function givePermission(User $user, string $permission): void
    {
        $permissionModel = Permission::create([
            'name' => $permission,
            'group' => 'users',
        ]);

        $role = Role::create([
            'slug' => Str::uuid()->toString(),
            'name' => 'Role ' . Str::random(5),
            'description' => null,
            'is_default' => 0,
            'created_by' => $user->id,
            'updated_by' => $user->id,
        ]);

        $role->permissions()->sync([$permissionModel->id]);
        $user->roles()->syncWithoutDetaching([$role->id]);
    }
}
