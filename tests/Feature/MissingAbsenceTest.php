<?php

namespace Tests\Feature;

use App\Models\AttendanceRecord;
use App\Models\Holiday;
use App\Models\Incident;
use App\Models\Schedule;
use App\Models\User;
use Database\Seeders\ScheduleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class MissingAbsenceTest extends TestCase
{
    use RefreshDatabase;

    protected User $employee;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();

        // Viernes 11 de diciembre, cinco minutos después de terminar el día anterior.
        Carbon::setTestNow(Carbon::parse('2026-12-11 00:05:00'));

        $this->employee = $this->makeEmployee(['name' => 'Brenda Salas']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    /**
     * Active employee with the morning schedule (Monday to Friday, 08:00 – 16:00).
     *
     * @param  array<string, mixed>  $overrides
     */
    protected function makeEmployee(array $overrides = []): User
    {
        $this->seed(ScheduleSeeder::class);

        $schedule = Schedule::where('name', 'Matutino')->firstOrFail();

        return User::factory()->create(array_merge([
            'status' => User::STATUS_ACTIVE,
            'has_system_access' => false,
            'email' => null,
            'password' => null,
            'schedule_id' => $schedule->id,
        ], $overrides));
    }

    /**
     * @return array<string, mixed>
     */
    protected function attendancePayload(array $overrides = []): array
    {
        return array_merge([
            'user_id' => $this->employee->id,
            'date' => '2026-12-10',
            'check_in' => '08:00',
            'check_out' => '16:00',
        ], $overrides);
    }

    public function test_an_active_employee_without_attendance_gets_an_unjustified_absence(): void
    {
        $this->artisan('attendance:mark-absences')
            ->expectsOutputToContain('1 falta(s) injustificada(s) el 2026-12-10')
            ->assertExitCode(0);

        $incident = Incident::query()->firstOrFail();

        $this->assertSame($this->employee->id, (int) $incident->user_id);
        $this->assertSame(Incident::TYPE_FALTA, $incident->type);
        $this->assertSame(Incident::STATUS_REJECTED, $incident->status);
        $this->assertSame('2026-12-10', $incident->occurred_on->toDateString());
        $this->assertNull($incident->reason);
        $this->assertNull($incident->created_by);
    }

    public function test_an_employee_with_attendance_is_not_marked_as_absent(): void
    {
        AttendanceRecord::create($this->attendancePayload());

        $this->artisan('attendance:mark-absences')->assertExitCode(0);

        $this->assertDatabaseCount('incidents', 0);
    }

    public function test_an_employee_with_a_registered_incident_is_not_marked_as_absent(): void
    {
        Incident::create([
            'user_id' => $this->employee->id,
            'type' => Incident::TYPE_VACACIONES,
            'occurred_on' => '2026-12-10',
            'status' => Incident::STATUS_JUSTIFIED,
        ]);

        $this->artisan('attendance:mark-absences')->assertExitCode(0);

        $this->assertDatabaseCount('incidents', 1);
        $this->assertDatabaseHas('incidents', [
            'user_id' => $this->employee->id,
            'type' => Incident::TYPE_VACACIONES,
        ]);
    }

    public function test_employees_without_schedule_or_inactive_are_skipped(): void
    {
        $noSchedule = $this->makeEmployee(['name' => 'Sin horario', 'schedule_id' => null]);
        $inactive = $this->makeEmployee(['name' => 'Inactivo', 'status' => User::STATUS_INACTIVE]);

        $this->artisan('attendance:mark-absences')
            ->expectsOutputToContain('Se revisaron 1 persona(s) activa(s)')
            ->assertExitCode(0);

        $absent = Incident::query()->pluck('user_id')->map(fn ($id): int => (int) $id)->all();

        $this->assertSame([$this->employee->id], $absent);
        $this->assertNotContains($noSchedule->id, $absent);
        $this->assertNotContains($inactive->id, $absent);
    }

    public function test_non_working_days_are_skipped(): void
    {
        // Sábado 5 de diciembre: el horario matutino descansa.
        $this->artisan('attendance:mark-absences', ['--date' => '2026-12-05'])
            ->expectsOutputToContain('0 falta(s) injustificada(s) el 2026-12-05')
            ->assertExitCode(0);

        $this->assertDatabaseCount('incidents', 0);
    }

    public function test_holidays_are_skipped(): void
    {
        Holiday::create([
            'name' => 'Día de la empresa',
            'date' => '2026-12-09',
            'type' => Holiday::TYPE_COMPANY,
            'source' => Holiday::SOURCE_MANUAL,
        ]);

        $this->artisan('attendance:mark-absences', ['--date' => '2026-12-09'])
            ->expectsOutputToContain('es día festivo')
            ->assertExitCode(0);

        $this->assertDatabaseCount('incidents', 0);
    }

    public function test_the_current_day_is_not_reviewed_until_it_is_over(): void
    {
        $this->artisan('attendance:mark-absences', ['--date' => '2026-12-11'])
            ->expectsOutputToContain('todavía no termina')
            ->assertExitCode(0);

        $this->assertDatabaseCount('incidents', 0);
    }

    public function test_the_absence_is_not_duplicated_when_the_command_runs_twice(): void
    {
        $this->artisan('attendance:mark-absences')->assertExitCode(0);

        $this->artisan('attendance:mark-absences')
            ->expectsOutputToContain('0 falta(s) injustificada(s) el 2026-12-10')
            ->assertExitCode(0);

        $this->assertDatabaseCount('incidents', 1);
    }

    public function test_employees_hired_after_the_day_are_skipped(): void
    {
        $this->employee->update(['hire_date' => '2026-12-15']);

        $this->artisan('attendance:mark-absences')
            ->expectsOutputToContain('0 falta(s) injustificada(s) el 2026-12-10')
            ->assertExitCode(0);

        $this->assertDatabaseCount('incidents', 0);
    }

    public function test_an_invalid_date_is_rejected(): void
    {
        $this->artisan('attendance:mark-absences', ['--date' => '10-12-2026'])
            ->expectsOutputToContain('formato Y-m-d')
            ->assertExitCode(1);

        $this->assertDatabaseCount('incidents', 0);
    }

    public function test_registering_attendance_removes_the_automatic_absence(): void
    {
        $admin = User::factory()->admin()->create([
            'status' => User::STATUS_ACTIVE,
            'has_system_access' => true,
        ]);

        $this->artisan('attendance:mark-absences')->assertExitCode(0);
        $this->assertDatabaseCount('incidents', 1);

        $this->actingAs($admin)
            ->postJson(route('incidents.attendance.store'), $this->attendancePayload())
            ->assertCreated();

        $this->assertDatabaseCount('incidents', 0);
    }
}
