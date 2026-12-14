<?php

namespace Database\Seeders;

use App\Models\Incident;
use App\Models\IncidentComment;
use App\Models\PayrollPeriod;
use App\Models\PayrollSetting;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Schedule;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Empties the operational data and leaves a minimal set of records for testing.
 *
 * Result:
 *  - Two roles: "Administrador" (every permission) and "Empleado" (read only).
 *  - One schedule: Monday to Friday, 06:00 – 08:00, assigned to both users.
 *  - Two accounts: the administrative user from config/admin.php and one employee.
 *  - Payroll settings left as a weekly period anchored on this week's Monday,
 *    which is what the payroll module reads (periods are derived, not stored).
 *  - Two incidents per user, placed on the working days of the current week.
 *
 * The permission catalogue in `permissions` is created by its migration, so it is
 * kept intact; only the role assignments are rebuilt.
 *
 * DESTRUCTIVE: it wipes users, attendance, incidents, schedules, holidays, roles
 * and payroll settings. Run it with:
 *
 *     php artisan db:seed --class=TestDataSeeder
 */
class TestDataSeeder extends Seeder
{
    /**
     * Email of the employee account.
     */
    public const EMPLOYEE_EMAIL = 'empleado@asistencia.test';

    /**
     * Password of the employee account.
     */
    public const EMPLOYEE_PASSWORD = 'Empleado1234!';

    /**
     * Name of the testing schedule.
     */
    public const SCHEDULE_NAME = 'Matutino 6 a 8';

    /**
     * Start time of the testing schedule.
     */
    public const SCHEDULE_START = '06:00';

    /**
     * End time of the testing schedule.
     */
    public const SCHEDULE_END = '08:00';

    /**
     * Week days worked by the testing schedule (ISO: 1 = Monday).
     *
     * @var array<int, int>
     */
    public const WORKING_DAYS = [1, 2, 3, 4, 5];

    /**
     * Seed the testing data.
     */
    public function run(): void
    {
        $this->cleanDatabase();

        $roles = $this->seedRoles();
        $schedule = $this->seedSchedule();
        [$admin, $employee] = $this->seedUsers($roles, $schedule);
        $settings = $this->seedPayroll();
        $this->seedIncidents($admin, $employee);

        $period = PayrollPeriod::forDate($settings, CarbonImmutable::today());

        $this->command?->info('Base de datos limpia y lista para pruebas.');
        $this->command?->info('Roles: Administrador (todos los permisos) y Empleado.');
        $this->command?->info('Horario: '.$schedule->label().' para ambos usuarios.');
        $this->command?->info("Administrador: {$admin->email} / ".config('admin.password'));
        $this->command?->info('Empleado: '.self::EMPLOYEE_EMAIL.' / '.self::EMPLOYEE_PASSWORD);
        $this->command?->info('Nómina: '.$period->label().' ('.$period->statusLabel().').');
    }

    /**
     * Remove every operational row, keeping the schema and the permission catalogue.
     */
    protected function cleanDatabase(): void
    {
        $tables = [
            'incident_comments',
            'incidents',
            'attendance_records',
            'holidays',
            'users',
            'schedule_days',
            'schedules',
            'permission_role',
            'roles',
            'payroll_settings',
            'passkeys',
            'password_reset_tokens',
            'sessions',
        ];

        Schema::disableForeignKeyConstraints();

        foreach ($tables as $table) {
            if (Schema::hasTable($table)) {
                DB::table($table)->truncate();
            }
        }

        Schema::enableForeignKeyConstraints();
    }

    /**
     * Rebuild the administrator and employee roles.
     *
     * @return array<string, Role>
     */
    protected function seedRoles(): array
    {
        $admin = Role::create([
            'name' => 'Administrador',
            'slug' => 'admin',
            'description' => 'Control total del sistema y de todos los módulos.',
        ]);

        $employee = Role::create([
            'name' => 'Empleado',
            'slug' => 'empleado',
            'description' => 'Acceso a su propio registro de asistencia.',
        ]);

        $permissions = Permission::query()->pluck('id')->all();

        $admin->permissions()->sync($permissions);

        $employee->permissions()->sync(
            Permission::query()
                ->whereIn('key', ['incidents.view', 'schedules.view', 'holidays.view'])
                ->pluck('id')
                ->all(),
        );

        if ($permissions === []) {
            $this->command?->warn('La tabla `permissions` está vacía: ejecuta `php artisan migrate` antes de este seeder.');
        }

        return ['admin' => $admin, 'empleado' => $employee];
    }

    /**
     * Create the Monday to Friday schedule with its weekly configuration.
     */
    protected function seedSchedule(): Schedule
    {
        $schedule = Schedule::create([
            'name' => self::SCHEDULE_NAME,
            'start_time' => self::SCHEDULE_START,
            'end_time' => self::SCHEDULE_END,
            'is_active' => true,
        ]);

        foreach (range(1, 7) as $dayOfWeek) {
            $isWorkingDay = in_array($dayOfWeek, self::WORKING_DAYS, true);

            $schedule->days()->create([
                'day_of_week' => $dayOfWeek,
                'is_working_day' => $isWorkingDay,
                'start_time' => $isWorkingDay ? self::SCHEDULE_START : null,
                'end_time' => $isWorkingDay ? self::SCHEDULE_END : null,
                'break_minutes' => 0,
            ]);
        }

        return $schedule;
    }

    /**
     * Create the administrative and employee accounts on the testing schedule.
     *
     * @param  array<string, Role>  $roles
     * @return array<int, User>
     */
    protected function seedUsers(array $roles, Schedule $schedule): array
    {
        $admin = User::create([
            'name' => config('admin.name'),
            'email' => config('admin.email'),
            'password' => config('admin.password'),
            'email_verified_at' => now(),
            'employee_number' => 'ADMIN-001',
            'hire_date' => now()->subYear()->toDateString(),
            'position' => 'Administrador del sistema',
            'schedule_id' => $schedule->id,
            'status' => User::STATUS_ACTIVE,
            'has_system_access' => true,
            'role_id' => $roles['admin']->id,
        ]);

        $employee = User::create([
            'name' => 'Empleado de Pruebas',
            'email' => self::EMPLOYEE_EMAIL,
            'password' => self::EMPLOYEE_PASSWORD,
            'email_verified_at' => now(),
            'employee_number' => 'EMP-0001',
            'hire_date' => now()->subMonths(6)->toDateString(),
            'position' => 'Auxiliar administrativo',
            'schedule_id' => $schedule->id,
            'status' => User::STATUS_ACTIVE,
            'has_system_access' => true,
            'role_id' => $roles['empleado']->id,
        ]);

        return [$admin, $employee];
    }

    /**
     * Configure the payroll so the current week is an open period.
     */
    protected function seedPayroll(): PayrollSetting
    {
        return PayrollSetting::create([
            'frequency' => PayrollSetting::FREQUENCY_WEEKLY,
            'anchor_date' => CarbonImmutable::today()->startOfWeek()->toDateString(),
            'payment_weekday' => 5,
            'tolerance_minutes' => PayrollSetting::DEFAULT_TOLERANCE_MINUTES,
        ]);
    }

    /**
     * Place incidents on the working days of the current week for both users.
     */
    protected function seedIncidents(User $admin, User $employee): void
    {
        $days = $this->currentWeekWorkdays();

        if ($days->isEmpty()) {
            return;
        }

        $agenda = [
            [
                'user' => $admin,
                'items' => [
                    [
                        'type' => Incident::TYPE_PERMISO_CON_GOCE,
                        'status' => Incident::STATUS_JUSTIFIED,
                        'reason' => 'Cita médica en el IMSS.',
                        'comments' => ['Se recibió el comprobante de la cita.'],
                    ],
                    [
                        'type' => Incident::TYPE_VACACIONES,
                        'status' => Incident::STATUS_PENDING,
                        'reason' => 'Solicitud de un día de vacaciones.',
                        'comments' => [],
                    ],
                ],
            ],
            [
                'user' => $employee,
                'items' => [
                    [
                        'type' => Incident::TYPE_FALTA,
                        'status' => Incident::STATUS_PENDING,
                        'reason' => 'No se presentó y no avisó.',
                        'comments' => ['Se le llamó por teléfono sin respuesta.'],
                    ],
                    [
                        'type' => Incident::TYPE_PERMISO_SIN_GOCE,
                        'status' => Incident::STATUS_JUSTIFIED,
                        'reason' => 'Asunto familiar.',
                        'comments' => [],
                    ],
                ],
            ],
        ];

        foreach ($agenda as $entry) {
            /** @var User $user */
            $user = $entry['user'];

            foreach ($entry['items'] as $index => $item) {
                $incident = Incident::create([
                    'user_id' => $user->id,
                    'type' => $item['type'],
                    'occurred_on' => $days[$index % $days->count()]->toDateString(),
                    'minutes' => null,
                    'reason' => $item['reason'],
                    'status' => $item['status'],
                    'created_by' => $admin->id,
                ]);

                foreach ($item['comments'] as $body) {
                    IncidentComment::create([
                        'incident_id' => $incident->id,
                        'user_id' => $admin->id,
                        'body' => $body,
                    ]);
                }
            }
        }
    }

    /**
     * Working days of the current week that have already happened.
     *
     * @return Collection<int, CarbonImmutable>
     */
    protected function currentWeekWorkdays(): Collection
    {
        $today = CarbonImmutable::today();
        $monday = $today->startOfWeek();

        return collect(self::WORKING_DAYS)
            ->map(fn (int $dayOfWeek): CarbonImmutable => $monday->addDays($dayOfWeek - 1))
            ->filter(fn (CarbonImmutable $date): bool => $date->lessThanOrEqualTo($today))
            ->values();
    }
}
