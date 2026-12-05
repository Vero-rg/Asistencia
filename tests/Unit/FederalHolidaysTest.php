<?php

namespace Tests\Unit;

use App\Models\Holiday;
use Tests\TestCase;

class FederalHolidaysTest extends TestCase
{
    /**
     * @return array<string, string>
     */
    protected function datesFor(int $year): array
    {
        return collect(Holiday::federalDatesForYear($year))
            ->mapWithKeys(fn (array $holiday): array => [$holiday['date']->toDateString() => $holiday['name']])
            ->all();
    }

    public function test_federal_holidays_of_2026(): void
    {
        $this->assertSame([
            '2026-01-01' => 'Año Nuevo',
            '2026-02-02' => 'Día de la Constitución',
            '2026-03-16' => 'Natalicio de Benito Juárez',
            '2026-05-01' => 'Día del Trabajo',
            '2026-09-16' => 'Día de la Independencia',
            '2026-11-16' => 'Día de la Revolución',
            '2026-12-25' => 'Navidad',
        ], $this->datesFor(2026));
    }

    public function test_monday_holidays_are_calculated_by_weekday(): void
    {
        $dates = $this->datesFor(2027);

        $this->assertArrayHasKey('2027-02-01', $dates);
        $this->assertArrayHasKey('2027-03-15', $dates);
        $this->assertArrayHasKey('2027-11-15', $dates);
    }

    public function test_the_federal_government_transmission_is_every_six_years(): void
    {
        $this->assertArrayHasKey('2024-12-01', $this->datesFor(2024));
        $this->assertArrayNotHasKey('2026-12-01', $this->datesFor(2026));
        $this->assertArrayHasKey('2030-12-01', $this->datesFor(2030));
        $this->assertCount(8, $this->datesFor(2030));
    }
}
