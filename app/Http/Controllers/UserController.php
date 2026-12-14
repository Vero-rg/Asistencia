<?php

namespace App\Http\Controllers;

use App\Http\Requests\UserRequest;
use App\Models\Role;
use App\Models\Schedule;
use App\Models\ScheduleDay;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class UserController extends Controller
{
    /**
     * Display the user management module.
     */
    public function index(Request $request): View
    {
        $users = User::with(['role', 'schedule.days'])->orderBy('name')->get();

        // El panel puede abrir el listado ya filtrado, por ejemplo en activos.
        $status = $request->query('estatus');
        $status = in_array($status, [User::STATUS_ACTIVE, User::STATUS_INACTIVE], true) ? $status : '';

        return view('users.index', [
            'usersCount' => $users->count(),
            'vueProps' => [
                'users' => $users
                    ->map(fn (User $user) => $this->presentUser($user, $request->user()))
                    ->values()
                    ->all(),
                'createUrl' => route('users.create'),
                'initialStatus' => $status,
                'can' => [
                    'create' => $request->user()->hasPermission('users.create'),
                    'edit' => $request->user()->hasPermission('users.edit'),
                    'delete' => $request->user()->hasPermission('users.delete'),
                ],
            ],
        ]);
    }

    /**
     * Display the dedicated page for creating a new user.
     */
    public function create(): View
    {
        return view('users.create', [
            'roles' => Role::orderBy('name')->get(['id', 'name']),
            'schedules' => Schedule::with('days')->orderBy('name')->get(),
        ]);
    }

    /**
     * Display the dedicated page for editing an existing user.
     */
    public function edit(User $user): View
    {
        return view('users.edit', [
            'user' => $user,
            'roles' => Role::orderBy('name')->get(['id', 'name']),
            'schedules' => Schedule::with('days')->orderBy('name')->get(),
        ]);
    }

    /**
     * Display the detail sheet for the given user.
     */
    public function show(Request $request, User $user): View
    {
        $user->load(['role.permissions', 'schedule.days']);

        return view('users.show', [
            'user' => $user,
            'detail' => $this->presentUserDetail($user, $request->user()),
        ]);
    }

    /**
     * Store a newly created user.
     */
    public function store(UserRequest $request): JsonResponse|RedirectResponse
    {
        $data = $request->safe()->except(['photo', 'remove_photo']);
        $generatedPassword = null;

        if ($request->boolean('has_system_access')) {
            $generatedPassword = Str::password(12);
            $data['password'] = $generatedPassword;
            $data['email_verified_at'] = now();
        } else {
            $data['email'] = null;
            $data['password'] = null;
            $data['role_id'] = null;
            $data['email_verified_at'] = null;
        }

        if ($request->hasFile('photo')) {
            $data['photo_path'] = $request->file('photo')->store('users', 'public');
        }

        $user = User::create($data);

        if (! $request->expectsJson()) {
            return redirect()
                ->route('users.show', $user)
                ->with('status', 'Usuario creado correctamente.')
                ->with('generated_password', $generatedPassword);
        }

        return response()->json([
            'message' => 'Usuario creado correctamente.',
            'user' => $this->presentUser($user->load(['role', 'schedule']), $request->user()),
            'generated_password' => $generatedPassword,
        ], 201);
    }

    /**
     * Update the given user.
     */
    public function update(UserRequest $request, User $user): JsonResponse|RedirectResponse
    {
        $hasAccess = $request->boolean('has_system_access');
        $status = $request->string('status')->toString();

        if ($user->is($request->user()) && (! $hasAccess || $status !== User::STATUS_ACTIVE)) {
            return $this->failure($request, 'No puedes quitarte el acceso al sistema ni desactivar tu propia cuenta.');
        }

        $data = $request->safe()->except(['photo', 'remove_photo']);

        // La contraseña solo se toca si quien edita capturó una nueva.
        $newPassword = $data['password'] ?? null;
        unset($data['password']);

        $generatedPassword = null;

        if ($hasAccess) {
            if (filled($newPassword)) {
                $data['password'] = $newPassword;
            } elseif (blank($user->password)) {
                $generatedPassword = Str::password(12);
                $data['password'] = $generatedPassword;
            }

            $data['email_verified_at'] = $user->email_verified_at ?? now();
        } else {
            $data['email'] = null;
            $data['password'] = null;
            $data['role_id'] = null;
            $data['email_verified_at'] = null;
        }

        if ($request->hasFile('photo')) {
            $this->deletePhoto($user);
            $data['photo_path'] = $request->file('photo')->store('users', 'public');
        } elseif ($request->boolean('remove_photo')) {
            $this->deletePhoto($user);
            $data['photo_path'] = null;
        }

        $user->update($data);

        if (! $request->expectsJson()) {
            return redirect()
                ->route('users.show', $user)
                ->with('status', 'Usuario actualizado correctamente.')
                ->with('generated_password', $generatedPassword);
        }

        return response()->json([
            'message' => 'Usuario actualizado correctamente.',
            'user' => $this->presentUser($user->load(['role', 'schedule']), $request->user()),
            'generated_password' => $generatedPassword,
        ]);
    }

    /**
     * Delete the given user.
     */
    public function destroy(Request $request, User $user): JsonResponse|RedirectResponse
    {
        if ($user->is($request->user())) {
            return $this->failure($request, 'No puedes eliminar tu propia cuenta.');
        }

        $remainingAdmins = User::whereHas('role', fn ($query) => $query->where('slug', 'admin'))
            ->whereKeyNot($user->getKey())
            ->count();

        if ($user->role?->slug === 'admin' && $remainingAdmins === 0) {
            return $this->failure($request, 'Debe existir al menos un usuario con rol Administrador.');
        }

        $this->deletePhoto($user);
        $user->delete();

        if (! $request->expectsJson()) {
            return redirect()
                ->route('users.index')
                ->with('status', 'Usuario eliminado correctamente.');
        }

        return response()->json([
            'message' => 'Usuario eliminado correctamente.',
            'deleted_id' => $user->getKey(),
        ]);
    }

    /**
     * Error response for JSON requests (Vue island) or regular form submissions.
     */
    protected function failure(Request $request, string $message): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson()) {
            return response()->json(['message' => $message], 422);
        }

        return redirect()->back()->with('error', $message);
    }

    /**
     * Shape a user for the Vue island.
     *
     * @return array<string, mixed>
     */
    protected function presentUser(User $user, ?User $currentUser): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'initials' => $user->initials(),
            'employee_number' => $user->employee_number,
            'hire_date' => $user->hire_date?->toDateString(),
            'hire_date_label' => $user->hire_date?->format('d/m/Y'),
            'position' => $user->position,
            'status' => $user->status,
            'status_label' => $user->statusLabel(),
            'has_system_access' => (bool) $user->has_system_access,
            'email' => $user->email,
            'role_id' => $user->role_id,
            'role_name' => $user->role?->name,
            'schedule_id' => $user->schedule_id,
            'schedule_name' => $user->schedule?->name,
            'schedule_time' => $user->schedule?->timeRangeLabel(),
            'schedule_summary' => $user->schedule
                ? collect([$user->schedule->daysSummary(), $user->schedule->weeklyHoursLabel()])
                    ->filter()
                    ->implode(' · ')
                : null,
            'photo_url' => $user->photoUrl(),
            'last_login_label' => $user->last_login_at?->format('d/m/Y H:i'),
            'is_self' => $currentUser?->is($user) ?? false,
            'show_url' => route('users.show', $user),
            'edit_url' => route('users.edit', $user),
            'update_url' => route('users.update', $user),
            'delete_url' => route('users.destroy', $user),
        ];
    }

    /**
     * Shape a user for the detail sheet (Blade view).
     *
     * @return array<string, mixed>
     */
    protected function presentUserDetail(User $user, ?User $currentUser): array
    {
        return array_merge($this->presentUser($user, $currentUser), [
            'email_label' => $user->email ?? 'Sin correo registrado',
            'email_verified_label' => $user->email_verified_at?->format('d/m/Y H:i'),
            'role_description' => $user->role?->description,
            'role_permissions_count' => $user->role?->permissions->count() ?? 0,
            'schedule_working_days' => $user->schedule?->workingDaysCount() ?? 0,
            'schedule_weekly_hours' => $user->schedule?->weeklyHoursLabel(),
            'schedule_days' => $user->schedule
                ? $user->schedule->days
                    ->sortBy('day_of_week')
                    ->map(fn (ScheduleDay $day): array => [
                        'label' => $day->dayLabel(),
                        'short' => $day->shortLabel(),
                        'hours_label' => $day->timeRangeLabel(),
                        'duration_label' => $day->is_working_day && $day->durationMinutes() > 0 ? $day->durationLabel() : null,
                        'is_working_day' => $day->is_working_day,
                    ])
                    ->values()
                    ->all()
                : [],
            'schedule_rest_days' => $user->schedule
                ? ($user->schedule->days
                    ->reject(fn (ScheduleDay $day): bool => $day->is_working_day)
                    ->sortBy('day_of_week')
                    ->map(fn (ScheduleDay $day): string => $day->shortLabel())
                    ->implode(', ') ?: 'Sin días de descanso')
                : null,
            'last_login_ip' => $user->last_login_ip,
            'edit_url' => route('users.edit', $user),
            'index_url' => route('users.index'),
        ]);
    }

    /**
     * Remove the stored profile picture, if any.
     */
    protected function deletePhoto(User $user): void
    {
        if (filled($user->photo_path) && Storage::disk('public')->exists($user->photo_path)) {
            Storage::disk('public')->delete($user->photo_path);
        }
    }
}
