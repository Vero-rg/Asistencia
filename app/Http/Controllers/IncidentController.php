<?php

namespace App\Http\Controllers;

use App\Http\Requests\AttendanceRecordRequest;
use App\Http\Requests\IncidentRequest;
use App\Http\Requests\PayrollSettingRequest;
use App\Models\AttendanceRecord;
use App\Models\Incident;
use App\Models\IncidentComment;
use App\Models\PayrollPeriod;
use App\Models\PayrollSetting;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

class IncidentController extends Controller
{
    protected const PERIODS_BEFORE = 6;

    protected const PERIODS_AFTER = 3;

    /**
     * Display the incidents module.
     */
    public function index(Request $request): View
    {
        $settings = PayrollSetting::current();

        return view('incidents.index', [
            'vueProps' => [
                ...$this->moduleData($settings, $request->string('periodo')->toString()),
                'users' => User::query()
                    ->orderBy('name')
                    ->get(['id', 'name', 'employee_number', 'photo_path', 'position', 'status'])
                    ->map(fn (User $user) => $this->presentUser($user))
                    ->values()
                    ->all(),
                'storeUrl' => route('incidents.store'),
                'settingsUrl' => route('incidents.settings.update'),
                'attendanceStoreUrl' => route('incidents.attendance.store'),
            ],
        ]);
    }

    /**
     * Update the payroll frequency used to build the periods.
     */
    public function updateSettings(PayrollSettingRequest $request): JsonResponse
    {
        $settings = PayrollSetting::current();
        $settings->update($request->validated());

        return response()->json([
            'message' => 'Los periodos de nómina se actualizaron correctamente.',
            ...$this->moduleData($settings),
        ]);
    }

    /**
     * Register a new incident.
     */
    public function store(IncidentRequest $request): JsonResponse
    {
        $incident = Incident::create([
            ...$this->incidentData($request),
            'created_by' => $request->user()?->id,
        ]);

        return response()->json([
            'message' => 'Incidencia registrada correctamente.',
            'incident' => $this->presentIncident($this->loadIncident($incident)),
        ], 201);
    }

    /**
     * Update the given incident.
     */
    public function update(IncidentRequest $request, Incident $incident): JsonResponse
    {
        $incident->update($this->incidentData($request));

        return response()->json([
            'message' => 'Incidencia actualizada correctamente.',
            'incident' => $this->presentIncident($this->loadIncident($incident)),
        ]);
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
    public function storeAttendance(AttendanceRecordRequest $request): JsonResponse
    {
        $record = AttendanceRecord::create($request->validated())->load('user');

        return response()->json([
            'message' => 'Registro de asistencia guardado.',
            'record' => $this->presentAttendance($record),
        ], 201);
    }

    /**
     * Update the given attendance record.
     */
    public function updateAttendance(AttendanceRecordRequest $request, AttendanceRecord $record): JsonResponse
    {
        $record->update($request->validated());
        $record->load('user');

        return response()->json([
            'message' => 'Registro de asistencia actualizado.',
            'record' => $this->presentAttendance($record),
        ]);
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
     * Incidents, attendance, settings and periods around the current payroll window.
     *
     * @return array<string, mixed>
     */
    protected function moduleData(PayrollSetting $settings, ?string $periodKey = null): array
    {
        $today = CarbonImmutable::today();
        $currentPeriod = PayrollPeriod::forDate($settings, $today);
        $periods = PayrollPeriod::sequence($settings, $today, self::PERIODS_BEFORE, self::PERIODS_AFTER);

        $periodList = $periods->map(fn (PayrollPeriod $period) => $period->toArray())->values()->all();
        $selectedKey = collect($periodList)->pluck('key')->contains($periodKey)
            ? $periodKey
            : $currentPeriod->key();

        $windowStart = $periods->first()->start->toDateString();
        $windowEnd = $periods->last()->end->toDateString();

        $incidents = Incident::query()
            ->with(['user', 'comments.user'])
            ->whereBetween('occurred_on', [$windowStart, $windowEnd])
            ->orderByDesc('occurred_on')
            ->orderByDesc('id')
            ->get();

        $attendance = AttendanceRecord::query()
            ->with('user')
            ->whereBetween('date', [$windowStart, $windowEnd])
            ->orderByDesc('date')
            ->orderBy('id')
            ->get();

        return [
            'settings' => $this->presentSettings($settings),
            'periods' => $periodList,
            'selectedPeriodKey' => $selectedKey,
            'currentPeriodKey' => $currentPeriod->key(),
            'incidents' => $incidents->map(fn (Incident $incident) => $this->presentIncident($incident))->values()->all(),
            'attendance' => $attendance->map(fn (AttendanceRecord $record) => $this->presentAttendance($record))->values()->all(),
            'incidentTypes' => $this->options(Incident::types()),
            'incidentStatuses' => $this->options(Incident::statuses()),
            'attendanceStatuses' => $this->options(AttendanceRecord::statuses()),
        ];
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
    protected function incidentData(IncidentRequest $request): array
    {
        $data = $request->validated();

        if ($data['type'] !== Incident::TYPE_RETARDO) {
            $data['minutes'] = null;
        }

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
    protected function presentAttendance(AttendanceRecord $record): array
    {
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
            'check_out' => $record->checkOutLabel(),
            'status' => $record->status,
            'status_label' => $record->statusLabel(),
            'notes' => $record->notes,
            'update_url' => route('incidents.attendance.update', $record),
            'delete_url' => route('incidents.attendance.destroy', $record),
        ];
    }
}
