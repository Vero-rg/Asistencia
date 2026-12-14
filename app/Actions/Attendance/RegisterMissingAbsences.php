<?php

namespace App\Actions\Attendance;

use App\Models\AttendanceRecord;
use App\Models\Holiday;
use App\Models\Incident;
use App\Models\User;
use Carbon\CarbonImmutable;

class RegisterMissingAbsences
{
    /**
     * Register an unjustified absence for every active employee that had to work the given
     * day and neither clocked in nor received an incident.
     *
     * El día sólo se revisa cuando ya terminó: una checada tardía o una incidencia capturada
     * a mano siguen ganando sobre la falta automática (y, si después se registra asistencia,
     * SyncIncidentDay quita la falta).
     *
     * @return array{date: string, created: int, expected: int, finished: bool, holiday: bool}
     */
    public function execute(CarbonImmutable $date): array
    {
        $day = $date->startOfDay();
        $key = $day->toDateString();

        $result = [
            'date' => $key,
            'created' => 0,
            'expected' => 0,
            'finished' => $day->lessThan(CarbonImmutable::today()),
            'holiday' => false,
        ];

        if (! $result['finished']) {
            return $result;
        }

        if (Holiday::query()->whereDate('date', $key)->exists()) {
            return [...$result, 'holiday' => true];
        }

        $users = User::query()
            ->where('status', User::STATUS_ACTIVE)
            ->with('schedule.days')
            ->orderBy('name')
            ->get()
            ->filter(fn (User $user): bool => $this->hadToWork($user, $key));

        $result['expected'] = $users->count();

        if ($users->isEmpty()) {
            return $result;
        }

        $withAttendance = AttendanceRecord::query()
            ->whereDate('date', $key)
            ->pluck('user_id')
            ->map(fn ($id): int => (int) $id)
            ->flip();

        $withIncident = Incident::query()
            ->whereDate('occurred_on', $key)
            ->pluck('user_id')
            ->map(fn ($id): int => (int) $id)
            ->flip();

        $now = CarbonImmutable::now();

        $rows = $users
            ->reject(fn (User $user): bool => $withAttendance->has($user->id) || $withIncident->has($user->id))
            ->map(fn (User $user): array => [
                'user_id' => $user->id,
                'type' => Incident::TYPE_FALTA,
                'occurred_on' => $key,
                'minutes' => null,
                'reason' => null,
                // Por defecto toda falta es injustificada hasta que alguien la justifique.
                'status' => Incident::STATUS_REJECTED,
                'created_by' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ])
            ->values();

        if ($rows->isNotEmpty()) {
            Incident::query()->insert($rows->all());
        }

        return [...$result, 'created' => $rows->count()];
    }

    /**
     * Whether the employee was expected to work that day.
     */
    protected function hadToWork(User $user, string $date): bool
    {
        $scheduleDay = $user->scheduleDayFor(CarbonImmutable::parse($date));

        if ($scheduleDay === null || ! $scheduleDay->is_working_day) {
            return false;
        }

        // Nadie falta antes de ser contratado.
        return $user->hire_date === null || $user->hire_date->toDateString() <= $date;
    }
}
