<x-layouts.app :title="__('Panel')">
    <div class="w-full space-y-4 sm:space-y-5">
        {{-- Saludo: solo el nombre y el contexto del día. --}}
        <section class="flex items-center gap-4 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:rounded-3xl sm:p-6">
            <div class="min-w-0 flex-1">
                <p class="text-[0.62rem] font-semibold uppercase tracking-[0.14em] text-slate-400 sm:text-[0.68rem]">
                    {{ $todayLabel }}
                </p>

                <h1 class="mt-1.5 break-words text-xl font-semibold tracking-tight text-slate-900 sm:text-2xl">
                    {{ __('Hola, :name', ['name' => $user->name]) }}
                </h1>

                <p class="mt-1 text-xs text-slate-500 sm:text-sm">
                    {{ __('Bienvenido de nuevo. Este es el resumen de tu operación de hoy.') }}
                </p>

                <div class="mt-3 flex flex-wrap items-center gap-1.5">
                    <span class="inline-flex items-center gap-1.5 rounded-full bg-slate-100 px-2.5 py-1 text-[0.68rem] font-medium text-slate-600">
                        <x-icon name="clock" class="size-3.5" />
                        {{ $period['label'] }}
                    </span>

                    <span class="inline-flex items-center gap-1.5 rounded-full bg-slate-100 px-2.5 py-1 text-[0.68rem] font-medium text-slate-600">
                        <x-icon name="calendar" class="size-3.5" />
                        {{ __('Nómina :frequency', ['frequency' => mb_strtolower($period['frequency'])]) }}
                    </span>
                </div>
            </div>
        </section>

        {{-- Tres accesos directos: ocupan todo el ancho disponible. --}}
        <div class="grid grid-cols-1 gap-3 sm:gap-4 md:grid-cols-3">
            {{-- Usuarios: abre el listado filtrado en activos. --}}
            <a
                href="{{ route('users.index', ['estatus' => 'active']) }}"
                class="group flex flex-col rounded-2xl border border-slate-200 bg-white p-4 shadow-sm transition hover:border-slate-300 hover:shadow-md focus-visible:ring-2 focus-visible:ring-slate-900/15 focus-visible:outline-none sm:rounded-3xl sm:p-5"
            >
                <div class="flex items-center justify-between gap-3">
                    <span class="flex size-10 items-center justify-center rounded-xl bg-sky-50 text-sky-600 sm:size-11">
                        <x-icon name="users" class="size-5" />
                    </span>

                    <span class="inline-flex items-center gap-1 text-[0.68rem] font-semibold text-slate-400 transition group-hover:text-slate-700">
                        {{ __('Ver') }}
                        <x-icon name="arrow-right" class="size-4" />
                    </span>
                </div>

                <p class="mt-3.5 text-[0.68rem] font-semibold uppercase tracking-[0.12em] text-slate-400">
                    {{ __('Usuarios') }}
                </p>

                <p class="mt-1 text-3xl font-semibold leading-none tracking-tight text-slate-900 sm:text-4xl">
                    {{ $stats['users'] }}
                </p>

                <p class="mt-auto pt-3 text-xs leading-snug text-slate-500 sm:text-[0.8rem]">
                    {{ __(':active activos', ['active' => $stats['activeUsers']]) }}
                    <span class="text-slate-300">·</span>
                    {{ __(':access con acceso', ['access' => $stats['withAccess']]) }}
                </p>
            </a>

            {{-- Asistencias: abre las incidencias del periodo de nómina actual. --}}
            <a
                href="{{ route('incidents.period', ['start' => $period['start'], 'end' => $period['end']]) }}"
                class="group flex flex-col rounded-2xl border border-slate-200 bg-white p-4 shadow-sm transition hover:border-slate-300 hover:shadow-md focus-visible:ring-2 focus-visible:ring-slate-900/15 focus-visible:outline-none sm:rounded-3xl sm:p-5"
            >
                <div class="flex items-center justify-between gap-3">
                    <span class="flex size-10 items-center justify-center rounded-xl bg-emerald-50 text-emerald-600 sm:size-11">
                        <x-icon name="check-circle" class="size-5" />
                    </span>

                    <span class="inline-flex items-center gap-1 text-[0.68rem] font-semibold text-slate-400 transition group-hover:text-slate-700">
                        {{ __('Ver') }}
                        <x-icon name="arrow-right" class="size-4" />
                    </span>
                </div>

                <p class="mt-3.5 flex items-center gap-2 text-[0.68rem] font-semibold uppercase tracking-[0.12em] text-slate-400">
                    {{ __('Asistencias') }}
                    <span class="rounded-full bg-emerald-50 px-1.5 py-0.5 text-[0.6rem] font-semibold tracking-normal text-emerald-700 normal-case">
                        {{ __('Hoy') }}
                    </span>
                </p>

                <p class="mt-1 text-3xl font-semibold leading-none tracking-tight text-slate-900 sm:text-4xl">
                    {{ $attendanceToday['total'] }}
                </p>

                <p class="mt-auto pt-3 text-xs leading-snug text-slate-500 sm:text-[0.8rem]">
                    {{ __(':present presentes', ['present' => $attendanceToday['present']]) }}
                    <span class="text-slate-300">·</span>
                    {{ __(':late retardos', ['late' => $attendanceToday['late']]) }}
                </p>
            </a>

            {{-- Feriado: abre el calendario de días festivos. --}}
            <a
                href="{{ route('holidays.index') }}"
                class="group flex flex-col rounded-2xl border border-slate-200 bg-white p-4 shadow-sm transition hover:border-slate-300 hover:shadow-md focus-visible:ring-2 focus-visible:ring-slate-900/15 focus-visible:outline-none sm:rounded-3xl sm:p-5"
            >
                <div class="flex items-center justify-between gap-3">
                    <span class="flex size-10 items-center justify-center rounded-xl bg-amber-50 text-amber-600 sm:size-11">
                        <x-icon name="calendar" class="size-5" />
                    </span>

                    <span class="inline-flex items-center gap-1 text-[0.68rem] font-semibold text-slate-400 transition group-hover:text-slate-700">
                        {{ __('Ver') }}
                        <x-icon name="arrow-right" class="size-4" />
                    </span>
                </div>

                <p class="mt-3.5 flex items-center gap-2 text-[0.68rem] font-semibold uppercase tracking-[0.12em] text-slate-400">
                    {{ __('Próximo feriado') }}

                    @if ($nextHoliday)
                        <span class="rounded-full bg-amber-50 px-1.5 py-0.5 text-[0.6rem] font-semibold tracking-normal text-amber-700 normal-case">
                            {{ $nextHoliday['when_label'] }}
                        </span>
                    @endif
                </p>

                <p class="mt-1 text-3xl font-semibold leading-none tracking-tight text-slate-900 sm:text-4xl">
                    @if ($nextHoliday)
                        {{ $nextHoliday['day'] }}
                        <span class="text-base font-semibold uppercase tracking-wide text-slate-400">{{ $nextHoliday['month'] }}</span>
                    @else
                        <span class="text-slate-300">—</span>
                    @endif
                </p>

                <p class="mt-auto pt-3 text-xs leading-snug text-slate-500 sm:text-[0.8rem]">
                    @if ($nextHoliday)
                        <span class="font-medium text-slate-600">{{ $nextHoliday['name'] }}</span>
                        <span class="text-slate-300">·</span>
                        {{ $nextHoliday['weekday'] }} {{ $nextHoliday['date_label'] }}
                    @else
                        {{ __('Sin feriados próximos') }}
                    @endif
                </p>
            </a>
        </div>

        {{-- Tendencia de faltas: línea de los últimos días, totales por tipo e índice de ausentismo. --}}
        <x-vue-island
            component="absence-trend"
            :props="[
                'days' => $absenceTrend['days'],
                'activeUsers' => $absenceTrend['active_users'],
            ]"
        />
    </div>
</x-layouts.app>

