<?php

namespace Tests\Feature;

use App\Actions\Incidents\BuildReceiptSheet;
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

        $this->admin = User::factory()->admin()->create([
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
            'type' => Incident::TYPE_FALTA,
            'occurred_on' => '2026-12-03',
            'reason' => 'No se presentó a laborar.',
            'status' => Incident::STATUS_JUSTIFIED,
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
            'notes' => 'Registro del día.',
        ], $overrides);
    }

    /**
     * Attach the Matutino schedule (08:00 – 16:00) to the employee.
     */
    protected function giveEmployeeTheMorningSchedule(): void
    {
        $this->seed(ScheduleSeeder::class);

        $schedule = Schedule::where('name', 'Matutino')->firstOrFail();

        $this->employee->update(['schedule_id' => $schedule->id]);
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

    public function test_incidents_page_lists_only_the_current_payroll_period(): void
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

        // Los periodos anteriores no se listan: solo queda el vigente.
        $this->assertCount(1, $props['periods']);

        $current = $props['periods'][0];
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

        $this->assertSame($current['key'], $props['currentPeriodKey']);
        $this->assertFalse(collect($props['periods'])->contains(fn (array $period): bool => $period['is_upcoming']));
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
        $this->assertSame(1, $props['summary']['incidents_count']);
        $this->assertSame(0, $props['summary']['retardos_count']);
        $this->assertContains(Incident::TYPE_FALTA, array_column($props['incidentTypes'], 'value'));
        $this->assertNotContains(Incident::TYPE_RETARDO, array_column($props['incidentTypes'], 'value'));
        $this->assertSame(route('incidents.store'), $props['urls']['incidentStore']);
        $this->assertSame(route('incidents.attendance.store'), $props['urls']['attendanceStore']);
        $this->assertSame(
            route('incidents.period.refresh', ['start' => '2026-11-30', 'end' => '2026-12-06']),
            $props['urls']['refresh'],
        );
        $this->assertSame(
            route('incidents.period.recibos', ['start' => '2026-11-30', 'end' => '2026-12-06']),
            $props['urls']['recibos'],
        );
    }

    public function test_the_day_check_reports_an_existing_incident(): void
    {
        Incident::create([
            ...$this->incidentPayload(['type' => Incident::TYPE_DESCANSO]),
            'created_by' => $this->admin->id,
        ]);

        $this->getJson(route('incidents.day', ['user_id' => $this->employee->id, 'date' => '2026-12-03']))
            ->assertOk()
            ->assertJsonPath('incident.type', Incident::TYPE_DESCANSO)
            ->assertJsonPath('incident.type_label', 'Día de descanso')
            ->assertJsonPath('attendance', null);

        // Al editar la misma incidencia no debe marcarse como conflicto.
        $incident = Incident::query()->firstOrFail();

        $this->getJson(route('incidents.day', [
            'user_id' => $this->employee->id,
            'date' => '2026-12-03',
            'ignore' => $incident->id,
        ]))
            ->assertOk()
            ->assertJsonPath('incident', null);
    }

    public function test_the_day_check_returns_the_attendance_of_that_day(): void
    {
        AttendanceRecord::create($this->attendancePayload());

        $this->getJson(route('incidents.day', ['user_id' => $this->employee->id, 'date' => '2026-12-03']))
            ->assertOk()
            ->assertJsonPath('incident', null)
            ->assertJsonPath('attendance.check_in', '09:05');
    }

    public function test_the_period_grid_links_the_previous_and_next_period(): void
    {
        // Un periodo ya cerrado sí tiene «siguiente», porque ese ya inició.
        $props = $this->periodProps('2026-11-23', '2026-11-29');

        $previous = $props['navigation']['previous'];
        $next = $props['navigation']['next'];

        $this->assertSame('2026-11-16', $previous['start_date']);
        $this->assertSame('2026-11-22', $previous['end_date']);
        $this->assertSame(
            route('incidents.period', ['start' => '2026-11-16', 'end' => '2026-11-22']),
            $previous['url'],
        );
        $this->assertNotEmpty($previous['label']);

        $this->assertSame('2026-11-30', $next['start_date']);
        $this->assertSame('2026-12-06', $next['end_date']);
        $this->assertSame(
            route('incidents.period', ['start' => '2026-11-30', 'end' => '2026-12-06']),
            $next['url'],
        );
        $this->assertTrue($next['is_current']);
    }

    public function test_the_current_period_has_no_next_period_until_it_starts(): void
    {
        $props = $this->periodProps();

        $this->assertTrue($props['period']['is_current']);
        $this->assertNull($props['navigation']['next']);
        $this->assertSame('2026-11-23', $props['navigation']['previous']['start_date']);

        // Cuando la semana termina, el periodo siguiente ya existe y se puede abrir.
        Carbon::setTestNow(Carbon::parse('2026-12-07 00:05:00'));

        $this->assertSame('2026-12-07', $this->periodProps()['navigation']['next']['start_date']);
    }

    public function test_semimonthly_navigation_crosses_the_month_boundary(): void
    {
        PayrollSetting::current()->update(['frequency' => PayrollSetting::FREQUENCY_SEMIMONTHLY]);

        // La 2ª quincena de noviembre ya cerró, así que la 1ª de diciembre es la actual.
        $props = $this->periodProps('2026-11-16', '2026-11-30');

        $this->assertSame('2026-11-01', $props['navigation']['previous']['start_date']);
        $this->assertSame('2026-11-15', $props['navigation']['previous']['end_date']);
        $this->assertSame('2026-12-01', $props['navigation']['next']['start_date']);
        $this->assertSame('2026-12-15', $props['navigation']['next']['end_date']);
    }

    public function test_the_receipts_sheet_groups_the_period_by_employee(): void
    {
        Incident::create([
            ...$this->incidentPayload(),
            'status' => Incident::STATUS_REJECTED,
            'created_by' => $this->admin->id,
        ]);

        AttendanceRecord::create($this->attendancePayload());

        $response = $this->get(route('incidents.period.recibos', [
            'start' => '2026-11-30',
            'end' => '2026-12-06',
        ]));

        $response->assertOk()
            ->assertSee('Recibos')
            ->assertSee('Brenda Salas')
            ->assertSee('Días a pagar')
            ->assertSee('Imprimir / PDF')
            ->assertSee('Detalle por empleado');
    }

    public function test_a_rejected_absence_is_not_a_payable_day(): void
    {
        Incident::create([
            ...$this->incidentPayload([
                'type' => Incident::TYPE_FALTA,
                'minutes' => null,
                'status' => Incident::STATUS_REJECTED,
            ]),
            'created_by' => $this->admin->id,
        ]);

        $html = $this->get(route('incidents.period.recibos', [
            'start' => '2026-11-30',
            'end' => '2026-12-06',
        ]))->assertOk()->getContent();

        $this->assertStringContainsString('Falta injustificada', $html);
        $this->assertMatchesRegularExpression('/Días a pagar<\/p>\s*<p[^>]*>0<\/p>/u', $html);
    }

    public function test_the_receipts_sheet_can_be_grouped_by_day(): void
    {
        Incident::create([
            ...$this->incidentPayload(),
            'created_by' => $this->admin->id,
        ]);

        $this->get(route('incidents.period.recibos', [
            'start' => '2026-11-30',
            'end' => '2026-12-06',
            'vista' => 'dia',
        ]))
            ->assertOk()
            ->assertSee('Detalle por día')
            ->assertSee('Jueves 03/12/2026')
            ->assertSee('Brenda Salas');
    }

    public function test_the_receipts_sheet_only_includes_the_selected_days(): void
    {
        Incident::create([
            ...$this->incidentPayload(['occurred_on' => '2026-12-01']),
            'created_by' => $this->admin->id,
        ]);
        Incident::create([
            ...$this->incidentPayload(['occurred_on' => '2026-12-05']),
            'created_by' => $this->admin->id,
        ]);

        $response = $this->get(route('incidents.period.recibos', [
            'start' => '2026-11-30',
            'end' => '2026-12-06',
            'vista' => 'dia',
            'dias' => ['2026-12-05'],
        ]));

        $response->assertOk()
            ->assertSee('Sábado 05/12/2026')
            ->assertDontSee('Martes 01/12/2026')
            ->assertSee('1 de 7');
    }

    public function test_the_receipts_sheet_rejects_an_unknown_view(): void
    {
        $this->get(route('incidents.period.recibos', [
            'start' => '2026-11-30',
            'end' => '2026-12-06',
            'vista' => 'semanal',
        ]))->assertSessionHasErrors('vista');
    }

    public function test_the_receipts_include_every_person_even_without_activity(): void
    {
        $response = $this->get(route('incidents.period.recibos', [
            'start' => '2026-11-30',
            'end' => '2026-12-06',
        ]));

        $response->assertOk()
            ->assertSee($this->employee->name)
            ->assertSee($this->admin->name)
            ->assertSee('2 de 2 personas incluidas.')
            ->assertSee('Sin registros ni incidencias en los días seleccionados.');
    }

    public function test_the_receipts_can_be_limited_to_the_selected_people(): void
    {
        $response = $this->get(route('incidents.period.recibos', [
            'start' => '2026-11-30',
            'end' => '2026-12-06',
            'personas' => 1,
            'empleados' => [$this->employee->id],
        ]));

        $response->assertOk()
            ->assertSee($this->employee->name)
            ->assertSee('1 de 2 personas incluidas.');

        $sheet = app(BuildReceiptSheet::class)->execute($this->periodProps(), 'empleado', [], [$this->employee->id]);

        $this->assertCount(1, $sheet['by_employee']);
        $this->assertSame($this->employee->name, $sheet['by_employee'][0]['user']['name']);
    }

    public function test_the_receipts_can_show_only_the_people_with_activity(): void
    {
        AttendanceRecord::create($this->attendancePayload());

        $this->get(route('incidents.period.recibos', [
            'start' => '2026-11-30',
            'end' => '2026-12-06',
            'solo_actividad' => 1,
        ]))
            ->assertOk()
            ->assertSee($this->employee->name)
            ->assertSee('1 de 2 personas incluidas.');
    }

    public function test_the_receipts_can_be_emptied_by_unchecking_every_person(): void
    {
        $this->get(route('incidents.period.recibos', [
            'start' => '2026-11-30',
            'end' => '2026-12-06',
            'personas' => 1,
        ]))
            ->assertOk()
            ->assertSee('No hay personas incluidas en los recibos');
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

    public function test_the_lateness_tolerance_has_a_default_and_is_exposed_to_the_islands(): void
    {
        $props = $this->islandProps($this->get('/incidencias')->assertOk()->getContent());

        $this->assertSame(PayrollSetting::DEFAULT_TOLERANCE_MINUTES, $props['settings']['tolerance_minutes']);
        $this->assertSame('10 min', $props['settings']['tolerance_label']);
    }

    public function test_the_lateness_tolerance_can_be_updated(): void
    {
        $response = $this->putJson('/incidencias/configuracion', [
            'frequency' => PayrollSetting::FREQUENCY_WEEKLY,
            'tolerance_minutes' => 20,
        ]);

        $response->assertOk()
            ->assertJsonPath('settings.tolerance_minutes', 20)
            ->assertJsonPath('settings.tolerance_label', '20 min');

        $this->assertDatabaseHas('payroll_settings', ['tolerance_minutes' => 20]);
    }

    public function test_the_lateness_tolerance_must_be_a_reasonable_amount_of_minutes(): void
    {
        $this->putJson('/incidencias/configuracion', [
            'frequency' => PayrollSetting::FREQUENCY_WEEKLY,
            'tolerance_minutes' => 500,
        ])->assertUnprocessable()->assertJsonValidationErrors('tolerance_minutes');

        $this->putJson('/incidencias/configuracion', [
            'frequency' => PayrollSetting::FREQUENCY_WEEKLY,
            'tolerance_minutes' => -5,
        ])->assertUnprocessable()->assertJsonValidationErrors('tolerance_minutes');
    }

    public function test_retardos_beyond_the_tolerance_are_counted_in_the_summary(): void
    {
        $this->giveEmployeeTheMorningSchedule();

        AttendanceRecord::create($this->attendancePayload([
            'date' => '2026-12-03',
            'check_in' => '08:30',
            'check_out' => '16:00',
            'meal_out' => null,
            'meal_in' => null,
        ]));

        AttendanceRecord::create($this->attendancePayload([
            'date' => '2026-12-04',
            'check_in' => '08:05',
            'check_out' => '16:00',
            'meal_out' => null,
            'meal_in' => null,
        ]));

        $props = $this->periodProps();

        // Solo el registro que rebasa la tolerancia de 10 min cuenta como retardo.
        $this->assertSame(1, $props['summary']['retardos_count']);
        $this->assertSame(30, $props['summary']['late_minutes']);
        $this->assertSame('30 min', $props['summary']['late_label']);

        $this->putJson('/incidencias/configuracion', [
            'frequency' => PayrollSetting::FREQUENCY_WEEKLY,
            'tolerance_minutes' => 40,
        ])->assertOk();

        $this->assertSame(0, $this->periodProps()['summary']['retardos_count']);
    }

    public function test_the_receipts_flags_retardos_outside_the_tolerance(): void
    {
        $this->giveEmployeeTheMorningSchedule();

        AttendanceRecord::create($this->attendancePayload([
            'date' => '2026-12-03',
            'check_in' => '08:30',
            'check_out' => '16:00',
            'meal_out' => null,
            'meal_in' => null,
        ]));

        $this->get(route('incidents.period.recibos', [
            'start' => '2026-11-30',
            'end' => '2026-12-06',
        ]))->assertOk()->assertSee('Entrada 08:30')->assertSee('+30 min');

        $this->putJson('/incidencias/configuracion', [
            'frequency' => PayrollSetting::FREQUENCY_WEEKLY,
            'tolerance_minutes' => 40,
        ])->assertOk();

        $this->get(route('incidents.period.recibos', [
            'start' => '2026-11-30',
            'end' => '2026-12-06',
        ]))->assertOk()->assertDontSee('Entrada 08:30');
    }

    public function test_a_retardo_can_be_removed_and_marked_again(): void
    {
        $this->giveEmployeeTheMorningSchedule();

        $record = AttendanceRecord::create($this->attendancePayload([
            'check_in' => '08:30',
            'check_out' => '16:00',
            'meal_out' => null,
            'meal_in' => null,
        ]));

        $this->assertSame(1, $this->periodProps()['summary']['retardos_count']);
        $this->assertSame(30, $this->periodProps()['attendance'][0]['late_minutes']);

        $this->patchJson("/incidencias/asistencia/{$record->id}/retardo", ['waived' => true])
            ->assertOk()
            ->assertJsonPath('message', 'Se quitó el retardo de ese día.')
            ->assertJsonPath('record.late_exceeds', false)
            ->assertJsonPath('record.late_waived', true)
            ->assertJsonPath('record.late_waivable', true)
            ->assertJsonPath('record.status_label', 'Presente')
            ->assertJsonPath('record.check_in', '08:30');

        $this->assertDatabaseHas('attendance_records', [
            'id' => $record->id,
            'late_waived' => true,
            'status' => AttendanceRecord::STATUS_PRESENT,
        ]);

        // Sin retardo: no cuenta en el resumen ni aparece en los recibos.
        $props = $this->periodProps();
        $this->assertFalse($props['attendance'][0]['late_exceeds']);
        $this->assertSame(0, $props['summary']['retardos_count']);
        $this->assertSame(0, $props['summary']['late_minutes']);

        $this->get(route('incidents.period.recibos', [
            'start' => '2026-11-30',
            'end' => '2026-12-06',
        ]))->assertOk()->assertDontSee('Entrada 08:30')->assertSee('Presente');

        $this->patchJson("/incidencias/asistencia/{$record->id}/retardo", ['waived' => false])
            ->assertOk()
            ->assertJsonPath('message', 'El retardo volvió a contar.')
            ->assertJsonPath('record.late_exceeds', true)
            ->assertJsonPath('record.late_waived', false)
            ->assertJsonPath('record.status_label', 'Retardo');

        $this->assertSame(1, $this->periodProps()['summary']['retardos_count']);
    }

    public function test_correcting_the_check_in_marks_the_retardo_again(): void
    {
        $this->giveEmployeeTheMorningSchedule();

        $record = AttendanceRecord::create($this->attendancePayload());

        $this->patchJson("/incidencias/asistencia/{$record->id}/retardo", ['waived' => true])->assertOk();

        $this->putJson("/incidencias/asistencia/{$record->id}", $this->attendancePayload([
            'check_in' => '09:20',
        ]))->assertOk()
            ->assertJsonPath('record.late_waived', false)
            ->assertJsonPath('record.late_exceeds', true);
    }

    public function test_the_retardo_flag_requires_a_boolean_value(): void
    {
        $record = AttendanceRecord::create($this->attendancePayload());

        $this->patchJson("/incidencias/asistencia/{$record->id}/retardo", [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('waived');
    }

    public function test_vacaciones_and_incapacidad_laboral_use_their_own_tone_in_the_receipts(): void
    {
        Incident::create([
            ...$this->incidentPayload([
                'type' => Incident::TYPE_VACACIONES,
                'occurred_on' => '2026-12-01',
            ]),
            'created_by' => $this->admin->id,
        ]);

        Incident::create([
            ...$this->incidentPayload([
                'type' => Incident::TYPE_INCAPACIDAD_LABORAL,
                'occurred_on' => '2026-12-02',
            ]),
            'created_by' => $this->admin->id,
        ]);

        $html = $this->get(route('incidents.period.recibos', [
            'start' => '2026-11-30',
            'end' => '2026-12-06',
        ]))->assertOk()->getContent();

        // Vacaciones en amarillo e incapacidad laboral en morado.
        $this->assertMatchesRegularExpression(
            '/class="[^"]*bg-amber-50 text-amber-700 ring-amber-200[^"]*"\s*>\s*Vacaciones/u',
            $html,
        );
        $this->assertMatchesRegularExpression(
            '/class="[^"]*bg-violet-50 text-violet-700 ring-violet-200[^"]*"\s*>\s*Incapacidad laboral/u',
            $html,
        );
    }

    public function test_an_incident_can_be_registered(): void
    {
        $response = $this->postJson('/incidencias', $this->incidentPayload([
            'type' => Incident::TYPE_VACACIONES,
        ]));

        $response->assertCreated()
            ->assertJsonPath('incident.user_name', 'Brenda Salas')
            ->assertJsonPath('incident.type_label', 'Vacaciones');

        $this->assertDatabaseHas('incidents', [
            'user_id' => $this->employee->id,
            'type' => Incident::TYPE_VACACIONES,
            'created_by' => $this->admin->id,
        ]);
    }

    public function test_an_incident_without_a_status_defaults_to_pending(): void
    {
        $payload = $this->incidentPayload(['status' => null]);

        unset($payload['status']);

        $this->postJson('/incidencias', $payload)
            ->assertCreated()
            ->assertJsonPath('incident.status', Incident::STATUS_PENDING)
            ->assertJsonPath('incident.status_label', 'Pendiente');
    }

    public function test_the_incident_detail_is_kept_short_enough_to_show_in_the_day_row(): void
    {
        $this->postJson('/incidencias', $this->incidentPayload(['reason' => str_repeat('a', 121)]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('reason');

        $reason = 'No se presentó: avisó por teléfono a las 8:10.';

        $this->postJson('/incidencias', $this->incidentPayload(['reason' => $reason]))
            ->assertCreated()
            ->assertJsonPath('incident.reason', $reason);
    }

    public function test_a_retardo_is_no_longer_an_incident_type(): void
    {
        $this->postJson('/incidencias', $this->incidentPayload(['type' => Incident::TYPE_RETARDO]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('type');

        $this->assertSame([], array_filter(
            array_keys(Incident::selectableTypes()),
            fn (string $type): bool => $type === Incident::TYPE_RETARDO,
        ));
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
        $this->giveEmployeeTheMorningSchedule();

        $created = $this->postJson('/incidencias/asistencia', $this->attendancePayload());

        $created->assertCreated()
            ->assertJsonPath('record.user_name', 'Brenda Salas')
            ->assertJsonPath('record.check_in', '09:05')
            ->assertJsonPath('record.status', AttendanceRecord::STATUS_LATE)
            ->assertJsonPath('record.status_label', 'Retardo')
            ->assertJsonPath('record.late_minutes', 65)
            ->assertJsonPath('record.late_exceeds', true)
            ->assertJsonPath('record.scheduled_start_label', '08:00');

        $record = AttendanceRecord::firstOrFail();

        $this->putJson("/incidencias/asistencia/{$record->id}", $this->attendancePayload([
            'check_in' => '08:05',
        ]))->assertOk()
            ->assertJsonPath('record.check_in', '08:05')
            ->assertJsonPath('record.status_label', 'Presente')
            ->assertJsonPath('record.late_minutes', 5)
            ->assertJsonPath('record.late_exceeds', false);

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

    public function test_registering_an_absence_removes_the_attendance_record_of_that_day(): void
    {
        AttendanceRecord::create($this->attendancePayload());

        $response = $this->postJson('/incidencias', $this->incidentPayload([
            'type' => Incident::TYPE_VACACIONES,
            'status' => Incident::STATUS_JUSTIFIED,
            'minutes' => null,
        ]));

        $response->assertCreated()
            ->assertJsonPath('removed_attendance', true)
            ->assertJsonPath('incident.type', Incident::TYPE_VACACIONES);

        $this->assertStringContainsString('Se quitó el registro de asistencia', $response->json('message'));
        $this->assertDatabaseMissing('attendance_records', ['user_id' => $this->employee->id, 'date' => '2026-12-03']);
    }

    public function test_registering_attendance_removes_the_absence_incident_of_that_day(): void
    {
        Incident::create([
            ...$this->incidentPayload([
                'type' => Incident::TYPE_PERMISO_CON_GOCE,
                'status' => Incident::STATUS_JUSTIFIED,
                'minutes' => null,
            ]),
            'created_by' => $this->admin->id,
        ]);

        $response = $this->postJson('/incidencias/asistencia', $this->attendancePayload());

        $response->assertCreated()
            ->assertJsonPath('record.check_in', '09:05');

        $this->assertSame(['Permiso con goce'], $response->json('removed_incidents'));
        $this->assertStringContainsString('Permiso con goce', $response->json('message'));
        $this->assertDatabaseCount('incidents', 0);
    }

    public function test_the_absence_incident_types_are_the_new_ones(): void
    {
        $this->assertArrayHasKey(Incident::TYPE_PERMISO_CON_GOCE, Incident::types());
        $this->assertArrayHasKey(Incident::TYPE_PERMISO_SIN_GOCE, Incident::types());
        $this->assertArrayHasKey(Incident::TYPE_DESCANSO, Incident::types());
        $this->assertArrayHasKey(Incident::TYPE_INCAPACIDAD_LABORAL, Incident::types());
        $this->assertArrayHasKey(Incident::TYPE_INCAPACIDAD_GENERAL, Incident::types());
        $this->assertArrayNotHasKey('permiso', Incident::types());
        $this->assertArrayNotHasKey('incapacidad', Incident::types());

        foreach ([Incident::TYPE_PERMISO_CON_GOCE, Incident::TYPE_PERMISO_SIN_GOCE, Incident::TYPE_DESCANSO, Incident::TYPE_INCAPACIDAD_LABORAL, Incident::TYPE_INCAPACIDAD_GENERAL] as $type) {
            $this->postJson('/incidencias', $this->incidentPayload([
                'type' => $type,
                'status' => Incident::STATUS_JUSTIFIED,
                'minutes' => null,
            ]))->assertCreated()->assertJsonPath('incident.type', $type);
        }

        $this->postJson('/incidencias', $this->incidentPayload(['type' => 'permiso']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('type');
    }

    public function test_a_rest_day_is_a_payable_absence_with_its_own_label(): void
    {
        Incident::create([
            ...$this->incidentPayload([
                'type' => Incident::TYPE_DESCANSO,
                'status' => Incident::STATUS_JUSTIFIED,
                'minutes' => null,
                'occurred_on' => '2026-12-03',
            ]),
            'created_by' => $this->admin->id,
        ]);

        $sheet = app(BuildReceiptSheet::class)->execute($this->periodProps(), 'empleado');
        $employee = collect($sheet['by_employee'])->firstWhere('user.name', 'Brenda Salas');
        $row = collect($employee['rows'])->firstWhere('date', '2026-12-03');

        $this->assertSame('Día de descanso', $row['status']['label']);
        $this->assertSame('emerald', $row['status']['tone']);
        $this->assertTrue($row['is_paid']);
    }

    public function test_a_permission_without_pay_is_not_a_payable_day(): void
    {
        $paid = Incident::create([
            ...$this->incidentPayload([
                'type' => Incident::TYPE_PERMISO_CON_GOCE,
                'status' => Incident::STATUS_JUSTIFIED,
                'minutes' => null,
                'occurred_on' => '2026-12-01',
            ]),
            'created_by' => $this->admin->id,
        ]);
        $unpaid = Incident::create([
            ...$this->incidentPayload([
                'type' => Incident::TYPE_PERMISO_SIN_GOCE,
                'status' => Incident::STATUS_JUSTIFIED,
                'minutes' => null,
                'occurred_on' => '2026-12-02',
            ]),
            'created_by' => $this->admin->id,
        ]);

        $sheet = app(BuildReceiptSheet::class)
            ->execute($this->periodProps(), 'empleado');

        $employee = collect($sheet['by_employee'])->firstWhere('user.name', 'Brenda Salas');
        $rows = collect($employee['rows'])->keyBy('date');

        $this->assertTrue($rows['2026-12-01']['is_paid']);
        $this->assertFalse($rows['2026-12-02']['is_paid']);
        $this->assertNotNull($paid->id);
        $this->assertNotNull($unpaid->id);
    }

    public function test_the_clock_clears_the_absence_of_the_day_on_check_in(): void
    {
        Incident::create([
            ...$this->incidentPayload([
                'user_id' => $this->admin->id,
                'type' => Incident::TYPE_INCAPACIDAD_GENERAL,
                'status' => Incident::STATUS_JUSTIFIED,
                'minutes' => null,
                'occurred_on' => '2026-12-04',
            ]),
            'created_by' => $this->admin->id,
        ]);

        $response = $this->postJson('/asistencia/reloj', ['event' => 'check_in']);

        $response->assertOk();
        $this->assertSame(['Incapacidad general'], $response->json('removed_incidents'));
        $this->assertDatabaseCount('incidents', 0);
    }
    public function test_a_single_punch_can_be_added_edited_and_removed(): void
    {
        $this->giveEmployeeTheMorningSchedule();

        $this->postJson(route('incidents.attendance.punch.store'), [
            'user_id' => $this->employee->id,
            'date' => '2026-12-04',
            'event' => 'check_in',
            'time' => '08:05',
        ])->assertCreated()
            ->assertJsonPath('record.check_in', '08:05')
            ->assertJsonPath('record.status', AttendanceRecord::STATUS_PRESENT)
            ->assertJsonPath('record.status_label', 'Presente');

        $record = AttendanceRecord::firstOrFail();

        $this->putJson(route('incidents.attendance.punch.update', $record), [
            'event' => 'check_in',
            'time' => '08:30',
        ])->assertOk()
            ->assertJsonPath('record.check_in', '08:30')
            ->assertJsonPath('record.status', AttendanceRecord::STATUS_LATE)
            ->assertJsonPath('record.status_label', 'Retardo');

        $this->postJson(route('incidents.attendance.punch.store'), [
            'user_id' => $this->employee->id,
            'date' => '2026-12-04',
            'event' => 'check_out',
            'time' => '17:00',
        ])->assertCreated()->assertJsonPath('record.check_out', '17:00');

        $this->deleteJson(route('incidents.attendance.punch.destroy', [
            'record' => $record,
            'event' => 'check_out',
        ]))->assertOk()->assertJsonPath('record.check_out', null);

        $this->assertSame('08:30', $record->refresh()->checkInLabel());
    }

    public function test_a_punch_captured_in_incidents_is_flagged_as_manual(): void
    {
        $this->giveEmployeeTheMorningSchedule();

        $this->postJson(route('incidents.attendance.punch.store'), [
            'user_id' => $this->employee->id,
            'date' => '2026-12-04',
            'event' => 'check_in',
            'time' => '08:05',
        ])->assertCreated()
            ->assertJsonPath('record.punches.0.key', 'check_in')
            ->assertJsonPath('record.punches.0.manual', true)
            ->assertJsonPath('record.punches.1.manual', false);

        $record = AttendanceRecord::firstOrFail();

        $this->putJson(route('incidents.attendance.punch.update', $record), [
            'event' => 'check_in',
            'time' => '08:30',
        ])->assertOk()
            ->assertJsonPath('record.punches.0.manual', true);

        $this->deleteJson(route('incidents.attendance.punch.destroy', [
            'record' => $record,
            'event' => 'check_in',
        ]))->assertOk();

        $this->assertDatabaseMissing('attendance_records', ['id' => $record->id]);
    }

    public function test_a_punch_registered_from_the_clock_is_not_flagged_as_manual(): void
    {
        $this->giveEmployeeTheMorningSchedule();

        $this->actingAs($this->employee)
            ->postJson('/asistencia/reloj', ['event' => 'check_in'])
            ->assertOk();

        $record = AttendanceRecord::firstOrFail();

        $this->assertFalse($record->isManualPunch('check_in'));
        $this->assertFalse(collect($record->punches())->firstWhere('key', 'check_in')['manual']);
    }

    public function test_removing_the_check_in_leaves_the_day_without_a_present_status(): void
    {
        $this->giveEmployeeTheMorningSchedule();

        $record = AttendanceRecord::create($this->attendancePayload([
            'date' => '2026-12-04',
            'check_in' => '08:00',
            'check_out' => '17:00',
            'status' => AttendanceRecord::STATUS_PRESENT,
        ]));

        $this->deleteJson(route('incidents.attendance.punch.destroy', [
            'record' => $record,
            'event' => 'check_in',
        ]))->assertOk()
            ->assertJsonPath('record.check_in', null)
            ->assertJsonPath('record.check_out', '17:00')
            ->assertJsonPath('record.status', AttendanceRecord::STATUS_INCOMPLETE)
            ->assertJsonPath('record.status_label', 'Sin entrada');

        $this->assertDatabaseHas('attendance_records', [
            'id' => $record->id,
            'status' => AttendanceRecord::STATUS_INCOMPLETE,
        ]);
    }

    public function test_removing_the_last_punch_deletes_the_day(): void
    {
        $this->giveEmployeeTheMorningSchedule();

        $record = AttendanceRecord::create($this->attendancePayload([
            'date' => '2026-12-04',
            'check_in' => '08:00',
            'check_out' => null,
            'status' => AttendanceRecord::STATUS_PRESENT,
        ]));

        $this->deleteJson(route('incidents.attendance.punch.destroy', [
            'record' => $record,
            'event' => 'check_in',
        ]))->assertOk()->assertJsonPath('deleted_id', $record->id);

        $this->assertDatabaseMissing('attendance_records', ['id' => $record->id]);
    }
}
