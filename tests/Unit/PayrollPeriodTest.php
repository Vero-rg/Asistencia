<?php

namespace Tests\Unit;

use App\Models\PayrollPeriod;
use App\Models\PayrollSetting;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PayrollPeriodTest extends TestCase
{
    protected function settings(string $frequency, string $anchorDate): PayrollSetting
    {
        return new PayrollSetting([
            'frequency' => $frequency,
            'anchor_date' => $anchorDate,
        ]);
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: string, 3: string, 4: string}>
     */
    public static function fixedPeriodCases(): array
    {
        return [
            'weekly inside the first block' => [PayrollSetting::FREQUENCY_WEEKLY, '2026-12-01', '2026-12-04', '2026-12-01', '2026-12-07'],
            'weekly on the anchor date' => [PayrollSetting::FREQUENCY_WEEKLY, '2026-12-01', '2026-12-01', '2026-12-01', '2026-12-07'],
            'weekly before the anchor date' => [PayrollSetting::FREQUENCY_WEEKLY, '2026-12-01', '2026-11-28', '2026-11-24', '2026-11-30'],
            'fortnightly across months' => [PayrollSetting::FREQUENCY_FORTNIGHTLY, '2026-11-25', '2026-12-04', '2026-11-25', '2026-12-08'],
        ];
    }

    #[DataProvider('fixedPeriodCases')]
    public function test_fixed_periods_are_aligned_with_the_anchor_date(
        string $frequency,
        string $anchor,
        string $date,
        string $expectedStart,
        string $expectedEnd,
    ): void {
        $period = PayrollPeriod::forDate($this->settings($frequency, $anchor), CarbonImmutable::parse($date));

        $this->assertSame($expectedStart, $period->start->toDateString());
        $this->assertSame($expectedEnd, $period->end->toDateString());
        $this->assertTrue($period->contains(CarbonImmutable::parse($date)));
        $this->assertSame(
            $frequency === PayrollSetting::FREQUENCY_WEEKLY ? 7 : 14,
            $period->days(),
        );
    }

    public function test_semimonthly_periods_split_the_month_in_halves(): void
    {
        $settings = $this->settings(PayrollSetting::FREQUENCY_SEMIMONTHLY, '2026-01-01');

        $first = PayrollPeriod::forDate($settings, CarbonImmutable::parse('2026-12-04'));
        $this->assertSame('2026-12-01', $first->start->toDateString());
        $this->assertSame('2026-12-15', $first->end->toDateString());
        $this->assertSame('1ª quincena · diciembre 2026', $first->label());

        $second = PayrollPeriod::forDate($settings, CarbonImmutable::parse('2026-12-16'));
        $this->assertSame('2026-12-16', $second->start->toDateString());
        $this->assertSame('2026-12-31', $second->end->toDateString());
        $this->assertSame('2ª quincena · diciembre 2026', $second->label());

        $january = PayrollPeriod::forDate($settings, CarbonImmutable::parse('2027-01-20'));
        $this->assertSame('2027-01-16', $january->start->toDateString());
        $this->assertSame('2027-01-31', $january->end->toDateString());
    }

    public function test_sequence_returns_contiguous_periods_up_to_the_current_one(): void
    {
        $settings = $this->settings(PayrollSetting::FREQUENCY_WEEKLY, '2026-12-01');
        $periods = PayrollPeriod::sequence($settings, CarbonImmutable::parse('2026-12-04'), 6);

        $this->assertCount(7, $periods);

        $current = $periods->last();
        $this->assertSame('2026-12-01', $current->start->toDateString());
        $this->assertSame('2026-12-07', $current->end->toDateString());

        // No hay periodos por iniciar: la lista termina en el periodo actual.
        foreach ($periods as $index => $period) {
            $this->assertSame(7, $period->days());
            $this->assertLessThanOrEqual($current->start->toDateString(), $period->start->toDateString());

            if ($index > 0) {
                $this->assertSame(
                    $periods[$index - 1]->end->addDay()->toDateString(),
                    $period->start->toDateString(),
                );
            }
        }
    }
}
