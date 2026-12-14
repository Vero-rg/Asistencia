<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['user_id', 'date', 'check_in', 'meal_out', 'meal_in', 'check_out', 'locations', 'manual_punches', 'status', 'late_waived', 'notes'])]
class AttendanceRecord extends Model
{
    public const STATUS_PRESENT = 'present';

    public const STATUS_LATE = 'late';

    public const STATUS_INCOMPLETE = 'incomplete';

    public const STATUS_ABSENT = 'absent';

    public const STATUS_REST = 'rest';

    public const STATUS_HOLIDAY = 'holiday';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'date' => 'date:Y-m-d',
            'late_waived' => 'boolean',
            'locations' => 'array',
            'manual_punches' => 'array',
        ];
    }

    /**
     * GPS coordinates captured for an attendance event of the day.
     *
     * @return array{lat: float, lng: float, accuracy: int|null, at: string|null}|null
     */
    public function locationFor(string $event): ?array
    {
        $location = $this->locations[$event] ?? null;

        if (! is_array($location) || ! isset($location['lat'], $location['lng'])) {
            return null;
        }

        return [
            'lat' => (float) $location['lat'],
            'lng' => (float) $location['lng'],
            'accuracy' => isset($location['accuracy']) ? (int) $location['accuracy'] : null,
            'at' => $location['at'] ?? null,
        ];
    }

    /**
     * Remember the location captured for an attendance event.
     *
     * @param  array<string, mixed>  $location
     */
    public function setLocation(string $event, array $location): void
    {
        $locations = $this->locations ?? [];
        $locations[$event] = $location;

        $this->locations = $locations;
    }

    /**
     * Attendance events of the day keyed by column name, with their labels.
     *
     * @return array<string, string>
     */
    public static function punchLabels(): array
    {
        return [
            'check_in' => 'Entrada',
            'meal_out' => 'Salida a comer',
            'meal_in' => 'Entrada de comida',
            'check_out' => 'Salida de jornada',
        ];
    }

    /**
     * Forget the captured location of an attendance event.
     */
    public function clearLocation(string $event): void
    {
        $locations = $this->locations ?? [];

        unset($locations[$event]);

        $this->locations = $locations === [] ? null : $locations;
    }

    /**
     * Whether the attendance event was captured by hand from incidencias.
     */
    public function isManualPunch(string $event): bool
    {
        return (bool) ($this->manual_punches[$event] ?? false);
    }

    /**
     * Remember that an attendance event was captured by hand from incidencias.
     */
    public function markManual(string $event): void
    {
        $manual = $this->manual_punches ?? [];
        $manual[$event] = true;

        $this->manual_punches = $manual;
    }

    /**
     * Forget the manual mark of an attendance event.
     */
    public function clearManual(string $event): void
    {
        $manual = $this->manual_punches ?? [];

        unset($manual[$event]);

        $this->manual_punches = $manual === [] ? null : $manual;
    }

    /**
     * Attendance events of the day with their time and captured location.
     *
     * @return array<int, array<string, mixed>>
     */
    public function punches(): array
    {
        return collect(self::punchLabels())
            ->map(fn (string $label, string $event): array => [
                'key' => $event,
                'label' => $label,
                'time' => $this->timeLabel($this->{$event}),
                'location' => $this->locationFor($event),
                'manual' => $this->isManualPunch($event),
            ])
            ->values()
            ->all();
    }

    /**
     * Employee the record belongs to.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Available attendance statuses keyed by stored value.
     *
     * @return array<string, string>
     */
    public static function statuses(): array
    {
        return [
            self::STATUS_PRESENT => 'Presente',
            self::STATUS_LATE => 'Retardo',
            self::STATUS_INCOMPLETE => 'Sin entrada',
            self::STATUS_ABSENT => 'Falta',
            self::STATUS_REST => 'Descanso',
            self::STATUS_HOLIDAY => 'Día festivo',
        ];
    }

    /**
     * Human readable attendance status.
     */
    public function statusLabel(): string
    {
        return self::statuses()[$this->status] ?? $this->status;
    }

    /**
     * Minutes late against the scheduled start of the day, or null when it cannot be measured.
     */
    public function lateMinutesFor(?ScheduleDay $day): ?int
    {
        if (blank($this->check_in) || ! $day?->is_working_day || blank($day->start_time)) {
            return null;
        }

        return max(0, $this->timeToMinutes((string) $this->check_in) - $this->timeToMinutes((string) $day->start_time));
    }

    /**
     * Whether the lateness of the day still counts as a retardo.
     *
     * The retardo can be removed by hand (`late_waived`): the check-in stays untouched and
     * the day is treated as present until the retardo is marked again.
     */
    public function lateExceedsFor(?ScheduleDay $day, int $toleranceMinutes): bool
    {
        if ($this->late_waived) {
            return false;
        }

        $late = $this->lateMinutesFor($day);

        return $late !== null && $late > max(0, $toleranceMinutes);
    }

    /**
     * Status derived from the check-in time and the configured tolerance.
     *
     * A record with punches left but no check-in can no longer be "presente":
     * it is flagged as incomplete until an entrada is captured again.
     */
    public function derivedStatus(?ScheduleDay $day, int $toleranceMinutes): string
    {
        if (blank($this->check_in)) {
            return self::STATUS_INCOMPLETE;
        }

        return $this->lateExceedsFor($day, $toleranceMinutes)
            ? self::STATUS_LATE
            : self::STATUS_PRESENT;
    }

    /**
     * Whether the record still holds at least one punch of the day.
     */
    public function hasPunches(): bool
    {
        return filled($this->check_in)
            || filled($this->meal_out)
            || filled($this->meal_in)
            || filled($this->check_out);
    }

    /**
     * Minutes elapsed since midnight for a stored time value.
     */
    protected function timeToMinutes(string $time): int
    {
        [$hours, $minutes] = array_pad(explode(':', substr(trim($time), 0, 5)), 2, '0');

        return ((int) $hours) * 60 + (int) $minutes;
    }

    /**
     * Check-in time normalized to HH:MM.
     */
    public function checkInLabel(): ?string
    {
        return $this->timeLabel($this->check_in);
    }

    /**
     * Meal break start time normalized to HH:MM.
     */
    public function mealOutLabel(): ?string
    {
        return $this->timeLabel($this->meal_out);
    }

    /**
     * Meal break end time normalized to HH:MM.
     */
    public function mealInLabel(): ?string
    {
        return $this->timeLabel($this->meal_in);
    }

    /**
     * Check-out time normalized to HH:MM.
     */
    public function checkOutLabel(): ?string
    {
        return $this->timeLabel($this->check_out);
    }

    /**
     * Normalize a stored time value to HH:MM.
     */
    protected function timeLabel(?string $time): ?string
    {
        return filled($time) ? substr((string) $time, 0, 5) : null;
    }
}
