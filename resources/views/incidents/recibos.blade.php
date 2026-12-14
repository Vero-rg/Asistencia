<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>{{ __('Recibos') }} · {{ $period['label'] }}</title>

        @fonts

        @vite(['resources/css/app.css'])

        <style>
            @page {
                size: A4;
                margin: 12mm 10mm;
            }

            @media print {
                .no-print {
                    display: none !important;
                }

                body {
                    background: #fff !important;
                }

                main {
                    max-width: none !important;
                    margin: 0 !important;
                    padding: 0 !important;
                }

                .sheet {
                    border-radius: 0 !important;
                    box-shadow: none !important;
                    padding: 0 !important;
                    --tw-ring-shadow: 0 0 #0000 !important;
                }

                .avoid-break {
                    break-inside: avoid;
                    page-break-inside: avoid;
                }

                .print-break {
                    break-before: page;
                    page-break-before: always;
                }

                thead {
                    display: table-header-group;
                }

                tr {
                    break-inside: avoid;
                }

                * {
                    -webkit-print-color-adjust: exact;
                    print-color-adjust: exact;
                }
            }
        </style>
    </head>
    <body class="bg-slate-100 font-sans text-slate-900 antialiased">
        @php
            $tones = [
                'emerald' => 'bg-emerald-50 text-emerald-700 ring-emerald-200',
                'amber' => 'bg-amber-50 text-amber-700 ring-amber-200',
                'rose' => 'bg-rose-50 text-rose-700 ring-rose-200',
                'violet' => 'bg-violet-50 text-violet-700 ring-violet-200',
                'sky' => 'bg-sky-50 text-sky-700 ring-sky-200',
                'orange' => 'bg-orange-50 text-orange-700 ring-orange-200',
                'teal' => 'bg-teal-50 text-teal-700 ring-teal-200',
                'slate' => 'bg-slate-100 text-slate-600 ring-slate-200',
            ];
            $isByDay = $sheet['view'] === 'dia';
            $allDays = count($sheet['dates']) === $period['days'];
        @endphp

        <div class="no-print sticky top-0 z-30 border-b border-slate-200 bg-white/90 backdrop-blur">
            <div class="mx-auto flex w-full max-w-5xl flex-wrap items-center gap-2 px-3 py-2.5 sm:px-6 sm:py-3">
                <a
                    href="{{ $urls['period'] }}"
                    class="inline-flex items-center gap-1.5 rounded-xl px-2 py-1.5 text-xs font-semibold text-slate-600 transition hover:bg-slate-100 hover:text-slate-900 sm:text-sm"
                >
                    <x-icon name="arrow-left" class="size-4" />
                    Volver al periodo
                </a>

                <div class="ml-auto flex w-full flex-wrap items-center gap-2 sm:w-auto sm:flex-nowrap">
                    <div class="inline-flex min-w-0 flex-1 rounded-xl bg-slate-100 p-1 sm:flex-none">
                        <a
                            href="{{ $urls['empleado'] }}"
                            @class([
                                'inline-flex min-w-0 flex-1 items-center justify-center gap-1.5 rounded-lg px-2 py-1.5 text-[0.7rem] font-semibold transition sm:flex-none sm:px-3 sm:text-xs',
                                'bg-white text-indigo-700 shadow-sm' => ! $isByDay,
                                'text-slate-500 hover:text-slate-700' => $isByDay,
                            ])
                        >
                            <x-icon name="users" class="hidden size-3.5 shrink-0 sm:block" />
                            <span class="truncate sm:hidden">Empleado</span>
                            <span class="hidden truncate sm:inline">Por empleado</span>
                        </a>
                        <a
                            href="{{ $urls['dia'] }}"
                            @class([
                                'inline-flex min-w-0 flex-1 items-center justify-center gap-1.5 rounded-lg px-2 py-1.5 text-[0.7rem] font-semibold transition sm:flex-none sm:px-3 sm:text-xs',
                                'bg-white text-indigo-700 shadow-sm' => $isByDay,
                                'text-slate-500 hover:text-slate-700' => ! $isByDay,
                            ])
                        >
                            <x-icon name="calendar" class="hidden size-3.5 shrink-0 sm:block" />
                            <span class="truncate sm:hidden">Día</span>
                            <span class="hidden truncate sm:inline">Por día</span>
                        </a>
                    </div>

                    <details class="relative min-w-0" @if (request()->hasAny(['personas', 'todos', 'solo_actividad'])) open @endif>
                        <summary
                            class="inline-flex cursor-pointer select-none list-none items-center gap-1.5 rounded-xl border border-slate-200 bg-white px-2.5 py-2 text-xs font-semibold text-slate-600 transition hover:bg-slate-50 hover:text-slate-900 [&::-webkit-details-marker]:hidden sm:px-3 sm:text-sm"
                            title="Elegir las personas que aparecen en los recibos"
                        >
                            <x-icon name="users" class="size-4 shrink-0" />
                            <span class="truncate sm:hidden">
                                {{ $everyoneSelected ? 'Todas' : count($selectedPeople).'/'.count($people) }}
                            </span>
                            <span class="hidden truncate sm:inline">
                                {{ $everyoneSelected ? 'Todas las personas' : count($selectedPeople).' de '.count($people) }}
                            </span>
                            <x-icon name="chevron-down" class="size-3.5 shrink-0" />
                        </summary>

                        <form
                            method="get"
                            action="{{ $urls['self'] }}"
                            class="absolute right-0 z-40 mt-2 w-[min(20rem,calc(100vw-2rem))] rounded-2xl border border-slate-200 bg-white p-3 text-left shadow-xl shadow-slate-900/10"
                        >
                            <input type="hidden" name="vista" value="{{ $sheet['view'] }}">
                            @foreach ($sheet['dates'] as $date)
                                <input type="hidden" name="dias[]" value="{{ $date }}">
                            @endforeach
                            <input type="hidden" name="personas" value="1">

                            <div class="flex items-center justify-between gap-2">
                                <p class="text-[0.62rem] font-bold uppercase tracking-[0.14em] text-slate-400">
                                    Personas
                                </p>
                                <button
                                    type="submit"
                                    name="todos"
                                    value="1"
                                    class="rounded-lg px-2 py-1 text-[0.68rem] font-semibold text-indigo-600 transition hover:bg-indigo-50"
                                >
                                    Todas
                                </button>
                            </div>

                            <label class="mt-2 flex cursor-pointer items-center justify-between gap-2 rounded-xl bg-slate-50 px-2.5 py-2 text-[0.7rem] font-semibold text-slate-600">
                                Solo con actividad
                                <input
                                    type="checkbox"
                                    name="solo_actividad"
                                    value="1"
                                    @checked($onlyWithActivity)
                                    onchange="this.form.submit()"
                                    class="size-4 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500/30"
                                >
                            </label>

                            <div class="mt-2 max-h-60 space-y-0.5 overflow-y-auto pr-1">
                                @forelse ($people as $person)
                                    <label class="flex cursor-pointer items-center gap-2 rounded-lg px-2 py-1.5 text-[0.72rem] transition hover:bg-slate-50">
                                        <input
                                            type="checkbox"
                                            name="empleados[]"
                                            value="{{ $person['id'] }}"
                                            @checked(in_array($person['id'], $selectedPeople, true))
                                            onchange="this.form.submit()"
                                            class="size-3.5 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500/30"
                                        >
                                        <span class="min-w-0 flex-1 truncate text-slate-700">{{ $person['name'] }}</span>
                                        @if ($person['employee_number'])
                                            <span class="shrink-0 text-[0.6rem] tabular-nums text-slate-400">
                                                #{{ $person['employee_number'] }}
                                            </span>
                                        @endif
                                        @unless ($person['is_active'])
                                            <span class="shrink-0 rounded bg-slate-100 px-1 text-[0.55rem] font-bold uppercase text-slate-400">
                                                Inactivo
                                            </span>
                                        @endunless
                                    </label>
                                @empty
                                    <p class="px-2 py-3 text-[0.7rem] text-slate-400">No hay personas registradas.</p>
                                @endforelse
                            </div>

                            <p class="mt-2 text-[0.62rem] text-slate-400">
                                {{ count($selectedPeople) }} de {{ count($people) }} personas incluidas.
                            </p>
                        </form>
                    </details>


                    <button
                        type="button"
                        onclick="window.print()"
                        aria-label="Imprimir o guardar en PDF"
                        title="Imprimir o guardar en PDF"
                        class="inline-flex shrink-0 items-center justify-center gap-1.5 rounded-xl bg-indigo-600 px-3 py-2 text-xs font-semibold text-white shadow-sm transition hover:bg-indigo-500 focus:outline-none focus:ring-4 focus:ring-indigo-500/20 sm:px-4 sm:text-sm"
                    >
                        <x-icon name="printer" class="size-4 shrink-0" />
                        <span class="hidden sm:inline">Imprimir / PDF</span>
                    </button>
                </div>
            </div>
        </div>

        <main class="mx-auto w-full max-w-5xl px-3 py-4 sm:px-6 sm:py-8">
            <article class="sheet rounded-3xl bg-white p-5 shadow-2xl shadow-slate-900/5 ring-1 ring-slate-200/70 sm:p-9">
                {{-- Membrete --}}
                <header class="avoid-break flex flex-col gap-4 border-b border-slate-200 pb-5 sm:flex-row sm:items-start sm:justify-between">
                    <div class="flex items-start gap-3">
                        <span class="flex size-11 shrink-0 items-center justify-center rounded-2xl bg-gradient-to-br from-indigo-600 to-violet-600 text-lg font-bold text-white shadow-lg shadow-indigo-600/25">
                            A
                        </span>

                        <div class="min-w-0">
                            <p class="text-[0.62rem] font-bold uppercase tracking-[0.22em] text-indigo-600">
                                Recibos
                            </p>
                            <h1 class="mt-0.5 text-lg font-semibold leading-tight tracking-tight text-slate-900 sm:text-2xl">
                                {{ $period['label'] }}
                            </h1>
                            <p class="mt-1 text-xs text-slate-500 sm:text-sm">
                                {{ $settings['frequency_label'] }} ·
                                {{ $period['start_label'] }} — {{ $period['end_label'] }}
                                · {{ $isByDay ? 'Detalle por día' : 'Detalle por empleado' }}
                            </p>
                        </div>
                    </div>

                    <dl class="grid shrink-0 grid-cols-2 gap-2 text-left sm:gap-3 sm:text-right">
                        <div class="rounded-xl bg-slate-50 px-3 py-2 ring-1 ring-slate-200/70">
                            <dt class="text-[0.58rem] font-bold uppercase tracking-[0.12em] text-slate-400">Fecha de pago</dt>
                            <dd class="text-xs font-semibold text-slate-800 sm:text-sm">{{ $period['payment_label'] ?? '—' }}</dd>
                        </div>
                        <div class="rounded-xl bg-slate-50 px-3 py-2 ring-1 ring-slate-200/70">
                            <dt class="text-[0.58rem] font-bold uppercase tracking-[0.12em] text-slate-400">Días incluidos</dt>
                            <dd class="text-xs font-semibold text-slate-800 sm:text-sm">
                                {{ count($sheet['dates']) }} de {{ $period['days'] }}
                            </dd>
                        </div>
                    </dl>
                </header>

                {{-- Resumen --}}
                <div class="avoid-break mt-5 grid grid-cols-2 gap-2.5 sm:grid-cols-5">
                    <div class="rounded-2xl bg-slate-50 p-3 ring-1 ring-slate-200/70">
                        <p class="text-[0.58rem] font-bold uppercase tracking-[0.12em] text-slate-400">Recibos</p>
                        <p class="text-xl font-bold text-slate-900">{{ $sheet['totals']['employees'] }}</p>
                    </div>
                    <div class="rounded-2xl bg-indigo-50 p-3 ring-1 ring-indigo-200/70">
                        <p class="text-[0.58rem] font-bold uppercase tracking-[0.12em] text-indigo-500">Días a pagar</p>
                        <p class="text-xl font-bold text-indigo-700">{{ $sheet['totals']['paid_days'] }}</p>
                    </div>
                    <div class="rounded-2xl bg-emerald-50 p-3 ring-1 ring-emerald-200/70">
                        <p class="text-[0.58rem] font-bold uppercase tracking-[0.12em] text-emerald-600">Días trabajados</p>
                        <p class="text-xl font-bold text-emerald-700">{{ $sheet['totals']['worked_days'] }}</p>
                    </div>
                    <div class="rounded-2xl bg-amber-50 p-3 ring-1 ring-amber-200/70">
                        <p class="text-[0.58rem] font-bold uppercase tracking-[0.12em] text-amber-600">Retardos</p>
                        <p class="text-xl font-bold text-amber-700">{{ $sheet['totals']['retardos'] }}</p>
                    </div>
                    <div class="rounded-2xl bg-violet-50 p-3 ring-1 ring-violet-200/70">
                        <p class="text-[0.58rem] font-bold uppercase tracking-[0.12em] text-violet-600">Incidencias</p>
                        <p class="text-xl font-bold text-violet-700">{{ $sheet['totals']['incidents'] }}</p>
                    </div>
                </div>

                <p class="mt-4 text-[0.7rem] text-slate-500 sm:text-xs">
                    @if ($allDays)
                        Se incluyen los {{ $period['days'] }} días del periodo.
                    @else
                        Días seleccionados:
                        <span class="font-medium text-slate-700">
                            {{ collect($sheet['days'])->pluck('date_label')->join(' · ') }}
                        </span>
                    @endif
                </p>

                <p class="mt-1 text-[0.7rem] text-slate-500 sm:text-xs">
                    @if ($everyoneSelected)
                        Se incluyen
                        {{ count($people) === 1 ? '1 persona' : count($people).' personas' }}
                        del periodo.
                    @else
                        Personas incluidas:
                        <span class="font-medium text-slate-700">
                            {{ count($selectedPeople) }} de {{ count($people) }}
                        </span>
                    @endif
                    @if ($onlyWithActivity)
                        · Solo con actividad registrada.
                    @endif
                </p>

                @if ($isByDay)
                    {{-- Detalle por día --}}
                    <div class="mt-4 space-y-4">
                        @forelse (collect($sheet['by_day'])->filter(fn (array $day) => $day['rows'] !== []) as $day)
                            <section class="avoid-break overflow-hidden rounded-2xl ring-1 ring-slate-200">
                                <header class="flex items-center gap-3 border-b border-slate-200 bg-slate-50/80 px-3 py-2.5">
                                    <span class="flex size-10 shrink-0 flex-col items-center justify-center rounded-xl bg-white ring-1 ring-slate-200">
                                        <span class="text-sm font-bold leading-none text-slate-900">{{ $day['day_number'] }}</span>
                                        <span class="text-[0.55rem] font-semibold uppercase leading-none text-slate-400">{{ $day['month_short'] }}</span>
                                    </span>

                                    <div class="min-w-0">
                                        <p class="text-sm font-semibold text-slate-900">
                                            {{ $day['weekday_label'] }} {{ $day['date_label'] }}
                                        </p>
                                        <p class="text-[0.68rem] text-slate-500">
                                            {{ $day['totals']['employees'] }}
                                            {{ $day['totals']['employees'] === 1 ? 'empleado' : 'empleados' }}
                                            @if ($day['totals']['worked_label'] !== '—')
                                                · {{ $day['totals']['worked_label'] }} trabajadas
                                            @endif
                                            @if ($day['totals']['overtime_label'] !== '—')
                                                · +{{ $day['totals']['overtime_label'] }} extra
                                            @endif
                                            · {{ $day['totals']['incidents'] }}
                                            {{ $day['totals']['incidents'] === 1 ? 'incidencia' : 'incidencias' }}
                                        </p>
                                    </div>
                                </header>

                                <table class="w-full table-auto border-collapse text-left text-[0.7rem] sm:table-fixed sm:text-[0.78rem]">
                                    <colgroup>
                                        <col class="sm:w-[30%]">
                                        <col class="sm:w-[9%]">
                                        <col class="sm:w-[13%]">
                                        <col class="sm:w-[9%]">
                                        <col class="sm:w-[11%]">
                                        <col class="sm:w-[8%]">
                                        <col class="sm:w-[12%]">
                                        <col class="sm:w-[8%]">
                                    </colgroup>
                                    <thead>
                                        <tr class="text-[0.52rem] uppercase tracking-[0.04em] text-slate-400 sm:text-[0.6rem]">
                                            <th class="px-2 py-1.5 font-bold sm:px-3">Empleado</th>
                                            <th class="hidden px-2 py-1.5 font-bold sm:table-cell print:table-cell">Entrada</th>
                                            <th class="hidden px-2 py-1.5 font-bold sm:table-cell print:table-cell">Comida</th>
                                            <th class="hidden px-2 py-1.5 font-bold sm:table-cell print:table-cell">Salida</th>
                                            <th class="hidden px-2 py-1.5 font-bold sm:table-cell print:table-cell">Trabajado</th>
                                            <th class="hidden px-2 py-1.5 font-bold sm:table-cell print:table-cell">Extra</th>
                                            <th class="hidden px-2 py-1.5 font-bold sm:table-cell print:table-cell">Incidenc.</th>
                                            <th class="px-2 py-1.5 font-bold sm:px-3">Estado</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-slate-100">
                                        @forelse ($day['rows'] as $row)
                                            <tr>
                                                <td class="px-2 py-2 align-top sm:px-3">
                                                    <p class="font-medium break-words text-slate-800">{{ $row['user']['name'] }}</p>
                                                    <p class="text-[0.64rem] text-slate-400">
                                                        {{ $row['user']['employee_number'] ? '#'.$row['user']['employee_number'] : 'Sin número' }}
                                                        @if ($row['user']['position'])
                                                            · {{ $row['user']['position'] }}
                                                        @endif
                                                    </p>
                                                    <p class="mt-0.5 text-[0.66rem] tabular-nums text-slate-500 sm:hidden print:hidden">
                                                        {{ $row['record']['check_in'] ?? '—' }} – {{ $row['record']['check_out'] ?? '—' }}
                                                        @if ($row['record']['worked_label'] ?? null)
                                                            · {{ $row['record']['worked_label'] }}
                                                        @endif
                                                        @if ($row['record']['has_overtime'] ?? false)
                                                            <span class="font-semibold text-indigo-600">+{{ $row['record']['overtime_label'] }}</span>
                                                        @endif
                                                    </p>
                                                </td>
                                                <td class="hidden px-2 py-2 align-top tabular-nums text-slate-700 sm:table-cell print:table-cell">{{ $row['record']['check_in'] ?? '—' }}</td>
                                                <td class="hidden px-2 py-2 align-top tabular-nums text-slate-700 sm:table-cell print:table-cell">
                                                    @if ($row['record'] && ($row['record']['meal_out'] || $row['record']['meal_in']))
                                                        {{ $row['record']['meal_out'] ?? '—' }} – {{ $row['record']['meal_in'] ?? '—' }}
                                                    @else
                                                        —
                                                    @endif
                                                </td>
                                                <td class="hidden px-2 py-2 align-top tabular-nums text-slate-700 sm:table-cell print:table-cell">{{ $row['record']['check_out'] ?? '—' }}</td>
                                                <td class="hidden px-2 py-2 align-top tabular-nums text-slate-700 sm:table-cell print:table-cell">
                                                    {{ $row['record']['worked_label'] ?? '—' }}
                                                </td>
                                                <td class="hidden px-2 py-2 align-top tabular-nums sm:table-cell print:table-cell">
                                                    @if ($row['record']['has_overtime'] ?? false)
                                                        <span class="font-semibold text-indigo-600">+{{ $row['record']['overtime_label'] }}</span>
                                                    @else
                                                        —
                                                    @endif
                                                </td>
                                                <td class="hidden px-2 py-2 align-top sm:table-cell print:table-cell">
                                                    @forelse ($row['incidents'] as $incident)
                                                        <span @class([
                                                            'mb-1 inline-flex rounded-full px-2 py-0.5 text-[0.6rem] font-semibold ring-1',
                                                            $tones[$row['status']['tone']] ?? $tones['slate'],
                                                        ])>
                                                            {{ $incident['label'] }}
                                                        </span>
                                                    @empty
                                                        <span class="text-slate-300">—</span>
                                                    @endforelse
                                                </td>
                                                <td class="px-2 py-2 align-top sm:px-3">
                                                    <span @class([
                                                        'inline-flex rounded-full px-2 py-0.5 text-[0.62rem] font-semibold ring-1',
                                                        $tones[$row['status']['tone']] ?? $tones['slate'],
                                                    ])>
                                                        {{ $row['status']['label'] }}
                                                    </span>
                                                    @if ($row['status']['hint'])
                                                        <span class="mt-0.5 block text-[0.6rem] text-slate-400">{{ $row['status']['hint'] }}</span>
                                                    @endif
                                                </td>
                                            </tr>
                                        @empty
                                            <tr>
                                                <td colspan="8" class="px-3 py-4 text-center text-slate-400">
                                                    Sin registros ni incidencias este día.
                                                </td>
                                            </tr>
                                        @endforelse
                                    </tbody>
                                </table>
                            </section>
                        @empty
                            <p class="rounded-2xl bg-slate-50 px-4 py-6 text-center text-sm text-slate-400 ring-1 ring-slate-200">
                                No hay registros ni incidencias en los días seleccionados.
                            </p>
                        @endforelse

                        @if (! empty($sheet['empty_days']))
                            <p class="text-[0.68rem] text-slate-400 sm:text-xs">
                                Días sin registros:
                                <span class="font-medium text-slate-500">
                                    {{ implode(' · ', $sheet['empty_days']) }}
                                </span>
                            </p>
                        @endif
                    </div>
                @else
                    {{-- Detalle por empleado --}}
                    <div class="mt-4 space-y-4">
                        @forelse ($sheet['by_employee'] as $employee)
                            <section class="avoid-break overflow-hidden rounded-2xl ring-1 ring-slate-200">
                                <header class="flex flex-col gap-3 border-b border-slate-200 bg-slate-50/80 px-3 py-3 sm:flex-row sm:items-center sm:justify-between">
                                    <div class="flex min-w-0 items-center gap-2.5">
                                        <span class="flex size-9 shrink-0 items-center justify-center rounded-xl bg-indigo-600 text-xs font-bold text-white">
                                            {{ $employee['user']['initials'] }}
                                        </span>

                                        <div class="min-w-0">
                                            <p class="flex flex-wrap items-center gap-1.5 text-sm font-semibold text-slate-900">
                                                <span class="truncate">{{ $employee['user']['name'] }}</span>
                                                @if ($employee['user']['employee_number'])
                                                    <span class="rounded-md bg-white px-1.5 py-0.5 text-[0.6rem] font-semibold text-slate-500 ring-1 ring-slate-200">
                                                        #{{ $employee['user']['employee_number'] }}
                                                    </span>
                                                @endif
                                            </p>
                                            <p class="truncate text-[0.68rem] text-slate-500">
                                                {{ $employee['user']['position'] ?? 'Sin puesto' }}
                                                · {{ $employee['user']['schedule_name'] ?? 'Sin horario' }}
                                            </p>
                                        </div>
                                    </div>

                                    <div class="grid w-full grid-cols-2 gap-1.5 sm:w-[326px] sm:shrink-0 sm:grid-cols-4">
                                        <div class="rounded-xl bg-indigo-600 px-2 py-1.5 text-center text-white">
                                            <p class="text-[0.52rem] font-bold uppercase tracking-[0.08em] text-indigo-100">Días a pagar</p>
                                            <p class="text-base font-bold leading-tight">{{ $employee['totals']['paid_days'] }}</p>
                                        </div>
                                        <div class="rounded-xl bg-white px-2 py-1.5 text-center ring-1 ring-slate-200">
                                            <p class="text-[0.52rem] font-bold uppercase tracking-[0.08em] text-slate-400">Trabajados</p>
                                            <p class="text-base font-bold leading-tight text-slate-800">{{ $employee['totals']['worked_days'] }}</p>
                                        </div>
                                        <div class="rounded-xl bg-white px-2 py-1.5 text-center ring-1 ring-slate-200">
                                            <p class="text-[0.52rem] font-bold uppercase tracking-[0.08em] text-slate-400">Extra</p>
                                            <p class="text-base font-bold leading-tight text-slate-800">{{ $employee['totals']['overtime_label'] }}</p>
                                        </div>
                                        <div class="rounded-xl bg-white px-2 py-1.5 text-center ring-1 ring-slate-200">
                                            <p class="text-[0.52rem] font-bold uppercase tracking-[0.08em] text-slate-400">Retardos</p>
                                            <p class="text-base font-bold leading-tight text-slate-800">{{ $employee['totals']['retardos'] }}</p>
                                        </div>
                                    </div>
                                </header>

                                @if ($employee['rows'] === [])
                                    <p class="px-3 py-5 text-center text-[0.72rem] text-slate-400">
                                        Sin registros ni incidencias en los días seleccionados.
                                    </p>
                                @else
                                    <table class="w-full table-auto border-collapse text-left text-[0.7rem] sm:table-fixed sm:text-[0.78rem]">
                                        <colgroup>
                                            <col class="sm:w-[18%]">
                                        <col class="sm:w-[20%]">
                                        <col class="sm:w-[10%]">
                                        <col class="sm:w-[10%]">
                                        <col class="sm:w-[12%]">
                                        <col class="sm:w-[20%]">
                                        <col class="sm:w-[10%]">
                                    </colgroup>
                                    <thead>
                                        <tr class="text-[0.52rem] uppercase tracking-[0.04em] text-slate-400 sm:text-[0.6rem]">
                                            <th class="px-2 py-1.5 font-bold sm:px-3">Fecha</th>
                                            <th class="px-2 py-1.5 font-bold">Estado</th>
                                            <th class="hidden px-2 py-1.5 font-bold sm:table-cell print:table-cell">Entrada</th>
                                            <th class="hidden px-2 py-1.5 font-bold sm:table-cell print:table-cell">Salida</th>
                                            <th class="hidden px-2 py-1.5 font-bold sm:table-cell print:table-cell">Trabajado</th>
                                            <th class="hidden px-2 py-1.5 font-bold sm:table-cell print:table-cell">Incidencias</th>
                                            <th class="px-2 py-1.5 text-right font-bold sm:px-3">Pago</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-slate-100">
                                        @foreach ($employee['rows'] as $row)
                                            <tr>
                                                <td class="whitespace-nowrap px-2 py-2 align-top sm:px-3">
                                                    <span class="font-medium text-slate-800">{{ $row['date_label'] }}</span>
                                                    <span class="ml-1 text-[0.62rem] uppercase text-slate-400">{{ $row['weekday_short'] }}</span>
                                                </td>
                                                <td class="px-2 py-2 align-top">
                                                    <span @class([
                                                        'inline-flex rounded-full px-2 py-0.5 text-[0.62rem] font-semibold ring-1',
                                                        $tones[$row['status']['tone']] ?? $tones['slate'],
                                                    ])>
                                                        {{ $row['status']['label'] }}
                                                    </span>
                                                    @if ($row['status']['hint'])
                                                        <span class="mt-0.5 block text-[0.58rem] leading-tight text-slate-400">{{ $row['status']['hint'] }}</span>
                                                    @endif
                                                </td>
                                                <td class="hidden px-2 py-2 align-top tabular-nums text-slate-700 sm:table-cell print:table-cell">
                                                    {{ $row['record']['check_in'] ?? '—' }}
                                                </td>
                                                <td class="hidden px-2 py-2 align-top tabular-nums text-slate-700 sm:table-cell print:table-cell">
                                                    {{ $row['record']['check_out'] ?? '—' }}
                                                </td>
                                                <td class="hidden px-2 py-2 align-top tabular-nums text-slate-700 sm:table-cell print:table-cell">
                                                    {{ $row['record']['worked_label'] ?? '—' }}
                                                    @if ($row['record']['has_overtime'] ?? false)
                                                        <span class="ml-1 font-semibold text-indigo-600">+{{ $row['record']['overtime_label'] }}</span>
                                                    @endif
                                                </td>
                                                <td class="hidden px-2 py-2 align-top sm:table-cell print:table-cell">
                                                    @forelse ($row['incidents'] as $incident)
                                                        <span @class([
                                                            'mb-1 inline-flex rounded-full px-2 py-0.5 text-[0.6rem] font-semibold ring-1',
                                                            $tones[$row['status']['tone']] ?? $tones['slate'],
                                                        ])>
                                                            {{ $incident['label'] }}
                                                        </span>
                                                    @empty
                                                        <span class="text-slate-300">—</span>
                                                    @endforelse
                                                </td>
                                                <td class="px-2 py-2 text-right align-top sm:px-3">
                                                    @if ($row['is_paid'])
                                                        <span class="inline-flex items-center gap-1 rounded-full bg-emerald-50 px-2 py-0.5 text-[0.6rem] font-bold text-emerald-700 ring-1 ring-emerald-200">
                                                            <x-icon name="check" class="size-3" />
                                                            Sí
                                                        </span>
                                                    @else
                                                        <span class="inline-flex rounded-full bg-rose-50 px-2 py-0.5 text-[0.6rem] font-bold text-rose-600 ring-1 ring-rose-200">
                                                            No
                                                        </span>
                                                    @endif
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                                @endif
                            </section>
                        @empty
                            <p class="rounded-2xl bg-slate-50 px-4 py-6 text-center text-sm text-slate-400 ring-1 ring-slate-200">
                                No hay personas incluidas en los recibos. Elige al menos una en «Personas».
                            </p>
                        @endforelse
                    </div>
                @endif

                {{-- Pie --}}
                <footer class="mt-8 border-t border-slate-200 pt-5">
                    <div class="flex flex-wrap items-center justify-between gap-2 text-[0.66rem] text-slate-400 sm:text-xs">
                        <p>
                            Documento generado el {{ $generatedAt }} · Sistema de Asistencia
                        </p>
                        <p>
                            {{ $period['status_label'] }} · Pago {{ $period['payment_weekday'] }} {{ $period['payment_label'] ?? '' }}
                        </p>
                    </div>

                    <div class="avoid-break mt-8 grid gap-8 sm:grid-cols-2">
                        <div class="text-center">
                            <div class="mx-auto h-10 w-full max-w-[220px] border-b border-slate-300"></div>
                            <p class="mt-1.5 text-[0.62rem] font-semibold uppercase tracking-[0.14em] text-slate-400">
                                Elaboró
                            </p>
                        </div>
                        <div class="text-center">
                            <div class="mx-auto h-10 w-full max-w-[220px] border-b border-slate-300"></div>
                            <p class="mt-1.5 text-[0.62rem] font-semibold uppercase tracking-[0.14em] text-slate-400">
                                Recibió
                            </p>
                        </div>
                    </div>
                </footer>
            </article>

            <p class="no-print mt-4 text-center text-[0.7rem] leading-relaxed text-slate-400">
                Usa «Imprimir / PDF» y elige «Guardar como PDF» en el destino de impresión para descargar el documento.
            </p>
        </main>
    </body>
</html>
