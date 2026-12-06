<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * A payroll period derived from the configured frequency.
 */
final class PayrollPeriod
{
    public function __construct(
        public readonly CarbonImmutable $start,
        public readonly CarbonImmutable $end,
        public readonly string $frequency,
    ) {}

    /**
     * Resolve the payroll period that contains the given date.
     */
    public static function forDate(PayrollSetting $settings, CarbonInterface $date): self
    {
        $date = CarbonImmutable::instance($date)->startOfDay();

        return match ($settings->frequency) {
            PayrollSetting::FREQUENCY_FORTNIGHTLY => self::fixedLength($settings, $date, 14),
            PayrollSetting::FREQUENCY_SEMIMONTHLY => self::semimonthly($date),
            default => self::fixedLength($settings, $date, 7),
        };
    }

    /**
     * Build the periods surrounding a reference date.
     *
     * @return Collection<int, self>
     */
    public static function sequence(PayrollSetting $settings, CarbonInterface $reference, int $before = 6, int $after = 3): Collection
    {
        $current = self::forDate($settings, $reference);
        $periods = new Collection([$current]);

        $cursor = $current->start;

        for ($index = 0; $index < $before; $index++) {
            $previous = self::forDate($settings, $cursor->subDay());
            $periods->prepend($previous);
            $cursor = $previous->start;
        }

        $cursor = $current->end;

        for ($index = 0; $index < $after; $index++) {
            $next = self::forDate($settings, $cursor->addDay());
            $periods->push($next);
            $cursor = $next->end;
        }

        return $periods->values();
    }

    /**
     * Period of a fixed amount of days anchored at the configured start date.
     */
    protected static function fixedLength(PayrollSetting $settings, CarbonImmutable $date, int $length): self
    {
        $anchor = CarbonImmutable::instance($settings->anchor_date)->startOfDay();
        $index = (int) floor($anchor->diffInDays($date) / $length);
        $start = $anchor->addDays($index * $length);

        return new self($start, $start->addDays($length - 1), $settings->frequency);
    }

    /**
     * Calendar half-month period: 1–15 and 16–last day.
     */
    protected static function semimonthly(CarbonImmutable $date): self
    {
        $firstHalf = $date->day <= 15;
        $start = $firstHalf ? $date->startOfMonth() : $date->setDay(16)->startOfDay();
        $end = $firstHalf ? $date->setDay(15)->startOfDay() : $date->endOfMonth();

        return new self($start, $end, PayrollSetting::FREQUENCY_SEMIMONTHLY);
    }

    /**
     * Build a period from explicit dates (used by the detail page).
     */
    public static function fromDates(string $start, string $end, string $frequency): self
    {
        return new self(
            CarbonImmutable::parse($start)->startOfDay(),
            CarbonImmutable::parse($end)->startOfDay(),
            $frequency,
        );
    }

    /**
     * Pay date: first occurrence of the configured week day after the period ends.
     */
    public function paymentDate(PayrollSetting $settings): CarbonImmutable
    {
        $weekday = max(1, min(7, (int) $settings->payment_weekday));
        $date = $this->end->addDay();

        while ($date->isoWeekday() !== $weekday) {
            $date = $date->addDay();
        }

        return $date;
    }

    /**
     * Period status: `open` while today is inside, `closed` after the end and `upcoming` before the start.
     */
    public function status(): string
    {
        $today = CarbonImmutable::today();

        if ($today->greaterThan($this->end)) {
            return 'closed';
        }

        if ($today->lessThan($this->start)) {
            return 'upcoming';
        }

        return 'open';
    }

    /**
     * Human readable status.
     */
    public function statusLabel(): string
    {
        return match ($this->status()) {
            'open' => 'Abierta',
            'closed' => 'Cerrada',
            default => 'Por iniciar',
        };
    }

    /**
     * Every calendar day covered by the period.
     *
     * @return Collection<int, CarbonImmutable>
     */
    public function eachDay(): Collection
    {
        $days = new Collection;
        $cursor = $this->start;

        while ($cursor->lessThanOrEqualTo($this->end)) {
            $days->push($cursor);
            $cursor = $cursor->addDay();
        }

        return $days;
    }

    /**
     * Stable identifier for the period, e.g. "2026-12-01|2026-12-15".
     */
    public function key(): string
    {
        return $this->start->toDateString().'|'.$this->end->toDateString();
    }

    /**
     * Human readable period name, e.g. "Catorcena · 1 – 14 dic 2026".
     */
    public function label(): string
    {
        if ($this->frequency === PayrollSetting::FREQUENCY_SEMIMONTHLY) {
            $position = $this->start->day === 1 ? '1' : '2';

            return sprintf('%sª quincena · %s %s', $position, $this->start->locale('es')->monthName, $this->start->year);
        }

        $prefix = $this->frequency === PayrollSetting::FREQUENCY_FORTNIGHTLY ? 'Catorcena' : 'Semana';

        return $prefix.' · '.$this->rangeLabel();
    }

    /**
     * Short range label, e.g. "1 – 14 dic 2026".
     */
    public function rangeLabel(): string
    {
        $start = $this->start->locale('es');
        $end = $this->end->locale('es');
        $sameMonth = $start->year === $end->year && $start->month === $end->month;
        $sameYear = $start->year === $end->year;

        $startText = $sameMonth
            ? (string) $start->day
            : str_replace('.', '', $start->isoFormat('D MMM')).($sameYear ? '' : ' '.$start->year);

        $endText = str_replace('.', '', $end->isoFormat('D MMM YYYY'));

        return $startText.' – '.$endText;
    }

    /**
     * Whether the period contains the current date.
     */
    public function isCurrent(): bool
    {
        return $this->contains(CarbonImmutable::today());
    }

    /**
     * Whether the given date falls inside the period.
     */
    public function contains(CarbonInterface $date): bool
    {
        $date = CarbonImmutable::instance($date)->startOfDay();

        return $date->betweenIncluded($this->start, $this->end);
    }

    /**
     * Amount of calendar days covered by the period.
     */
    public function days(): int
    {
        return (int) $this->start->diffInDays($this->end) + 1;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(?PayrollSetting $settings = null): array
    {
        $paymentDate = $settings ? $this->paymentDate($settings) : null;
        $status = $this->status();

        return [
            'key' => $this->key(),
            'label' => $this->label(),
            'range_label' => $this->rangeLabel(),
            'frequency' => $this->frequency,
            'start_date' => $this->start->toDateString(),
            'end_date' => $this->end->toDateString(),
            'start_label' => $this->start->format('d/m/Y'),
            'end_label' => $this->end->format('d/m/Y'),
            'days' => $this->days(),
            'is_current' => $this->isCurrent(),
            'status' => $status,
            'status_label' => $this->statusLabel(),
            'is_open' => $status === 'open',
            'is_closed' => $status === 'closed',
            'is_upcoming' => $status === 'upcoming',
            'payment_date' => $paymentDate?->toDateString(),
            'payment_label' => $paymentDate?->format('d/m/Y'),
            'payment_weekday' => $paymentDate ? ucfirst($paymentDate->locale('es')->dayName) : null,
            'payment_weekday_label' => $settings?->paymentWeekdayLabel(),
            'closes_label' => $this->end->format('d/m/Y').' a las 23:59',
            'opens_label' => $this->start->format('d/m/Y').' a las 00:00',
        ];
    }
}
