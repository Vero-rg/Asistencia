<?php

namespace Tests\Feature;

use App\Models\Schedule;
use App\Models\ScheduleDay;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ScheduleManagementTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();

        $this->admin = User::factory()->admin()->create([
            'status' => User::STATUS_ACTIVE,
            'has_system_access' => true,
        ]);

        $this->actingAs($this->admin);
    }

    /**
     * @return array<string, mixed>
     */
    protected function payload(array $overrides = []): array
    {
        $days = [];

        for ($day = 1; $day <= 7; $day++) {
            $isWorkingDay = $day <= 5;

            $days[] = [
                'day_of_week' => $day,
                'is_working_day' => $isWorkingDay,
                'start_time' => $isWorkingDay ? '09:00' : null,
                'end_time' => $isWorkingDay ? '18:00' : null,
                'break_minutes' => $isWorkingDay ? 60 : 0,
            ];
        }

        return array_merge([
            'name' => 'Administrativo',
            'is_active' => true,
            'days' => $days,
        ], $overrides);
    }

    /**
     * @return array<string, mixed>
     */
    protected function islandProps(string $html): array
    {
        preg_match('/data-vue-component="schedules-module"\s+data-props="([^"]*)"/', $html, $matches);

        $this->assertNotEmpty($matches[1] ?? null, 'La página de horarios no expone props para Vue.');

        $props = json_decode(html_entity_decode($matches[1], ENT_QUOTES), associative: true);

        $this->assertIsArray($props);

        return $props;
    }

    public function test_schedules_page_mounts_the_island_with_the_schedule_days(): void
    {
        $this->postJson('/horarios', $this->payload())->assertCreated();

        $props = $this->islandProps($this->get('/horarios')->assertOk()->getContent());

        $this->assertCount(1, $props['schedules']);
        $this->assertCount(7, $props['dayOptions']);

        $schedule = $props['schedules'][0];

        $this->assertSame('Administrativo', $schedule['name']);
        $this->assertSame('Lun – Vie', $schedule['days_summary']);
        $this->assertSame('40 h', $schedule['weekly_hours_label']);
        $this->assertSame(5, $schedule['working_days_count']);
        $this->assertCount(7, $schedule['days']);
        $this->assertSame(route('schedules.store'), $props['storeUrl']);
    }

    public function test_a_schedule_is_created_with_its_weekly_configuration(): void
    {
        $response = $this->postJson('/horarios', $this->payload());

        $response->assertCreated()
            ->assertJsonPath('schedule.name', 'Administrativo')
            ->assertJsonPath('schedule.days_summary', 'Lun – Vie')
            ->assertJsonPath('schedule.weekly_hours_label', '40 h')
            ->assertJsonPath('schedule.working_days_count', 5)
            ->assertJsonPath('schedule.status_label', 'Activo');

        $schedule = Schedule::firstOrFail();

        $this->assertDatabaseCount('schedule_days', 7);
        $this->assertSame('09:00', $schedule->timeRangeStart());
        $this->assertSame('18:00', $schedule->timeRangeEnd());
        $this->assertSame('40 h', $schedule->weeklyHoursLabel());

        $monday = $schedule->days()->where('day_of_week', 1)->firstOrFail();
        $this->assertTrue($monday->is_working_day);
        $this->assertSame(60, $monday->break_minutes);
        $this->assertSame('8 h', $monday->durationLabel());

        $sunday = $schedule->days()->where('day_of_week', 7)->firstOrFail();
        $this->assertFalse($sunday->is_working_day);
        $this->assertNull($sunday->start_time);
    }

    public function test_night_shifts_count_hours_across_midnight(): void
    {
        $days = collect(range(1, 5))->map(fn (int $day) => [
            'day_of_week' => $day,
            'is_working_day' => true,
            'start_time' => '22:00',
            'end_time' => '06:00',
            'break_minutes' => 60,
        ])->all();

        foreach ([6, 7] as $day) {
            $days[] = [
                'day_of_week' => $day,
                'is_working_day' => false,
                'start_time' => null,
                'end_time' => null,
                'break_minutes' => 0,
            ];
        }

        $this->postJson('/horarios', $this->payload(['name' => 'Nocturno', 'days' => $days]))
            ->assertCreated()
            ->assertJsonPath('schedule.weekly_hours_label', '35 h');
    }

    public function test_a_schedule_requires_at_least_one_working_day(): void
    {
        $days = collect($this->payload()['days'])
            ->map(fn (array $day) => [
                ...$day,
                'is_working_day' => false,
                'start_time' => null,
                'end_time' => null,
                'break_minutes' => 0,
            ])
            ->all();

        $this->postJson('/horarios', $this->payload(['days' => $days]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('days');
    }

    public function test_working_days_require_the_entry_and_exit_times(): void
    {
        $days = $this->payload()['days'];
        $days[0]['start_time'] = null;

        $this->postJson('/horarios', $this->payload(['days' => $days]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('days.0.start_time');
    }

    public function test_the_meal_break_must_be_shorter_than_the_shift(): void
    {
        $days = $this->payload()['days'];
        $days[1]['break_minutes'] = 600;

        $this->postJson('/horarios', $this->payload(['days' => $days]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('days.1.break_minutes');
    }

    public function test_the_schedule_name_must_be_unique(): void
    {
        Schedule::create(['name' => 'Matutino', 'start_time' => '08:00', 'end_time' => '16:00']);

        $this->postJson('/horarios', $this->payload(['name' => 'Matutino']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('name');
    }

    public function test_a_schedule_can_be_updated_without_duplicating_its_days(): void
    {
        $this->postJson('/horarios', $this->payload())->assertCreated();

        $schedule = Schedule::firstOrFail();

        $days = $this->payload()['days'];

        foreach ($days as $index => $day) {
            $days[$index]['start_time'] = $day['is_working_day'] ? '08:00' : null;
            $days[$index]['end_time'] = $day['is_working_day'] ? '16:00' : null;
            $days[$index]['break_minutes'] = $day['is_working_day'] ? 30 : 0;
        }

        $this->putJson("/horarios/{$schedule->id}", $this->payload([
            'name' => 'Matutino administrativo',
            'days' => $days,
        ]))
            ->assertOk()
            ->assertJsonPath('schedule.name', 'Matutino administrativo')
            ->assertJsonPath('schedule.weekly_hours_label', '37 h 30 min');

        $this->assertDatabaseCount('schedule_days', 7);
        $this->assertSame('08:00', $schedule->fresh()->timeRangeStart());
        $this->assertSame(
            5,
            $schedule->fresh()->workingDays()
                ->filter(fn (ScheduleDay $day): bool => $day->startLabel() === '08:00')
                ->count(),
        );
    }

    public function test_a_schedule_can_be_deleted_and_assigned_users_are_released(): void
    {
        $this->postJson('/horarios', $this->payload())->assertCreated();

        $schedule = Schedule::firstOrFail();

        $employee = User::factory()->create([
            'schedule_id' => $schedule->id,
            'status' => User::STATUS_ACTIVE,
            'has_system_access' => false,
            'email' => null,
            'password' => null,
        ]);

        $this->deleteJson("/horarios/{$schedule->id}")
            ->assertOk()
            ->assertJsonPath('deleted_id', $schedule->id);

        $this->assertDatabaseMissing('schedules', ['id' => $schedule->id]);
        $this->assertDatabaseMissing('schedule_days', ['schedule_id' => $schedule->id]);
        $this->assertNull($employee->fresh()->schedule_id);
    }
}
