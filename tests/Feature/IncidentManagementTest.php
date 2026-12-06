<?php

namespace Tests\Feature;

use App\Models\AttendanceRecord;
use App\Models\Incident;
use App\Models\IncidentComment;
use App\Models\PayrollPeriod;
use App\Models\PayrollSetting;
use App\Models\Schedule;
use App\Models\User;
use Database\Seeders\ScheduleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class IncidentManagementTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected User $employee;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Carbon::setTestNow(Carbon::parse('2026-12-04 10:00:00'));

        $this->admin = User::factory()->create([
            'status' => User::STATUS_ACTIVE,
            'has_system_access' => true,
        ]);

        $this->employee = User::factory()->create([
            'name' => 'Brenda Salas',
            'employee_number' => 'EMP-777',
            'position' => 'Recepcionista',
            'status' => User::STATUS_ACTIVE,
            'has_system_access' => false,
            'email' => null,
            'password' => null,
        ]);

        $this->actingAs($this->admin);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    /**
     * @return array<string, mixed>
     */
    protected function incidentPayload(array $overrides = []): array
    {
        return array_merge([
            'user_id' => $this->employee->id,
            'type' => Incident::TYPE_RETARDO,
            'occurred_on' => '2026-12-03',
            'minutes' => 25,
            'reason' => 'Llegó tarde por tráfico.',
            'status' => Incident::STATUS_PENDING,
        ], $overrides);
    }

    /**
     * @return array<string, mixed>
     */
    protected function attendancePayload(array $overrides = []): array
    {
        return array_merge([
            'user_id' => $this->employee->id,
            'date' => '2026-12-03',
            'check_in' => '09:05',
            'check_out' => '18:00',
            'status' => AttendanceRecord::STATUS_LATE,
            'notes' => 'Retardo de 5 minutos.',
        ], $overrides);
    }

    /**
     * @return array<string, mixed>
     */
    protected function islandProps(string $html, string $component = 'periods-module'): array
    {
        preg_match('/data-vue-component="'.$component.'"\s+data-props="([^"]*)"/', $html, $matches);

        $this->assertNotEmpty($matches[1] ?? null, "La página no expone props de {$component} para Vue.");

        $props = json_decode(html_entity_decode($matches[1], ENT_QUOTES), associative: true);

        $this->assertIsArray($props);

        return $props;
    }

    /**
     * Props of the period grid island for the week 30 nov – 6 dic 2026.
     *
     * @return array<string, mixed>
     */
    protected function periodProps(string $start = '2026-11-30', string $end = '2026-12-06'): array
    {
        $html = $this->get(route('incidents.period', ['start' => $start, 'end' => $end]))
            ->assertOk()
            ->getContent();

        return $this->islandProps($html, 'period-detail');
    }

    public function test_incidents_page_lists_the_payroll_periods_with_payment_dates(): void
    {
        Incident::create([
            ...$this->incidentPayload(),
            'created_by' => $this->admin->id,
        ]);

        AttendanceRecord::create($this->attendancePayload());

        $props = $this->islandProps($this->get('/incidencias')->assertOk()->getContent());

        $this->assertSame('Semanal', $props['settings']['frequency_label']);
        $this->assertSame(3, $props['settings']['payment_weekday']);
        $this->assertSame('Miércoles', $props['settings']['payment_weekday_label']);
        $this->assertSame(route('incidents.settings.update'), $props['settingsUrl']);

        $this->assertCount(10, $props['periods']);

        $current = $props['periods'][6];
        $this->assertSame('2026-11-30', $current['start_date']);
        $this->assertSame('2026-12-06', $current['end_date']);
        $this->assertTrue($current['is_current']);
        $this->assertTrue($current['is_open']);
        $this->assertSame('Abierta', $current['status_label']);
        $this->assertSame('2026-12-09', $current['payment_date']);
        $this->assertSame('09/12/2026', $current['payment_label']);
        $this->assertSame('06/12/2026 a las 23:59', $current['closes_label']);
        $this->assertSame(1, $current['attendance_count']);
        $this->assertSame(1, $current['incidents_count']);
        $this->assertSame(
            route('incidents.period', ['start' => '2026-11-30', 'end' => '2026-12-06']),
            $current['url'],
        );

        $this->assertTrue($props['periods'][0]['is_closed']);
        $this->assertTrue($props['periods'][9]['is_upcoming']);
        $this->assertSame($current['key'], $props['currentPeriodKey']);
    }

    public function test_period_status_turns_closed_after_the_last_day(): void
    {
        $settings = PayrollSetting::current();
        $period = PayrollPeriod::fromDates('2026-11-30', '2026-12-06', $settings->frequency);

        $this->assertSame('open', $period->status());

        Carbon::setTestNow(Carbon::parse('2026-12-06 23:59:00'));
        $this->assertSame('open', $period->status());

        Carbon::setTestNow(Carbon::parse('2026-12-07 00:00:00'));
        $this->assertSame('closed', $period->status());
        $this->assertSame('Cerrada', $period->statusLabel());

        $next = PayrollPeriod::forDate($settings, Carbon::parse('2026-12-07'));
        $this->assertSame('2026-12-07', $next->start->toDateString());
        $this->assertSame('open', $next->status());
    }

    public function test_payment_date_follows_the_configured_week_day(): void
    {
        $settings = PayrollSetting::current();
        $settings->update(['payment_weekday' => 5]);

        $period = PayrollPeriod::fromDates('2026-11-30', '2026-12-06', $settings->frequency);

        $this->assertSame('2026-12-11', $period->paymentDate($settings)->toDateString());
        $this->assertSame('Viernes', $period->toArray($settings->refresh())['payment_weekday']);
    }

    public function test_payment_week_day_must_be_a_valid_week_day(): void
    {
        $this->putJson('/incidencias/configuracion', [
            'frequency' => PayrollSetting::FREQUENCY_WEEKLY,
            'payment_weekday' => 9,
        ])->assertUnprocessable()->assertJsonValidationErrors('payment_weekday');
    }

    public function test_period_detail_island_exposes_the_grid_data(): void
    {
        Incident::create([
            ...$this->incidentPayload(),
            'created_by' => $this->admin->id,
        ]);

        AttendanceRecord::create($this->attendancePayload());

        $props = $this->periodProps();

        $this->assertSame('2026-11-30', $props['period']['start_date']);
        $this->assertSame('09/12/2026', $props['period']['payment_label']);
        $this->assertCount(7, $props['days']);
        $this->assertSame('2026-12-03', $props['days'][3]['date']);
        $this->assertTrue(collect($props['users'])->contains(fn (array $row) => $row['name'] === 'Brenda Salas'));
        $this->assertTrue(collect($props['attendance'])->contains(fn (array $row) => $row['check_in'] === '09:05'));
        $this->assertTrue(collect($props['incidents'])->contains(fn (array $row) => $row['user_name'] === 'Brenda Salas'));
        $this->assertSame(1, $props['summary']['attendance_count']);
        $this->assertSame(1, $props['summary']['retardos_count']);
        $this->assertNotEmpty($props['incidentTypes']);
        $this->assertNotEmpty($props['incidentStatuses']);
        $this->assertNotEmpty($props['attendanceStatuses']);
        $this->assertSame(route('incidents.store'), $props['urls']['incidentStore']);
        $this->assertSame(route('incidents.attendance.store'), $props['urls']['attendanceStore']);
        $this->assertSame(
            route('incidents.period.refresh', ['start' => '2026-11-30', 'end' => '2026-12-06']),
            $props['urls']['refresh'],
        );
    }

    public function test_payroll_periods_can_be_switched_to_fortnightly(): void
    {
        $response = $this->putJson('/incidencias/configuracion', [
            'frequency' => PayrollSetting::FREQUENCY_FORTNIGHTLY,
            'anchor_date' => '2026-12-01',
        ]);

        $response->assertOk()
            ->assertJsonPath('settings.frequency', PayrollSetting::FREQUENCY_FORTNIGHTLY)
            ->assertJsonPath('settings.frequency_label', 'Catorcenal');

        $periods = collect($response->json('periods'));
        $current = $periods->firstWhere('key', $response->json('currentPeriodKey'));

        $this->assertNotNull($current);
        $this->assertSame('2026-12-01', $current['start_date']);
        $this->assertSame('2026-12-14', $current['end_date']);
        $this->assertTrue($current['is_current']);
    }

    public function test_payroll_periods_can_be_switched_to_semimonthly(): void
    {
        $response = $this->putJson('/incidencias/configuracion', [
            'frequency' => PayrollSetting::FREQUENCY_SEMIMONTHLY,
            'anchor_date' => '2026-12-01',
        ]);

        $response->assertOk();

        $current = collect($response->json('periods'))->firstWhere('key', $response->json('currentPeriodKey'));

        $this->assertSame('2026-12-01', $current['start_date']);
        $this->assertSame('2026-12-15', $current['end_date']);
        $this->assertSame('1ª quincena · diciembre 2026', $current['label']);
    }

    public function test_payroll_frequency_must_be_valid(): void
    {
        $this->putJson('/incidencias/configuracion', [
            'frequency' => 'daily',
            'anchor_date' => '2026-12-01',
        ])->assertUnprocessable()->assertJsonValidationErrors('frequency');
    }

    public function test_an_incident_can_be_registered(): void
    {
        $response = $this->postJson('/incidencias', $this->incidentPayload());

        $response->assertCreated()
            ->assertJsonPath('incident.user_name', 'Brenda Salas')
            ->assertJsonPath('incident.type_label', 'Retardo')
            ->assertJsonPath('incident.minutes_label', '25 min');

        $this->assertDatabaseHas('incidents', [
            'user_id' => $this->employee->id,
            'type' => Incident::TYPE_RETARDO,
            'minutes' => 25,
            'created_by' => $this->admin->id,
        ]);
    }

    public function test_a_retardo_requires_minutes(): void
    {
        $this->postJson('/incidencias', $this->incidentPayload(['minutes' => null]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('minutes');
    }

    public function test_minutes_are_cleared_when_the_type_is_not_a_retardo(): void
    {
        $incident = Incident::create([
            ...$this->incidentPayload(),
            'created_by' => $this->admin->id,
        ]);

        $this->putJson("/incidencias/{$incident->id}", $this->incidentPayload([
            'type' => Incident::TYPE_FALTA,
            'minutes' => 30,
        ]))->assertOk()->assertJsonPath('incident.type_label', 'Falta')
            ->assertJsonPath('incident.minutes', null);

        $this->assertDatabaseHas('incidents', [
            'id' => $incident->id,
            'type' => Incident::TYPE_FALTA,
            'minutes' => null,
        ]);
    }

    public function test_the_follow_up_status_can_be_changed(): void
    {
        $incident = Incident::create([
            ...$this->incidentPayload(),
            'created_by' => $this->admin->id,
        ]);

        $this->patchJson("/incidencias/{$incident->id}/estado", [
            'status' => Incident::STATUS_JUSTIFIED,
        ])->assertOk()->assertJsonPath('incident.status_label', 'Justificada');

        $this->assertDatabaseHas('incidents', [
            'id' => $incident->id,
            'status' => Incident::STATUS_JUSTIFIED,
        ]);
    }

    public function test_an_incident_can_be_deleted(): void
    {
        $incident = Incident::create([
            ...$this->incidentPayload(),
            'created_by' => $this->admin->id,
        ]);

        $this->deleteJson("/incidencias/{$incident->id}")
            ->assertOk()
            ->assertJsonPath('deleted_id', $incident->id);

        $this->assertDatabaseMissing('incidents', ['id' => $incident->id]);
    }

    public function test_comments_can_be_added_and_removed(): void
    {
        $incident = Incident::create([
            ...$this->incidentPayload(),
            'created_by' => $this->admin->id,
        ]);

        $response = $this->postJson("/incidencias/{$incident->id}/comentarios", [
            'body' => 'Se acordó descontar 25 minutos.',
        ]);

        $response->assertCreated()->assertJsonCount(1, 'comments');

        $comment = IncidentComment::firstOrFail();
        $this->assertSame($this->admin->id, $comment->user_id);
        $this->assertSame($this->admin->name, $response->json('comments.0.author_name'));

        $this->deleteJson("/incidencias/comentarios/{$comment->id}")
            ->assertOk()
            ->assertJsonCount(0, 'comments');

        $this->assertDatabaseMissing('incident_comments', ['id' => $comment->id]);
    }

    public function test_a_comment_requires_a_body(): void
    {
        $incident = Incident::create([
            ...$this->incidentPayload(),
            'created_by' => $this->admin->id,
        ]);

        $this->postJson("/incidencias/{$incident->id}/comentarios", ['body' => ''])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('body');
    }

    public function test_attendance_records_can_be_created_updated_and_deleted(): void
    {
        $created = $this->postJson('/incidencias/asistencia', $this->attendancePayload());

        $created->assertCreated()
            ->assertJsonPath('record.user_name', 'Brenda Salas')
            ->assertJsonPath('record.check_in', '09:05')
            ->assertJsonPath('record.status_label', 'Retardo');

        $record = AttendanceRecord::firstOrFail();

        $this->putJson("/incidencias/asistencia/{$record->id}", $this->attendancePayload([
            'check_in' => '08:58',
            'status' => AttendanceRecord::STATUS_PRESENT,
        ]))->assertOk()
            ->assertJsonPath('record.check_in', '08:58')
            ->assertJsonPath('record.status_label', 'Presente');

        $this->deleteJson("/incidencias/asistencia/{$record->id}")
            ->assertOk()
            ->assertJsonPath('deleted_id', $record->id);

        $this->assertDatabaseMissing('attendance_records', ['id' => $record->id]);
    }

    public function test_only_one_attendance_record_is_allowed_per_employee_and_date(): void
    {
        AttendanceRecord::create($this->attendancePayload());

        $this->postJson('/incidencias/asistencia', $this->attendancePayload())
            ->assertUnprocessable()
            ->assertJsonValidationErrors('date');
    }

    public function test_check_out_must_be_after_check_in(): void
    {
        $this->postJson('/incidencias/asistencia', $this->attendancePayload([
            'check_in' => '09:00',
            'check_out' => '08:30',
        ]))->assertUnprocessable()->assertJsonValidationErrors('check_out');
    }

    public function test_attendance_rows_expose_worked_meal_and_overtime_minutes(): void
    {
        $this->seed(ScheduleSeeder::class);
        $schedule = Schedule::where('name', 'Matutino')->firstOrFail();
        $this->employee->update(['schedule_id' => $schedule->id]);

        AttendanceRecord::create($this->attendancePayload([
            'date' => '2026-12-03',
            'check_in' => '08:00',
            'meal_out' => '13:00',
            'meal_in' => '14:00',
            'check_out' => '18:00',
            'status' => AttendanceRecord::STATUS_PRESENT,
        ]));

        $props = $this->periodProps();
        $row = collect($props['attendance'])->firstWhere('date', '2026-12-03');

        $this->assertNotNull($row);
        $this->assertSame('1 h', $row['meal_label']);
        $this->assertSame(420, $row['scheduled_minutes']);
        $this->assertSame(540, $row['worked_minutes']);
        $this->assertSame('9 h', $row['worked_label']);
        $this->assertSame(120, $row['overtime_minutes']);
        $this->assertSame('2 h', $row['overtime_label']);
        $this->assertTrue($row['has_overtime']);
        $this->assertFalse($row['is_open']);
    }

    public function test_an_open_record_is_flagged_and_has_no_worked_time(): void
    {
        AttendanceRecord::create($this->attendancePayload([
            'date' => '2026-12-04',
            'check_in' => '09:00',
            'check_out' => null,
        ]));

        $props = $this->periodProps();
        $row = collect($props['attendance'])->firstWhere('date', '2026-12-04');

        $this->assertTrue($row['is_open']);
        $this->assertNull($row['worked_minutes']);
        $this->assertNull($row['worked_label']);
        $this->assertSame(0, $row['overtime_minutes']);
    }

    public function test_the_period_data_can_be_refreshed_for_the_island(): void
    {
        $url = route('incidents.period.refresh', ['start' => '2026-11-30', 'end' => '2026-12-06']);

        $this->getJson($url)
            ->assertOk()
            ->assertJsonCount(0, 'attendance')
            ->assertJsonCount(0, 'incidents')
            ->assertJsonStructure(['period', 'days', 'users', 'attendance', 'incidents', 'summary', 'urls']);

        AttendanceRecord::create($this->attendancePayload());

        $this->getJson($url)
            ->assertOk()
            ->assertJsonCount(1, 'attendance')
            ->assertJsonPath('attendance.0.user_name', 'Brenda Salas')
            ->assertJsonPath('summary.attendance_count', 1);
    }
}
