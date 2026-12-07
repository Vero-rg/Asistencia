<?php

namespace App\Actions\Incidents;

use App\Models\Incident;
use App\Models\PayrollSetting;
use App\Models\Schedule;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

class BuildPayrollSheet
{
    /**
     * Lateness tolerance in minutes used to flag retardo incidents.
     */
    protected int $toleranceMinutes = PayrollSetting::DEFAULT_TOLERANCE_MINUTES;

    /**
     * Incident types that keep the day payable even without an attendance record.
     */
    protected const PAID_INCIDENT_TYPES = [
        Incident::TYPE_VACACIONES,
        Incident::TYPE_DESCANSO,
        Incident::TYPE_INCAPACIDAD_LABORAL,
        Incident::TYPE_INCAPACIDAD_GENERAL,
        Incident::TYPE_PERMISO_CON_GOCE,
        Incident::TYPE_RETARDO,
    ];

    /**
     * Build the prenomina payload from the period grid data.
     *
     * @param  array<string, mixed>  $periodData  Payload returned by IncidentController::periodData()
     * @param  array<int, string>  $dates  Selected dates (YYYY-MM-DD); empty means every day of the period
     * @return array<string, mixed>
     */
    public function execute(array $periodData, string $view, array $dates = []): array
    {
        $this->toleranceMinutes = (int) ($periodData['settings']['tolerance_minutes'] ?? PayrollSetting::DEFAULT_TOLERANCE_MINUTES);

        $days = collect($periodData['days']);

        if ($dates !== []) {
            $days = $days->filter(fn (array $day): bool => in_array($day['date'], $dates, true));
        }

        $days = $days->values();
        $users = collect($periodData['users'])->keyBy('id');
        $attendance = collect($periodData['attendance'])->keyBy(
            fn (array $row): string => $row['user_id'].'|'.$row['date'],
        );
        $incidents = collect($periodData['incidents'])->groupBy(
            fn (array $row): string => $row['user_id'].'|'.$row['occurred_on'],
        );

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
     * One entry per employee with their selected days, payable days and incidents.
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
            ->map(function (array $user) use ($days, $attendance, $incidents): ?array {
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

                if ($rows->isEmpty()) {
                    return null;
                }

                $worked = $rows->sum(fn (array $row): int => (int) ($row['record']['worked_minutes'] ?? 0));
                $overtime = $rows->sum(fn (array $row): int => (int) ($row['record']['overtime_minutes'] ?? 0));
                $incidentsList = $rows->flatMap(fn (array $row): array => $row['incidents']);
                $retardos = $incidentsList->where('type', Incident::TYPE_RETARDO);
                $lateMinutes = $retardos->sum(fn (array $incident): int => (int) ($incident['minutes'] ?? 0));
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
            ->filter()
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
        $absence = $incidents->first(fn (array $incident): bool => $incident['type'] !== Incident::TYPE_RETARDO);
        $retardo = $incidents->firstWhere('type', Incident::TYPE_RETARDO);

        if ($absence !== null) {
            [$label, $tone] = match ($absence['type']) {
                Incident::TYPE_FALTA => match ($absence['status']) {
                    Incident::STATUS_JUSTIFIED => ['Falta justificada', 'amber'],
                    Incident::STATUS_REJECTED => ['Falta injustificada', 'rose'],
                    default => ['Falta por justificar', 'amber'],
                },
                Incident::TYPE_VACACIONES => [$absence['type_label'], 'violet'],
                Incident::TYPE_DESCANSO => [$absence['type_label'], 'emerald'],
                Incident::TYPE_INCAPACIDAD_LABORAL => [$absence['type_label'], 'teal'],
                Incident::TYPE_INCAPACIDAD_GENERAL => [$absence['type_label'], 'slate'],
                Incident::TYPE_PERMISO_CON_GOCE => [$absence['type_label'], 'sky'],
                Incident::TYPE_PERMISO_SIN_GOCE => [$absence['type_label'], 'orange'],
                default => [$absence['type_label'], 'slate'],
            };

            return ['label' => $label, 'hint' => $absence['reason'], 'tone' => $tone];
        }

        if ($record !== null) {
            $lateTone = $retardo !== null && $this->exceedsTolerance($retardo) ? 'rose' : 'amber';

            return [
                'label' => $record['status_label'],
                'hint' => $retardo !== null ? $this->lateHint($retardo) : null,
                'tone' => $record['status'] === 'late' ? $lateTone : 'emerald',
            ];
        }

        return [
            'label' => 'Retardo',
            'hint' => $retardo !== null ? $this->lateHint($retardo) : null,
            'tone' => $retardo !== null && $this->exceedsTolerance($retardo) ? 'rose' : 'amber',
        ];
    }

    /**
     * Whether the retardo goes beyond the configured tolerance.
     *
     * @param  array<string, mixed>  $retardo
     */
    protected function exceedsTolerance(array $retardo): bool
    {
        return (int) ($retardo['minutes'] ?? 0) > $this->toleranceMinutes;
    }

    /**
     * Retardo hint with its minutes and tolerance state.
     *
     * @param  array<string, mixed>  $retardo
     */
    protected function lateHint(array $retardo): string
    {
        $minutes = $retardo['minutes_label'] ?? $this->minutesLabel((int) ($retardo['minutes'] ?? 0));

        return $this->exceedsTolerance($retardo)
            ? '+'.$minutes.' · fuera de tolerancia'
            : '+'.$minutes;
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
