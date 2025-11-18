<?php

namespace Tests\Feature;

use App\Models\DynamicPrice;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminDynamicPriceManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_create_dynamic_price_with_percentage_ranges(): void
    {
        $admin = $this->makeAdmin();
        Sanctum::actingAs($admin);

        $startFrom = now()->addDays(3)->toDateString();
        $endTo = now()->addDays(10)->toDateString();

        $payload = [
            'start_from' => $startFrom,
            'end_to' => $endTo,
            'enabled' => true,
            'percentages' => [
                [
                    'percentage_start' => 0,
                    'percentage_end' => 3,
                    'percentage_amount' => 7.5,
                ],
                [
                    'percentage_start' => 4,
                    'percentage_end' => null,
                    'percentage_amount' => 12.25,
                ],
            ],
        ];

        $response = $this->postJson('/api/dynamic-prices', $payload);

        $response
            ->assertCreated()
            ->assertJsonPath('data.start_from', $startFrom)
            ->assertJsonPath('data.end_to', $endTo)
            ->assertJsonPath('data.enabled', true)
            ->assertJsonCount(2, 'data.percentages');

        $period = DynamicPrice::with('percentages')->first();

        $this->assertNotNull($period);
        $this->assertSame($admin->id, $period->author_id);
        $this->assertTrue((bool) $period->enabled);
        $this->assertTrue($period->start_from->isSameDay($startFrom));
        $this->assertTrue($period->end_to->isSameDay($endTo));
        $this->assertCount(2, $period->percentages);

        $first = $period->percentages->first();
        $this->assertSame(0, $first->percentage_start);
        $this->assertSame(3, $first->percentage_end);
        $this->assertEquals(7.5, $first->percentage_amount);

        $second = $period->percentages->last();
        $this->assertSame(4, $second->percentage_start);
        $this->assertNull($second->percentage_end);
        $this->assertEquals(12.25, $second->percentage_amount);
    }

    public function test_admin_can_update_dynamic_price_and_replace_percentages(): void
    {
        $author = $this->makeAdmin(['first_name' => 'Initial']);
        $period = DynamicPrice::create([
            'start_from' => now()->subDays(5)->toDateString(),
            'end_to' => now()->addDays(2)->toDateString(),
            'enabled' => false,
            'author_id' => $author->id,
        ]);
        $period->percentages()->create([
            'percentage_start' => 0,
            'percentage_end' => 2,
            'percentage_amount' => 5,
        ]);

        $editor = $this->makeAdmin(['first_name' => 'Editor']);
        Sanctum::actingAs($editor);

        $newStart = now()->addDay()->toDateString();
        $newEnd = now()->addDays(14)->toDateString();

        $payload = [
            'start_from' => $newStart,
            'end_to' => $newEnd,
            'enabled' => true,
            'percentages' => [
                [
                    'percentage_start' => 0,
                    'percentage_end' => 5,
                    'percentage_amount' => 10,
                ],
                [
                    'percentage_start' => 6,
                    'percentage_end' => 10,
                    'percentage_amount' => 15,
                ],
            ],
        ];

        $response = $this->putJson("/api/dynamic-prices/{$period->id}", $payload);

        $response
            ->assertOk()
            ->assertJsonPath('data.start_from', $newStart)
            ->assertJsonPath('data.end_to', $newEnd)
            ->assertJsonPath('data.enabled', true)
            ->assertJsonCount(2, 'data.percentages');

        $period->refresh();
        $period->load('percentages');

        $this->assertSame($editor->id, $period->author_id, 'Author should switch to the editing admin.');
        $this->assertTrue((bool) $period->enabled);
        $this->assertTrue($period->start_from->isSameDay($newStart));
        $this->assertTrue($period->end_to->isSameDay($newEnd));
        $this->assertCount(2, $period->percentages);

        $ranges = $period->percentages->map(fn ($p) => [
            'start' => $p->percentage_start,
            'end' => $p->percentage_end,
            'amount' => (float) $p->percentage_amount,
        ])->all();

        $this->assertSame([
            ['start' => 0, 'end' => 5, 'amount' => 10.0],
            ['start' => 6, 'end' => 10, 'amount' => 15.0],
        ], $ranges);
    }

    private function makeAdmin(array $overrides = []): User
    {
        return User::create(array_merge([
            'first_name' => 'Test',
            'last_name' => 'Admin',
            'email' => Str::lower(Str::uuid().'@example.com'),
            'username' => 'admin_'.Str::random(6),
            'password' => Hash::make('secret123'),
            'super_user' => true,
        ], $overrides));
    }
}
