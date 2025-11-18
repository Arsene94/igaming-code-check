<?php

namespace Tests\Feature;

use App\Jobs\DispatchActivityWeeklySummary;
use App\Models\Activity;
use App\Models\Car;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\Fluent\AssertableJson;
use Tests\TestCase;

class ActivityManagementTest extends TestCase
{
    use RefreshDatabase;

    private function actingAsAdmin(): array
    {
        $user = User::create([
            'first_name' => 'Test',
            'last_name' => 'Admin',
            'email' => 'admin'.uniqid().'@example.com',
            'username' => 'admin'.uniqid(),
            'password' => Hash::make('secret123'),
        ]);

        $token = $user->createToken('api')->plainTextToken;

        return [$user, $token];
    }

    private function createCar(array $attributes = []): Car
    {
        return Car::create(array_merge([
            'name' => 'Dacia Logan',
            'license_plate' => 'B-55-LOG',
        ], $attributes));
    }

    public function test_can_create_activity(): void
    {
        [$user, $token] = $this->actingAsAdmin();
        $car = $this->createCar();

        Carbon::setTestNow(Carbon::create(2024, 2, 2, 9, 0, 0, 'Europe/Bucharest'));

        $payload = [
            'car_id' => $car->id,
            'performed_at' => '2024-02-02',
            'type' => 'cleaning',
            'notes' => 'Detaliere completă',
        ];

        $response = $this->withToken($token)->postJson('/api/activities', $payload);

        $response->assertCreated()
            ->assertJson(fn (AssertableJson $json) => $json
                ->where('data.car_id', $car->id)
                ->where('data.amount', Activity::AMOUNT_PER_ACTIVITY)
                ->where('data.type', 'cleaning')
                ->where('data.notes', 'Detaliere completă')
                ->where('data.performed_at', '2024-02-02')
                ->where('data.created_by', $user->id)
                ->where('data.created_by_name', 'Test Admin')
            );

        $this->assertDatabaseHas('dacars_activities', [
            'car_id' => $car->id,
            'performed_at' => '2024-02-02 00:00:00',
            'type' => 'cleaning',
            'amount' => Activity::AMOUNT_PER_ACTIVITY,
            'created_by' => $user->id,
        ]);

        Carbon::setTestNow();
    }

    public function test_daily_limit_is_enforced(): void
    {
        [$user, $token] = $this->actingAsAdmin();
        $car = $this->createCar();

        for ($i = 0; $i < Activity::DAILY_LIMIT_PER_CAR; $i++) {
            Activity::create([
                'car_id' => $car->id,
                'performed_at' => '2024-02-03',
                'type' => 'delivery',
                'created_by' => $user->id,
            ]);
        }

        $response = $this->withToken($token)->postJson('/api/activities', [
            'car_id' => $car->id,
            'performed_at' => '2024-02-03',
            'type' => 'delivery',
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors('performed_at');
    }

    public function test_weekly_summary_returns_expected_data(): void
    {
        [$user, $token] = $this->actingAsAdmin();
        $car = $this->createCar(['license_plate' => 'B-99-AAA']);

        Carbon::setTestNow(Carbon::create(2024, 5, 2, 12));

        Activity::create([
            'car_id' => $car->id,
            'performed_at' => '2024-04-29',
            'type' => 'cleaning',
            'created_by' => $user->id,
        ]);
        Activity::create([
            'car_id' => $car->id,
            'performed_at' => '2024-04-30',
            'type' => 'delivery',
            'created_by' => $user->id,
        ]);
        Activity::create([
            'car_id' => $car->id,
            'performed_at' => '2024-05-02',
            'type' => 'cleaning',
            'created_by' => $user->id,
        ]);
        Activity::create([
            'car_id' => $car->id,
            'performed_at' => '2024-05-04',
            'type' => 'delivery',
        ]);
        Activity::create([
            'car_id' => $car->id,
            'performed_at' => '2024-05-10',
            'type' => 'cleaning',
        ]); // different week

        $summaryResponse = $this->withToken($token)->getJson('/api/activities/weekly-summary?week=2024-W18');

        $summaryResponse->assertOk()
            ->assertJson(fn (AssertableJson $json) => $json
                ->where('data.week', '2024-W18')
                ->where('data.start_date', '2024-04-29')
                ->where('data.end_date', '2024-05-05')
                ->where('data.activities_count', 4)
                ->where('data.total_amount', 4 * Activity::AMOUNT_PER_ACTIVITY)
                ->where('data.breakdown_by_type.cleaning.count', 2)
                ->where('data.breakdown_by_type.delivery.count', 2)
            );

        $listResponse = $this->withToken($token)->getJson('/api/activities?week=2024-W18');

        $listResponse->assertOk();
        $this->assertSame(4, $listResponse->json('meta.total'));

        Carbon::setTestNow();
    }

    public function test_dispatch_weekly_summary_queues_job(): void
    {
        [, $token] = $this->actingAsAdmin();
        Queue::fake();

        $response = $this->withToken($token)->postJson('/api/activities/weekly-summary/dispatch', [
            'channel' => 'email',
            'recipients' => ['manager@example.com'],
            'include_breakdown' => true,
        ]);

        $response->assertStatus(202);
        $jobId = $response->json('data.queued_job_id');
        $this->assertNotNull($jobId);
        $this->assertStringStartsWith('activity-summary-', $jobId);

        Queue::assertPushed(DispatchActivityWeeklySummary::class, function (DispatchActivityWeeklySummary $job) use ($jobId) {
            $reflection = new \ReflectionClass($job);
            $property = $reflection->getProperty('jobId');
            $property->setAccessible(true);

            return $property->getValue($job) === $jobId;
        });

        $cached = Cache::get(DispatchActivityWeeklySummary::cacheKey($jobId));
        $this->assertNotNull($cached);
        $this->assertSame('queued', $cached['status']);
        $this->assertTrue($cached['include_breakdown']);
    }

    public function test_can_mark_week_as_paid(): void
    {
        [$user, $token] = $this->actingAsAdmin();
        $car = $this->createCar();

        Carbon::setTestNow(Carbon::create(2024, 5, 13, 9, 0, 0, 'Europe/Bucharest'));
        CarbonImmutable::setTestNow(CarbonImmutable::create(2024, 5, 13, 9, 0, 0, 'Europe/Bucharest'));

        $first = Activity::create([
            'car_id' => $car->id,
            'performed_at' => '2024-04-29',
            'type' => 'cleaning',
            'created_by' => $user->id,
        ]);
        $second = Activity::create([
            'car_id' => $car->id,
            'performed_at' => '2024-05-05',
            'type' => 'delivery',
            'created_by' => $user->id,
        ]);
        $outside = Activity::create([
            'car_id' => $car->id,
            'performed_at' => '2024-05-06',
            'type' => 'cleaning',
            'created_by' => $user->id,
        ]);

        $response = $this->withToken($token)->postJson('/api/activities/mark-paid', [
            'week' => '2024-W18',
            'car_id' => $car->id,
        ]);

        $response->assertOk()
            ->assertJson(fn (AssertableJson $json) => $json
                ->where('data.mode', 'week')
                ->where('data.marked_count', 2)
                ->where('data.range.week', '2024-W18')
                ->where('data.range.start_date', '2024-04-29')
                ->where('data.range.end_date', '2024-05-05')
                ->where('data.paid_at', '2024-05-13T09:00:00+03:00')
            );

        $this->assertSame('2024-05-13 09:00:00', $first->fresh()->paid_at?->format('Y-m-d H:i:s'));
        $this->assertSame($user->id, $first->fresh()->paid_by);
        $this->assertSame('2024-05-13 09:00:00', $second->fresh()->paid_at?->format('Y-m-d H:i:s'));
        $this->assertSame($user->id, $second->fresh()->paid_by);
        $this->assertNull($outside->fresh()->paid_at);

        Carbon::setTestNow();
        CarbonImmutable::setTestNow();
    }

    public function test_can_mark_activities_until_date_as_paid_without_overwriting_existing_payments(): void
    {
        [$user, $token] = $this->actingAsAdmin();
        $car = $this->createCar();

        Carbon::setTestNow(Carbon::create(2024, 5, 20, 10, 30, 0, 'Europe/Bucharest'));
        CarbonImmutable::setTestNow(CarbonImmutable::create(2024, 5, 20, 10, 30, 0, 'Europe/Bucharest'));

        $alreadyPaid = Activity::create([
            'car_id' => $car->id,
            'performed_at' => '2024-04-20',
            'type' => 'cleaning',
            'paid_at' => '2024-04-25 08:00:00',
            'paid_by' => $user->id,
            'created_by' => $user->id,
        ]);

        $toMark = Activity::create([
            'car_id' => $car->id,
            'performed_at' => '2024-05-10',
            'type' => 'delivery',
            'created_by' => $user->id,
        ]);

        $afterDate = Activity::create([
            'car_id' => $car->id,
            'performed_at' => '2024-05-11',
            'type' => 'cleaning',
            'created_by' => $user->id,
        ]);

        $response = $this->withToken($token)->postJson('/api/activities/mark-paid', [
            'until' => '2024-05-10',
        ]);

        $response->assertOk()
            ->assertJson(fn (AssertableJson $json) => $json
                ->where('data.mode', 'until')
                ->where('data.marked_count', 1)
                ->where('data.range.start_date', null)
                ->where('data.range.end_date', '2024-05-10')
                ->where('data.paid_at', '2024-05-20T10:30:00+03:00')
            );

        $this->assertSame('2024-04-25 08:00:00', $alreadyPaid->fresh()->paid_at?->format('Y-m-d H:i:s'));
        $this->assertSame('2024-05-20 10:30:00', $toMark->fresh()->paid_at?->format('Y-m-d H:i:s'));
        $this->assertSame($user->id, $toMark->fresh()->paid_by);
        $this->assertNull($afterDate->fresh()->paid_at);

        Carbon::setTestNow();
        CarbonImmutable::setTestNow();
    }
}
