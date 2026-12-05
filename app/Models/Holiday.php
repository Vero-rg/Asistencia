<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['name', 'date', 'type', 'source', 'notes'])]
class Holiday extends Model
{
    public const TYPE_FEDERAL = 'federal';

    public const TYPE_LOCAL = 'local';

    public const TYPE_COMPANY = 'company';

    public const SOURCE_MANUAL = 'manual';

    public const SOURCE_API = 'api';

    public const SOURCE_LFT = 'lft';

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
     * Available holiday types keyed by stored value.
     *
     * @return array<string, string>
     */
    public static function types(): array
    {
        return [
            self::TYPE_FEDERAL => 'Federal',
            self::TYPE_LOCAL => 'Local',
            self::TYPE_COMPANY => 'Empresa',
        ];
    }

    /**
     * Available sources keyed by stored value.
     *
     * @return array<string, string>
     */
    public static function sources(): array
    {
        return [
            self::SOURCE_MANUAL => 'Capturado manualmente',
            self::SOURCE_API => 'API pública',
            self::SOURCE_LFT => 'Ley Federal del Trabajo',
        ];
    }

    /**
     * Federal holidays of the given year according to the Ley Federal del Trabajo (Art. 74).
     *
     * @return array<int, array{name: string, date: CarbonImmutable}>
     */
    public static function federalDatesForYear(int $year): array
    {
        $holidays = [
            ['name' => 'Año Nuevo', 'date' => CarbonImmutable::create($year, 1, 1)],
            [
                'name' => 'Día de la Constitución',
                'date' => CarbonImmutable::create($year, 2, 1)->firstOfMonth(CarbonInterface::MONDAY),
            ],
            [
                'name' => 'Natalicio de Benito Juárez',
                'date' => CarbonImmutable::create($year, 3, 1)->nthOfMonth(3, CarbonInterface::MONDAY),
            ],
            ['name' => 'Día del Trabajo', 'date' => CarbonImmutable::create($year, 5, 1)],
            ['name' => 'Día de la Independencia', 'date' => CarbonImmutable::create($year, 9, 16)],
            [
                'name' => 'Día de la Revolución',
                'date' => CarbonImmutable::create($year, 11, 1)->nthOfMonth(3, CarbonInterface::MONDAY),
            ],
            ['name' => 'Navidad', 'date' => CarbonImmutable::create($year, 12, 25)],
        ];

        if (($year - 2024) % 6 === 0) {
            $holidays[] = [
                'name' => 'Transmisión del Poder Ejecutivo Federal',
                'date' => CarbonImmutable::create($year, 12, 1),
            ];
        }

        usort($holidays, fn (array $first, array $second): int => $first['date'] <=> $second['date']);

        return $holidays;
    }

    /**
     * Holidays of a given year.
     *
     * @param  Builder<Holiday>  $query
     */
    public function scopeForYear(Builder $query, int $year): void
    {
        $query->whereYear('date', $year);
    }

    /**
     * Holidays that already happened.
     *
     * @param  Builder<Holiday>  $query
     */
    public function scopeUpcoming(Builder $query): void
    {
        $query->whereDate('date', '>=', CarbonImmutable::today()->toDateString());
    }

    /**
     * Human readable holiday type.
     */
    public function typeLabel(): string
    {
        return self::types()[$this->type] ?? $this->type;
    }

    /**
     * Human readable holiday source.
     */
    public function sourceLabel(): string
    {
        return self::sources()[$this->source] ?? $this->source;
    }
}
