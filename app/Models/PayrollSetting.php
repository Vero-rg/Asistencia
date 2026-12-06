<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['frequency', 'anchor_date', 'payment_weekday'])]
class PayrollSetting extends Model
{
    public const FREQUENCY_WEEKLY = 'weekly';

    public const FREQUENCY_FORTNIGHTLY = 'fortnightly';

    public const FREQUENCY_SEMIMONTHLY = 'semimonthly';

    /**
     * Week days keyed by ISO number (1 = Monday).
     *
     * @var array<int, string>
     */
    public const WEEKDAYS = [
        1 => 'Lunes',
        2 => 'Martes',
        3 => 'Miércoles',
        4 => 'Jueves',
        5 => 'Viernes',
        6 => 'Sábado',
        7 => 'Domingo',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'anchor_date' => 'date:Y-m-d',
            'payment_weekday' => 'integer',
        ];
    }

    /**
     * The singleton settings row, created with sensible defaults on first use.
     */
    public static function current(): self
    {
        return static::query()->firstOrCreate([], [
            'frequency' => self::FREQUENCY_WEEKLY,
            'anchor_date' => CarbonImmutable::today()->startOfWeek()->toDateString(),
            'payment_weekday' => 3,
        ]);
    }

    /**
     * Payment week day options for the Vue island.
     *
     * @return array<int, array{value: int, label: string}>
     */
    public static function weekdayOptions(): array
    {
        return collect(self::WEEKDAYS)
            ->map(fn (string $label, int $value) => ['value' => $value, 'label' => $label])
            ->values()
            ->all();
    }

    /**
     * Human readable payment week day, e.g. "Miércoles".
     */
    public function paymentWeekdayLabel(): string
    {
        return self::WEEKDAYS[$this->payment_weekday] ?? 'Miércoles';
    }

    /**
     * Available payroll frequencies keyed by stored value.
     *
     * @return array<string, string>
     */
    public static function frequencies(): array
    {
        return [
            self::FREQUENCY_WEEKLY => 'Semanal',
            self::FREQUENCY_FORTNIGHTLY => 'Catorcenal',
            self::FREQUENCY_SEMIMONTHLY => 'Quincenal',
        ];
    }

    /**
     * Human readable frequency label.
     */
    public function frequencyLabel(): string
    {
        return self::frequencies()[$this->frequency] ?? $this->frequency;
    }
}
