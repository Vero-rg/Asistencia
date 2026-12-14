<?php

namespace Tests\Feature;

use App\Models\AttendanceRecord;
use App\Models\Schedule;
use App\Models\User;
use Database\Seeders\ScheduleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class AttendanceClockTest extends TestCase
{
    use RefreshDatabase;

    protected User $employee;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(ScheduleSeeder::class);

        $schedule = Schedule::where('name', 'Matutino')->firstOrFail();

        $this->employee = User::factory()->create([
            'name' => 'Brenda Salas',
            'schedule_id' => $schedule->id,
            'status' => User::STATUS_ACTIVE,
            'has_system_access' => true,
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_the_clock_starts_with_the_check_in_action(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-04 08:00:00'));

        $this->actingAs($this->employee)
            ->getJson(route('attendance.clock.show'))
            ->assertOk()
            ->assertJsonPath('next_action', 'check_in')
            ->assertJsonPath('actions.0.value', 'check_in')
            ->assertJsonPath('record.check_in', null);
    }

    public function test_a_check_in_inside_the_tolerance_is_registered_as_present(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-04 08:05:00'));

        $this->actingAs($this->employee)
            ->postJson(route('attendance.clock.store'), ['event' => 'check_in'])
            ->assertOk()
            ->assertJsonPath('record.check_in', '08:05')
            ->assertJsonPath('record.status', AttendanceRecord::STATUS_PRESENT)
            ->assertJsonPath('next_action', 'meal_out');

        $this->assertDatabaseHas('attendance_records', [
            'user_id' => $this->employee->id,
            'date' => '2026-12-04',
            'check_in' => '08:05:00',
            'status' => AttendanceRecord::STATUS_PRESENT,
        ]);
    }

    public function test_a_late_check_in_is_flagged_after_the_tolerance(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-04 08:25:00'));

        $this->actingAs($this->employee)
            ->postJson(route('attendance.clock.store'), ['event' => 'check_in'])
            ->assertOk()
            ->assertJsonPath('record.status', AttendanceRecord::STATUS_LATE);
    }

    public function test_a_check_in_cannot_be_registered_twice(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-04 08:00:00'));

        $this->actingAs($this->employee);

        $this->postJson(route('attendance.clock.store'), ['event' => 'check_in'])->assertOk();

        $this->postJson(route('attendance.clock.store'), ['event' => 'check_in'])
            ->assertStatus(422)
            ->assertJsonPath('message', 'Ya registraste tu entrada de hoy.');

        $this->assertSame(1, AttendanceRecord::count());
    }

    public function test_a_meal_break_cannot_be_registered_before_the_check_in(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-04 08:00:00'));

        $this->actingAs($this->employee)
            ->postJson(route('attendance.clock.store'), ['event' => 'meal_out'])
            ->assertStatus(422)
            ->assertJsonPath('message', 'Primero registra tu entrada.');
    }

    public function test_the_full_journey_is_registered_step_by_step(): void
    {
        $this->actingAs($this->employee);

        Carbon::setTestNow(Carbon::parse('2026-12-04 08:00:00'));
        $this->postJson(route('attendance.clock.store'), ['event' => 'check_in'])
            ->assertOk()
            ->assertJsonPath('next_action', 'meal_out');

        Carbon::setTestNow(Carbon::parse('2026-12-04 13:00:00'));
        $this->postJson(route('attendance.clock.store'), ['event' => 'meal_out'])
            ->assertOk()
            ->assertJsonPath('record.meal_out', '13:00')
            ->assertJsonPath('next_action', 'meal_in');

        Carbon::setTestNow(Carbon::parse('2026-12-04 14:00:00'));
        $this->postJson(route('attendance.clock.store'), ['event' => 'meal_in'])
            ->assertOk()
            ->assertJsonPath('record.meal_in', '14:00')
            ->assertJsonPath('next_action', 'check_out');

        Carbon::setTestNow(Carbon::parse('2026-12-04 16:10:00'));
        $this->postJson(route('attendance.clock.store'), ['event' => 'check_out'])
            ->assertOk()
            ->assertJsonPath('record.check_out', '16:10')
            ->assertJsonPath('next_action', null)
            ->assertJsonCount(0, 'actions');

        $this->assertDatabaseHas('attendance_records', [
            'user_id' => $this->employee->id,
            'date' => '2026-12-04',
            'meal_out' => '13:00:00',
            'meal_in' => '14:00:00',
            'check_out' => '16:10:00',
        ]);
    }

    public function test_a_closed_journey_rejects_new_events(): void
    {
        $this->actingAs($this->employee);

        AttendanceRecord::create([
            'user_id' => $this->employee->id,
            'date' => '2026-12-04',
            'check_in' => '08:00',
            'check_out' => '16:00',
            'status' => AttendanceRecord::STATUS_PRESENT,
        ]);

        Carbon::setTestNow(Carbon::parse('2026-12-04 16:30:00'));

        $this->postJson(route('attendance.clock.store'), ['event' => 'meal_out'])
            ->assertStatus(422)
            ->assertJsonPath('message', 'Tu jornada de hoy ya está cerrada.');
    }

    public function test_guests_cannot_use_the_clock(): void
    {
        $this->getJson(route('attendance.clock.show'))->assertUnauthorized();
        $this->postJson(route('attendance.clock.store'), ['event' => 'check_in'])->assertUnauthorized();
    }

    public function test_the_clock_stores_the_location_sent_with_the_punch(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-04 08:05:00'));

        $this->actingAs($this->employee)
            ->postJson(route('attendance.clock.store'), [
                'event' => 'check_in',
                'location' => [
                    'lat' => 19.4326081,
                    'lng' => -99.1332092,
                    'accuracy' => 12.4,
                ],
            ])->assertOk()
            ->assertJsonPath('location_saved', true);

        $record = AttendanceRecord::firstOrFail();
        $location = $record->locationFor('check_in');

        $this->assertNotNull($location);
        $this->assertSame(19.4326081, $location['lat']);
        $this->assertSame(-99.1332092, $location['lng']);
        $this->assertSame(12, $location['accuracy']);
        $this->assertFalse($record->isManualPunch('check_in'));
    }

    public function test_the_clock_marks_the_punch_without_location_when_none_is_sent(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-04 08:05:00'));

        $this->actingAs($this->employee)
            ->postJson(route('attendance.clock.store'), ['event' => 'check_in'])
            ->assertOk()
            ->assertJsonPath('location_saved', false);

        $this->assertNull(AttendanceRecord::firstOrFail()->locationFor('check_in'));
    }

    public function test_the_clock_rejects_an_invalid_location(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-04 08:05:00'));

        $this->actingAs($this->employee)
            ->postJson(route('attendance.clock.store'), [
                'event' => 'check_in',
                'location' => ['lat' => 999, 'lng' => -99.13],
            ])->assertUnprocessable()
            ->assertJsonValidationErrors('location.lat');
    }

    public function test_the_clock_does_not_report_present_when_the_check_in_was_removed(): void
    {
        $this->actingAs($this->employee);

        AttendanceRecord::create([
            'user_id' => $this->employee->id,
            'date' => '2026-12-04',
            'check_in' => null,
            'meal_out' => '13:00',
            'status' => AttendanceRecord::STATUS_PRESENT,
        ]);

        Carbon::setTestNow(Carbon::parse('2026-12-04 16:00:00'));

        $this->getJson(route('attendance.clock.show'))
            ->assertOk()
            ->assertJsonPath('record.status', AttendanceRecord::STATUS_INCOMPLETE)
            ->assertJsonPath('record.status_label', 'Sin entrada')
            ->assertJsonPath('next_action', 'check_in')
            ->assertJsonPath('actions.0.value', 'check_in');
    }
}
