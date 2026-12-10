<?php

namespace App\Http\Controllers;

use App\Actions\Incidents\SyncIncidentDay;
use App\Http\Controllers\Concerns\RegistersAttendancePunches;
use App\Http\Requests\AttendanceClockRequest;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

class KioskController extends Controller
{
    use RegistersAttendancePunches;

    /**
     * Standalone kiosk for employees without a system session.
     */
    public function index(): View
    {
        return view('kiosk.index', [
            'vueProps' => [
                'identifyUrl' => route('kiosk.identify'),
                'storeUrl' => route('kiosk.store'),
                'todayLabel' => ucfirst(Carbon::now()->locale('es')->translatedFormat('l j \d\e F Y')),
            ],
        ]);
    }

    /**
     * Find the employee by badge number and return today's attendance state.
     */
    public function identify(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'employee_number' => ['required', 'string', 'max:50'],
        ], [
            'employee_number.required' => 'Escribe tu número de empleado.',
        ]);

        $user = $this->findEmployee($validated['employee_number']);

        if ($user === null) {
            return response()->json([
                'message' => 'No encontramos un empleado activo con ese código.',
            ], 404);
        }

        return response()->json([
            'message' => 'Bienvenido, '.$user->name.'.',
            ...$this->state($user),
        ]);
    }

    /**
     * Register an attendance event from the kiosk, with the device location.
     */
    public function store(Request $request, SyncIncidentDay $syncDay): JsonResponse
    {
        $validated = $request->validate([
            'employee_number' => ['required', 'string', 'max:50'],
            'event' => ['required', 'string', Rule::in(AttendanceClockRequest::EVENTS)],
            'location' => ['nullable', 'array'],
            'location.lat' => ['required_with:location', 'numeric', 'between:-90,90'],
            'location.lng' => ['required_with:location', 'numeric', 'between:-180,180'],
            'location.accuracy' => ['nullable', 'numeric', 'min:0'],
        ], [
            'employee_number.required' => 'Escribe tu número de empleado.',
            'event.required' => 'Selecciona el registro que quieres guardar.',
            'event.in' => 'El tipo de registro no es válido.',
            'location.lat.between' => 'La ubicación recibida no es válida.',
            'location.lng.between' => 'La ubicación recibida no es válida.',
        ]);

        $user = $this->findEmployee($validated['employee_number']);

        if ($user === null) {
            return response()->json([
                'message' => 'No encontramos un empleado activo con ese código.',
            ], 404);
        }

        $location = isset($validated['location']['lat'], $validated['location']['lng'])
            ? [
                'lat' => round((float) $validated['location']['lat'], 7),
                'lng' => round((float) $validated['location']['lng'], 7),
                'accuracy' => isset($validated['location']['accuracy'])
                    ? (int) round((float) $validated['location']['accuracy'])
                    : null,
            ]
            : null;

        $result = $this->registerEvent($user, $validated['event'], $syncDay, $location);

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
            ...$this->state($user),
        ]);
    }

    /**
     * Employee holding the given badge number.
     *
     * Tablets only type digits on the numpad, so a code like "EMP-0001" can
     * also be found by its numeric part ("0001").
     */
    protected function findEmployee(string $code): ?User
    {
        $code = trim($code);

        if ($code === '') {
            return null;
        }

        $user = User::query()
            ->where('status', User::STATUS_ACTIVE)
            ->where('employee_number', $code)
            ->first();

        if ($user !== null) {
            return $user;
        }

        $digits = preg_replace('/\D/', '', $code);

        if ($digits === '') {
            return null;
        }

        return User::query()
            ->where('status', User::STATUS_ACTIVE)
            ->whereNotNull('employee_number')
            ->get()
            ->first(fn (User $candidate): bool => $this->digitsMatch((string) $candidate->employee_number, $digits));
    }

    /**
     * Compare two badge numbers ignoring prefixes and leading zeros.
     */
    protected function digitsMatch(string $candidate, string $digits): bool
    {
        $candidateDigits = preg_replace('/\D/', '', $candidate);

        return $candidateDigits === $digits
            || (ltrim($candidateDigits, '0') ?: '0') === (ltrim($digits, '0') ?: '0');
    }

    /**
     * Today's attendance state of the employee, shaped for the kiosk island.
     *
     * @return array<string, mixed>
     */
    protected function state(User $user): array
    {
        $now = Carbon::now();
        $record = $this->todayRecord($user->getKey());
        $day = $this->scheduleDay($user, $now);

        return [
            'employee' => [
                'id' => $user->getKey(),
                'name' => $user->name,
                'initials' => $user->initials(),
                'employee_number' => $user->employee_number,
                'position' => $user->position,
                'photo_url' => $user->photoUrl(),
            ],
            'today_label' => ucfirst($now->locale('es')->translatedFormat('l j \d\e F Y')),
            'now' => $now->format('H:i:s'),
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
            'is_complete' => filled($record?->check_out),
            'store_url' => route('kiosk.store'),
        ];
    }
}
