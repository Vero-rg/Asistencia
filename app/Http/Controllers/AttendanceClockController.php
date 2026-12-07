<?php

namespace App\Http\Controllers;

use App\Actions\Incidents\SyncIncidentDay;
use App\Http\Requests\AttendanceClockRequest;
use App\Models\AttendanceRecord;
use App\Models\ScheduleDay;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class AttendanceClockController extends Controller
{
    /**
     * Minutes of grace time before a check-in is flagged as late.
     */
    protected const LATE_TOLERANCE_MINUTES = 10;

    /**
     * Current attendance state of the authenticated user.
     */
    public function show(Request $request): JsonResponse
    {
        return response()->json($this->state($request->user()));
    }

    /**
     * Register an attendance event for the authenticated user.
     */
    public function store(AttendanceClockRequest $request, SyncIncidentDay $syncDay): JsonResponse
    {
        $user = $request->user();
        $event = $request->string('event')->toString();
        $now = Carbon::now();
        $record = $this->todayRecord($user->getKey());

        if ($error = $this->eventError($record, $event)) {
            return response()->json(['message' => $error], 422);
        }

        $removedIncidents = $event === 'check_in'
            ? $syncDay->forAttendance($user->getKey(), $now->toDateString())
            : [];

        $record ??= new AttendanceRecord([
            'user_id' => $user->getKey(),
            'date' => $now->toDateString(),
            'status' => AttendanceRecord::STATUS_PRESENT,
        ]);

        switch ($event) {
            case 'check_in':
                $record->check_in = $now->format('H:i:s');
                $record->status = $this->checkInStatus($user, $now);
                break;

            case 'meal_out':
                $record->meal_out = $now->format('H:i:s');
                break;

            case 'meal_in':
                $record->meal_in = $now->format('H:i:s');
                break;

            case 'check_out':
                $record->check_out = $now->format('H:i:s');
                break;
        }

        $record->save();

        $message = $this->successMessage($event, $now);

        if ($removedIncidents !== []) {
            $message .= ' Se quitó '.implode(', ', array_map(
                fn (string $label): string => '«'.$label.'»',
                $removedIncidents,
            )).' de hoy.';
        }

        return response()->json([
            'message' => $message,
            'removed_incidents' => $removedIncidents,
            ...$this->state($user),
        ]);
    }

    /**
     * Attendance record of the authenticated user for today.
     */
    protected function todayRecord(int $userId): ?AttendanceRecord
    {
        return AttendanceRecord::where('user_id', $userId)
            ->whereDate('date', Carbon::today()->toDateString())
            ->first();
    }

    /**
     * Message for an event that cannot be registered in the current state.
     */
    protected function eventError(?AttendanceRecord $record, string $event): ?string
    {
        if ($event === 'check_in') {
            return filled($record?->check_in)
                ? 'Ya registraste tu entrada de hoy.'
                : null;
        }

        if (blank($record?->check_in)) {
            return 'Primero registra tu entrada.';
        }

        if (filled($record->check_out)) {
            return 'Tu jornada de hoy ya está cerrada.';
        }

        return match ($event) {
            'meal_out' => filled($record->meal_out) ? 'Ya registraste tu salida a comer.' : null,
            'meal_in' => filled($record->meal_in)
                ? 'Ya registraste tu regreso de comida.'
                : (blank($record->meal_out) ? 'Primero registra tu salida a comer.' : null),
            'check_out' => null,
            default => 'El tipo de registro no es válido.',
        };
    }

    /**
     * Attendance status matching the check-in time against the schedule.
     */
    protected function checkInStatus(User $user, Carbon $now): string
    {
        $day = $this->scheduleDay($user, $now);

        if (! $day?->is_working_day || blank($day->start_time)) {
            return AttendanceRecord::STATUS_PRESENT;
        }

        $limit = Carbon::parse($day->startLabel())->addMinutes(self::LATE_TOLERANCE_MINUTES);

        return $now->format('H:i') > $limit->format('H:i')
            ? AttendanceRecord::STATUS_LATE
            : AttendanceRecord::STATUS_PRESENT;
    }

    /**
     * Schedule configuration of the given user for the day of the event.
     */
    protected function scheduleDay(User $user, Carbon $now): ?ScheduleDay
    {
        $user->loadMissing('schedule.days');

        return $user->schedule?->days->firstWhere('day_of_week', $now->isoWeekday());
    }

    /**
     * Success message shown by the clock after registering an event.
     */
    protected function successMessage(string $event, Carbon $now): string
    {
        return match ($event) {
            'check_in' => 'Entrada registrada a las '.$now->format('H:i').'.',
            'meal_out' => 'Salida a comer registrada a las '.$now->format('H:i').'.',
            'meal_in' => 'Regreso de comida registrado a las '.$now->format('H:i').'.',
            'check_out' => 'Salida de jornada registrada a las '.$now->format('H:i').'.',
            default => 'Registro guardado.',
        };
    }

    /**
     * State payload consumed by the header clock island.
     *
     * @return array<string, mixed>
     */
    protected function state(User $user): array
    {
        $now = Carbon::now();
        $record = $this->todayRecord($user->getKey());
        $day = $this->scheduleDay($user, $now);

        return [
            'today_label' => ucfirst($now->locale('es')->translatedFormat('l j \d\e F Y')),
            'now' => $now->format('H:i:s'),
            'timezone' => $now->timezoneName,
            'schedule' => [
                'name' => $user->schedule?->name,
                'time_range' => $day?->is_working_day ? $day->timeRangeLabel() : null,
                'is_working_day' => (bool) $day?->is_working_day,
            ],
            'record' => [
                'date' => $now->toDateString(),
                'check_in' => $record?->checkInLabel(),
                'meal_out' => $record?->mealOutLabel(),
                'meal_in' => $record?->mealInLabel(),
                'check_out' => $record?->checkOutLabel(),
                'status' => $record?->status,
                'status_label' => $record?->statusLabel(),
            ],
            'steps' => $this->steps($record),
            'actions' => $this->availableActions($record),
            'next_action' => $this->nextAction($record),
            'store_url' => route('attendance.clock.store'),
        ];
    }

    /**
     * Timeline of the four attendance events of the day.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function steps(?AttendanceRecord $record): array
    {
        $steps = [
            'check_in' => ['Registrar entrada', 'Inicio de la jornada'],
            'meal_out' => ['Salida a comer', 'Inicio del tiempo de comida'],
            'meal_in' => ['Regreso de comida', 'Fin del tiempo de comida'],
            'check_out' => ['Salida de jornada', 'Fin de la jornada'],
        ];

        return collect($steps)
            ->map(fn (array $labels, string $key) => [
                'key' => $key,
                'label' => $labels[0],
                'description' => $labels[1],
                'time' => $record?->{$key} ? substr((string) $record->{$key}, 0, 5) : null,
            ])
            ->values()
            ->all();
    }

    /**
     * Events that can be registered right now, in the recommended order.
     *
     * @return array<int, array<string, string>>
     */
    protected function availableActions(?AttendanceRecord $record): array
    {
        if (blank($record?->check_in)) {
            return [$this->action('check_in', 'Registrar entrada', 'Comienza tu jornada de hoy.')];
        }

        if (filled($record->check_out)) {
            return [];
        }

        if (blank($record->meal_out)) {
            return [
                $this->action('meal_out', 'Salida a comer', 'Pausa para tu tiempo de comida.'),
                $this->action('check_out', 'Salida de jornada', 'Termina el día sin pausa de comida.'),
            ];
        }

        if (blank($record->meal_in)) {
            return [
                $this->action('meal_in', 'Entrada de comida', 'Retoma tus actividades.'),
                $this->action('check_out', 'Salida de jornada', 'Cierra tu jornada de hoy.'),
            ];
        }

        return [$this->action('check_out', 'Salida de jornada', 'Cierra tu jornada de hoy.')];
    }

    /**
     * Next event the user is expected to register.
     */
    protected function nextAction(?AttendanceRecord $record): ?string
    {
        return $this->availableActions($record)[0]['value'] ?? null;
    }

    /**
     * Shape a single clock action.
     *
     * @return array<string, string>
     */
    protected function action(string $value, string $label, string $description): array
    {
        return compact('value', 'label', 'description');
    }
}
