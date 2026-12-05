<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['schedule_id', 'day_of_week', 'is_working_day', 'start_time', 'end_time', 'break_minutes'])]
class ScheduleDay extends Model
{
    /**
     * Week days keyed by ISO number (1 = Monday).
     *
     * @var array<int, array{label: string, short: string, initial: string}>
     */
    public const DAYS = [
        1 => ['label' => 'Lunes', 'short' => 'Lun', 'initial' => 'L'],
        2 => ['label' => 'Martes', 'short' => 'Mar', 'initial' => 'M'],
        3 => ['label' => 'Miércoles', 'short' => 'Mié', 'initial' => 'M'],
        4 => ['label' => 'Jueves', 'short' => 'Jue', 'initial' => 'J'],
        5 => ['label' => 'Viernes', 'short' => 'Vie', 'initial' => 'V'],
        6 => ['label' => 'Sábado', 'short' => 'Sáb', 'initial' => 'S'],
        7 => ['label' => 'Domingo', 'short' => 'Dom', 'initial' => 'D'],
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'day_of_week' => 'integer',
            'is_working_day' => 'boolean',
            'break_minutes' => 'integer',
        ];
    }

    /**
     * Schedule the day belongs to.
     *
     * @return BelongsTo<Schedule, $this>
     */
    public function schedule(): BelongsTo
    {
        return $this->belongsTo(Schedule::class);
    }

    /**
     * Week day options for the Vue island.
     *
     * @return array<int, array{value: int, label: string, short: string, initial: string}>
     */
    public static function options(): array
    {
        return collect(self::DAYS)
            ->map(fn (array $day, int $value) => [
                'value' => $value,
                'label' => $day['label'],
                'short' => $day['short'],
                'initial' => $day['initial'],
            ])
            ->values()
            ->all();
    }

    /**
     * Full week day name.
     */
    public function dayLabel(): string
    {
        return self::DAYS[$this->day_of_week]['label'] ?? '—';
    }

    /**
     * Short week day name, e.g. "Lun".
     */
    public function shortLabel(): string
    {
        return self::DAYS[$this->day_of_week]['short'] ?? '—';
    }

    /**
     * Entry time formatted as HH:MM.
     */
    public function startLabel(): ?string
    {
        return $this->formatTime($this->start_time);
    }

    /**
     * Exit time formatted as HH:MM.
     */
    public function endLabel(): ?string
    {
        return $this->formatTime($this->end_time);
    }

    /**
     * Time range, e.g. "09:00 – 18:00".
     */
    public function timeRangeLabel(): string
    {
        if (! $this->is_working_day) {
            return 'Descanso';
        }

        if (blank($this->start_time) || blank($this->end_time)) {
            return 'Sin horario';
        }

        return $this->startLabel().' – '.$this->endLabel();
    }

    /**
     * Worked minutes for the day, discounting the meal break.
     */
    public function durationMinutes(): int
    {
        if (! $this->is_working_day || blank($this->start_time) || blank($this->end_time)) {
            return 0;
        }

        $start = Carbon::createFromFormat('H:i', $this->startLabel());
        $end = Carbon::createFromFormat('H:i', $this->endLabel());

        $minutes = $end->lessThanOrEqualTo($start)
            ? (int) $start->diffInMinutes($end->copy()->addDay())
            : (int) $start->diffInMinutes($end);

        return max(0, $minutes - (int) $this->break_minutes);
    }

    /**
     * Worked time label, e.g. "8 h" or "7 h 30 min".
     */
    public function durationLabel(): string
    {
        return Schedule::formatMinutes($this->durationMinutes());
    }

    /**
     * Meal break label, e.g. "60 min".
     */
    public function breakLabel(): string
    {
        return (int) $this->break_minutes > 0
            ? Schedule::formatMinutes($this->break_minutes).' de comida'
            : 'Sin comida';
    }

    /**
     * Normalize a stored time value to HH:MM.
     */
    protected function formatTime(?string $time): ?string
    {
        return filled($time) ? substr((string) $time, 0, 5) : null;
    }
}
