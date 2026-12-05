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

    public const TYPE_PERMISO = 'permiso';

    public const TYPE_VACACIONES = 'vacaciones';

    public const TYPE_INCAPACIDAD = 'incapacidad';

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
            self::TYPE_PERMISO => 'Permiso',
            self::TYPE_VACACIONES => 'Vacaciones',
            self::TYPE_INCAPACIDAD => 'Incapacidad',
        ];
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
