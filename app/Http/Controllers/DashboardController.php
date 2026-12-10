<?php

namespace App\Http\Controllers;

use App\Models\AttendanceRecord;
use App\Models\Holiday;
use App\Models\Incident;
use App\Models\PayrollPeriod;
use App\Models\PayrollSetting;
use App\Models\Role;
use App\Models\Schedule;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    /**
     * Show the administrative dashboard.
     */
    public function __invoke(Request $request): View
    {
        $user = $request->user();
        $today = CarbonImmutable::today();

        $settings = PayrollSetting::current();
        $period = PayrollPeriod::forDate($settings, $today);

        $periodIncidents = Incident::query()
            ->where('type', '!=', Incident::TYPE_RETARDO)
            ->whereBetween('occurred_on', [$period->start->toDateString(), $period->end->toDateString()])
            ->get();

        $todayAttendance = AttendanceRecord::query()
            ->whereDate('date', $today->toDateString())
            ->get();

        $upcomingHolidays = Holiday::query()
            ->whereDate('date', '>=', $today->toDateString())
            ->orderBy('date')
            ->take(3)
            ->get();

        // Lateness is derived from the attendance check-in, the schedule and the tolerance.
        // A retardo removed by hand (late_waived) no longer counts.
        $lateRecords = AttendanceRecord::query()
            ->with('user.schedule.days')
            ->whereBetween('date', [$period->start->toDateString(), $period->end->toDateString()])
            ->get()
            ->filter(fn (AttendanceRecord $record): bool => $record->lateExceedsFor(
                $record->user->scheduleDayFor($record->date),
                $settings->toleranceMinutes(),
            ));

        $retardoMinutes = (int) $lateRecords->sum(fn (AttendanceRecord $record): int => $this->lateMinutes($record));

        return view('dashboard', [
            'user' => $user,
            'todayLabel' => ucfirst($today->locale('es')->isoFormat('dddd D [de] MMMM [de] YYYY')),
            'lastLoginLabel' => $user->last_login_at?->format('d/m/Y H:i'),
            'period' => [
                'label' => $period->label(),
                'frequency' => $settings->frequencyLabel(),
            ],
            'stats' => [
                'users' => User::query()->count(),
                'activeUsers' => User::query()->where('status', User::STATUS_ACTIVE)->count(),
                'withAccess' => User::query()->where('has_system_access', true)->count(),
                'roles' => Role::query()->count(),
                'schedules' => Schedule::query()->count(),
            ],
            'incidentSummary' => [
                'total' => $periodIncidents->count(),
                'retardos' => $lateRecords->count(),
                'retardoMinutes' => $retardoMinutes,
                'retardoMinutesLabel' => $this->durationLabel($retardoMinutes),
                'faltas' => $periodIncidents->where('type', Incident::TYPE_FALTA)->count(),
                'permisos' => $periodIncidents->whereIn('type', [
                    Incident::TYPE_PERMISO_CON_GOCE,
                    Incident::TYPE_PERMISO_SIN_GOCE,
                    Incident::TYPE_VACACIONES,
                    Incident::TYPE_INCAPACIDAD_LABORAL,
                    Incident::TYPE_INCAPACIDAD_GENERAL,
                ])->count(),
                'pendientes' => $periodIncidents->where('status', Incident::STATUS_PENDING)->count(),
            ],
            'attendanceToday' => [
                'total' => $todayAttendance->count(),
                'present' => $todayAttendance->where('status', AttendanceRecord::STATUS_PRESENT)->count(),
                'late' => $todayAttendance->where('status', AttendanceRecord::STATUS_LATE)->count(),
                'absent' => $todayAttendance->where('status', AttendanceRecord::STATUS_ABSENT)->count(),
            ],
            'upcomingHolidays' => $upcomingHolidays
                ->map(function (Holiday $holiday) use ($today): array {
                    $time = CarbonImmutable::instance($holiday->date)->startOfDay();
                    $daysUntil = (int) $today->diffInDays($time);

                    return [
                        'name' => $holiday->name,
                        'day' => $time->format('d'),
                        'month' => str_replace('.', '', $time->locale('es')->isoFormat('MMM')),
                        'weekday' => ucfirst($time->locale('es')->isoFormat('dddd')),
                        'date_label' => $time->format('d/m/Y'),
                        'when_label' => match (true) {
                            $daysUntil === 0 => 'Hoy',
                            $daysUntil === 1 => 'Mañana',
                            default => "En {$daysUntil} días",
                        },
                    ];
                })
                ->values()
                ->all(),
            'recentUsers' => User::query()
                ->with('role')
                ->latest()
                ->take(5)
                ->get()
                ->map(fn (User $recentUser): array => [
                    'id' => $recentUser->id,
                    'name' => $recentUser->name,
                    'initials' => $recentUser->initials(),
                    'photo_url' => $recentUser->photoUrl(),
                    'position' => $recentUser->position,
                    'role_name' => $recentUser->role?->name,
                    'status' => $recentUser->status,
                    'status_label' => $recentUser->statusLabel(),
                    'created_label' => $recentUser->created_at?->format('d/m/Y'),
                    'show_url' => route('users.show', $recentUser),
                ])
                ->values()
                ->all(),
        ]);
    }

    /**
     * Format a duration in minutes, e.g. "1 h 25 min".
     */
    /**
     * Minutes late of an attendance record against the employee schedule.
     */
    protected function lateMinutes(AttendanceRecord $record): int
    {
        return (int) ($record->lateMinutesFor($record->user->scheduleDayFor($record->date)) ?? 0);
    }

    /**
     * Human readable duration used by the dashboard cards.
     */
    protected function durationLabel(int $minutes): string
    {
        if ($minutes <= 0) {
            return '0 min';
        }

        $hours = intdiv($minutes, 60);
        $rest = $minutes % 60;

        if ($hours === 0) {
            return $rest.' min';
        }

        return $rest === 0 ? $hours.' h' : $hours.' h '.$rest.' min';
    }
}
