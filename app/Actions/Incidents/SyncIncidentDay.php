<?php

namespace App\Actions\Incidents;

use App\Models\AttendanceRecord;
use App\Models\Incident;

class SyncIncidentDay
{
    /**
     * An employee has attendance or an absence on a single day, never both.
     *
     * Removing the absence incidents of the day because an attendance record now exists.
     *
     * @return array<int, string> Labels of the removed incidents.
     */
    public function forAttendance(int $userId, string $date): array
    {
        $incidents = Incident::query()
            ->where('user_id', $userId)
            ->whereDate('occurred_on', $date)
            ->whereIn('type', Incident::ABSENCE_TYPES)
            ->get();

        $labels = $incidents
            ->map(fn (Incident $incident): string => $incident->typeLabel())
            ->values()
            ->all();

        $incidents->each(fn (Incident $incident) => $incident->delete());

        return $labels;
    }

    /**
     * Removing the attendance record (and the retardo) of the day because an absence was recorded.
     *
     * Only one absence per day is allowed, so the other incidents of the day are removed too.
     *
     * @return array{attendance: bool, retardo: bool}
     */
    public function forAbsence(int $userId, string $date, ?int $ignoreIncidentId = null): array
    {
        $removedIncidents = Incident::query()
            ->where('user_id', $userId)
            ->whereDate('occurred_on', $date)
            ->when($ignoreIncidentId !== null, fn ($query) => $query->whereKeyNot($ignoreIncidentId))
            ->get();

        $removedRetardo = $removedIncidents->contains('type', Incident::TYPE_RETARDO);

        $removedIncidents->each(fn (Incident $incident) => $incident->delete());

        $removedAttendance = AttendanceRecord::query()
            ->where('user_id', $userId)
            ->whereDate('date', $date)
            ->delete() > 0;

        return [
            'attendance' => $removedAttendance,
            'retardo' => $removedRetardo,
        ];
    }
}
