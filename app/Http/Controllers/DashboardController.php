<?php

namespace App\Http\Controllers;

use App\Models\AttendanceRecord;
use App\Models\Holiday;
use App\Models\PayrollPeriod;
use App\Models\PayrollSetting;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    /**
     * Show the administrative dashboard.
     *
     * El panel es deliberadamente corto: saludo y tres accesos directos a los
     * módulos que se usan a diario. Los detalles viven en cada módulo.
     * La gráfica de tendencias de asistencia quedó archivada en `legacy/`.
     */
    public function __invoke(Request $request): View
    {
        $user = $request->user();
        $today = CarbonImmutable::today();

        $settings = PayrollSetting::current();
        $period = PayrollPeriod::forDate($settings, $today);
        $activeUsers = User::query()->where('status', User::STATUS_ACTIVE)->count();

        $todayAttendance = AttendanceRecord::query()
            ->whereDate('date', $today->toDateString())
            ->get();

        $nextHoliday = Holiday::query()
            ->whereDate('date', '>=', $today->toDateString())
            ->orderBy('date')
            ->first();

        return view('dashboard', [
            'user' => $user,
            'todayLabel' => ucfirst($today->locale('es')->isoFormat('dddd D [de] MMMM [de] YYYY')),
            'period' => [
                'label' => $period->label(),
                'frequency' => $settings->frequencyLabel(),
                'start' => $period->start->toDateString(),
                'end' => $period->end->toDateString(),
            ],
            'stats' => [
                'users' => User::query()->count(),
                'activeUsers' => $activeUsers,
                'withAccess' => User::query()->where('has_system_access', true)->count(),
            ],
            'attendanceToday' => [
                'total' => $todayAttendance->count(),
                'present' => $todayAttendance->where('status', AttendanceRecord::STATUS_PRESENT)->count(),
                'late' => $todayAttendance->where('status', AttendanceRecord::STATUS_LATE)->count(),
                'absent' => $todayAttendance->where('status', AttendanceRecord::STATUS_ABSENT)->count(),
            ],
            'nextHoliday' => $nextHoliday ? $this->presentHoliday($nextHoliday, $today) : null,
        ]);
    }

    /**
     * Datos del próximo día festivo para la tarjeta del panel.
     */
    protected function presentHoliday(Holiday $holiday, CarbonImmutable $today): array
    {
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
    }
}
