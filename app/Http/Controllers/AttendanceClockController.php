<?php

namespace App\Http\Controllers;

use App\Actions\Incidents\SyncIncidentDay;
use App\Http\Controllers\Concerns\RegistersAttendancePunches;
use App\Http\Requests\AttendanceClockRequest;
use App\Models\AttendanceRecord;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class AttendanceClockController extends Controller
{
    use RegistersAttendancePunches;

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
        $location = $this->locationFromRequest($request->validated());
        $result = $this->registerEvent($user, $request->string('event')->toString(), $syncDay, $location);

        if (isset($result['error'])) {
            return response()->json(['message' => $result['error']], 422);
        }

        $message = $result['message'];

        if ($result['removed_incidents'] !== []) {
            $message .= ' Se quitó '.implode(', ', array_map(
                fn (string $label): string => '«'.$label.'»',
                $result['removed_incidents'],
            )).' de hoy.';
        }

        return response()->json([
            'message' => $message,
            'location_saved' => $location !== null,
            'removed_incidents' => $result['removed_incidents'],
            ...$this->state($user),
        ]);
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
        $status = $record?->status;

        // Un registro sin entrada (por ejemplo, tras borrar esa marca en incidencias)
        // ya no puede seguir mostrándose como «presente».
        if ($record && blank($record->check_in) && in_array($status, [
            AttendanceRecord::STATUS_PRESENT,
            AttendanceRecord::STATUS_LATE,
        ], true)) {
            $status = AttendanceRecord::STATUS_INCOMPLETE;
        }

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
                'status' => $status,
                'status_label' => $status ? (AttendanceRecord::statuses()[$status] ?? $status) : null,
            ],
            'steps' => $this->steps($record),
            'actions' => $this->availableActions($record),
            'next_action' => $this->nextAction($record),
            'store_url' => route('attendance.clock.store'),
        ];
    }
}
