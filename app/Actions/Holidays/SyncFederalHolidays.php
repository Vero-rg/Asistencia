<?php

namespace App\Actions\Holidays;

use App\Models\Holiday;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class SyncFederalHolidays
{
    /**
     * Import the federal holidays of the given year from the public API,
     * falling back to the Ley Federal del Trabajo rules when unavailable.
     *
     * @return array{created: int, skipped: int, source: string, holidays: Collection<int, Holiday>}
     */
    public function execute(int $year): array
    {
        $remote = $this->fetchFromApi($year);
        $source = $remote === [] ? Holiday::SOURCE_LFT : Holiday::SOURCE_API;

        $candidates = $remote === []
            ? array_map(
                fn (array $holiday): array => [...$holiday, 'source' => Holiday::SOURCE_LFT],
                Holiday::federalDatesForYear($year),
            )
            : $this->mergeWithFederalRules($year, $remote);

        $created = 0;
        $skipped = 0;

        DB::transaction(function () use ($candidates, $source, $year, &$created, &$skipped): void {
            $existingDates = Holiday::query()
                ->forYear($year)
                ->pluck('date')
                ->map(fn ($date): string => $date instanceof \DateTimeInterface ? $date->format('Y-m-d') : substr((string) $date, 0, 10))
                ->all();

            foreach ($candidates as $candidate) {
                $date = $candidate['date']->toDateString();

                if (in_array($date, $existingDates, true)) {
                    $skipped++;

                    continue;
                }

                Holiday::create([
                    'name' => $candidate['name'],
                    'date' => $date,
                    'type' => Holiday::TYPE_FEDERAL,
                    'source' => $candidate['source'] ?? $source,
                ]);

                $existingDates[] = $date;
                $created++;
            }
        });

        return [
            'created' => $created,
            'skipped' => $skipped,
            'source' => $source,
            'holidays' => Holiday::query()->orderBy('date')->get(),
        ];
    }

    /**
     * Public holidays reported by the API; empty when unavailable.
     *
     * @return array<int, array{name: string, date: CarbonImmutable, source: string}>
     */
    protected function fetchFromApi(int $year): array
    {
        if (! config('holidays.api.enabled')) {
            return [];
        }

        try {
            $response = Http::timeout((int) config('holidays.api.timeout', 6))
                ->acceptJson()
                ->get(rtrim((string) config('holidays.api.url'), '/')."/{$year}/MX");

            if (! $response->successful() || ! is_array($response->json())) {
                return [];
            }

            return collect($response->json())
                ->filter(fn ($item): bool => is_array($item)
                    && ($item['countryCode'] ?? 'MX') === 'MX'
                    && ($item['global'] ?? true) === true
                    && in_array('Public', $item['types'] ?? [], true)
                    && filled($item['date'] ?? null))
                ->map(fn (array $item): array => [
                    'name' => $item['localName'] ?? $item['name'] ?? 'Día festivo',
                    'date' => CarbonImmutable::parse($item['date'])->startOfDay(),
                    'source' => Holiday::SOURCE_API,
                ])
                ->filter(fn (array $item): bool => $item['date']->year === $year)
                ->values()
                ->all();
        } catch (Throwable $exception) {
            Log::warning('No se pudo consultar la API de días festivos.', [
                'year' => $year,
                'error' => $exception->getMessage(),
            ]);

            return [];
        }
    }

    /**
     * Ensure the API result also contains every holiday required by the LFT.
     *
     * @param  array<int, array{name: string, date: CarbonImmutable, source: string}>  $remote
     * @return array<int, array{name: string, date: CarbonImmutable, source: string}>
     */
    protected function mergeWithFederalRules(int $year, array $remote): array
    {
        $dates = array_map(fn (array $holiday): string => $holiday['date']->toDateString(), $remote);

        foreach (Holiday::federalDatesForYear($year) as $local) {
            if (in_array($local['date']->toDateString(), $dates, true)) {
                continue;
            }

            $remote[] = [...$local, 'source' => Holiday::SOURCE_LFT];
            $dates[] = $local['date']->toDateString();
        }

        usort($remote, fn (array $first, array $second): int => $first['date'] <=> $second['date']);

        return $remote;
    }
}
