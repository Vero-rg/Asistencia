<?php

namespace App\Actions\Incidents;

use App\Models\Incident;
use App\Models\Schedule;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

class BuildReceiptSheet
{
    /**
     * Incident types that keep the day payable even without an attendance record.
     */
    protected const PAID_INCIDENT_TYPES = [
        Incident::TYPE_VACACIONES,
        Incident::TYPE_DESCANSO,
        Incident::TYPE_INCAPACIDAD_LABORAL,
        Incident::TYPE_INCAPACIDAD_GENERAL,
        Incident::TYPE_PERMISO_CON_GOCE,
    ];

    /**
     * Build the receipts payload from the period grid data.
     *
     * @param  array<string, mixed>  $periodData  Payload returned by IncidentController::periodData()
     * @param  array<int, string>  $dates  Selected dates (YYYY-MM-DD); empty means every day of the period
     * @param  array<int, int>|null  $employeeIds  People to include; null means everyone, an empty list means nobody
     * @return array<string, mixed>
     */
    public function execute(array $periodData, string $view, array $dates = [], ?array $employeeIds = null): array
    {
        $days = collect($periodData['days']);

        if ($dates !== []) {
            $days = $days->filter(fn (array $day): bool => in_array($day['date'], $dates, true));
        }

        $days = $days->values();
        $users = collect($periodData['users'])
            ->keyBy('id')
            ->when(
                $employeeIds !== null,
                fn (Collection $people): Collection => $people->filter(
                    fn (array $user): bool => in_array((int) $user['id'], $employeeIds, true),
                ),
            );
        $attendance = collect($periodData['attendance'])->keyBy(
            fn (array $row): string => $row['user_id'].'|'.$row['date'],
        );
        $incidents = collect($periodData['incidents'])
            ->reject(fn (array $row): bool => $row['type'] === Incident::TYPE_RETARDO)
            ->groupBy(fn (array $row): string => $row['user_id'].'|'.$row['occurred_on']);

        $byDay = $this->groupByDay($days, $users, $attendance, $incidents);
        $byEmployee = $this->groupByEmployee($days, $users, $attendance, $incidents);

        return [
            'view' => $view,
            'dates' => $days->pluck('date')->all(),
            'days' => $days->map(fn (array $day): array => [
                'date' => $day['date'],
                'date_label' => CarbonImmutable::parse($day['date'])->locale('es')->isoFormat('ddd D MMM'),
                'weekday_label' => $day['weekday_label'],
            ])->all(),
            'by_day' => $byDay,
            'empty_days' => collect($byDay)
                ->filter(fn (array $day): bool => $day['rows'] === [])
                ->pluck('date_label')
                ->all(),
            'by_employee' => $byEmployee,
            'totals' => $this->totals($byEmployee),
        ];
    }

    /**
     * One entry per selected day with the employees that have activity.
     *
     * @param  Collection<int, array<string, mixed>>  $days
     * @param  Collection<int, array<string, mixed>>  $users
     * @param  Collection<string, array<string, mixed>>  $attendance
     * @param  Collection<string, Collection<int, array<string, mixed>>>  $incidents
     * @return array<int, array<string, mixed>>
     */
    protected function groupByDay(Collection $days, Collection $users, Collection $attendance, Collection $incidents): array
    {
        return $days
            ->map(function (array $day) use ($users, $attendance, $incidents): array {
                $rows = $users
                    ->map(function (array $user) use ($day, $attendance, $incidents): ?array {
                        $key = $user['id'].'|'.$day['date'];
                        $record = $attendance->get($key);
                        $dayIncidents = $incidents->get($key, collect());

                        if ($record === null && $dayIncidents->isEmpty()) {
                            return null;
                        }

                        return [
                            'user' => $user,
                            'record' => $record,
                            'incidents' => $this->presentIncidents($dayIncidents),
                            'status' => $this->dayStatus($record, $dayIncidents),
                            'is_paid' => $this->isPaidDay($record, $dayIncidents),
                        ];
                    })
                    ->filter()
                    ->sortBy(fn (array $row): string => $row['user']['name'])
                    ->values();

                $worked = $rows->sum(fn (array $row): int => (int) ($row['record']['worked_minutes'] ?? 0));
                $overtime = $rows->sum(fn (array $row): int => (int) ($row['record']['overtime_minutes'] ?? 0));
                $date = CarbonImmutable::parse($day['date']);

                return [
                    'date' => $day['date'],
                    'day_number' => $date->format('d'),
                    'month_short' => $date->locale('es')->isoFormat('MMM'),
                    'weekday_label' => $day['weekday_label'],
                    'date_label' => $date->format('d/m/Y'),
                    'rows' => $rows->all(),
                    'totals' => [
                        'employees' => $rows->count(),
                        'worked_label' => $this->minutesLabel($worked),
                        'overtime_label' => $this->minutesLabel($overtime),
                        'incidents' => $rows->sum(fn (array $row): int => count($row['incidents'])),
                    ],
                ];
            })
            ->all();
    }

    /**
     * One entry per person with their selected days, payable days and incidents.
     *
     * Every person included in the receipts gets a section, even when they have no
     * activity at all, so the document always covers the whole staff.
     *
     * @param  Collection<int, array<string, mixed>>  $days
     * @param  Collection<int, array<string, mixed>>  $users
     * @param  Collection<string, array<string, mixed>>  $attendance
     * @param  Collection<string, Collection<int, array<string, mixed>>>  $incidents
     * @return array<int, array<string, mixed>>
     */
    protected function groupByEmployee(Collection $days, Collection $users, Collection $attendance, Collection $incidents): array
    {
        return $users
            ->map(function (array $user) use ($days, $attendance, $incidents): array {
                $rows = $days
                    ->map(function (array $day) use ($user, $attendance, $incidents): ?array {
                        $key = $user['id'].'|'.$day['date'];
                        $record = $attendance->get($key);
                        $dayIncidents = $incidents->get($key, collect());

                        if ($record === null && $dayIncidents->isEmpty()) {
                            return null;
                        }

                        return [
                            'date' => $day['date'],
                            'date_label' => CarbonImmutable::parse($day['date'])->format('d/m'),
                            'weekday_short' => $day['weekday_short'],
                            'record' => $record,
                            'incidents' => $this->presentIncidents($dayIncidents),
                            'status' => $this->dayStatus($record, $dayIncidents),
                            'is_paid' => $this->isPaidDay($record, $dayIncidents),
                        ];
                    })
                    ->filter()
                    ->values();

                $worked = $rows->sum(fn (array $row): int => (int) ($row['record']['worked_minutes'] ?? 0));
                $overtime = $rows->sum(fn (array $row): int => (int) ($row['record']['overtime_minutes'] ?? 0));
                $incidentsList = $rows->flatMap(fn (array $row): array => $row['incidents']);
                $retardos = $rows->filter(fn (array $row): bool => (bool) ($row['record']['late_exceeds'] ?? false));
                $lateMinutes = $retardos->sum(fn (array $row): int => (int) ($row['record']['late_minutes'] ?? 0));
                $absences = $incidentsList->where('type', Incident::TYPE_FALTA);
                $paidAbsences = $absences->where('status', Incident::STATUS_JUSTIFIED)->count();

                return [
                    'user' => $user,
                    'rows' => $rows->all(),
                    'totals' => [
                        'paid_days' => $rows->where('is_paid', true)->count(),
                        'worked_days' => $rows->filter(fn (array $row): bool => $row['record'] !== null)->count(),
                        'paid_absences' => $paidAbsences,
                        'unpaid_absences' => $absences->where('status', Incident::STATUS_REJECTED)->count(),
                        'retardos' => $retardos->count(),
                        'late_label' => $this->minutesLabel($lateMinutes),
                        'worked_label' => $this->minutesLabel($worked),
                        'overtime_label' => $this->minutesLabel($overtime),
                        'incidents' => $incidentsList->count(),
                    ],
                ];
            })
            ->sortBy(fn (array $row): string => $row['user']['name'])
            ->values()
            ->all();
    }

    /**
     * Printable day status (incidents win over the attendance status).
     *
     * @param  array<string, mixed>|null  $record
     * @param  Collection<int, array<string, mixed>>  $incidents
     * @return array{label: string, hint: ?string, tone: string}
     */
    protected function dayStatus(?array $record, Collection $incidents): array
    {
        $absence = $incidents->first();

        if ($absence !== null) {
            [$label, $tone] = match ($absence['type']) {
                Incident::TYPE_FALTA => match ($absence['status']) {
                    Incident::STATUS_JUSTIFIED => ['Falta justificada', 'amber'],
                    Incident::STATUS_REJECTED => ['Falta injustificada', 'rose'],
                    default => ['Falta por justificar', 'amber'],
                },
                Incident::TYPE_VACACIONES => [$absence['type_label'], 'amber'],
                Incident::TYPE_DESCANSO => [$absence['type_label'], 'emerald'],
                Incident::TYPE_INCAPACIDAD_LABORAL => [$absence['type_label'], 'violet'],
                Incident::TYPE_INCAPACIDAD_GENERAL => [$absence['type_label'], 'slate'],
                Incident::TYPE_PERMISO_CON_GOCE => [$absence['type_label'], 'sky'],
                Incident::TYPE_PERMISO_SIN_GOCE => [$absence['type_label'], 'orange'],
                default => [$absence['type_label'], 'slate'],
            };

            return ['label' => $label, 'hint' => $absence['reason'], 'tone' => $tone];
        }

        if ($record !== null) {
            $late = (bool) ($record['late_exceeds'] ?? false);

            return [
                'label' => $late ? 'Retardo' : ($record['status_label'] === 'Retardo' ? 'Presente' : $record['status_label']),
                'hint' => $late ? $this->lateHint($record) : null,
                'tone' => $late ? 'amber' : 'emerald',
            ];
        }

        return ['label' => 'Sin registro', 'hint' => null, 'tone' => 'slate'];
    }

    /**
     * Lateness hint of an attendance row, measured against the schedule and the tolerance.
     *
     * @param  array<string, mixed>  $record
     */
    protected function lateHint(array $record): string
    {
        $hint = 'Entrada '.$record['check_in'].' · horario '.($record['scheduled_start_label'] ?? '—');

        return $hint.' · +'.$this->minutesLabel((int) ($record['late_minutes'] ?? 0));
    }

    /**
     * Days that count as payable: worked days plus justified absences.
     *
     * @param  array<string, mixed>|null  $record
     * @param  Collection<int, array<string, mixed>>  $incidents
     */
    protected function isPaidDay(?array $record, Collection $incidents): bool
    {
        if ($record !== null) {
            return true;
        }

        $absences = $incidents->where('type', Incident::TYPE_FALTA);

        if ($absences->isNotEmpty() && ! $absences->contains('status', Incident::STATUS_JUSTIFIED)) {
            return false;
        }

        return $incidents
            ->pluck('type')
            ->intersect([...self::PAID_INCIDENT_TYPES, Incident::TYPE_FALTA])
            ->isNotEmpty();
    }

    /**
     * Sheet level totals used by the footer.
     *
     * @param  array<int, array<string, mixed>>  $byEmployee
     * @return array<string, int>
     */
    protected function totals(array $byEmployee): array
    {
        $rows = collect($byEmployee);

        return [
            'employees' => $rows->count(),
            'paid_days' => $rows->sum(fn (array $row): int => $row['totals']['paid_days']),
            'worked_days' => $rows->sum(fn (array $row): int => $row['totals']['worked_days']),
            'incidents' => $rows->sum(fn (array $row): int => $row['totals']['incidents']),
            'retardos' => $rows->sum(fn (array $row): int => $row['totals']['retardos']),
        ];
    }

    protected function minutesLabel(int $minutes): string
    {
        return $minutes > 0 ? Schedule::formatMinutes($minutes) : '—';
    }

    /**
     * Incidents of a single day with a printable label.
     *
     * @param  Collection<int, array<string, mixed>>  $incidents
     * @return array<int, array<string, mixed>>
     */
    protected function presentIncidents(Collection $incidents): array
    {
        return $incidents
            ->map(fn (array $incident): array => [
                ...$incident,
                'label' => $this->incidentLabel($incident),
            ])
            ->values()
            ->all();
    }

    /**
     * @param  array<string, mixed>  $incident
     */
    protected function incidentLabel(array $incident): string
    {
        if ($incident['type'] !== Incident::TYPE_FALTA) {
            return $incident['type_label']
                .($incident['minutes_label'] ? ' · '.$incident['minutes_label'] : '');
        }

        return match ($incident['status']) {
            Incident::STATUS_JUSTIFIED => 'Falta justificada',
            Incident::STATUS_REJECTED => 'Falta injustificada',
            default => 'Falta por justificar',
        };
    }
}
