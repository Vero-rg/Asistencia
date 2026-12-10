<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['user_id', 'type', 'occurred_on', 'minutes', 'reason', 'status', 'created_by'])]
class Incident extends Model
{
    public const TYPE_RETARDO = 'retardo';

    public const TYPE_FALTA = 'falta';

    public const TYPE_PERMISO_CON_GOCE = 'permiso_con_goce';

    public const TYPE_PERMISO_SIN_GOCE = 'permiso_sin_goce';

    public const TYPE_VACACIONES = 'vacaciones';

    public const TYPE_DESCANSO = 'descanso';

    public const TYPE_INCAPACIDAD_LABORAL = 'incapacidad_laboral';

    public const TYPE_INCAPACIDAD_GENERAL = 'incapacidad_general';

    /**
     * Incident types where the employee did not work the day, so they replace the attendance record.
     *
     * @var array<int, string>
     */
    public const ABSENCE_TYPES = [
        self::TYPE_FALTA,
        self::TYPE_PERMISO_CON_GOCE,
        self::TYPE_PERMISO_SIN_GOCE,
        self::TYPE_VACACIONES,
        self::TYPE_DESCANSO,
        self::TYPE_INCAPACIDAD_LABORAL,
        self::TYPE_INCAPACIDAD_GENERAL,
    ];

    public const STATUS_PENDING = 'pending';

    public const STATUS_JUSTIFIED = 'justified';

    public const STATUS_REJECTED = 'rejected';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'occurred_on' => 'date:Y-m-d',
            'minutes' => 'integer',
        ];
    }

    /**
     * Employee affected by the incident.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * User who captured the incident.
     *
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Follow-up comments.
     *
     * @return HasMany<IncidentComment, $this>
     */
    public function comments(): HasMany
    {
        return $this->hasMany(IncidentComment::class)->orderBy('created_at');
    }

    /**
     * Available incident types keyed by stored value.
     *
     * @return array<string, string>
     */
    public static function types(): array
    {
        return [
            self::TYPE_RETARDO => 'Retardo',
            self::TYPE_FALTA => 'Falta',
            self::TYPE_PERMISO_CON_GOCE => 'Permiso con goce',
            self::TYPE_PERMISO_SIN_GOCE => 'Permiso sin goce',
            self::TYPE_VACACIONES => 'Vacaciones',
            self::TYPE_DESCANSO => 'Día de descanso',
            self::TYPE_INCAPACIDAD_LABORAL => 'Incapacidad laboral',
            self::TYPE_INCAPACIDAD_GENERAL => 'Incapacidad general',
        ];
    }

    /**
     * Incident types that can be registered by hand.
     *
     * Lateness is derived from the attendance check-in and the configured tolerance,
     * so it is no longer captured as an incident.
     *
     * @return array<string, string>
     */
    public static function selectableTypes(): array
    {
        return array_diff_key(self::types(), [self::TYPE_RETARDO => true]);
    }

    /**
     * Whether the incident means the employee did not work that day.
     */
    public function isAbsence(): bool
    {
        return in_array($this->type, self::ABSENCE_TYPES, true);
    }

    /**
     * Available follow-up statuses keyed by stored value.
     *
     * @return array<string, string>
     */
    public static function statuses(): array
    {
        return [
            self::STATUS_PENDING => 'Pendiente',
            self::STATUS_JUSTIFIED => 'Justificada',
            self::STATUS_REJECTED => 'Rechazada',
        ];
    }

    /**
     * Human readable incident type.
     */
    public function typeLabel(): string
    {
        return self::types()[$this->type] ?? $this->type;
    }

    /**
     * Human readable follow-up status.
     */
    public function statusLabel(): string
    {
        return self::statuses()[$this->status] ?? $this->status;
    }

    /**
     * Late minutes as "45 min" or "1 h 25 min".
     */
    public function minutesLabel(): ?string
    {
        if (! $this->minutes) {
            return null;
        }

        $hours = intdiv($this->minutes, 60);
        $minutes = $this->minutes % 60;

        if ($hours === 0) {
            return $minutes.' min';
        }

        return $minutes === 0 ? $hours.' h' : $hours.' h '.$minutes.' min';
    }
}
