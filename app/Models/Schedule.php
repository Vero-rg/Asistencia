<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

#[Fillable(['name', 'start_time', 'end_time', 'is_active'])]
class Schedule extends Model
{
    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    /**
     * Users assigned to this schedule.
     *
     * @return HasMany<User, $this>
     */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /**
     * Weekly day configuration of the schedule.
     *
     * @return HasMany<ScheduleDay, $this>
     */
    public function days(): HasMany
    {
        return $this->hasMany(ScheduleDay::class)->orderBy('day_of_week');
    }

    /**
     * Days marked as working days.
     *
     * @return Collection<int, ScheduleDay>
     */
    public function workingDays(): Collection
    {
        return $this->days
            ->filter(fn (ScheduleDay $day): bool => $day->is_working_day)
            ->values();
    }

    /**
     * Amount of working days in the week.
     */
    public function workingDaysCount(): int
    {
        return $this->workingDays()->count();
    }

    /**
     * Weekly worked minutes, summing every working day.
     */
    public function weeklyMinutes(): int
    {
        return $this->workingDays()->sum(fn (ScheduleDay $day): int => $day->durationMinutes());
    }

    /**
     * Weekly worked time, e.g. "40 h".
     */
    public function weeklyHoursLabel(): string
    {
        return self::formatMinutes($this->weeklyMinutes());
    }

    /**
     * Compressed list of working days, e.g. "Lun – Vie" or "Lun, Mié, Vie".
     */
    public function daysSummary(): string
    {
        $workingDays = $this->workingDays()
            ->pluck('day_of_week')
            ->map(fn (int $day): int => (int) $day)
            ->sort()
            ->values()
            ->all();

        if ($workingDays === []) {
            return 'Sin días laborables';
        }

        $groups = [];
        $current = [$workingDays[0]];

        foreach (array_slice($workingDays, 1) as $day) {
            if ($day === end($current) + 1) {
                $current[] = $day;

                continue;
            }

            $groups[] = $current;
            $current = [$day];
        }

        $groups[] = $current;

        return collect($groups)
            ->map(function (array $group): string {
                $first = ScheduleDay::DAYS[$group[0]]['short'];
                $last = ScheduleDay::DAYS[end($group)]['short'];

                return count($group) >= 3 ? $first.' – '.$last : implode(', ', array_map(
                    fn (int $day): string => ScheduleDay::DAYS[$day]['short'],
                    $group,
                ));
            })
            ->implode(', ');
    }

    /**
     * Common time range of the working days, or "Horario variable".
     */
    public function timeRangeLabel(): string
    {
        $workingDays = $this->workingDays();

        if ($workingDays->isEmpty()) {
            return 'Sin horario';
        }

        $first = $workingDays->first();

        $sameRange = $workingDays->every(
            fn (ScheduleDay $day): bool => $day->start_time === $first->start_time
                && $day->end_time === $first->end_time,
        );

        return $sameRange ? $first->timeRangeLabel() : 'Horario variable';
    }

    /**
     * Human readable summary, e.g. "Matutino · Lun – Vie · 35 h".
     */
    public function label(): string
    {
        return implode(' · ', array_filter([
            $this->name,
            $this->daysSummary(),
            $this->weeklyHoursLabel(),
        ]));
    }

    /**
     * Start time formatted as HH:MM.
     */
    public function timeRangeStart(): string
    {
        return $this->formatTime($this->start_time);
    }

    /**
     * End time formatted as HH:MM.
     */
    public function timeRangeEnd(): string
    {
        return $this->formatTime($this->end_time);
    }

    /**
     * Format a duration in minutes, e.g. "8 h" or "7 h 30 min".
     */
    public static function formatMinutes(int $minutes): string
    {
        $hours = intdiv(max(0, $minutes), 60);
        $rest = max(0, $minutes) % 60;

        if ($hours === 0) {
            return $rest.' min';
        }

        return $rest === 0 ? $hours.' h' : $hours.' h '.$rest.' min';
    }

    /**
     * Normalize a stored time value to HH:MM.
     */
    protected function formatTime(?string $time): string
    {
        if (blank($time)) {
            return '--:--';
        }

        return Carbon::parse($time)->format('H:i');
    }
}
