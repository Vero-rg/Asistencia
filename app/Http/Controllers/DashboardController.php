<?php

namespace App\Http\Controllers;

use App\Models\AttendanceRecord;
use App\Models\Holiday;
use App\Models\Incident;
use App\Models\PayrollPeriod;
use App\Models\PayrollSetting;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

class DashboardController extends Controller
{
    /**
     * Days covered by the absence trend (the island slices the last 7, 14 or 30).
     */
    protected const TREND_DAYS = 30;

    /**
     * Show the administrative dashboard.
     *
     * El panel es deliberadamente corto: saludo, tres accesos directos a los
     * módulos que se usan a diario y la tendencia de faltas de los últimos días.
     * Los detalles viven en cada módulo.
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
            'absenceTrend' => $this->absenceTrend($today, $activeUsers),
        ]);
    }

    /**
     * Absences ("faltas") of the last {@see self::TREND_DAYS} days, split by follow-up status.
     *
     * Un día sin registros también aparece con ceros: la gráfica necesita la serie completa
     * para dibujar la línea de la tendencia sin huecos.
     *
     * @return array{days: array<int, array<string, mixed>>, active_users: int, range: int}
     */
    protected function absenceTrend(CarbonImmutable $today, int $activeUsers): array
    {
        $start = $today->subDays(self::TREND_DAYS - 1);

        $absences = Incident::query()
            ->where('type', Incident::TYPE_FALTA)
            ->whereBetween('occurred_on', [$start->toDateString(), $today->toDateString()])
            ->get(['occurred_on', 'status'])
            ->groupBy(fn (Incident $incident): string => $incident->occurred_on->toDateString());

        $days = [];

        for ($date = $start; $date->lessThanOrEqualTo($today); $date = $date->addDays(1)) {
            /** @var Collection<int, Incident> $dayAbsences */
            $dayAbsences = $absences->get($date->toDateString(), Collection::make());

            $justified = $dayAbsences->where('status', Incident::STATUS_JUSTIFIED)->count();
            $unjustified = $dayAbsences->where('status', Incident::STATUS_REJECTED)->count();
            $pending = $dayAbsences->where('status', Incident::STATUS_PENDING)->count();

            $days[] = [
                'date' => $date->toDateString(),
                'label' => $date->locale('es')->isoFormat('ddd D'),
                'title' => ucfirst($date->locale('es')->isoFormat('dddd D [de] MMMM')),
                'is_weekend' => $date->isWeekend(),
                'justified' => $justified,
                'unjustified' => $unjustified,
                'pending' => $pending,
                'total' => $justified + $unjustified + $pending,
            ];
        }

        return [
            'days' => $days,
            'active_users' => $activeUsers,
            'range' => self::TREND_DAYS,
        ];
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
