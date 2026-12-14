<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Laravel\Jetstream\HasProfilePhoto;

#[Fillable([
    'name',
    'employee_number',
    'photo_path',
    'hire_date',
    'position',
    'schedule_id',
    'status',
    'has_system_access',
    'role_id',
    'email',
    'email_verified_at',
    'password',
])]
#[Hidden(['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasProfilePhoto, Notifiable, TwoFactorAuthenticatable;

    public const STATUS_ACTIVE = 'active';

    public const STATUS_INACTIVE = 'inactive';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'hire_date' => 'date',
            'has_system_access' => 'boolean',
            'password' => 'hashed',
            'two_factor_confirmed_at' => 'datetime',
        ];
    }

    /**
     * Role assigned in the system.
     *
     * @return BelongsTo<Role, $this>
     */
    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    /**
     * Working schedule assigned to the user.
     *
     * @return BelongsTo<Schedule, $this>
     */
    public function schedule(): BelongsTo
    {
        return $this->belongsTo(Schedule::class);
    }

    /**
     * Incidents registered for the user.
     *
     * @return HasMany<Incident, $this>
     */
    public function incidents(): HasMany
    {
        return $this->hasMany(Incident::class);
    }

    /**
     * Attendance records registered for the user.
     *
     * @return HasMany<AttendanceRecord, $this>
     */
    public function attendanceRecords(): HasMany
    {
        return $this->hasMany(AttendanceRecord::class);
    }

    /**
     * Schedule day that applies to the given date.
     */
    public function scheduleDayFor(CarbonInterface $date): ?ScheduleDay
    {
        $this->loadMissing('schedule.days');

        return $this->schedule?->days->firstWhere('day_of_week', $date->isoWeekday());
    }

    /**
     * Whether the user is currently active.
     */
    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    /**
     * Whether the user is allowed to sign in.
     */
    public function canSignIn(): bool
    {
        return $this->isActive() && (bool) $this->has_system_access && filled($this->password);
    }

    /**
     * Whether the user's role grants the given permission.
     */
    public function hasPermission(string $permission): bool
    {
        $role = $this->role;

        if (! $role) {
            return false;
        }

        return $role->isAdmin() || in_array($permission, $role->permissionKeys(), true);
    }

    /**
     * Permission keys granted to the user. The administrator role holds them all.
     *
     * @return array<int, string>
     */
    public function permissionKeys(): array
    {
        $role = $this->role;

        if (! $role) {
            return [];
        }

        if ($role->isAdmin()) {
            return Permission::query()->orderBy('id')->pluck('key')->values()->all();
        }

        return $role->permissionKeys();
    }

    /**
     * Map Jetstream's profile photo attribute onto the users module column.
     */
    protected function profilePhotoPath(): Attribute
    {
        return Attribute::make(
            get: fn (): ?string => $this->photo_path,
            set: fn (?string $value): array => ['photo_path' => $value],
        );
    }

    /**
     * Public URL for the profile picture, when available.
     */
    public function photoUrl(): ?string
    {
        if (blank($this->photo_path)) {
            return null;
        }

        return Storage::disk('public')->url($this->photo_path);
    }

    /**
     * Jetstream expects a resolved URL for the profile picture.
     */
    protected function profilePhotoUrl(): Attribute
    {
        return Attribute::make(
            get: fn (): string => $this->photoUrl() ?? $this->defaultProfilePhotoUrl(),
        );
    }

    /**
     * Avatar fallback generated locally (no external requests).
     */
    protected function defaultProfilePhotoUrl(): string
    {
        $initials = $this->initials();

        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="128" height="128" viewBox="0 0 128 128">'
            .'<rect width="128" height="128" rx="64" fill="#4f46e5"/>'
            .'<text x="50%" y="50%" dy="0.35em" text-anchor="middle" font-family="ui-sans-serif, system-ui, sans-serif" font-size="52" font-weight="600" fill="#ffffff">'.$initials.'</text>'
            .'</svg>';

        return 'data:image/svg+xml;charset=UTF-8,'.rawurlencode($svg);
    }

    /**
     * Initials used as avatar fallback, e.g. "Ana López" => "AL".
     */
    public function initials(): string
    {
        $words = preg_split('/\s+/', trim((string) $this->name), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        $initials = collect($words)
            ->take(2)
            ->map(fn (string $word) => Str::upper(Str::substr($word, 0, 1)))
            ->implode('');

        return $initials !== '' ? $initials : '?';
    }

    /**
     * Human readable status label.
     */
    public function statusLabel(): string
    {
        return $this->isActive() ? 'Activo' : 'Inactivo';
    }
}
