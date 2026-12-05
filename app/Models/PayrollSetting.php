<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['frequency', 'anchor_date'])]
class PayrollSetting extends Model
{
    public const FREQUENCY_WEEKLY = 'weekly';

    public const FREQUENCY_FORTNIGHTLY = 'fortnightly';

    public const FREQUENCY_SEMIMONTHLY = 'semimonthly';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'anchor_date' => 'date:Y-m-d',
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
        ]);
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
