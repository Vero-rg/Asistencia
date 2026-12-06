<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['user_id', 'date', 'check_in', 'meal_out', 'meal_in', 'check_out', 'status', 'notes'])]
class AttendanceRecord extends Model
{
    public const STATUS_PRESENT = 'present';

    public const STATUS_LATE = 'late';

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
        ];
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
