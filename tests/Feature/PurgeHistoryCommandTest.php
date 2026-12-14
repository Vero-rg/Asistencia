<?php

namespace Tests\Feature;

use App\Models\AttendanceRecord;
use App\Models\Incident;
use App\Models\IncidentComment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class PurgeHistoryCommandTest extends TestCase
{
    use RefreshDatabase;

    protected User $employee;

    protected function setUp(): void
    {
        parent::setUp();

        // Jueves 10 de diciembre de 2026: el periodo semanal corre del 7 al 13.
        Carbon::setTestNow(Carbon::parse('2026-12-10 10:00:00'));

        $this->employee = User::factory()->create([
            'status' => User::STATUS_ACTIVE,
            'has_system_access' => false,
            'email' => null,
            'password' => null,
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    protected function attendance(string $date): AttendanceRecord
    {
        return AttendanceRecord::create([
            'user_id' => $this->employee->id,
            'date' => $date,
            'check_in' => '08:00',
            'check_out' => '16:00',
        ]);
    }

    protected function incident(string $date): Incident
    {
        return Incident::create([
            'user_id' => $this->employee->id,
            'type' => Incident::TYPE_FALTA,
            'occurred_on' => $date,
            'status' => Incident::STATUS_REJECTED,
        ]);
    }

    public function test_it_deletes_everything_before_the_current_payroll_period(): void
    {
        $this->attendance('2026-12-01');
        $this->attendance('2026-12-06');
        $this->attendance('2026-12-08');

        $old = $this->incident('2026-12-02');
        IncidentComment::create(['incident_id' => $old->id, 'body' => 'Comentario viejo']);

        $this->incident('2026-12-09');

        $this->artisan('incidents:purge-history', ['--force' => true])
            ->expectsOutputToContain('Se borrarán 2 registro(s) de asistencia y 1 incidencia(s)')
            ->assertExitCode(0);

        // Solo queda lo del periodo en curso (7 – 13 dic).
        $this->assertDatabaseCount('attendance_records', 1);
        $this->assertDatabaseCount('incidents', 1);
        $this->assertDatabaseCount('incident_comments', 0);
        $this->assertDatabaseHas('attendance_records', ['date' => '2026-12-08']);
        $this->assertDatabaseHas('incidents', ['occurred_on' => '2026-12-09']);
    }

    public function test_it_respects_a_custom_cut_off_date(): void
    {
        $this->attendance('2026-12-08');
        $this->attendance('2026-12-09');

        $this->artisan('incidents:purge-history', ['--before' => '2026-12-09', '--force' => true])
            ->assertExitCode(0);

        $this->assertDatabaseCount('attendance_records', 1);
        $this->assertDatabaseHas('attendance_records', ['date' => '2026-12-09']);
    }

    public function test_it_asks_for_confirmation_and_cancels_by_default(): void
    {
        $this->attendance('2026-12-01');

        $this->artisan('incidents:purge-history')
            ->expectsConfirmation('¿Continuar? Esta acción no se puede deshacer.', 'no')
            ->expectsOutputToContain('Cancelado')
            ->assertExitCode(0);

        $this->assertDatabaseCount('attendance_records', 1);
    }

    public function test_it_reports_when_there_is_nothing_to_delete(): void
    {
        $this->attendance('2026-12-08');

        $this->artisan('incidents:purge-history', ['--force' => true])
            ->expectsOutputToContain('No hay nada que borrar')
            ->assertExitCode(0);

        $this->assertDatabaseCount('attendance_records', 1);
    }

    public function test_it_rejects_an_invalid_date(): void
    {
        $this->artisan('incidents:purge-history', ['--before' => '2026-13-45'])
            ->expectsOutputToContain('formato Y-m-d')
            ->assertExitCode(1);

        $this->assertDatabaseCount('attendance_records', 0);
    }
}
