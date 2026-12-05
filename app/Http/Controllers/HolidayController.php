<?php

namespace App\Http\Controllers;

use App\Actions\Holidays\SyncFederalHolidays;
use App\Http\Requests\HolidayRequest;
use App\Models\Holiday;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

class HolidayController extends Controller
{
    /**
     * Display the holidays module.
     */
    public function index(): View
    {
        $holidays = Holiday::query()->orderBy('date')->get();
        $currentYear = CarbonImmutable::today()->year;

        return view('holidays.index', [
            'vueProps' => [
                'holidays' => $holidays
                    ->map(fn (Holiday $holiday) => $this->presentHoliday($holiday))
                    ->values()
                    ->all(),
                'types' => $this->options(Holiday::types()),
                'yearOptions' => $this->yearOptions($holidays, $currentYear),
                'currentYear' => $currentYear,
                'storeUrl' => route('holidays.store'),
                'importUrl' => route('holidays.import'),
                'previewUrl' => route('holidays.federal.preview'),
            ],
        ]);
    }

    /**
     * Preview the LFT federal holidays of a year before importing them.
     */
    public function federalPreview(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'year' => ['nullable', 'integer', 'between:2000,2100'],
        ], [
            'year.integer' => 'El año no es válido.',
            'year.between' => 'El año debe estar entre 2000 y 2100.',
        ]);

        $year = (int) ($validated['year'] ?? CarbonImmutable::today()->year);

        $registeredDates = Holiday::query()
            ->forYear($year)
            ->pluck('date')
            ->map(fn ($date): string => $date instanceof \DateTimeInterface
                ? $date->format('Y-m-d')
                : substr((string) $date, 0, 10))
            ->all();

        $holidays = collect(Holiday::federalDatesForYear($year))
            ->map(fn (array $holiday): array => [
                'name' => $holiday['name'],
                'date' => $holiday['date']->toDateString(),
                'date_label' => $holiday['date']->format('d/m/Y'),
                'weekday_label' => ucfirst($holiday['date']->locale('es')->isoFormat('dddd')),
                'already_registered' => in_array($holiday['date']->toDateString(), $registeredDates, true),
            ])
            ->values()
            ->all();

        return response()->json([
            'year' => $year,
            'holidays' => $holidays,
        ]);
    }

    /**
     * Import the federal holidays of a year (API first, LFT as fallback).
     */
    public function import(Request $request, SyncFederalHolidays $syncFederalHolidays): JsonResponse
    {
        $validated = $request->validate([
            'year' => ['required', 'integer', 'between:2000,2100'],
        ], [
            'year.required' => 'Selecciona el año a importar.',
            'year.integer' => 'El año no es válido.',
            'year.between' => 'El año debe estar entre 2000 y 2100.',
        ]);

        $year = (int) $validated['year'];
        $result = $syncFederalHolidays->execute($year);

        return response()->json([
            'message' => $this->importMessage($result, $year),
            'year' => $year,
            'created' => $result['created'],
            'skipped' => $result['skipped'],
            'source' => $result['source'],
            'source_label' => Holiday::sources()[$result['source']] ?? $result['source'],
            'holidays' => $result['holidays']
                ->map(fn (Holiday $holiday) => $this->presentHoliday($holiday))
                ->values()
                ->all(),
        ]);
    }

    /**
     * Store a newly created holiday.
     */
    public function store(HolidayRequest $request): JsonResponse
    {
        $holiday = Holiday::create([
            ...$request->validated(),
            'source' => Holiday::SOURCE_MANUAL,
        ]);

        return response()->json([
            'message' => 'Día festivo registrado correctamente.',
            'holiday' => $this->presentHoliday($holiday),
        ], 201);
    }

    /**
     * Update the given holiday.
     */
    public function update(HolidayRequest $request, Holiday $holiday): JsonResponse
    {
        $holiday->update($request->validated());

        return response()->json([
            'message' => 'Día festivo actualizado correctamente.',
            'holiday' => $this->presentHoliday($holiday),
        ]);
    }

    /**
     * Delete the given holiday.
     */
    public function destroy(Holiday $holiday): JsonResponse
    {
        $holiday->delete();

        return response()->json([
            'message' => 'Día festivo eliminado correctamente.',
            'deleted_id' => $holiday->id,
        ]);
    }

    /**
     * @param  array{created: int, skipped: int, source: string}  $result
     */
    protected function importMessage(array $result, int $year): string
    {
        $parts = ["Se agregaron {$result['created']} día(s) festivo(s) federal(es) de {$year}."];

        if ($result['skipped'] > 0) {
            $parts[] = "{$result['skipped']} ya existían.";
        }

        $parts[] = $result['source'] === Holiday::SOURCE_API
            ? 'Datos obtenidos de la API pública.'
            : 'Datos calculados con la Ley Federal del Trabajo (API no disponible).';

        return implode(' ', $parts);
    }

    /**
     * @param  Collection<int, Holiday>  $holidays
     * @return array<int, int>
     */
    protected function yearOptions(Collection $holidays, int $currentYear): array
    {
        return $holidays
            ->pluck('date')
            ->map(fn ($date): int => CarbonImmutable::instance($date)->year)
            ->merge(range($currentYear - 1, $currentYear + 3))
            ->unique()
            ->sort()
            ->values()
            ->all();
    }

    /**
     * Shape a holiday for the Vue island.
     *
     * @return array<string, mixed>
     */
    protected function presentHoliday(Holiday $holiday): array
    {
        $date = CarbonImmutable::instance($holiday->date)->startOfDay();
        $daysUntil = (int) CarbonImmutable::today()->diffInDays($date);

        $whenLabel = match (true) {
            $daysUntil === 0 => 'Hoy',
            $daysUntil === 1 => 'Mañana',
            $daysUntil > 1 => "En {$daysUntil} días",
            $daysUntil === -1 => 'Ayer',
            default => 'Hace '.abs($daysUntil).' días',
        };

        return [
            'id' => $holiday->id,
            'name' => $holiday->name,
            'date' => $date->toDateString(),
            'date_label' => $date->format('d/m/Y'),
            'year' => $date->year,
            'day_label' => $date->format('d'),
            'month_short' => str_replace('.', '', $date->locale('es')->isoFormat('MMM')),
            'month_label' => ucfirst($date->locale('es')->monthName),
            'weekday_label' => ucfirst($date->locale('es')->isoFormat('dddd')),
            'type' => $holiday->type,
            'type_label' => $holiday->typeLabel(),
            'source' => $holiday->source,
            'source_label' => $holiday->sourceLabel(),
            'notes' => $holiday->notes,
            'days_until' => $daysUntil,
            'when_label' => $whenLabel,
            'is_upcoming' => $daysUntil >= 0,
            'update_url' => route('holidays.update', $holiday),
            'delete_url' => route('holidays.destroy', $holiday),
        ];
    }

    /**
     * Turn a value => label map into a list of options for the Vue island.
     *
     * @param  array<string, string>  $options
     * @return array<int, array{value: string, label: string}>
     */
    protected function options(array $options): array
    {
        return collect($options)
            ->map(fn (string $label, string $value) => ['value' => $value, 'label' => $label])
            ->values()
            ->all();
    }
}
