<?php

namespace Tests\Feature;

use App\Models\CarCategory;
use App\Models\PriceCalendar;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PriceCalendarManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_update_price_calendar_using_numeric_payload(): void
    {
        $admin = $this->makeAdmin();
        Sanctum::actingAs($admin);

        $category = CarCategory::create([
            'name' => 'SUV Premium',
            'status' => 'published',
            'order' => 1,
            'is_featured' => false,
            'is_default' => false,
        ]);

        $calendar = PriceCalendar::create([
            'category_id' => $category->id,
            'jan' => '0',
            'feb' => '0',
            'mar' => '0',
            'apr' => '0',
            'may' => '0',
            'jun' => '0',
            'jul' => '0',
            'aug' => '0',
            'sep' => '0',
            'oct' => '0',
            'nov' => '0',
            'dec' => '0',
        ]);

        $payload = [
            'category_id' => $category->id,
            'jan' => 20,
            'feb' => 0,
            'mar' => 0,
            'apr' => 0,
            'may' => 10,
            'jun' => 0,
            'jul' => 25,
            'aug' => 30,
            'sep' => -5,
            'oct' => -5,
            'nov' => -10,
            'dec' => 20,
        ];

        $response = $this->putJson("/api/price-calendar/{$calendar->id}", $payload);

        $response
            ->assertOk()
            ->assertJsonPath('category_id', $category->id)
            ->assertJsonPath('jan', '20')
            ->assertJsonPath('may', '10')
            ->assertJsonPath('jul', '25')
            ->assertJsonPath('aug', '30')
            ->assertJsonPath('sep', '-5')
            ->assertJsonPath('oct', '-5')
            ->assertJsonPath('nov', '-10')
            ->assertJsonPath('dec', '20');

        $calendar->refresh();

        $this->assertSame($category->id, $calendar->category_id);
        $this->assertSame('20', $calendar->jan);
        $this->assertSame('0', $calendar->feb);
        $this->assertSame('0', $calendar->mar);
        $this->assertSame('0', $calendar->apr);
        $this->assertSame('10', $calendar->may);
        $this->assertSame('0', $calendar->jun);
        $this->assertSame('25', $calendar->jul);
        $this->assertSame('30', $calendar->aug);
        $this->assertSame('-5', $calendar->sep);
        $this->assertSame('-5', $calendar->oct);
        $this->assertSame('-10', $calendar->nov);
        $this->assertSame('20', $calendar->dec);
    }

    public function test_admin_can_update_price_calendar_with_json_payload(): void
    {
        $admin = $this->makeAdmin();
        Sanctum::actingAs($admin);

        $category = CarCategory::create([
            'name' => 'Mini',
            'status' => 'published',
            'order' => 2,
            'is_featured' => false,
            'is_default' => false,
        ]);

        $calendar = PriceCalendar::create([
            'category_id' => $category->id,
            'jan' => '0',
        ]);

        $jsonPayload = [
            'prices' => [
                'default' => 45,
                '5' => ['price' => 27],
            ],
            'discounts' => [
                '5' => ['value' => 3],
            ],
        ];

        $response = $this->putJson("/api/price-calendar/{$calendar->id}", [
            'jan' => json_encode($jsonPayload),
        ]);

        $normalized = json_encode($jsonPayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $response
            ->assertOk()
            ->assertJsonPath('jan', $normalized);

        $calendar->refresh();

        $this->assertSame($normalized, $calendar->jan);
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
