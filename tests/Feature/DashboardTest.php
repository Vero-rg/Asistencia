<?php

namespace Tests\Feature;

use App\Models\AttendanceRecord;
use App\Models\Holiday;
use App\Models\Incident;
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

    public function test_dashboard_uses_the_sidebar_layout_and_shows_the_summary(): void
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

        // El retardo ya no se guarda como incidencia: se deriva de la entrada y el horario.
        Incident::create([
            'user_id' => $employee->id,
            'type' => Incident::TYPE_RETARDO,
            'occurred_on' => '2026-12-04',
            'minutes' => 25,
            'status' => Incident::STATUS_PENDING,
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

        $response = $this->get('/dashboard');

        $response->assertOk()
            ->assertSee('Hola, Ana Administradora')
            ->assertSee('Resumen del periodo')
            ->assertSee('Asistencia de hoy')
            ->assertSee('Próximos feriados')
            ->assertSee('Navidad')
            // Los paneles de "Usuarios recientes" y "Accesos rápidos" se retiraron del dashboard.
            ->assertDontSee('Usuarios recientes')
            ->assertDontSee('Accesos rápidos')
            ->assertSee('1 h')
            ->assertDontSee('25 min')
            ->assertSee('Nómina semanal');

        // El dashboard debe usar el layout con barra lateral, no el menú superior de Livewire.
        $response->assertDontSee('wire:id', false);
    }

    public function test_dashboard_handles_an_empty_company(): void
    {
        $this->get('/dashboard')
            ->assertOk()
            ->assertSee('Sin feriados próximos')
            ->assertSee('0');
    }
}
