<?php

namespace App\Http\Controllers;

use App\Actions\Incidents\BuildReceiptSheet;
use App\Actions\Incidents\SyncIncidentDay;
use App\Http\Requests\AttendanceRecordRequest;
use App\Http\Requests\IncidentRequest;
use App\Http\Requests\PayrollSettingRequest;
use App\Models\AttendanceRecord;
use App\Models\Incident;
use App\Models\IncidentComment;
use App\Models\PayrollPeriod;
use App\Models\PayrollSetting;
use App\Models\Schedule;
use App\Models\ScheduleDay;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

class IncidentController extends Controller
{
    /**
     * Display the payroll periods list (entry point of the module).
     */
    public function index(Request $request): View
    {
        return view('incidents.index', [
            'vueProps' => $this->periodsPayload(PayrollSetting::current()),
        ]);
    }

    /**
     * Display the attendance grid of a single payroll period.
     */
    public function showPeriod(string $start, string $end): View
    {
        $settings = PayrollSetting::current();

        return view('incidents.period', [
            'vueProps' => $this->periodData($settings, PayrollPeriod::fromDates($start, $end, $settings->frequency)),
        ]);
    }

    /**
     * Reload a period grid without a page reload.
     */
    public function refreshPeriod(string $start, string $end): JsonResponse
    {
        $settings = PayrollSetting::current();

        return response()->json(
            $this->periodData($settings, PayrollPeriod::fromDates($start, $end, $settings->frequency)),
        );
    }

    /**
     * Printable receipts of the period, by employee or by day.
     */
    public function receipts(Request $request, string $start, string $end): View
    {
        $settings = PayrollSetting::current();
        $period = PayrollPeriod::fromDates($start, $end, $settings->frequency);
        $data = $this->periodData($settings, $period);

        $validated = $request->validate([
            'vista' => ['nullable', Rule::in(['empleado', 'dia'])],
            'dias' => ['nullable', 'array', 'max:31'],
            'dias.*' => ['date_format:Y-m-d'],
            'empleados' => ['nullable', 'array', 'max:500'],
            'empleados.*' => ['integer'],
            'personas' => ['nullable', 'boolean'],
            'todos' => ['nullable', 'boolean'],
            'solo_actividad' => ['nullable', 'boolean'],
        ]);

        $view = $validated['vista'] ?? 'empleado';
        $periodDays = collect($data['days'])->pluck('date');
        $dates = collect($validated['dias'] ?? [])
            ->filter(fn (string $date): bool => $periodDays->contains($date))
            ->unique()
            ->sort()
            ->values();

        $people = collect($data['users'])->values();
        $onlyWithActivity = $request->boolean('solo_actividad');
        $selectedPeople = $this->selectedPeople($request, $validated, $data, $people, $dates, $periodDays);
        $everyoneSelected = $selectedPeople === $people->pluck('id')->map(fn ($id): int => (int) $id)->all();

        $sheet = app(BuildReceiptSheet::class)->execute($data, $view, $dates->all(), $selectedPeople);

        $filters = [];

        if ($dates->count() !== $periodDays->count()) {
            $filters['dias'] = $dates->all();
        }

        if (! $everyoneSelected) {
            $filters['personas'] = 1;
            $filters['empleados'] = $selectedPeople;
        }

        if ($onlyWithActivity) {
            $filters['solo_actividad'] = 1;
        }

        return view('incidents.recibos', [
            'sheet' => $sheet,
            'period' => $data['period'],
            'settings' => $data['settings'],
            'generatedAt' => CarbonImmutable::now()->format('d/m/Y H:i'),
            'selectedDates' => $dates->values()->all(),
            'people' => $people->all(),
            'selectedPeople' => $selectedPeople,
            'everyoneSelected' => $everyoneSelected,
            'onlyWithActivity' => $onlyWithActivity,
            'urls' => [
                'empleado' => $this->receiptUrl($period, ['vista' => 'empleado'] + $filters),
                'dia' => $this->receiptUrl($period, ['vista' => 'dia'] + $filters),
                'self' => $this->receiptUrl($period),
                'period' => route('incidents.period', ['start' => $start, 'end' => $end]),
                'index' => route('incidents.index'),
            ],
        ]);
    }

    /**
     * People included in the receipts: everyone, or only the ones ticked in the picker.
     *
     * @param  array<string, mixed>  $validated
     * @param  array<string, mixed>  $data
     * @param  Collection<int, array<string, mixed>>  $people
     * @param  Collection<int, string>  $dates
     * @param  Collection<int, string>  $periodDays
     * @return array<int, int>
     */
    protected function selectedPeople(
        Request $request,
        array $validated,
        array $data,
        Collection $people,
        Collection $dates,
        Collection $periodDays,
    ): array {
        $everyone = $people->pluck('id')->map(fn ($id): int => (int) $id)->values();

        $selected = $request->boolean('personas') && ! $request->boolean('todos')
            ? $everyone->intersect(collect($validated['empleados'] ?? [])->map(fn ($id): int => (int) $id))->values()
            : $everyone;

        if ($request->boolean('solo_actividad')) {
            $selected = $selected
                ->intersect($this->peopleWithActivity($data, $dates->all() ?: $periodDays->all()))
                ->values();
        }

        return $selected->all();
    }

    /**
     * Ids of the people with attendance or incidents inside the given dates.
     *
     * @param  array<string, mixed>  $data
     * @param  array<int, string>  $dates
     * @return array<int, int>
     */
    protected function peopleWithActivity(array $data, array $dates): array
    {
        return collect($data['attendance'])
            ->whereIn('date', $dates)
            ->pluck('user_id')
            ->merge(collect($data['incidents'])->whereIn('occurred_on', $dates)->pluck('user_id'))
            ->map(fn ($id): int => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Receipts URL of the period carrying the current filters.
     *
     * @param  array<string, mixed>  $query
     */
    protected function receiptUrl(PayrollPeriod $period, array $query = []): string
    {
        return route('incidents.period.recibos', [
            'start' => $period->start->toDateString(),
            'end' => $period->end->toDateString(),
            ...$query,
        ]);
    }

    /**
     * Update the payroll frequency and payment week day.
     */
    public function updateSettings(PayrollSettingRequest $request): JsonResponse
    {
        $settings = PayrollSetting::current();
        $settings->update($request->validated());

        return response()->json([
            'message' => 'La configuración de nómina se actualizó correctamente.',
            ...$this->periodsPayload($settings),
        ]);
    }

    /**
     * Settings plus the current period with its payment date and status.
     *
     * Only the running period is listed: past periods are closed and are no
     * longer consulted, and a period does not exist before its first day.
     *
     * @return array<string, mixed>
     */
    protected function periodsPayload(PayrollSetting $settings): array
    {
        $today = CarbonImmutable::today();
        $current = PayrollPeriod::forDate($settings, $today);
        $totals = $this->periodTotals(collect([$current]));

        return [
            'periods' => [[
                ...$current->toArray($settings),
                'attendance_count' => $totals[$current->key()]['attendance'] ?? 0,
                'incidents_count' => $totals[$current->key()]['incidents'] ?? 0,
                'url' => route('incidents.period', [
                    'start' => $current->start->toDateString(),
                    'end' => $current->end->toDateString(),
                ]),
            ]],
            'settings' => $this->presentSettings($settings),
            'currentPeriodKey' => $current->key(),
            'today' => $today->toDateString(),
            'settingsUrl' => route('incidents.settings.update'),
            'indexUrl' => route('incidents.index'),
        ];
    }

    /**
     * Attendance and incident totals per period key.
     *
     * @param  Collection<int, PayrollPeriod>  $periods
     * @return array<string, array{attendance: int, incidents: int}>
     */
    protected function periodTotals(Collection $periods): array
    {
        $from = $periods->first()->start->toDateString();
        $to = $periods->last()->end->toDateString();

        $attendance = AttendanceRecord::query()
            ->whereBetween('date', [$from, $to])
            ->pluck('date')
            ->countBy(fn ($date) => CarbonImmutable::parse((string) $date)->toDateString());

        // Lateness is derived from the attendance record, so it is not counted as an incident.
        $incidents = Incident::query()
            ->where('type', '!=', Incident::TYPE_RETARDO)
            ->whereBetween('occurred_on', [$from, $to])
            ->pluck('occurred_on')
            ->countBy(fn ($date) => CarbonImmutable::parse((string) $date)->toDateString());

        $totals = [];

        foreach ($periods as $period) {
            $attendanceCount = 0;
            $incidentCount = 0;

            foreach ($period->eachDay() as $day) {
                $date = $day->toDateString();
                $attendanceCount += $attendance[$date] ?? 0;
                $incidentCount += $incidents[$date] ?? 0;
            }

            $totals[$period->key()] = [
                'attendance' => $attendanceCount,
                'incidents' => $incidentCount,
            ];
        }

        return $totals;
    }

    /**
     * Everything the period grid island needs.
     *
     * @return array<string, mixed>
     */
    protected function periodData(PayrollSetting $settings, PayrollPeriod $period): array
    {
        $from = $period->start->toDateString();
        $to = $period->end->toDateString();

        $users = User::query()
            ->with(['schedule.days', 'role'])
            ->orderBy('name')
            ->get();

        $attendance = AttendanceRecord::query()
            ->with(['user.schedule.days'])
            ->whereBetween('date', [$from, $to])
            ->orderBy('date')
            ->get()
            ->map(fn (AttendanceRecord $record) => $this->presentAttendance($record, $settings))
            ->values()
            ->all();

        $incidents = Incident::query()
            ->with(['user', 'comments.user'])
            ->where('type', '!=', Incident::TYPE_RETARDO)
            ->whereBetween('occurred_on', [$from, $to])
            ->orderBy('occurred_on')
            ->get();

        return [
            'period' => $period->toArray($settings),
            'settings' => $this->presentSettings($settings),
            'navigation' => $this->periodNavigation($settings, $period),
            'days' => $period->eachDay()
                ->map(fn (CarbonImmutable $day) => [
                    'date' => $day->toDateString(),
                    'date_label' => $day->format('d/m'),
                    'day_number' => $day->format('d'),
                    'weekday_label' => ucfirst($day->locale('es')->dayName),
                    'weekday_short' => ucfirst($day->locale('es')->minDayName),
                    'iso_weekday' => $day->isoWeekday(),
                    'is_today' => $day->isToday(),
                    'is_future' => $day->greaterThan(CarbonImmutable::today()),
                ])
                ->values()
                ->all(),
            'users' => $users
                ->map(fn (User $user) => $this->presentUserWithSchedule($user))
                ->values()
                ->all(),
            'attendance' => $attendance,
            'incidents' => $incidents
                ->map(fn (Incident $incident) => $this->presentIncident($incident))
                ->values()
                ->all(),
            'incidentTypes' => $this->options(Incident::selectableTypes()),
            'summary' => $this->periodSummary($attendance, $incidents),
            'urls' => [
                'index' => route('incidents.index'),
                'refresh' => route('incidents.period.refresh', ['start' => $from, 'end' => $to]),
                'recibos' => route('incidents.period.recibos', ['start' => $from, 'end' => $to]),
                'incidentStore' => route('incidents.store'),
                'incidentCheck' => route('incidents.day'),
                'attendanceStore' => route('incidents.attendance.store'),
                'attendancePunchStore' => route('incidents.attendance.punch.store'),
            ],
            'can' => [
                'manage' => (bool) auth()->user()?->hasPermission('incidents.manage'),
                'delete' => (bool) auth()->user()?->hasPermission('incidents.delete'),
            ],
        ];
    }

    /**
     * Previous and next periods around the given one, ready to link.
     *
     * The next period is linked only when it has already started: a period does
     * not exist before its first day, so the current one has no «next».
     *
     * @return array{previous: array<string, mixed>, next: array<string, mixed>|null}
     */
    protected function periodNavigation(PayrollSetting $settings, PayrollPeriod $period): array
    {
        $next = PayrollPeriod::forDate($settings, $period->end->addDay());

        return [
            'previous' => $this->periodLink($settings, PayrollPeriod::forDate($settings, $period->start->subDay())),
            'next' => $next->start->greaterThan(CarbonImmutable::today())
                ? null
                : $this->periodLink($settings, $next),
        ];
    }

    /**
     * Period payload plus the URL of its attendance grid.
     *
     * @return array<string, mixed>
     */
    protected function periodLink(PayrollSetting $settings, PayrollPeriod $period): array
    {
        return [
            ...$period->toArray($settings),
            'url' => route('incidents.period', [
                'start' => $period->start->toDateString(),
                'end' => $period->end->toDateString(),
            ]),
        ];
    }

    /**
     * Period totals used by the summary chips.
     *
     * @param  array<int, array<string, mixed>>  $attendance
     * @param  Collection<int, Incident>  $incidents
     * @return array<string, mixed>
     */
    protected function periodSummary(array $attendance, Collection $incidents): array
    {
        $worked = array_sum(array_map(fn (array $row) => (int) ($row['worked_minutes'] ?? 0), $attendance));
        $overtime = array_sum(array_map(fn (array $row) => (int) ($row['overtime_minutes'] ?? 0), $attendance));
        $lateRows = collect($attendance)->filter(fn (array $row): bool => (bool) ($row['late_exceeds'] ?? false));
        $lateMinutes = $lateRows->sum(fn (array $row): int => (int) ($row['late_minutes'] ?? 0));

        $employees = collect($attendance)->pluck('user_id')
            ->merge($incidents->pluck('user_id'))
            ->unique()
            ->count();

        return [
            'employees' => $employees,
            'attendance_count' => count($attendance),
            'incidents_count' => $incidents->count(),
            'pending_count' => $incidents->where('status', Incident::STATUS_PENDING)->count(),
            'retardos_count' => $lateRows->count(),
            'late_minutes' => $lateMinutes,
            'late_label' => Schedule::formatMinutes($lateMinutes),
            'worked_minutes' => $worked,
            'worked_label' => Schedule::formatMinutes($worked),
            'overtime_minutes' => $overtime,
            'overtime_label' => Schedule::formatMinutes($overtime),
        ];
    }

    /**
     * What the day already has for an employee: useful before saving an incident.
     */
    public function dayState(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'date' => ['required', 'date_format:Y-m-d'],
            'ignore' => ['nullable', 'integer'],
        ], [
            'user_id.required' => 'Selecciona al empleado.',
            'user_id.exists' => 'El empleado seleccionado no existe.',
            'date.required' => 'Selecciona la fecha.',
            'date.date_format' => 'La fecha de la incidencia no es válida.',
        ]);

        $incident = Incident::query()
            ->with(['user', 'comments.user'])
            ->where('user_id', $validated['user_id'])
            ->whereDate('occurred_on', $validated['date'])
            ->when(
                ! empty($validated['ignore']),
                fn ($query) => $query->whereKeyNot($validated['ignore']),
            )
            ->orderByDesc('id')
            ->first();

        $record = AttendanceRecord::query()
            ->with(['user.schedule.days'])
            ->where('user_id', $validated['user_id'])
            ->whereDate('date', $validated['date'])
            ->first();

        $scheduleDay = User::find($validated['user_id'])
            ?->scheduleDayFor(CarbonImmutable::parse($validated['date']));

        return response()->json([
            // La incidencia que se reemplazaría si se guarda otra ese mismo día.
            'incident' => $incident ? $this->presentIncident($incident) : null,
            'attendance' => $record ? $this->presentAttendance($record) : null,
            'is_rest_day' => $scheduleDay !== null && ! $scheduleDay->is_working_day,
        ]);
    }

    /**
     * Register a new incident.
     */
    public function store(IncidentRequest $request, SyncIncidentDay $syncDay): JsonResponse
    {
        $incident = Incident::create([
            ...$this->incidentData($request),
            'created_by' => $request->user()?->id,
        ]);

        $removed = $this->syncAbsence($incident, $syncDay);

        return response()->json([
            'message' => 'Incidencia registrada correctamente.'.$this->removedDayRecordsMessage($removed),
            'removed_attendance' => $removed['attendance'],
            'removed_retardo' => $removed['retardo'],
            'incident' => $this->presentIncident($this->loadIncident($incident)),
        ], 201);
    }

    /**
     * Update the given incident.
     */
    public function update(IncidentRequest $request, Incident $incident, SyncIncidentDay $syncDay): JsonResponse
    {
        $incident->update($this->incidentData($request, $incident));

        $removed = $this->syncAbsence($incident, $syncDay);

        return response()->json([
            'message' => 'Incidencia actualizada correctamente.'.$this->removedDayRecordsMessage($removed),
            'removed_attendance' => $removed['attendance'],
            'removed_retardo' => $removed['retardo'],
            'incident' => $this->presentIncident($this->loadIncident($incident)),
        ]);
    }

    /**
     * An absence replaces the attendance and any other incident of that day.
     *
     * @return array{attendance: bool, retardo: bool}
     */
    protected function syncAbsence(Incident $incident, SyncIncidentDay $syncDay): array
    {
        if (! $incident->isAbsence()) {
            return ['attendance' => false, 'retardo' => false];
        }

        return $syncDay->forAbsence(
            (int) $incident->user_id,
            $incident->occurred_on->toDateString(),
            $incident->getKey(),
        );
    }

    /**
     * Message fragment for the attendance record and retardo removed by the absence.
     *
     * @param  array{attendance: bool, retardo: bool}  $removed
     */
    protected function removedDayRecordsMessage(array $removed): string
    {
        $parts = [];

        if ($removed['attendance']) {
            $parts[] = 'el registro de asistencia';
        }

        if ($removed['retardo']) {
            $parts[] = 'el retardo';
        }

        if ($parts === []) {
            return '';
        }

        return ' Se quitó '.implode(' y ', $parts).' de ese día.';
    }

    /**
     * Change only the follow-up status of the given incident.
     */
    public function updateStatus(Request $request, Incident $incident): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['required', Rule::in(array_keys(Incident::statuses()))],
        ], [
            'status.required' => 'Selecciona el estado.',
            'status.in' => 'El estado de la incidencia no es válido.',
        ]);

        $incident->update($validated);

        return response()->json([
            'message' => 'Estado actualizado.',
            'incident' => $this->presentIncident($this->loadIncident($incident)),
        ]);
    }

    /**
     * Delete the given incident.
     */
    public function destroy(Incident $incident): JsonResponse
    {
        $incident->delete();

        return response()->json([
            'message' => 'Incidencia eliminada correctamente.',
            'deleted_id' => $incident->id,
        ]);
    }

    /**
     * Add a follow-up comment to the given incident.
     */
    public function storeComment(Request $request, Incident $incident): JsonResponse
    {
        $validated = $request->validate([
            'body' => ['required', 'string', 'max:1000'],
        ], [
            'body.required' => 'Escribe el comentario.',
            'body.max' => 'El comentario no puede exceder 1000 caracteres.',
        ]);

        $incident->comments()->create([
            'user_id' => $request->user()?->id,
            'body' => $validated['body'],
        ]);

        return response()->json([
            'message' => 'Comentario agregado.',
            'incident_id' => $incident->id,
            'comments' => $this->presentComments($incident->load('comments.user')->comments),
        ], 201);
    }

    /**
     * Delete the given comment.
     */
    public function destroyComment(IncidentComment $comment): JsonResponse
    {
        $incident = $comment->incident;
        $comment->delete();

        return response()->json([
            'message' => 'Comentario eliminado.',
            'incident_id' => $incident?->id,
            'comments' => $incident ? $this->presentComments($incident->load('comments.user')->comments) : [],
        ]);
    }

    /**
     * Register an attendance record.
     */
    public function storeAttendance(AttendanceRecordRequest $request, SyncIncidentDay $syncDay): JsonResponse
    {
        $data = $request->validated();
        $removedIncidents = $syncDay->forAttendance((int) $data['user_id'], (string) $data['date']);
        $settings = PayrollSetting::current();

        $record = new AttendanceRecord($data);

        foreach (array_keys(AttendanceRecord::punchLabels()) as $event) {
            if (filled($record->{$event})) {
                $record->markManual($event);
            }
        }

        $record->status = $data['status'] ?? $record->derivedStatus(
            User::find($data['user_id'])?->scheduleDayFor(CarbonImmutable::parse((string) $data['date'])),
            $settings->toleranceMinutes(),
        );
        $record->save();
        $record->load(['user.schedule.days']);

        return response()->json([
            'message' => 'Registro de asistencia guardado.'.$this->removedIncidentsMessage($removedIncidents),
            'removed_incidents' => $removedIncidents,
            'record' => $this->presentAttendance($record, $settings),
        ], 201);
    }

    /**
     * Update the given attendance record.
     */
    public function updateAttendance(
        AttendanceRecordRequest $request,
        AttendanceRecord $record,
        SyncIncidentDay $syncDay,
    ): JsonResponse {
        $data = $request->validated();
        $settings = PayrollSetting::current();

        // Si la entrada se corrige, el retardo quitado a mano deja de aplicar.
        if (array_key_exists('check_in', $data) && $this->checkInChanged($record, $data['check_in'])) {
            $data['late_waived'] = false;
        }

        $previous = [];

        foreach (array_keys(AttendanceRecord::punchLabels()) as $event) {
            $previous[$event] = $record->{$event} ? substr((string) $record->{$event}, 0, 5) : null;
        }

        $record->fill($data);

        // Toda marca capturada o corregida desde incidencias queda como manual.
        foreach ($previous as $event => $before) {
            $current = $record->{$event} ? substr((string) $record->{$event}, 0, 5) : null;

            if ($current !== null && $current !== $before) {
                $record->markManual($event);
            } elseif ($current === null && $before !== null) {
                $record->clearManual($event);
            }
        }

        $record->load(['user.schedule.days']);
        $record->status = $data['status'] ?? $record->derivedStatus(
            $record->user->scheduleDayFor($record->date),
            $settings->toleranceMinutes(),
        );
        $record->save();

        $removedIncidents = $syncDay->forAttendance((int) $record->user_id, $record->date->toDateString());

        return response()->json([
            'message' => 'Registro de asistencia actualizado.'.$this->removedIncidentsMessage($removedIncidents),
            'removed_incidents' => $removedIncidents,
            'record' => $this->presentAttendance($record, $settings),
        ]);
    }

    /**
     * Remove the retardo of a day, or mark it again.
     *
     * The check-in time is never touched: only the derived retardo is ignored while it is waived.
     */
    public function updateLate(Request $request, AttendanceRecord $record): JsonResponse
    {
        $validated = $request->validate([
            'waived' => ['required', 'boolean'],
        ], [
            'waived.required' => 'Indica si el retardo se quita o se vuelve a marcar.',
            'waived.boolean' => 'El valor del retardo no es válido.',
        ]);

        $settings = PayrollSetting::current();
        $waived = (bool) $validated['waived'];

        $record->load(['user.schedule.days']);
        $record->fill(['late_waived' => $waived]);
        $record->status = $record->derivedStatus(
            $record->user->scheduleDayFor($record->date),
            $settings->toleranceMinutes(),
        );
        $record->save();

        return response()->json([
            'message' => $waived
                ? 'Se quitó el retardo de ese día.'
                : 'El retardo volvió a contar.',
            'record' => $this->presentAttendance($record, $settings),
        ]);
    }

    /**
     * Whether the incoming check-in differs from the stored one (HH:MM).
     */
    protected function checkInChanged(AttendanceRecord $record, ?string $checkIn): bool
    {
        $current = $record->getOriginal('check_in');

        if (blank($current) || blank($checkIn)) {
            return filled($current) || filled($checkIn);
        }

        return substr((string) $current, 0, 5) !== substr((string) $checkIn, 0, 5);
    }

    /**
     * Message fragment for the absence incidents removed by an attendance record.
     *
     * @param  array<int, string>  $removed
     */
    protected function removedIncidentsMessage(array $removed): string
    {
        if ($removed === []) {
            return '';
        }

        return ' Se quitó '.implode(', ', array_map(fn (string $label): string => '«'.$label.'»', $removed)).' de ese día.';
    }

    /**
     * Delete the given attendance record.
     */
    public function destroyAttendance(AttendanceRecord $record): JsonResponse
    {
        $record->delete();

        return response()->json([
            'message' => 'Registro de asistencia eliminado.',
            'deleted_id' => $record->id,
        ]);
    }

    /**
     * Register a single punch (entrada, comida o salida) of a day.
     *
     * The record of the day is created when it does not exist yet, so a punch
     * can be captured without opening the full attendance form.
     */
    public function storePunch(Request $request, SyncIncidentDay $syncDay): JsonResponse
    {
        $validated = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'date' => ['required', 'date_format:Y-m-d'],
            'event' => ['required', Rule::in(array_keys(AttendanceRecord::punchLabels()))],
            'time' => ['required', 'date_format:H:i'],
        ], [
            'user_id.required' => 'Selecciona al empleado.',
            'user_id.exists' => 'El empleado seleccionado no existe.',
            'date.required' => 'Selecciona la fecha del registro.',
            'date.date_format' => 'La fecha del registro no es válida.',
            'event.required' => 'Selecciona el tipo de registro.',
            'event.in' => 'El tipo de registro no es válido.',
            'time.required' => 'Indica la hora del registro.',
            'time.date_format' => 'La hora del registro debe tener el formato HH:MM.',
        ]);

        $event = (string) $validated['event'];
        $label = AttendanceRecord::punchLabels()[$event];
        $settings = PayrollSetting::current();

        $record = AttendanceRecord::query()
            ->where('user_id', $validated['user_id'])
            ->whereDate('date', $validated['date'])
            ->first();

        if (filled($record?->{$event})) {
            return response()->json([
                'message' => 'Ese día ya tiene registrada la '.mb_strtolower($label).'. Edítala en lugar de agregarla.',
            ], 422);
        }

        $record ??= new AttendanceRecord([
            'user_id' => $validated['user_id'],
            'date' => $validated['date'],
        ]);

        $record->{$event} = $validated['time'];
        $record->markManual($event);
        $this->syncRecordStatus($record, $settings);
        $record->save();

        $removedIncidents = $event === 'check_in'
            ? $syncDay->forAttendance((int) $validated['user_id'], (string) $validated['date'])
            : [];

        $record->load(['user.schedule.days']);

        return response()->json([
            'message' => 'Registro de '.mb_strtolower($label).' agregado.'.$this->removedIncidentsMessage($removedIncidents),
            'removed_incidents' => $removedIncidents,
            'record' => $this->presentAttendance($record, $settings),
        ], 201);
    }

    /**
     * Correct the time of a single punch of the day.
     */
    public function updatePunch(Request $request, AttendanceRecord $record): JsonResponse
    {
        $validated = $request->validate([
            'event' => ['required', Rule::in(array_keys(AttendanceRecord::punchLabels()))],
            'time' => ['required', 'date_format:H:i'],
        ], [
            'event.required' => 'Selecciona el tipo de registro.',
            'event.in' => 'El tipo de registro no es válido.',
            'time.required' => 'Indica la hora del registro.',
            'time.date_format' => 'La hora del registro debe tener el formato HH:MM.',
        ]);

        $event = (string) $validated['event'];
        $label = AttendanceRecord::punchLabels()[$event];

        if (blank($record->{$event})) {
            return response()->json([
                'message' => 'Ese día no tiene registrada la '.mb_strtolower($label).'.',
            ], 422);
        }

        $settings = PayrollSetting::current();

        // Si la entrada se corrige, el retardo quitado a mano deja de aplicar.
        if ($event === 'check_in' && $record->checkInLabel() !== $validated['time']) {
            $record->late_waived = false;
        }

        $record->{$event} = $validated['time'];
        $record->markManual($event);
        $this->syncRecordStatus($record, $settings);
        $record->save();
        $record->load(['user.schedule.days']);

        return response()->json([
            'message' => 'Registro de '.mb_strtolower($label).' actualizado.',
            'record' => $this->presentAttendance($record, $settings),
        ]);
    }

    /**
     * Remove a single punch of the day.
     *
     * When the last punch goes away the record is deleted too, so no stale
     * «presente» status is left behind for the day.
     */
    public function destroyPunch(AttendanceRecord $record, string $event): JsonResponse
    {
        if (! array_key_exists($event, AttendanceRecord::punchLabels())) {
            return response()->json(['message' => 'El tipo de registro no es válido.'], 422);
        }

        $label = AttendanceRecord::punchLabels()[$event];

        if (blank($record->{$event})) {
            return response()->json([
                'message' => 'Ese día no tiene registrada la '.mb_strtolower($label).'.',
            ], 422);
        }

        $settings = PayrollSetting::current();

        $record->{$event} = null;
        $record->clearLocation($event);
        $record->clearManual($event);

        if ($event === 'check_in') {
            $record->late_waived = false;
        }

        if (! $record->hasPunches()) {
            $record->delete();

            return response()->json([
                'message' => 'Se eliminó el último registro de ese día.',
                'deleted_id' => $record->id,
            ]);
        }

        $this->syncRecordStatus($record, $settings);
        $record->save();
        $record->load(['user.schedule.days']);

        return response()->json([
            'message' => 'Registro de '.mb_strtolower($label).' eliminado.',
            'record' => $this->presentAttendance($record, $settings),
        ]);
    }

    /**
     * Recompute the stored status from the punches left on the record.
     */
    protected function syncRecordStatus(AttendanceRecord $record, PayrollSetting $settings): void
    {
        $user = $record->relationLoaded('user') ? $record->user : User::find($record->user_id);
        $day = $record->date ? $user?->scheduleDayFor($record->date) : null;

        $record->status = $record->derivedStatus($day, $settings->toleranceMinutes());
    }

    /**
     * Incidents, attendance, settings and periods around the current payroll window.
     *
     * @return array<string, mixed>
     */
    protected function presentUserWithSchedule(User $user): array
    {
        $days = $user->schedule?->days ?? collect();

        return array_merge($this->presentUser($user), [
            'schedule_name' => $user->schedule?->name,
            'schedule_range' => $user->schedule?->timeRangeLabel(),
            'role_name' => $user->role?->name,
            'is_active' => $user->isActive(),
            'has_schedule' => $user->schedule !== null,
            'working_days' => $days
                ->filter(fn (ScheduleDay $day) => $day->is_working_day)
                ->pluck('day_of_week')
                ->values()
                ->all(),
        ]);
    }

    /**
     * Turn a value => label map into a list of options for the Vue island.
     *
     * @param  array<string, string>  $options
     * @return array<int, array{value: string, label: string}>
     */
    protected function options(array $options): array
    {
        return collect($options)
            ->map(fn (string $label, string $value) => ['value' => $value, 'label' => $label])
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    protected function incidentData(IncidentRequest $request, ?Incident $incident = null): array
    {
        $data = $request->validated();

        // Lateness is derived from the attendance record, never stored as an incident.
        $data['minutes'] = null;
        $data['status'] ??= $incident?->status ?? Incident::STATUS_PENDING;

        return $data;
    }

    /**
     * Reload the relations needed by the presenter.
     */
    protected function loadIncident(Incident $incident): Incident
    {
        return $incident->fresh(['user', 'comments.user']) ?? $incident;
    }

    /**
     * @return array<string, mixed>
     */
    protected function presentSettings(PayrollSetting $settings): array
    {
        return [
            'frequency' => $settings->frequency,
            'frequency_label' => $settings->frequencyLabel(),
            'anchor_date' => $settings->anchor_date->toDateString(),
            'anchor_label' => $settings->anchor_date->format('d/m/Y'),
            'payment_weekday' => (int) $settings->payment_weekday,
            'payment_weekday_label' => $settings->paymentWeekdayLabel(),
            'tolerance_minutes' => $settings->toleranceMinutes(),
            'tolerance_label' => $settings->toleranceLabel(),
            'payment_weekdays' => PayrollSetting::weekdayOptions(),
            'frequencies' => [
                [
                    'value' => PayrollSetting::FREQUENCY_WEEKLY,
                    'label' => 'Semanal',
                    'days' => 7,
                    'description' => 'Un periodo de 7 días por semana.',
                ],
                [
                    'value' => PayrollSetting::FREQUENCY_FORTNIGHTLY,
                    'label' => 'Catorcenal',
                    'days' => 14,
                    'description' => 'Un periodo de 14 días, ideal para pagos por catorcena.',
                ],
                [
                    'value' => PayrollSetting::FREQUENCY_SEMIMONTHLY,
                    'label' => 'Quincenal',
                    'days' => 15,
                    'description' => 'Dos cortes al mes: del 1 al 15 y del 16 al último día.',
                ],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function presentUser(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'initials' => $user->initials(),
            'employee_number' => $user->employee_number,
            'position' => $user->position,
            'status' => $user->status,
            'photo_url' => $user->photoUrl(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function presentIncident(Incident $incident): array
    {
        return [
            'id' => $incident->id,
            'user_id' => $incident->user_id,
            'user_name' => $incident->user->name,
            'initials' => $incident->user->initials(),
            'employee_number' => $incident->user->employee_number,
            'position' => $incident->user->position,
            'photo_url' => $incident->user->photoUrl(),
            'type' => $incident->type,
            'type_label' => $incident->typeLabel(),
            'occurred_on' => $incident->occurred_on->toDateString(),
            'date_label' => $incident->occurred_on->format('d/m/Y'),
            'weekday_label' => ucfirst($incident->occurred_on->locale('es')->dayName),
            'minutes' => $incident->minutes,
            'minutes_label' => $incident->minutesLabel(),
            'reason' => $incident->reason,
            'status' => $incident->status,
            'status_label' => $incident->statusLabel(),
            'author_name' => $incident->author?->name,
            'comments_count' => $incident->comments->count(),
            'comments' => $this->presentComments($incident->comments),
            'update_url' => route('incidents.update', $incident),
            'delete_url' => route('incidents.destroy', $incident),
            'status_url' => route('incidents.status.update', $incident),
            'comments_url' => route('incidents.comments.store', $incident),
        ];
    }

    /**
     * @param  Collection<int, IncidentComment>  $comments
     * @return array<int, array<string, mixed>>
     */
    protected function presentComments(Collection $comments): array
    {
        return $comments
            ->map(fn (IncidentComment $comment) => [
                'id' => $comment->id,
                'body' => $comment->body,
                'author_name' => $comment->user?->name ?? 'Sistema',
                'author_initials' => $comment->user?->initials() ?? '?',
                'created_label' => $comment->created_at?->format('d/m/Y H:i'),
                'delete_url' => route('incidents.comments.destroy', $comment),
            ])
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    protected function presentAttendance(AttendanceRecord $record, ?PayrollSetting $settings = null): array
    {
        $settings ??= PayrollSetting::current();

        return [
            'id' => $record->id,
            'user_id' => $record->user_id,
            'user_name' => $record->user->name,
            'initials' => $record->user->initials(),
            'employee_number' => $record->user->employee_number,
            'position' => $record->user->position,
            'photo_url' => $record->user->photoUrl(),
            'date' => $record->date->toDateString(),
            'date_label' => $record->date->format('d/m/Y'),
            'weekday_label' => ucfirst($record->date->locale('es')->dayName),
            'check_in' => $record->checkInLabel(),
            'meal_out' => $record->mealOutLabel(),
            'meal_in' => $record->mealInLabel(),
            'check_out' => $record->checkOutLabel(),
            ...$this->attendanceMetrics($record, $settings),
            'status' => $record->status,
            'status_label' => $record->statusLabel(),
            'notes' => $record->notes,
            'punches' => collect($record->punches())
                ->map(fn (array $punch) => [
                    ...$punch,
                    'update_url' => route('incidents.attendance.punch.update', $record),
                    'delete_url' => route('incidents.attendance.punch.destroy', [
                        'record' => $record,
                        'event' => $punch['key'],
                    ]),
                ])
                ->values()
                ->all(),
            'update_url' => route('incidents.attendance.update', $record),
            'delete_url' => route('incidents.attendance.destroy', $record),
            'late_url' => route('incidents.attendance.late', $record),
        ];
    }

    /**
     * Worked, meal, overtime and lateness data for an attendance record.
     *
     * @return array<string, mixed>
     */
    protected function attendanceMetrics(AttendanceRecord $record, PayrollSetting $settings): array
    {
        $day = $record->user->scheduleDayFor($record->date);
        $scheduled = $day?->is_working_day ? $day->durationMinutes() : 0;

        $meal = $this->minutesBetween($record->meal_out, $record->meal_in);
        $span = $this->minutesBetween($record->check_in, $record->check_out);
        $worked = $span === null ? null : max(0, $span - ($meal ?? 0));
        $overtime = ($worked !== null && $scheduled > 0) ? max(0, $worked - $scheduled) : 0;

        $tolerance = $settings->toleranceMinutes();
        $late = $record->lateMinutesFor($day);
        $lateMinutes = $late !== null && $late > 0 ? $late : 0;
        $lateWaived = (bool) $record->late_waived;

        return [
            'meal_minutes' => $meal,
            'meal_label' => $meal !== null ? Schedule::formatMinutes($meal) : null,
            'scheduled_minutes' => $scheduled,
            'scheduled_label' => $scheduled > 0 ? Schedule::formatMinutes($scheduled) : null,
            'scheduled_start_label' => $day?->is_working_day ? $day->startLabel() : null,
            'late_minutes' => $lateMinutes,
            'late_label' => $lateMinutes > 0 ? Schedule::formatMinutes($lateMinutes) : null,
            'late_exceeds' => $record->lateExceedsFor($day, $tolerance),
            // El retardo se puede quitar y volver a marcar sin tocar la hora de entrada.
            'late_waived' => $lateWaived,
            'late_waivable' => $lateMinutes > $tolerance,
            'tolerance_minutes' => $tolerance,
            'worked_minutes' => $worked,
            'worked_label' => $worked !== null ? Schedule::formatMinutes($worked) : null,
            'overtime_minutes' => $overtime,
            'overtime_label' => $overtime > 0 ? Schedule::formatMinutes($overtime) : null,
            'has_overtime' => $overtime > 0,
            'is_open' => filled($record->check_in) && blank($record->check_out),
        ];
    }

    /**
     * Minutes between two stored times, handling overnight ranges.
     */
    protected function minutesBetween(?string $start, ?string $end): ?int
    {
        if (blank($start) || blank($end)) {
            return null;
        }

        $from = CarbonImmutable::createFromFormat('H:i:s', $this->normalizeTime($start));
        $to = CarbonImmutable::createFromFormat('H:i:s', $this->normalizeTime($end));

        if ($to->lessThan($from)) {
            $to = $to->addDay();
        }

        return (int) $from->diffInMinutes($to);
    }

    /**
     * Normalize a stored time value to HH:MM:SS.
     */
    protected function normalizeTime(string $time): string
    {
        return strlen($time) === 5 ? $time.':00' : substr($time, 0, 8);
    }
}
