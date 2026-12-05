<?php

namespace Tests\Feature;

use App\Models\AttendanceRecord;
use App\Models\Incident;
use App\Models\IncidentComment;
use App\Models\PayrollSetting;
use App\Models\User;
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
    protected function islandProps(string $html): array
    {
        preg_match('/data-vue-component="incidents-module"\s+data-props="([^"]*)"/', $html, $matches);

        $this->assertNotEmpty($matches[1] ?? null, 'La página de incidencias no expone props para Vue.');

        $props = json_decode(html_entity_decode($matches[1], ENT_QUOTES), associative: true);

        $this->assertIsArray($props);

        return $props;
    }

    public function test_incidents_page_mounts_the_island_with_periods_and_records(): void
    {
        Incident::create([
            ...$this->incidentPayload(),
            'created_by' => $this->admin->id,
        ]);

        AttendanceRecord::create($this->attendancePayload());

        $html = $this->get('/incidencias')->assertOk()->getContent();
        $props = $this->islandProps($html);

        $this->assertSame('Semanal', $props['settings']['frequency_label']);
        $this->assertCount(10, $props['periods']);
        $this->assertSame('2026-11-30', $props['periods'][6]['start_date']);
        $this->assertSame('2026-12-06', $props['periods'][6]['end_date']);
        $this->assertTrue($props['periods'][6]['is_current']);
        $this->assertTrue(collect($props['incidents'])->contains(fn (array $row) => $row['user_name'] === 'Brenda Salas'));
        $this->assertTrue(collect($props['attendance'])->contains(fn (array $row) => $row['check_in'] === '09:05'));
        $this->assertNotEmpty($props['incidentTypes']);
        $this->assertSame(route('incidents.store'), $props['storeUrl']);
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
}
