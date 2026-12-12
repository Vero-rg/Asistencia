<?php

namespace Tests\Feature;

use App\Models\AttendanceRecord;
use App\Models\Holiday;
use App\Models\Incident;
use App\Models\PayrollPeriod;
use App\Models\PayrollSetting;
use App\Models\Role;
use App\Models\Schedule;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Database\Seeders\ScheduleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected Schedule $schedule;

    protected Role $role;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Carbon::setTestNow(Carbon::parse('2026-12-04 10:00:00'));

        $this->seed([RoleSeeder::class, ScheduleSeeder::class]);

        $this->schedule = Schedule::firstOrFail();
        $this->role = Role::where('slug', 'empleado')->firstOrFail();

        $this->admin = User::factory()->create([
            'name' => 'Ana Administradora',
            'status' => User::STATUS_ACTIVE,
            'has_system_access' => true,
        ]);

        $this->actingAs($this->admin);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_dashboard_shows_the_greeting_and_the_three_shortcuts(): void
    {
        $employee = User::factory()->create([
            'name' => 'Brenda Salas',
            'employee_number' => 'EMP-777',
            'position' => 'Recepcionista',
            'schedule_id' => $this->schedule->id,
            'role_id' => $this->role->id,
            'has_system_access' => true,
            'status' => User::STATUS_ACTIVE,
        ]);

        AttendanceRecord::create([
            'user_id' => $employee->id,
            'date' => '2026-12-04',
            'check_in' => '09:00',
            'check_out' => '18:00',
            'status' => AttendanceRecord::STATUS_PRESENT,
        ]);

        Holiday::create([
            'name' => 'Navidad',
            'date' => '2026-12-25',
            'type' => Holiday::TYPE_FEDERAL,
        ]);

        $settings = PayrollSetting::current();
        $period = PayrollPeriod::forDate($settings, Carbon::parse('2026-12-04'));

        $response = $this->get('/dashboard');

        $response->assertOk()
            ->assertSee('Hola, Ana Administradora')
            ->assertSee('Nómina semanal')
            ->assertSee('Usuarios')
            ->assertSee('Asistencias')
            ->assertSee('Próximo feriado')
            ->assertSee('Navidad')
            // Cada tarjeta lleva al módulo correspondiente.
            ->assertSee(route('users.index', ['estatus' => 'active']), false)
            ->assertSee(route('incidents.period', [
                'start' => $period->start->toDateString(),
                'end' => $period->end->toDateString(),
            ]), false)
            ->assertSee(route('holidays.index'), false)
            // El panel quedó reducido al saludo y tres accesos directos.
            ->assertDontSee('Resumen del periodo')
            ->assertDontSee('Accesos rápidos')
            ->assertDontSee('Usuarios recientes');

        // El dashboard debe usar el layout con barra lateral, no el menú superior de Livewire.
        $response->assertDontSee('wire:id', false);
    }

    public function test_dashboard_shows_the_absence_trend_of_the_last_days(): void
    {
        $employee = User::factory()->create([
            'name' => 'Brenda Salas',
            'employee_number' => 'EMP-777',
            'position' => 'Recepcionista',
            'schedule_id' => $this->schedule->id,
            'role_id' => $this->role->id,
            'has_system_access' => true,
            'status' => User::STATUS_ACTIVE,
        ]);

        Incident::create([
            'user_id' => $employee->id,
            'type' => Incident::TYPE_FALTA,
            'occurred_on' => '2026-12-02',
            'status' => Incident::STATUS_JUSTIFIED,
        ]);

        Incident::create([
            'user_id' => $employee->id,
            'type' => Incident::TYPE_FALTA,
            'occurred_on' => '2026-12-04',
            'status' => Incident::STATUS_REJECTED,
        ]);

        $props = $this->islandProps($this->get('/dashboard')->assertOk()->getContent());

        $this->assertSame(30, count($props['days']));
        $this->assertSame(2, $props['activeUsers']);

        $days = collect($props['days'])->keyBy('date');

        $this->assertSame(1, $days['2026-12-02']['justified']);
        $this->assertSame(0, $days['2026-12-03']['total']);
        $this->assertSame(1, $days['2026-12-04']['unjustified']);
        $this->assertNotSame('', $days['2026-12-04']['label']);
    }

    /**
     * Props of the absence trend island que Blade entrega a Vue.
     *
     * @return array<string, mixed>
     */
    protected function islandProps(string $html): array
    {
        preg_match('/data-vue-component="absence-trend"\s+data-props="([^"]*)"/', $html, $matches);

        $this->assertNotEmpty($matches[1] ?? null, 'El panel no expone props para la gráfica de faltas.');

        $props = json_decode(html_entity_decode($matches[1], ENT_QUOTES), associative: true);

        $this->assertIsArray($props);

        return $props;
    }

    public function test_dashboard_handles_an_empty_company(): void
    {
        $this->get('/dashboard')
            ->assertOk()
            ->assertSee('Sin feriados próximos')
            ->assertSee('0');
    }
}
