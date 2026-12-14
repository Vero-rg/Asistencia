<?php

namespace Database\Seeders;

use App\Models\AttendanceRecord;
use App\Models\Holiday;
use App\Models\Incident;
use App\Models\IncidentComment;
use App\Models\PayrollSetting;
use App\Models\Role;
use App\Models\Schedule;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;

/**
 * Fictional staff, attendance, incidents and holidays used to demo the system.
 *
 * Every account created here is identifiable: it uses the @demo.test domain and
 * the shared password, so the demo data can be removed in one step with:
 *
 *     php artisan tinker --execute="App\Models\User::where('email', 'like', '%@demo.test')->delete()"
 *
 * The seeder is idempotent: running it again updates the same rows instead of
 * duplicating them.
 */
class DemoDataSeeder extends Seeder
{
    /**
     * Domain used by the fictional accounts.
     */
    public const EMAIL_DOMAIN = 'demo.test';

    /**
     * Password shared by every demo account.
     */
    public const PASSWORD = 'Demo1234!';

    /**
     * Weeks of attendance history generated before the current week.
     */
    public const WEEKS_OF_HISTORY = 3;

    /**
     * Effective lateness tolerance, taken from the payroll settings.
     */
    protected int $tolerance = PayrollSetting::DEFAULT_TOLERANCE_MINUTES;

    /**
     * Whether the demo retardo removed by hand was already placed.
     */
    protected bool $waivedApplied = false;

    /**
     * Seed the demo data.
     */
    public function run(): void
    {
        $this->call([
            RoleSeeder::class,
            ScheduleSeeder::class,
            AdminUserSeeder::class,
        ]);

        $this->tolerance = PayrollSetting::current()->toleranceMinutes();

        $admin = User::query()->where('email', config('admin.email'))->first();
        $schedules = Schedule::query()->get()->keyBy('name');
        $roles = Role::query()->pluck('id', 'slug');

        $users = [];
        $absences = $this->absences();

        foreach ($this->people() as $index => $person) {
            $user = User::updateOrCreate(
                ['email' => $person['email']],
                [
                    'name' => $person['name'],
                    'employee_number' => $person['employee_number'],
                    'hire_date' => $person['hire_date'],
                    'position' => $person['position'],
                    'schedule_id' => $schedules[$person['schedule']]->id ?? null,
                    'status' => $person['status'],
                    'has_system_access' => $person['access'],
                    'role_id' => $roles[$person['role']] ?? null,
                    'email_verified_at' => now(),
                    'password' => self::PASSWORD,
                ],
            );

            $users[$person['email']] = $user;

            $this->seedAttendance($user, $index, $absences[$person['email']] ?? []);
        }

        $this->seedIncidents($users, $absences, $admin);
        $this->seedHolidays();

        $this->command?->info('Datos de demostración listos: '.count($users).' colaboradores ficticios.');
        $this->command?->info('Empleado: ana.ramirez@'.self::EMAIL_DOMAIN.' / '.self::PASSWORD);
        $this->command?->info('Supervisora: diana.fuentes@'.self::EMAIL_DOMAIN.' / '.self::PASSWORD);
    }

    /**
     * Fictional staff of the company.
     *
     * @return array<int, array<string, string|bool>>
     */
    protected function people(): array
    {
        return [
            [
                'name' => 'Ana Sofía Ramírez Luna',
                'email' => 'ana.ramirez@'.self::EMAIL_DOMAIN,
                'employee_number' => 'EMP-1001',
                'position' => 'Analista de compras',
                'schedule' => 'Matutino',
                'role' => 'empleado',
                'access' => true,
                'status' => User::STATUS_ACTIVE,
                'hire_date' => '2021-02-15',
            ],
            [
                'name' => 'Carlos Alberto Méndez Rivas',
                'email' => 'carlos.mendez@'.self::EMAIL_DOMAIN,
                'employee_number' => 'EMP-1002',
                'position' => 'Auxiliar de almacén',
                'schedule' => 'Matutino',
                'role' => 'empleado',
                'access' => false,
                'status' => User::STATUS_ACTIVE,
                'hire_date' => '2022-07-04',
            ],
            [
                'name' => 'Diana Laura Fuentes Ortega',
                'email' => 'diana.fuentes@'.self::EMAIL_DOMAIN,
                'employee_number' => 'EMP-1003',
                'position' => 'Coordinadora de logística',
                'schedule' => 'Matutino',
                'role' => 'supervisor',
                'access' => true,
                'status' => User::STATUS_ACTIVE,
                'hire_date' => '2019-09-02',
            ],
            [
                'name' => 'Emiliano Cruz Salgado',
                'email' => 'emiliano.cruz@'.self::EMAIL_DOMAIN,
                'employee_number' => 'EMP-1004',
                'position' => 'Técnico de mantenimiento',
                'schedule' => 'Vespertino',
                'role' => 'empleado',
                'access' => false,
                'status' => User::STATUS_ACTIVE,
                'hire_date' => '2023-01-16',
            ],
            [
                'name' => 'Fernanda Itzel Navarro Vega',
                'email' => 'fernanda.navarro@'.self::EMAIL_DOMAIN,
                'employee_number' => 'EMP-1005',
                'position' => 'Recepcionista',
                'schedule' => 'Matutino',
                'role' => 'empleado',
                'access' => false,
                'status' => User::STATUS_ACTIVE,
                'hire_date' => '2020-11-09',
            ],
            [
                'name' => 'Gabriel Ortega Pineda',
                'email' => 'gabriel.ortega@'.self::EMAIL_DOMAIN,
                'employee_number' => 'EMP-1006',
                'position' => 'Contador',
                'schedule' => 'Matutino',
                'role' => 'empleado',
                'access' => false,
                'status' => User::STATUS_ACTIVE,
                'hire_date' => '2018-05-21',
            ],
            [
                'name' => 'Hilda Mariana Quintero Rosas',
                'email' => 'hilda.quintero@'.self::EMAIL_DOMAIN,
                'employee_number' => 'EMP-1007',
                'position' => 'Gerente de operaciones',
                'schedule' => 'Matutino',
                'role' => 'supervisor',
                'access' => false,
                'status' => User::STATUS_ACTIVE,
                'hire_date' => '2017-03-06',
            ],
            [
                'name' => 'Iván Alejandro Castañeda Mora',
                'email' => 'ivan.castaneda@'.self::EMAIL_DOMAIN,
                'employee_number' => 'EMP-1008',
                'position' => 'Guardia de seguridad',
                'schedule' => 'Nocturno',
                'role' => 'empleado',
                'access' => false,
                'status' => User::STATUS_ACTIVE,
                'hire_date' => '2022-10-10',
            ],
            [
                'name' => 'Julia Elena Bermúdez Cárdenas',
                'email' => 'julia.bermudez@'.self::EMAIL_DOMAIN,
                'employee_number' => 'EMP-1009',
                'position' => 'Auxiliar de limpieza',
                'schedule' => 'Vespertino',
                'role' => 'empleado',
                'access' => false,
                'status' => User::STATUS_INACTIVE,
                'hire_date' => '2019-06-17',
            ],
        ];
    }

    /**
     * Absences of the demo staff, keyed by email.
     *
     * Dates are resolved around the current week so the demo always shows recent
     * activity, no matter when the seeder is executed.
     *
     * @return array<string, array<int, array<string, mixed>>>
     */
    protected function absences(): array
    {
        $monday = CarbonImmutable::today()->startOfWeek();

        return [
            'ana.ramirez@'.self::EMAIL_DOMAIN => [
                [
                    'type' => Incident::TYPE_DESCANSO,
                    'date' => $monday->subWeek()->addDays(5),
                    'reason' => 'Descanso programado por rol de guardias.',
                    'status' => Incident::STATUS_JUSTIFIED,
                ],
            ],
            'carlos.mendez@'.self::EMAIL_DOMAIN => [
                [
                    'type' => Incident::TYPE_FALTA,
                    'date' => $monday->subWeek()->addDay(),
                    'reason' => 'No se presentó a laborar y no entregó justificante.',
                    'status' => Incident::STATUS_REJECTED,
                    'comments' => [
                        'Se le contactó por teléfono y no respondió.',
                    ],
                ],
                [
                    'type' => Incident::TYPE_FALTA,
                    'date' => $monday->subWeek()->addDays(3),
                    'reason' => 'Falta justificada con comprobante del ISSSTE.',
                    'status' => Incident::STATUS_JUSTIFIED,
                ],
            ],
            'diana.fuentes@'.self::EMAIL_DOMAIN => [
                [
                    'type' => Incident::TYPE_PERMISO_SIN_GOCE,
                    'date' => $monday->subWeek()->addDays(4),
                    'reason' => 'Asunto familiar sin goce de sueldo.',
                    'status' => Incident::STATUS_JUSTIFIED,
                ],
            ],
            'emiliano.cruz@'.self::EMAIL_DOMAIN => [
                [
                    'type' => Incident::TYPE_PERMISO_CON_GOCE,
                    'date' => $monday->addDay(),
                    'reason' => 'Trámite personal ante el Registro Civil.',
                    'status' => Incident::STATUS_PENDING,
                ],
            ],
            'fernanda.navarro@'.self::EMAIL_DOMAIN => [
                [
                    'type' => Incident::TYPE_PERMISO_CON_GOCE,
                    'date' => $monday->subWeek()->addDays(2),
                    'reason' => 'Consulta médica en el IMSS.',
                    'status' => Incident::STATUS_JUSTIFIED,
                ],
            ],
            'gabriel.ortega@'.self::EMAIL_DOMAIN => [
                [
                    'type' => Incident::TYPE_VACACIONES,
                    'date' => $monday->subWeek()->addDays(3),
                    'reason' => 'Periodo vacacional autorizado (día 1 de 6).',
                    'status' => Incident::STATUS_JUSTIFIED,
                ],
                [
                    'type' => Incident::TYPE_VACACIONES,
                    'date' => $monday->subWeek()->addDays(4),
                    'reason' => 'Periodo vacacional autorizado (día 2 de 6).',
                    'status' => Incident::STATUS_JUSTIFIED,
                ],
            ],
            'hilda.quintero@'.self::EMAIL_DOMAIN => [
                [
                    'type' => Incident::TYPE_INCAPACIDAD_LABORAL,
                    'date' => $monday->addDay(),
                    'reason' => 'Incapacidad por riesgo de trabajo, folio 4582.',
                    'status' => Incident::STATUS_JUSTIFIED,
                    'comments' => [
                        'Se recibió el original del formato de incapacidad.',
                        'Pendiente el alta médica para reincorporarse.',
                    ],
                ],
            ],
            'ivan.castaneda@'.self::EMAIL_DOMAIN => [
                [
                    'type' => Incident::TYPE_INCAPACIDAD_GENERAL,
                    'date' => $monday,
                    'reason' => 'Incapacidad médica por tres días.',
                    'status' => Incident::STATUS_PENDING,
                ],
            ],
        ];
    }

    /**
     * Attendance of the last weeks for one collaborator.
     *
     * Absence incidents replace the attendance of the day, exactly like the
     * application does when an absence is captured.
     *
     * @param  array<int, array<string, mixed>>  $absences
     */
    protected function seedAttendance(User $user, int $index, array $absences): void
    {
        if (! $user->isActive()) {
            return;
        }

        $absentDates = collect($absences)
            ->filter(fn (array $absence): bool => in_array($absence['type'], Incident::ABSENCE_TYPES, true))
            ->map(fn (array $absence): string => $absence['date']->toDateString())
            ->all();

        $firstDay = CarbonImmutable::today()->startOfWeek()->subWeeks(self::WEEKS_OF_HISTORY);
        $lastDay = CarbonImmutable::today();

        for ($date = $firstDay; $date->lessThanOrEqualTo($lastDay); $date = $date->addDay()) {
            if (in_array($date->toDateString(), $absentDates, true)) {
                continue;
            }

            $day = $user->scheduleDayFor($date);

            if (! $day?->is_working_day || blank($day->start_time)) {
                continue;
            }

            if (Holiday::query()->whereDate('date', $date->toDateString())->exists()) {
                continue;
            }

            $checkIn = CarbonImmutable::createFromFormat('H:i', $this->shortTime($day->start_time))
                ->addMinutes($this->lateMinutes($date, $index));
            $mealOut = $checkIn->addMinutes(240);
            $mealIn = $mealOut->addMinutes(max(0, (int) $day->break_minutes));
            $checkOut = CarbonImmutable::createFromFormat('H:i', $this->shortTime($day->end_time ?: $day->start_time))
                ->addMinutes($this->overtimeMinutes($date, $index));

            $record = new AttendanceRecord([
                'user_id' => $user->id,
                'date' => $date->toDateString(),
                'check_in' => $checkIn->format('H:i:s'),
                'meal_out' => $mealOut->format('H:i:s'),
                'meal_in' => $mealIn->format('H:i:s'),
                'check_out' => $checkOut->format('H:i:s'),
            ]);

            $lateWaived = $index === 1
                && ! $this->waivedApplied
                && $record->lateExceedsFor($day, $this->tolerance);

            $this->waivedApplied = $this->waivedApplied || $lateWaived;

            $record->late_waived = $lateWaived;
            $record->status = $record->derivedStatus($day, $this->tolerance);

            AttendanceRecord::updateOrCreate(
                ['user_id' => $user->id, 'date' => $date->toDateString()],
                [
                    'check_in' => $checkIn->format('H:i:s'),
                    'meal_out' => $mealOut->format('H:i:s'),
                    'meal_in' => $mealIn->format('H:i:s'),
                    'check_out' => $checkOut->format('H:i:s'),
                    'status' => $record->status,
                    'late_waived' => $lateWaived,
                    'notes' => $lateWaived
                        ? 'Retardo quitado por acuerdo con la supervisión.'
                        : $this->note($date, $index),
                ],
            );
        }
    }

    /**
     * Incidents and follow-up comments of the demo staff.
     *
     * @param  array<string, User>  $users
     * @param  array<string, array<int, array<string, mixed>>>  $absences
     */
    protected function seedIncidents(array $users, array $absences, ?User $admin): void
    {
        foreach ($absences as $email => $items) {
            $user = $users[$email] ?? null;

            if (! $user) {
                continue;
            }

            foreach ($items as $item) {
                $incident = Incident::updateOrCreate(
                    [
                        'user_id' => $user->id,
                        'type' => $item['type'],
                        'occurred_on' => $item['date']->toDateString(),
                    ],
                    [
                        'minutes' => $item['minutes'] ?? null,
                        'reason' => $item['reason'],
                        'status' => $item['status'] ?? Incident::STATUS_PENDING,
                        'created_by' => $admin?->id,
                    ],
                );

                foreach ($item['comments'] ?? [] as $body) {
                    IncidentComment::firstOrCreate(
                        ['incident_id' => $incident->id, 'body' => $body],
                        ['user_id' => $admin?->id],
                    );
                }
            }
        }
    }

    /**
     * Company holidays shown in the calendar of the current year.
     */
    protected function seedHolidays(): void
    {
        $today = CarbonImmutable::today();

        $holidays = [
            [
                'name' => 'Aniversario de la empresa',
                'date' => $today->next(CarbonImmutable::MONDAY),
                'type' => Holiday::TYPE_COMPANY,
                'notes' => 'Evento institucional, labora solo personal de guardia.',
            ],
            [
                'name' => 'Inventario general',
                'date' => $today->next(CarbonImmutable::FRIDAY),
                'type' => Holiday::TYPE_COMPANY,
                'notes' => 'Cierre de almacén para conteo físico.',
            ],
            [
                'name' => 'Navidad',
                'date' => $today->month === 12 && $today->day > 25
                    ? CarbonImmutable::create($today->year + 1, 12, 25)
                    : CarbonImmutable::create($today->year, 12, 25),
                'type' => Holiday::TYPE_FEDERAL,
                'notes' => 'Descanso obligatorio (Ley Federal del Trabajo, art. 74).',
            ],
        ];

        foreach ($holidays as $holiday) {
            Holiday::updateOrCreate(
                ['date' => $holiday['date']->toDateString(), 'name' => $holiday['name']],
                [
                    'type' => $holiday['type'],
                    'source' => Holiday::SOURCE_MANUAL,
                    'notes' => $holiday['notes'],
                ],
            );
        }
    }

    /**
     * Deterministic lateness in minutes for a collaborator and date.
     */
    protected function lateMinutes(CarbonImmutable $date, int $index): int
    {
        return match (($date->dayOfYear + $index * 7) % 23) {
            0 => 4,   // llega tarde, pero dentro de la tolerancia
            5 => 18,  // retardo
            11 => 34, // retardo largo
            17 => -6, // llega antes de su hora
            default => 0,
        };
    }

    /**
     * Deterministic overtime in minutes for a collaborator and date.
     */
    protected function overtimeMinutes(CarbonImmutable $date, int $index): int
    {
        return match (($date->dayOfYear + $index * 5) % 19) {
            3 => 45,
            9 => 20,
            default => 0,
        };
    }

    /**
     * Optional note written on the attendance record.
     */
    protected function note(CarbonImmutable $date, int $index): ?string
    {
        return ($date->dayOfYear + $index) % 31 === 0 ? 'Apoyo en inventario de almacén.' : null;
    }

    /**
     * Normalize a stored time to HH:MM.
     */
    protected function shortTime(string $time): string
    {
        return substr($time, 0, 5);
    }
}
