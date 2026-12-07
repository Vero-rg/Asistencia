<x-layouts.app :title="__('Panel')">
    <div class="mx-auto w-full max-w-7xl space-y-4 sm:space-y-6">
        {{-- Bienvenida --}}
        <section class="relative overflow-hidden rounded-2xl bg-gradient-to-br from-slate-950 via-indigo-950 to-indigo-700 p-4 text-indigo-50 shadow-xl sm:rounded-3xl sm:p-8">
            <div class="pointer-events-none absolute -top-24 -right-16 size-64 rounded-full bg-indigo-500/25 blur-3xl"></div>
            <div class="pointer-events-none absolute -bottom-24 left-1/3 size-56 rounded-full bg-violet-500/20 blur-3xl"></div>

            <div class="relative flex flex-col gap-4 sm:gap-6 lg:flex-row lg:items-center lg:justify-between">
                <div class="min-w-0">
                    <p class="text-[0.58rem] font-semibold uppercase tracking-[0.1em] text-indigo-300 sm:text-[0.65rem] sm:tracking-[0.2em]">
                        {{ $todayLabel }}
                    </p>

                    <h1 class="mt-1.5 break-words text-lg font-semibold tracking-tight text-white sm:mt-2 sm:text-3xl">
                        {{ __('Hola, :name', ['name' => $user->name]) }}
                    </h1>

                    <p class="mt-1 hidden max-w-xl text-[0.8rem] leading-snug text-indigo-200 sm:block sm:text-sm">
                        {{ __('Este es el resumen de tu equipo y de la operación de asistencia.') }}
                    </p>

                    <div class="mt-2.5 flex flex-wrap gap-1.5 sm:mt-4 sm:gap-2">
                        <span class="hidden items-center gap-1.5 whitespace-nowrap rounded-full bg-white/10 px-3 py-1 text-xs font-medium text-indigo-100 ring-1 ring-white/10 sm:inline-flex">
                            <x-icon name="clock" class="size-3.5" />
                            {{ $period['label'] }}
                        </span>

                        <span class="inline-flex items-center gap-1.5 whitespace-nowrap rounded-full bg-white/10 px-2 py-0.5 text-[0.62rem] font-medium text-indigo-100 ring-1 ring-white/10 sm:px-3 sm:py-1 sm:text-xs">
                            <x-icon name="calendar" class="size-3 sm:size-3.5" />
                            {{ __('Nómina :frequency', ['frequency' => mb_strtolower($period['frequency'])]) }}
                        </span>

                        @if ($lastLoginLabel)
                            <span class="hidden items-center gap-1.5 rounded-full bg-white/10 px-2.5 py-1 text-xs font-medium text-indigo-100 ring-1 ring-white/10 sm:inline-flex">
                                <x-icon name="log-in" class="size-3.5" />
                                {{ __('�sltimo acceso') }} {{ $lastLoginLabel }}
                            </span>
                        @endif
                    </div>
                </div>

                <div class="grid shrink-0 grid-cols-2 gap-2 sm:flex sm:gap-3">
                    <div class="rounded-xl bg-white/10 px-2.5 py-2 ring-1 ring-white/10 sm:rounded-2xl sm:px-5 sm:py-4">
                        <p class="whitespace-nowrap text-[0.52rem] font-semibold uppercase tracking-wide text-indigo-200 sm:text-[0.6rem] sm:tracking-widest">
                            {{ __('Incidencias') }}
                        </p>
                        <p class="mt-1 text-lg font-bold leading-none text-white sm:text-3xl">{{ $incidentSummary['total'] }}</p>
                        <p class="mt-0.5 text-[0.6rem] leading-tight text-indigo-200 sm:mt-1 sm:text-xs">
                            {{ $incidentSummary['pendientes'] }} {{ __('por justificar') }}
                        </p>
                    </div>

                    <div class="rounded-xl bg-white/10 px-2.5 py-2 ring-1 ring-white/10 sm:rounded-2xl sm:px-5 sm:py-4">
                        <p class="whitespace-nowrap text-[0.52rem] font-semibold uppercase tracking-wide text-indigo-200 sm:text-[0.6rem] sm:tracking-widest">
                            {{ __('Equipo activo') }}
                        </p>
                        <p class="mt-1 text-lg font-bold leading-none text-white sm:text-3xl">{{ $stats['activeUsers'] }}</p>
                        <p class="mt-0.5 text-[0.6rem] leading-tight text-indigo-200 sm:mt-1 sm:text-xs">
                            {{ __('de :total registrados', ['total' => $stats['users']]) }}
                        </p>
                    </div>
                </div>
            </div>
        </section>

        {{-- Indicadores --}}
        <div class="grid grid-cols-2 gap-3 sm:gap-4 xl:grid-cols-4">
            <div class="rounded-2xl border border-slate-200 bg-white p-3.5 shadow-sm sm:p-5">
                <div class="flex items-start justify-between gap-2">
                    <span class="flex size-9 items-center justify-center rounded-xl bg-indigo-50 text-indigo-600 sm:size-11">
                        <x-icon name="users" class="size-4 sm:size-5" />
                    </span>
                    <span class="hidden items-center gap-1 rounded-full bg-emerald-50 px-2 py-1 text-[0.65rem] font-semibold text-emerald-700 sm:inline-flex">
                        <span class="size-1.5 rounded-full bg-emerald-500"></span>
                        {{ $stats['activeUsers'] }} {{ __('activos') }}
                    </span>
                </div>
                <p class="mt-3 text-xl font-semibold tracking-tight text-slate-900 sm:mt-4 sm:text-3xl">{{ $stats['users'] }}</p>
                <p class="mt-0.5 text-[0.8rem] font-medium leading-tight text-slate-600 sm:mt-1 sm:text-sm">{{ __('Usuarios') }}</p>
                <p class="mt-0.5 hidden text-[0.68rem] leading-tight text-slate-400 sm:mt-1 sm:block sm:text-xs">
                    {{ __(':count con acceso', ['count' => $stats['withAccess']]) }}
                </p>
            </div>

            <div class="rounded-2xl border border-slate-200 bg-white p-3.5 shadow-sm sm:p-5">
                <div class="flex items-start justify-between gap-2">
                    <span class="flex size-9 items-center justify-center rounded-xl bg-emerald-50 text-emerald-600 sm:size-11">
                        <x-icon name="check-circle" class="size-4 sm:size-5" />
                    </span>
                    <span class="hidden items-center gap-1 rounded-full bg-slate-100 px-2 py-1 text-[0.65rem] font-semibold text-slate-600 sm:inline-flex">
                        {{ __('Hoy') }}
                    </span>
                </div>
                <p class="mt-3 text-xl font-semibold tracking-tight text-slate-900 sm:mt-4 sm:text-3xl">{{ $attendanceToday['total'] }}</p>
                <p class="mt-0.5 text-[0.8rem] font-medium leading-tight text-slate-600 sm:mt-1 sm:text-sm">{{ __('Asistencias') }}</p>
                <p class="mt-0.5 hidden text-[0.68rem] leading-tight text-slate-400 sm:mt-1 sm:block sm:text-xs">
                    {{ $attendanceToday['present'] }} {{ __('presentes') }} ·
                    {{ $attendanceToday['late'] }} {{ __('retardos') }}
                </p>
            </div>

            <div class="rounded-2xl border border-slate-200 bg-white p-3.5 shadow-sm sm:p-5">
                <div class="flex items-start justify-between gap-2">
                    <span class="flex size-9 items-center justify-center rounded-xl bg-amber-50 text-amber-600 sm:size-11">
                        <x-icon name="incidents" class="size-4 sm:size-5" />
                    </span>
                    <span class="hidden items-center gap-1 rounded-full bg-amber-50 px-2 py-1 text-[0.65rem] font-semibold text-amber-700 sm:inline-flex">
                        {{ $incidentSummary['pendientes'] }} {{ __('pendientes') }}
                    </span>
                </div>
                <p class="mt-3 text-xl font-semibold tracking-tight text-slate-900 sm:mt-4 sm:text-3xl">{{ $incidentSummary['total'] }}</p>
                <p class="mt-0.5 text-[0.8rem] font-medium leading-tight text-slate-600 sm:mt-1 sm:text-sm">{{ __('Incidencias') }}</p>
                <p class="mt-0.5 hidden text-[0.68rem] leading-tight text-slate-400 sm:mt-1 sm:block sm:text-xs">
                    {{ $incidentSummary['retardos'] }} {{ __('retardos') }} ·
                    {{ $incidentSummary['faltas'] }} {{ __('faltas') }}
                </p>
            </div>

            <div class="rounded-2xl border border-slate-200 bg-white p-3.5 shadow-sm sm:p-5">
                <div class="flex items-start justify-between gap-2">
                    <span class="flex size-9 items-center justify-center rounded-xl bg-violet-50 text-violet-600 sm:size-11">
                        <x-icon name="calendar" class="size-4 sm:size-5" />
                    </span>
                    @if ($upcomingHolidays !== [])
                        <span class="hidden items-center gap-1 rounded-full bg-violet-50 px-2 py-1 text-[0.65rem] font-semibold text-violet-700 sm:inline-flex">
                            {{ $upcomingHolidays[0]['when_label'] }}
                        </span>
                    @endif
                </div>
                <p class="mt-3 text-xl font-semibold tracking-tight text-slate-900 sm:mt-4 sm:text-3xl">
                    {{ $upcomingHolidays[0]['day'] ?? '�?"' }}
                    @if ($upcomingHolidays !== [])
                        <span class="text-sm font-medium uppercase text-slate-400 sm:text-base">{{ $upcomingHolidays[0]['month'] }}</span>
                    @endif
                </p>
                <p class="mt-0.5 text-[0.8rem] font-medium leading-tight text-slate-600 sm:mt-1 sm:text-sm">{{ __('Feriado') }}</p>
                <p class="mt-0.5 hidden text-[0.68rem] leading-tight text-slate-400 sm:mt-1 sm:block sm:text-xs">
                    {{ $upcomingHolidays[0]['name'] ?? __('Sin feriados próximos') }}
                </p>
            </div>
        </div>

        <div class="grid grid-cols-1 gap-4 sm:gap-6 lg:grid-cols-3">
            {{-- Resumen del periodo --}}
            <section class="rounded-2xl border border-slate-200 bg-white p-3.5 shadow-sm sm:p-6 lg:col-span-2">
                <header class="flex flex-wrap items-start justify-between gap-2">
                    <div class="flex items-center gap-2.5">
                        <span class="flex size-7 items-center justify-center rounded-xl bg-indigo-50 text-indigo-600 sm:size-9">
                            <x-icon name="incidents" class="size-3.5 sm:size-4" />
                        </span>
                        <div>
                            <h2 class="text-[0.8rem] font-semibold leading-tight text-slate-900 sm:text-sm">{{ __('Resumen del periodo') }}</h2>
                            <p class="text-[0.7rem] text-slate-500 sm:text-xs">{{ $period['label'] }}</p>
                        </div>
                    </div>

                    <a
                        href="{{ route('incidents.index') }}"
                        class="inline-flex shrink-0 items-center gap-1 text-[0.72rem] font-semibold text-indigo-600 transition hover:text-indigo-700 sm:text-sm"
                    >
                        {{ __('Ver incidencias') }}
                        <x-icon name="arrow-right" class="size-4" />
                    </a>
                </header>

                <div class="mt-4 grid grid-cols-2 gap-2 sm:mt-5 sm:gap-3 xl:grid-cols-4">
                    <div class="rounded-xl border border-amber-100 bg-amber-50/60 px-3 py-2.5 sm:px-4 sm:py-3">
                        <p class="text-[0.62rem] font-semibold uppercase tracking-wide text-amber-700 sm:text-[0.68rem]">{{ __('Retardos') }}</p>
                        <p class="mt-0.5 text-lg font-semibold text-slate-900 sm:mt-1 sm:text-2xl">{{ $incidentSummary['retardos'] }}</p>
                        <p class="text-[0.66rem] leading-tight text-amber-700/80 sm:text-xs">{{ $incidentSummary['retardoMinutesLabel'] }} {{ __('acumulados') }}</p>
                    </div>

                    <div class="rounded-xl border border-rose-100 bg-rose-50/60 px-3 py-2.5 sm:px-4 sm:py-3">
                        <p class="text-[0.62rem] font-semibold uppercase tracking-wide text-rose-700 sm:text-[0.68rem]">{{ __('Faltas') }}</p>
                        <p class="mt-0.5 text-lg font-semibold text-slate-900 sm:mt-1 sm:text-2xl">{{ $incidentSummary['faltas'] }}</p>
                        <p class="text-[0.66rem] leading-tight text-rose-700/80 sm:text-xs">{{ __('Sin justificar') }} {{ $incidentSummary['pendientes'] }}</p>
                    </div>

                    <div class="rounded-xl border border-sky-100 bg-sky-50/60 px-3 py-2.5 sm:px-4 sm:py-3">
                        <p class="text-[0.62rem] font-semibold uppercase tracking-wide text-sky-700 sm:text-[0.68rem]">{{ __('Permisos') }}</p>
                        <p class="mt-0.5 text-lg font-semibold text-slate-900 sm:mt-1 sm:text-2xl">{{ $incidentSummary['permisos'] }}</p>
                        <p class="line-clamp-2 text-[0.66rem] leading-tight text-sky-700/80 sm:text-xs">{{ __('Permisos, vacaciones e incapacidades') }}</p>
                    </div>

                    <div class="rounded-xl border border-violet-100 bg-violet-50/60 px-3 py-2.5 sm:px-4 sm:py-3">
                        <p class="text-[0.62rem] font-semibold uppercase tracking-wide text-violet-700 sm:text-[0.68rem]">{{ __('Pendientes') }}</p>
                        <p class="mt-0.5 text-lg font-semibold text-slate-900 sm:mt-1 sm:text-2xl">{{ $incidentSummary['pendientes'] }}</p>
                        <p class="text-[0.66rem] leading-tight text-violet-700/80 sm:text-xs">{{ __('Por justificar') }}</p>
                    </div>
                </div>

                <div class="mt-4 rounded-xl border border-slate-100 bg-slate-50 px-3 py-3 sm:mt-5 sm:px-4 sm:py-4">
                    <div class="flex flex-wrap items-center justify-between gap-1">
                        <p class="text-[0.8rem] font-semibold text-slate-900 sm:text-sm">{{ __('Asistencia de hoy') }}</p>
                        <p class="text-[0.68rem] text-slate-500 sm:text-xs">
                            {{ $attendanceToday['total'] }} {{ __('registros') }}
                        </p>
                    </div>

                    <div class="mt-2.5 grid grid-cols-3 gap-2 sm:mt-3 sm:gap-3">
                        <div class="rounded-lg bg-white px-1.5 py-1.5 ring-1 ring-slate-100 sm:flex sm:items-center sm:justify-between sm:px-3 sm:py-2">
                            <span class="inline-flex items-center gap-1 text-[0.62rem] font-medium text-slate-600 sm:gap-1.5 sm:text-xs">
                                <span class="hidden size-1.5 rounded-full bg-emerald-500 sm:inline-block sm:size-2"></span>
                                {{ __('Presentes') }}
                            </span>
                            <span class="block text-sm font-semibold text-slate-900 sm:inline">{{ $attendanceToday['present'] }}</span>
                        </div>

                        <div class="rounded-lg bg-white px-1.5 py-1.5 ring-1 ring-slate-100 sm:flex sm:items-center sm:justify-between sm:px-3 sm:py-2">
                            <span class="inline-flex items-center gap-1 text-[0.62rem] font-medium text-slate-600 sm:gap-1.5 sm:text-xs">
                                <span class="hidden size-1.5 rounded-full bg-amber-500 sm:inline-block sm:size-2"></span>
                                {{ __('Retardos') }}
                            </span>
                            <span class="block text-sm font-semibold text-slate-900 sm:inline">{{ $attendanceToday['late'] }}</span>
                        </div>

                        <div class="rounded-lg bg-white px-1.5 py-1.5 ring-1 ring-slate-100 sm:flex sm:items-center sm:justify-between sm:px-3 sm:py-2">
                            <span class="inline-flex items-center gap-1 text-[0.62rem] font-medium text-slate-600 sm:gap-1.5 sm:text-xs">
                                <span class="hidden size-1.5 rounded-full bg-rose-500 sm:inline-block sm:size-2"></span>
                                {{ __('Faltas') }}
                            </span>
                            <span class="block text-sm font-semibold text-slate-900 sm:inline">{{ $attendanceToday['absent'] }}</span>
                        </div>
                    </div>
                </div>
            </section>

            {{-- Próximos feriados --}}
            <section class="rounded-2xl border border-slate-200 bg-white p-3.5 shadow-sm sm:p-6">
                <header class="flex flex-wrap items-start justify-between gap-2">
                    <div class="flex items-center gap-2.5">
                        <span class="flex size-7 items-center justify-center rounded-xl bg-violet-50 text-violet-600 sm:size-9">
                            <x-icon name="calendar" class="size-3.5 sm:size-4" />
                        </span>
                        <h2 class="text-[0.8rem] font-semibold leading-tight text-slate-900 sm:text-sm">{{ __('Próximos feriados') }}</h2>
                    </div>

                    <a
                        href="{{ route('holidays.index') }}"
                        class="inline-flex shrink-0 items-center gap-1 text-[0.72rem] font-semibold text-indigo-600 transition hover:text-indigo-700 sm:text-sm"
                    >
                        {{ __('Calendario') }}
                    </a>
                </header>

                <ul class="mt-3 space-y-2 sm:mt-4 sm:space-y-3">
                    @forelse ($upcomingHolidays as $holiday)
                        <li class="flex items-center gap-2.5 rounded-xl border border-slate-100 bg-slate-50/70 px-2.5 py-2 sm:gap-3 sm:px-3 sm:py-2.5">
                            <span class="flex size-10 shrink-0 flex-col items-center justify-center rounded-lg bg-white ring-1 ring-slate-200 sm:size-12">
                                <span class="text-sm font-bold leading-none text-indigo-600 sm:text-base">{{ $holiday['day'] }}</span>
                                <span class="mt-0.5 text-[0.55rem] font-semibold uppercase tracking-wide text-slate-400 sm:text-[0.6rem]">
                                    {{ $holiday['month'] }}
                                </span>
                            </span>

                            <div class="min-w-0 flex-1">
                                <p class="truncate text-[0.8rem] font-medium text-slate-900 sm:text-sm">{{ $holiday['name'] }}</p>
                                <p class="truncate text-[0.68rem] text-slate-500 sm:text-xs">
                                    {{ $holiday['weekday'] }} · {{ $holiday['date_label'] }}
                                </p>
                            </div>

                            <span class="hidden shrink-0 rounded-full bg-indigo-50 px-2.5 py-1 text-[0.65rem] font-semibold text-indigo-700 sm:inline-flex">
                                {{ $holiday['when_label'] }}
                            </span>
                        </li>
                    @empty
                        <li class="flex flex-col items-center justify-center gap-2 rounded-xl border border-dashed border-slate-200 bg-slate-50 px-4 py-6 text-center sm:py-8">
                            <x-icon name="calendar" class="size-5 text-slate-300 sm:size-6" />
                            <p class="text-[0.8rem] font-medium text-slate-500 sm:text-sm">{{ __('Sin feriados próximos') }}</p>
                            <a href="{{ route('holidays.index') }}" class="text-[0.7rem] font-semibold text-indigo-600 hover:text-indigo-700 sm:text-xs">
                                {{ __('Cargar feriados federales') }}
                            </a>
                        </li>
                    @endforelse
                </ul>
            </section>
        </div>

        <div class="grid grid-cols-1 gap-4 sm:gap-6 lg:grid-cols-3">
            {{-- Usuarios recientes --}}
            <section class="rounded-2xl border border-slate-200 bg-white p-3.5 shadow-sm sm:p-6 lg:col-span-2">
                <header class="flex flex-wrap items-start justify-between gap-2">
                    <div class="flex items-center gap-2.5">
                        <span class="flex size-7 items-center justify-center rounded-xl bg-indigo-50 text-indigo-600 sm:size-9">
                            <x-icon name="users" class="size-3.5 sm:size-4" />
                        </span>
                        <div>
                            <h2 class="text-[0.8rem] font-semibold leading-tight text-slate-900 sm:text-sm">{{ __('Usuarios recientes') }}</h2>
                            <p class="hidden text-[0.7rem] text-slate-500 sm:block sm:text-xs">{{ __('Las últimas cuentas creadas en el sistema.') }}</p>
                        </div>
                    </div>

                    <a
                        href="{{ route('users.index') }}"
                        class="inline-flex shrink-0 items-center gap-1 text-[0.72rem] font-semibold text-indigo-600 transition hover:text-indigo-700 sm:text-sm"
                    >
                        {{ __('Ver todos') }}
                        <x-icon name="arrow-right" class="size-4" />
                    </a>
                </header>

                @if ($recentUsers === [])
                    <p class="mt-4 rounded-xl border border-dashed border-slate-200 bg-slate-50 px-4 py-6 text-center text-[0.8rem] text-slate-500 sm:mt-6 sm:py-8 sm:text-sm">
                        {{ __('Aún no hay usuarios registrados.') }}
                    </p>
                @else
                    <ul class="mt-2 divide-y divide-slate-100 sm:mt-4">
                        @foreach ($recentUsers as $recentUser)
                            <li class="flex items-center gap-2.5 py-2.5 sm:gap-3 sm:py-3">
                                @if ($recentUser['photo_url'])
                                    <img src="{{ $recentUser['photo_url'] }}" alt="{{ $recentUser['name'] }}" class="size-9 shrink-0 rounded-full object-cover sm:size-10">
                                @else
                                    <span class="flex size-9 shrink-0 items-center justify-center rounded-full bg-indigo-50 text-[0.8rem] font-semibold text-indigo-600 sm:size-10 sm:text-sm">
                                        {{ $recentUser['initials'] }}
                                    </span>
                                @endif

                                <div class="min-w-0 flex-1">
                                    <p class="truncate text-[0.82rem] font-medium text-slate-900 sm:text-sm">{{ $recentUser['name'] }}</p>
                                    <p class="truncate text-[0.7rem] text-slate-500 sm:text-xs">
                                        {{ $recentUser['position'] ?? __('Sin puesto') }}
                                        @if ($recentUser['role_name'])
                                            <span class="text-slate-300">·</span> {{ $recentUser['role_name'] }}
                                        @endif
                                    </p>
                                </div>

                                <span @class([
                                    'hidden shrink-0 rounded-full px-2.5 py-1 text-[0.65rem] font-semibold sm:inline-flex',
                                    'bg-emerald-50 text-emerald-700' => $recentUser['status'] === 'active',
                                    'bg-slate-100 text-slate-600' => $recentUser['status'] !== 'active',
                                ])>
                                    {{ $recentUser['status_label'] }}
                                </span>

                                <span class="hidden shrink-0 text-xs text-slate-400 md:block">
                                    {{ $recentUser['created_label'] }}
                                </span>

                                <a
                                    href="{{ $recentUser['show_url'] }}"
                                    class="inline-flex size-7 shrink-0 items-center justify-center rounded-lg text-slate-400 transition hover:bg-indigo-50 hover:text-indigo-600 sm:size-8"
                                    aria-label="{{ __('Ver ficha de :name', ['name' => $recentUser['name']]) }}"
                                >
                                    <x-icon name="arrow-right" class="size-4" />
                                </a>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>

            {{-- Accesos rápidos --}}
            <section class="rounded-2xl border border-slate-200 bg-white p-3.5 shadow-sm sm:p-6">
                <header class="flex items-center gap-2.5">
                    <span class="flex size-7 items-center justify-center rounded-xl bg-slate-100 text-slate-600 sm:size-9">
                        <x-icon name="home" class="size-3.5 sm:size-4" />
                    </span>
                    <h2 class="text-[0.8rem] font-semibold leading-tight text-slate-900 sm:text-sm">{{ __('Accesos rápidos') }}</h2>
                </header>

                <div class="mt-3 grid grid-cols-2 gap-2 sm:mt-4 sm:block sm:space-y-2">
                    @foreach ([
                        ['label' => 'Usuarios', 'description' => 'Altas y control del personal', 'url' => route('users.index'), 'icon' => 'users'],
                        ['label' => 'Incidencias', 'description' => 'Retardos, faltas y permisos', 'url' => route('incidents.index'), 'icon' => 'incidents'],
                        ['label' => 'Horarios', 'description' => 'Turnos y días laborables', 'url' => route('schedules.index'), 'icon' => 'clock'],
                        ['label' => 'Días festivos', 'description' => 'Calendario oficial', 'url' => route('holidays.index'), 'icon' => 'calendar'],
                        ['label' => 'Roles y permisos', 'description' => 'Accesos por módulo', 'url' => route('roles.index'), 'icon' => 'shield'],
                        ['label' => 'Mi perfil', 'description' => 'Tu cuenta y seguridad', 'url' => route('profile.show'), 'icon' => 'users'],
                    ] as $link)
                        <a
                            href="{{ $link['url'] }}"
                            class="group flex items-center gap-2 rounded-xl border border-slate-100 bg-slate-50/70 px-2.5 py-2 transition hover:border-indigo-200 hover:bg-indigo-50/60 sm:gap-3 sm:px-3 sm:py-2.5"
                        >
                            <span class="flex size-6 shrink-0 items-center justify-center rounded-lg bg-white text-indigo-600 ring-1 ring-slate-200 transition group-hover:ring-indigo-200 sm:size-9">
                                <x-icon :name="$link['icon']" class="size-3.5 sm:size-4" />
                            </span>

                            <span class="min-w-0 flex-1">
                                <span class="block text-[0.7rem] font-medium leading-tight text-slate-900 sm:truncate sm:text-sm">{{ __($link['label']) }}</span>
                                <span class="hidden truncate text-xs text-slate-500 sm:block">{{ __($link['description']) }}</span>
                            </span>

                            <x-icon name="arrow-right" class="hidden size-4 shrink-0 text-slate-300 transition group-hover:text-indigo-500 sm:block" />
                        </a>
                    @endforeach
                </div>
            </section>
        </div>
    </div>
</x-layouts.app>
