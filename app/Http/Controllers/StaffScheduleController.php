<?php

namespace App\Http\Controllers;

use App\Http\Requests\ScheduleRequest;
use App\Models\Schedule;
use App\Models\ScheduleDay;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class StaffScheduleController extends Controller
{
    /**
     * Display the staff schedules module.
     */
    public function index(): View
    {
        $schedules = Schedule::query()
            ->with('days')
            ->withCount('users')
            ->orderBy('name')
            ->get();

        return view('schedules.index', [
            'vueProps' => [
                'schedules' => $schedules
                    ->map(fn (Schedule $schedule) => $this->presentSchedule($schedule))
                    ->values()
                    ->all(),
                'dayOptions' => ScheduleDay::options(),
                'storeUrl' => route('schedules.store'),
            ],
        ]);
    }

    /**
     * Store a newly created schedule.
     */
    public function store(ScheduleRequest $request): JsonResponse
    {
        $schedule = DB::transaction(function () use ($request): Schedule {
            $schedule = Schedule::create([
                'name' => $request->string('name')->toString(),
                'is_active' => $request->boolean('is_active'),
                ...$this->summaryTimes($request->input('days', [])),
            ]);

            $this->syncDays($schedule, $request->input('days', []));

            return $schedule;
        });

        return response()->json([
            'message' => 'Horario creado correctamente.',
            'schedule' => $this->presentSchedule($this->reloadSchedule($schedule)),
        ], 201);
    }

    /**
     * Update the given schedule.
     */
    public function update(ScheduleRequest $request, Schedule $schedule): JsonResponse
    {
        DB::transaction(function () use ($request, $schedule): void {
            $schedule->update([
                'name' => $request->string('name')->toString(),
                'is_active' => $request->boolean('is_active'),
            ]);

            $this->syncDays($schedule, $request->input('days', []));
        });

        return response()->json([
            'message' => 'Horario actualizado correctamente.',
            'schedule' => $this->presentSchedule($this->reloadSchedule($schedule)),
        ]);
    }

    /**
     * Delete the given schedule.
     */
    public function destroy(Schedule $schedule): JsonResponse
    {
        $schedule->delete();

        return response()->json([
            'message' => 'Horario eliminado correctamente.',
            'deleted_id' => $schedule->id,
        ]);
    }

    /**
     * Summary entry/exit times of the working days.
     *
     * @param  array<int, array<string, mixed>>  $days
     * @return array{start_time: string, end_time: string}
     */
    protected function summaryTimes(array $days): array
    {
        $workingDays = collect($days)->filter(
            fn (array $day): bool => filter_var($day['is_working_day'] ?? false, FILTER_VALIDATE_BOOLEAN),
        );

        return [
            'start_time' => $workingDays->min('start_time') ?? '09:00',
            'end_time' => $workingDays->max('end_time') ?? '18:00',
        ];
    }

    /**
     * Persist the weekly configuration and keep the schedule summary columns in sync.
     *
     * @param  array<int, array<string, mixed>>  $days
     */
    protected function syncDays(Schedule $schedule, array $days): void
    {
        foreach ($days as $day) {
            $isWorkingDay = filter_var($day['is_working_day'] ?? false, FILTER_VALIDATE_BOOLEAN);

            $schedule->days()->updateOrCreate(
                ['day_of_week' => (int) $day['day_of_week']],
                [
                    'is_working_day' => $isWorkingDay,
                    'start_time' => $isWorkingDay ? ($day['start_time'] ?? null) : null,
                    'end_time' => $isWorkingDay ? ($day['end_time'] ?? null) : null,
                    'break_minutes' => $isWorkingDay ? (int) ($day['break_minutes'] ?? 0) : 0,
                ],
            );
        }

        $schedule->update($this->summaryTimes($days));
    }

    /**
     * Reload the relations required by the presenter.
     */
    protected function reloadSchedule(Schedule $schedule): Schedule
    {
        $fresh = $schedule->fresh(['days']);

        return $fresh
            ? $fresh->loadCount('users')
            : $schedule->loadCount('users');
    }

    /**
     * Shape a schedule for the Vue island.
     *
     * @return array<string, mixed>
     */
    protected function presentSchedule(Schedule $schedule): array
    {
        $days = $schedule->days->keyBy('day_of_week');

        return [
            'id' => $schedule->id,
            'name' => $schedule->name,
            'is_active' => (bool) $schedule->is_active,
            'status_label' => $schedule->is_active ? 'Activo' : 'Inactivo',
            'days_summary' => $schedule->daysSummary(),
            'time_range_label' => $schedule->timeRangeLabel(),
            'working_days_count' => $schedule->workingDaysCount(),
            'weekly_minutes' => $schedule->weeklyMinutes(),
            'weekly_hours_label' => $schedule->weeklyHoursLabel(),
            'users_count' => (int) ($schedule->users_count ?? $schedule->users()->count()),
            'days' => collect(ScheduleDay::DAYS)
                ->map(function (array $meta, int $dayOfWeek) use ($days): array {
                    /** @var ScheduleDay|null $day */
                    $day = $days->get($dayOfWeek);

                    return [
                        'day_of_week' => $dayOfWeek,
                        'day_label' => $meta['label'],
                        'short_label' => $meta['short'],
                        'initial' => $meta['initial'],
                        'is_working_day' => $day?->is_working_day ?? false,
                        'start_time' => $day?->startLabel(),
                        'end_time' => $day?->endLabel(),
                        'break_minutes' => (int) ($day?->break_minutes ?? 0),
                        'break_label' => $day?->breakLabel() ?? 'Sin comida',
                        'duration_minutes' => $day?->durationMinutes() ?? 0,
                        'duration_label' => $day?->durationLabel() ?? '—',
                        'time_range_label' => $day?->timeRangeLabel() ?? 'Descanso',
                    ];
                })
                ->values()
                ->all(),
            'update_url' => route('schedules.update', $schedule),
            'delete_url' => route('schedules.destroy', $schedule),
        ];
    }
}
