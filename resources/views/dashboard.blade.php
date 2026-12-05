<x-layouts.app :title="__('Panel')">
    <div class="mx-auto w-full max-w-7xl space-y-6">
        {{-- Bienvenida --}}
        <section class="relative overflow-hidden rounded-3xl bg-gradient-to-br from-slate-950 via-indigo-950 to-indigo-700 p-6 text-indigo-50 shadow-xl sm:p-8">
            <div class="pointer-events-none absolute -top-24 -right-16 size-64 rounded-full bg-indigo-500/25 blur-3xl"></div>
            <div class="pointer-events-none absolute -bottom-24 left-1/3 size-56 rounded-full bg-violet-500/20 blur-3xl"></div>

            <div class="relative flex flex-col gap-6 lg:flex-row lg:items-center lg:justify-between">
                <div class="min-w-0">
                    <p class="text-[0.65rem] font-semibold uppercase tracking-[0.2em] text-indigo-300">
                        {{ $todayLabel }}
                    </p>

                    <h1 class="mt-2 text-2xl font-semibold tracking-tight text-white sm:text-3xl">
                        {{ __('Hola, :name', ['name' => $user->name]) }}
                    </h1>

                    <p class="mt-1 max-w-xl text-sm text-indigo-200">
                        {{ __('Este es el resumen de tu equipo y de la operación de asistencia.') }}
                    </p>

                    <div class="mt-4 flex flex-wrap gap-2">
                        <span class="inline-flex items-center gap-1.5 rounded-full bg-white/10 px-3 py-1 text-xs font-medium text-indigo-100 ring-1 ring-white/10">
                            <x-icon name="clock" class="size-3.5" />
                            {{ $period['label'] }}
                        </span>

                        <span class="inline-flex items-center gap-1.5 rounded-full bg-white/10 px-3 py-1 text-xs font-medium text-indigo-100 ring-1 ring-white/10">
                            <x-icon name="calendar" class="size-3.5" />
                            {{ __('Nómina :frequency', ['frequency' => mb_strtolower($period['frequency'])]) }}
                        </span>

                        @if ($lastLoginLabel)
                            <span class="inline-flex items-center gap-1.5 rounded-full bg-white/10 px-3 py-1 text-xs font-medium text-indigo-100 ring-1 ring-white/10">
                                <x-icon name="log-in" class="size-3.5" />
                                {{ __('Último acceso') }} {{ $lastLoginLabel }}
                            </span>
                        @endif
                    </div>
                </div>

                <div class="flex shrink-0 gap-3">
                    <div class="rounded-2xl bg-white/10 px-5 py-4 ring-1 ring-white/10">
                        <p class="text-[0.6rem] font-semibold uppercase tracking-widest text-indigo-200">
                            {{ __('Incidencias del periodo') }}
                        </p>
                        <p class="mt-1 text-3xl font-bold leading-none text-white">{{ $incidentSummary['total'] }}</p>
                        <p class="mt-1 text-xs text-indigo-200">
                            {{ $incidentSummary['pendientes'] }} {{ __('pendientes de justificar') }}
                        </p>
                    </div>

                    <div class="hidden rounded-2xl bg-white/10 px-5 py-4 ring-1 ring-white/10 sm:block">
                        <p class="text-[0.6rem] font-semibold uppercase tracking-widest text-indigo-200">
                            {{ __('Equipo activo') }}
                        </p>
                        <p class="mt-1 text-3xl font-bold leading-none text-white">{{ $stats['activeUsers'] }}</p>
                        <p class="mt-1 text-xs text-indigo-200">
                            {{ __('de :total registrados', ['total' => $stats['users']]) }}
                        </p>
                    </div>
                </div>
            </div>
        </section>

        {{-- Indicadores --}}
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <div class="flex items-start justify-between gap-3">
                    <span class="flex size-11 items-center justify-center rounded-xl bg-indigo-50 text-indigo-600">
                        <x-icon name="users" class="size-5" />
                    </span>
                    <span class="inline-flex items-center gap-1 rounded-full bg-emerald-50 px-2 py-1 text-[0.65rem] font-semibold text-emerald-700">
                        <span class="size-1.5 rounded-full bg-emerald-500"></span>
                        {{ $stats['activeUsers'] }} {{ __('activos') }}
                    </span>
                </div>
                <p class="mt-4 text-3xl font-semibold tracking-tight text-slate-900">{{ $stats['users'] }}</p>
                <p class="mt-1 text-sm font-medium text-slate-600">{{ __('Usuarios registrados') }}</p>
                <p class="mt-1 text-xs text-slate-400">
                    {{ __(':count con acceso al sistema', ['count' => $stats['withAccess']]) }}
                </p>
            </div>

            <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <div class="flex items-start justify-between gap-3">
                    <span class="flex size-11 items-center justify-center rounded-xl bg-emerald-50 text-emerald-600">
                        <x-icon name="check-circle" class="size-5" />
                    </span>
                    <span class="inline-flex items-center gap-1 rounded-full bg-slate-100 px-2 py-1 text-[0.65rem] font-semibold text-slate-600">
                        {{ __('Hoy') }}
                    </span>
                </div>
                <p class="mt-4 text-3xl font-semibold tracking-tight text-slate-900">{{ $attendanceToday['total'] }}</p>
                <p class="mt-1 text-sm font-medium text-slate-600">{{ __('Registros de asistencia') }}</p>
                <p class="mt-1 text-xs text-slate-400">
                    {{ $attendanceToday['present'] }} {{ __('presentes') }} ·
                    {{ $attendanceToday['late'] }} {{ __('retardos') }}
                </p>
            </div>

            <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <div class="flex items-start justify-between gap-3">
                    <span class="flex size-11 items-center justify-center rounded-xl bg-amber-50 text-amber-600">
                        <x-icon name="incidents" class="size-5" />
                    </span>
                    <span class="inline-flex items-center gap-1 rounded-full bg-amber-50 px-2 py-1 text-[0.65rem] font-semibold text-amber-700">
                        {{ $incidentSummary['pendientes'] }} {{ __('pendientes') }}
                    </span>
                </div>
                <p class="mt-4 text-3xl font-semibold tracking-tight text-slate-900">{{ $incidentSummary['total'] }}</p>
                <p class="mt-1 text-sm font-medium text-slate-600">{{ __('Incidencias del periodo') }}</p>
                <p class="mt-1 text-xs text-slate-400">
                    {{ $incidentSummary['retardos'] }} {{ __('retardos') }} ·
                    {{ $incidentSummary['faltas'] }} {{ __('faltas') }}
                </p>
            </div>

            <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <div class="flex items-start justify-between gap-3">
                    <span class="flex size-11 items-center justify-center rounded-xl bg-violet-50 text-violet-600">
                        <x-icon name="calendar" class="size-5" />
                    </span>
                    @if ($upcomingHolidays !== [])
                        <span class="inline-flex items-center gap-1 rounded-full bg-violet-50 px-2 py-1 text-[0.65rem] font-semibold text-violet-700">
                            {{ $upcomingHolidays[0]['when_label'] }}
                        </span>
                    @endif
                </div>
                <p class="mt-4 text-3xl font-semibold tracking-tight text-slate-900">
                    {{ $upcomingHolidays[0]['day'] ?? '—' }}
                    @if ($upcomingHolidays !== [])
                        <span class="text-base font-medium uppercase text-slate-400">{{ $upcomingHolidays[0]['month'] }}</span>
                    @endif
                </p>
                <p class="mt-1 text-sm font-medium text-slate-600">{{ __('Próximo feriado') }}</p>
                <p class="mt-1 text-xs text-slate-400">
                    {{ $upcomingHolidays[0]['name'] ?? __('Sin feriados próximos') }}
                </p>
            </div>
        </div>

        <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
            {{-- Resumen del periodo --}}
            <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm lg:col-span-2">
                <header class="flex flex-wrap items-start justify-between gap-3">
                    <div class="flex items-center gap-2.5">
                        <span class="flex size-9 items-center justify-center rounded-xl bg-indigo-50 text-indigo-600">
                            <x-icon name="incidents" class="size-4" />
                        </span>
                        <div>
                            <h2 class="text-sm font-semibold text-slate-900">{{ __('Resumen del periodo') }}</h2>
                            <p class="text-xs text-slate-500">{{ $period['label'] }}</p>
                        </div>
                    </div>

                    <a
                        href="{{ route('incidents.index') }}"
                        class="inline-flex items-center gap-1 text-sm font-semibold text-indigo-600 transition hover:text-indigo-700"
                    >
                        {{ __('Ver incidencias') }}
                        <x-icon name="arrow-right" class="size-4" />
                    </a>
                </header>

                <div class="mt-5 grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4">
                    <div class="rounded-xl border border-amber-100 bg-amber-50/60 px-4 py-3">
                        <p class="text-[0.68rem] font-semibold uppercase tracking-wide text-amber-700">{{ __('Retardos') }}</p>
                        <p class="mt-1 text-2xl font-semibold text-slate-900">{{ $incidentSummary['retardos'] }}</p>
                        <p class="text-xs text-amber-700/80">{{ $incidentSummary['retardoMinutesLabel'] }} {{ __('acumulados') }}</p>
                    </div>

                    <div class="rounded-xl border border-rose-100 bg-rose-50/60 px-4 py-3">
                        <p class="text-[0.68rem] font-semibold uppercase tracking-wide text-rose-700">{{ __('Faltas') }}</p>
                        <p class="mt-1 text-2xl font-semibold text-slate-900">{{ $incidentSummary['faltas'] }}</p>
                        <p class="text-xs text-rose-700/80">{{ __('Sin justificar') }} {{ $incidentSummary['pendientes'] }}</p>
                    </div>

                    <div class="rounded-xl border border-sky-100 bg-sky-50/60 px-4 py-3">
                        <p class="text-[0.68rem] font-semibold uppercase tracking-wide text-sky-700">{{ __('Permisos') }}</p>
                        <p class="mt-1 text-2xl font-semibold text-slate-900">{{ $incidentSummary['permisos'] }}</p>
                        <p class="text-xs text-sky-700/80">{{ __('Permisos, vacaciones e incapacidad') }}</p>
                    </div>

                    <div class="rounded-xl border border-violet-100 bg-violet-50/60 px-4 py-3">
                        <p class="text-[0.68rem] font-semibold uppercase tracking-wide text-violet-700">{{ __('Pendientes') }}</p>
                        <p class="mt-1 text-2xl font-semibold text-slate-900">{{ $incidentSummary['pendientes'] }}</p>
                        <p class="text-xs text-violet-700/80">{{ __('Por justificar') }}</p>
                    </div>
                </div>

                <div class="mt-5 rounded-xl border border-slate-100 bg-slate-50 px-4 py-4">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <p class="text-sm font-semibold text-slate-900">{{ __('Asistencia de hoy') }}</p>
                        <p class="text-xs text-slate-500">
                            {{ $attendanceToday['total'] }} {{ __('registros capturados') }}
                        </p>
                    </div>

                    <div class="mt-3 grid grid-cols-1 gap-3 sm:grid-cols-3">
                        <div class="flex items-center justify-between rounded-lg bg-white px-3 py-2 ring-1 ring-slate-100">
                            <span class="inline-flex items-center gap-1.5 text-xs font-medium text-slate-600">
                                <span class="size-2 rounded-full bg-emerald-500"></span>
                                {{ __('Presentes') }}
                            </span>
                            <span class="text-sm font-semibold text-slate-900">{{ $attendanceToday['present'] }}</span>
                        </div>

                        <div class="flex items-center justify-between rounded-lg bg-white px-3 py-2 ring-1 ring-slate-100">
                            <span class="inline-flex items-center gap-1.5 text-xs font-medium text-slate-600">
                                <span class="size-2 rounded-full bg-amber-500"></span>
                                {{ __('Retardos') }}
                            </span>
                            <span class="text-sm font-semibold text-slate-900">{{ $attendanceToday['late'] }}</span>
                        </div>

                        <div class="flex items-center justify-between rounded-lg bg-white px-3 py-2 ring-1 ring-slate-100">
                            <span class="inline-flex items-center gap-1.5 text-xs font-medium text-slate-600">
                                <span class="size-2 rounded-full bg-rose-500"></span>
                                {{ __('Faltas') }}
                            </span>
                            <span class="text-sm font-semibold text-slate-900">{{ $attendanceToday['absent'] }}</span>
                        </div>
                    </div>
                </div>
            </section>

            {{-- Próximos feriados --}}
            <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                <header class="flex flex-wrap items-start justify-between gap-3">
                    <div class="flex items-center gap-2.5">
                        <span class="flex size-9 items-center justify-center rounded-xl bg-violet-50 text-violet-600">
                            <x-icon name="calendar" class="size-4" />
                        </span>
                        <h2 class="text-sm font-semibold text-slate-900">{{ __('Próximos feriados') }}</h2>
                    </div>

                    <a
                        href="{{ route('holidays.index') }}"
                        class="inline-flex items-center gap-1 text-sm font-semibold text-indigo-600 transition hover:text-indigo-700"
                    >
                        {{ __('Calendario') }}
                    </a>
                </header>

                <ul class="mt-4 space-y-3">
                    @forelse ($upcomingHolidays as $holiday)
                        <li class="flex items-center gap-3 rounded-xl border border-slate-100 bg-slate-50/70 px-3 py-2.5">
                            <span class="flex size-12 shrink-0 flex-col items-center justify-center rounded-lg bg-white ring-1 ring-slate-200">
                                <span class="text-base font-bold leading-none text-indigo-600">{{ $holiday['day'] }}</span>
                                <span class="mt-0.5 text-[0.6rem] font-semibold uppercase tracking-wide text-slate-400">
                                    {{ $holiday['month'] }}
                                </span>
                            </span>

                            <div class="min-w-0 flex-1">
                                <p class="truncate text-sm font-medium text-slate-900">{{ $holiday['name'] }}</p>
                                <p class="text-xs text-slate-500">{{ $holiday['weekday'] }} · {{ $holiday['date_label'] }}</p>
                            </div>

                            <span class="shrink-0 rounded-full bg-indigo-50 px-2.5 py-1 text-[0.65rem] font-semibold text-indigo-700">
                                {{ $holiday['when_label'] }}
                            </span>
                        </li>
                    @empty
                        <li class="flex flex-col items-center justify-center gap-2 rounded-xl border border-dashed border-slate-200 bg-slate-50 px-4 py-8 text-center">
                            <x-icon name="calendar" class="size-6 text-slate-300" />
                            <p class="text-sm font-medium text-slate-500">{{ __('Sin feriados próximos') }}</p>
                            <a href="{{ route('holidays.index') }}" class="text-xs font-semibold text-indigo-600 hover:text-indigo-700">
                                {{ __('Cargar feriados federales') }}
                            </a>
                        </li>
                    @endforelse
                </ul>
            </section>
        </div>

        <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
            {{-- Usuarios recientes --}}
            <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm lg:col-span-2">
                <header class="flex flex-wrap items-start justify-between gap-3">
                    <div class="flex items-center gap-2.5">
                        <span class="flex size-9 items-center justify-center rounded-xl bg-indigo-50 text-indigo-600">
                            <x-icon name="users" class="size-4" />
                        </span>
                        <div>
                            <h2 class="text-sm font-semibold text-slate-900">{{ __('Usuarios recientes') }}</h2>
                            <p class="text-xs text-slate-500">{{ __('Las últimas cuentas creadas en el sistema.') }}</p>
                        </div>
                    </div>

                    <a
                        href="{{ route('users.index') }}"
                        class="inline-flex items-center gap-1 text-sm font-semibold text-indigo-600 transition hover:text-indigo-700"
                    >
                        {{ __('Ver todos') }}
                        <x-icon name="arrow-right" class="size-4" />
                    </a>
                </header>

                @if ($recentUsers === [])
                    <p class="mt-6 rounded-xl border border-dashed border-slate-200 bg-slate-50 px-4 py-8 text-center text-sm text-slate-500">
                        {{ __('Aún no hay usuarios registrados.') }}
                    </p>
                @else
                    <ul class="mt-4 divide-y divide-slate-100">
                        @foreach ($recentUsers as $recentUser)
                            <li class="flex items-center gap-3 py-3">
                                @if ($recentUser['photo_url'])
                                    <img src="{{ $recentUser['photo_url'] }}" alt="{{ $recentUser['name'] }}" class="size-10 shrink-0 rounded-full object-cover">
                                @else
                                    <span class="flex size-10 shrink-0 items-center justify-center rounded-full bg-indigo-50 text-sm font-semibold text-indigo-600">
                                        {{ $recentUser['initials'] }}
                                    </span>
                                @endif

                                <div class="min-w-0 flex-1">
                                    <p class="truncate text-sm font-medium text-slate-900">{{ $recentUser['name'] }}</p>
                                    <p class="truncate text-xs text-slate-500">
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
                                    class="inline-flex size-8 shrink-0 items-center justify-center rounded-lg text-slate-400 transition hover:bg-indigo-50 hover:text-indigo-600"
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
            <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                <header class="flex items-center gap-2.5">
                    <span class="flex size-9 items-center justify-center rounded-xl bg-slate-100 text-slate-600">
                        <x-icon name="home" class="size-4" />
                    </span>
                    <h2 class="text-sm font-semibold text-slate-900">{{ __('Accesos rápidos') }}</h2>
                </header>

                <div class="mt-4 space-y-2">
                    @foreach ([
                        ['label' => 'Usuarios', 'description' => 'Altas y control del personal', 'url' => route('users.index'), 'icon' => 'users'],
                        ['label' => 'Incidencias', 'description' => 'Retardos, faltas y permisos', 'url' => route('incidents.index'), 'icon' => 'incidents'],
                        ['label' => 'Horarios de personal', 'description' => 'Turnos y días laborables', 'url' => route('schedules.index'), 'icon' => 'clock'],
                        ['label' => 'Días festivos', 'description' => 'Calendario oficial', 'url' => route('holidays.index'), 'icon' => 'calendar'],
                        ['label' => 'Roles y permisos', 'description' => 'Accesos por módulo', 'url' => route('roles.index'), 'icon' => 'shield'],
                        ['label' => 'Mi perfil', 'description' => 'Tu cuenta y seguridad', 'url' => route('profile.show'), 'icon' => 'users'],
                    ] as $link)
                        <a
                            href="{{ $link['url'] }}"
                            class="group flex items-center gap-3 rounded-xl border border-slate-100 bg-slate-50/70 px-3 py-2.5 transition hover:border-indigo-200 hover:bg-indigo-50/60"
                        >
                            <span class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-white text-indigo-600 ring-1 ring-slate-200 transition group-hover:ring-indigo-200">
                                <x-icon :name="$link['icon']" class="size-4" />
                            </span>

                            <span class="min-w-0 flex-1">
                                <span class="block truncate text-sm font-medium text-slate-900">{{ __($link['label']) }}</span>
                                <span class="block truncate text-xs text-slate-500">{{ __($link['description']) }}</span>
                            </span>

                            <x-icon name="arrow-right" class="size-4 shrink-0 text-slate-300 transition group-hover:text-indigo-500" />
                        </a>
                    @endforeach
                </div>
            </section>
        </div>
    </div>
</x-layouts.app>
