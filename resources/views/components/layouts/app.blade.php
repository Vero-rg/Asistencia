@props(['user' => null, 'title' => null])

@php
    $user ??= auth()->user();

    $navigation = [
        [
            'label' => null,
            'items' => [
                ['label' => 'Panel', 'route' => 'dashboard', 'match' => 'dashboard', 'icon' => 'grid'],
            ],
        ],
        [
            'label' => 'Administración',
            'items' => [
                ['label' => 'Usuarios', 'route' => 'users.index', 'match' => 'users.*', 'icon' => 'users'],
                ['label' => 'Incidencias', 'route' => 'incidents.index', 'match' => 'incidents.*', 'icon' => 'incidents'],
                ['label' => 'Horarios de personal', 'route' => 'schedules.index', 'match' => 'schedules.*', 'icon' => 'calendar-clock'],
                ['label' => 'Días festivos', 'route' => 'holidays.index', 'match' => 'holidays.*', 'icon' => 'flag'],
                ['label' => 'Roles y permisos', 'route' => 'roles.index', 'match' => 'roles.*', 'icon' => 'shield'],
            ],
        ],
    ];

    $allNavigationItems = collect($navigation)->flatMap(fn (array $group) => $group['items']);

    $currentItem = $allNavigationItems->first(fn (array $item) => request()->routeIs($item['match']));
    $sectionLabel = $currentItem['label'] ?? 'Panel';
    $pageLabel = filled($title) && $title !== $sectionLabel ? $title : null;

    $breadcrumbs = collect([
        $sectionLabel !== 'Panel' ? $sectionLabel : null,
        $pageLabel,
    ])->filter()->values();

    $roleLabel = $user?->role?->name ?? 'Sin rol asignado';
    $todayLabel = now()->locale('es')->translatedFormat('l j \d\e F');
@endphp

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full bg-slate-100">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ $title ?? 'Panel administrativo' }} · {{ config('app.name', 'Laravel') }}</title>

        @fonts

        @vite(['resources/css/app.css', 'resources/js/app.js'])

        @stack('styles')
    </head>
    <body class="h-full font-sans text-slate-900 antialiased">
        <div class="flex min-h-screen">
            {{-- Sidebar --}}
            <aside class="sticky top-0 hidden h-dvh w-[17.5rem] shrink-0 overflow-hidden border-r border-white/5 bg-slate-950 lg:flex lg:flex-col">
                <div class="pointer-events-none absolute inset-x-0 -top-24 h-72 bg-gradient-to-b from-indigo-500/25 via-indigo-500/5 to-transparent blur-2xl"></div>
                <div class="pointer-events-none absolute -bottom-32 -left-20 size-56 rounded-full bg-violet-600/20 blur-3xl"></div>

                <a href="{{ route('dashboard') }}" class="relative flex shrink-0 items-center gap-3 px-5 pt-6 pb-6">
                    <span class="flex size-10 shrink-0 items-center justify-center rounded-2xl bg-gradient-to-br from-indigo-400 via-indigo-500 to-violet-600 text-base font-bold text-white shadow-lg shadow-indigo-950/60 ring-1 ring-inset ring-white/25">
                        {{ mb_substr(config('app.name', 'A'), 0, 1) }}
                    </span>
                    <span class="min-w-0">
                        <span class="block truncate text-[0.95rem] font-semibold tracking-tight text-white">
                            {{ config('app.name', 'Laravel') }}
                        </span>
                        <span class="block truncate text-[0.6rem] font-semibold tracking-[0.2em] text-indigo-300/70 uppercase">
                            {{ __('Control de personal') }}
                        </span>
                    </span>
                </a>

                <div class="relative min-h-0 flex-1 overflow-y-auto px-3 pb-4">
                    <x-sidebar-nav :navigation="$navigation" />
                </div>

                <div class="relative shrink-0 border-t border-white/5 p-3">
                    <x-account-card :user="$user" :role="$roleLabel" />
                </div>
            </aside>

            {{-- Main --}}
            <div class="flex min-w-0 flex-1 flex-col">
                <header class="sticky top-0 z-30 border-b border-slate-200/70 bg-white/80 backdrop-blur-xl">
                    <div class="flex h-16 items-center gap-2 px-4 sm:gap-3 sm:px-6 lg:px-8">
                        <button
                            type="button"
                            id="app-drawer-open"
                            aria-controls="app-drawer"
                            aria-expanded="false"
                            class="-ml-1 flex size-10 shrink-0 items-center justify-center rounded-xl text-slate-600 transition hover:bg-slate-100 hover:text-slate-900 lg:hidden"
                        >
                            <x-icon name="menu" class="size-5" />
                            <span class="sr-only">{{ __('Abrir menú') }}</span>
                        </button>

                        <nav aria-label="{{ __('Ruta actual') }}" class="flex min-w-0 items-center gap-2 text-sm">
                            <a
                                href="{{ route('dashboard') }}"
                                @class([
                                    'items-center gap-1.5 font-medium transition',
                                    'hidden text-slate-400 hover:text-indigo-600 sm:flex' => $breadcrumbs->isNotEmpty(),
                                    'flex text-slate-900' => $breadcrumbs->isEmpty(),
                                ])
                            >
                                <x-icon name="grid" class="size-4" />
                                {{ __('Panel') }}
                            </a>

                            @if ($breadcrumbs->isNotEmpty())
                                <x-icon name="chevron-right" class="hidden size-3.5 shrink-0 text-slate-300 sm:block" />

                                <span class="flex min-w-0 items-center gap-2">
                                    @if ($currentItem)
                                        <span class="flex size-7 shrink-0 items-center justify-center rounded-lg bg-indigo-50 text-indigo-600">
                                            <x-icon :name="$currentItem['icon']" class="size-4" />
                                        </span>
                                    @endif

                                    @foreach ($breadcrumbs as $crumb)
                                        @if (! $loop->first)
                                            <x-icon name="chevron-right" class="size-3.5 shrink-0 text-slate-300" />
                                        @endif

                                        <span @class([
                                            'truncate',
                                            'font-semibold text-slate-900' => $loop->first,
                                            'text-slate-500' => ! $loop->first,
                                        ])>{{ __($crumb) }}</span>
                                    @endforeach
                                </span>
                            @endif
                        </nav>

                        <div class="ml-auto flex shrink-0 items-center gap-1 sm:gap-2">
                            <div
                                data-vue-component="attendance-clock"
                                data-props="{{ json_encode([
                                    'stateUrl' => route('attendance.clock.show'),
                                    'storeUrl' => route('attendance.clock.store'),
                                ], JSON_UNESCAPED_UNICODE) }}"
                            ></div>

                            <span class="hidden items-center gap-1.5 rounded-full border border-slate-200 bg-white/70 px-3 py-1.5 text-xs font-medium text-slate-500 xl:inline-flex">
                                <span class="size-1.5 rounded-full bg-emerald-500"></span>
                                {{ $todayLabel }}
                            </span>

                            <a
                                href="{{ route('incidents.index') }}"
                                title="{{ __('Ir a incidencias') }}"
                                class="hidden size-9 items-center justify-center rounded-full text-slate-500 transition hover:bg-slate-100 hover:text-indigo-600 sm:flex"
                            >
                                <x-icon name="bell" class="size-5" />
                                <span class="sr-only">{{ __('Incidencias') }}</span>
                            </a>
                        </div>
                    </div>
                </header>

                <main class="relative flex-1 px-4 py-6 sm:px-6 lg:px-8 lg:py-8">
                    <div class="pointer-events-none absolute inset-x-0 top-0 h-40 bg-gradient-to-b from-indigo-50/70 to-transparent"></div>

                    <div class="relative">
                        {{ $slot }}
                    </div>
                </main>
            </div>
        </div>

        {{-- Mobile drawer --}}
        <div
            id="app-drawer"
            class="fixed inset-0 z-50 hidden lg:hidden"
            role="dialog"
            aria-modal="true"
            aria-label="{{ __('Menú de navegación') }}"
        >
            <div
                data-drawer-overlay
                class="absolute inset-0 bg-slate-950/60 opacity-0 backdrop-blur-sm transition-opacity duration-200"
            ></div>

            <div
                data-drawer-panel
                class="relative flex h-full w-[17.5rem] max-w-[85%] -translate-x-full flex-col bg-slate-950 shadow-2xl transition-transform duration-300 ease-out"
            >
                <div class="flex items-center justify-between gap-3 px-5 pt-5 pb-6">
                    <a href="{{ route('dashboard') }}" class="flex min-w-0 items-center gap-3">
                        <span class="flex size-10 shrink-0 items-center justify-center rounded-2xl bg-gradient-to-br from-indigo-400 via-indigo-500 to-violet-600 text-base font-bold text-white ring-1 ring-inset ring-white/25">
                            {{ mb_substr(config('app.name', 'A'), 0, 1) }}
                        </span>
                        <span class="min-w-0">
                            <span class="block truncate text-[0.95rem] font-semibold text-white">{{ config('app.name', 'Laravel') }}</span>
                            <span class="block truncate text-[0.6rem] font-semibold tracking-[0.2em] text-indigo-300/70 uppercase">{{ __('Control de personal') }}</span>
                        </span>
                    </a>

                    <button
                        type="button"
                        data-drawer-close
                        class="flex size-9 shrink-0 items-center justify-center rounded-xl text-slate-400 transition hover:bg-white/10 hover:text-white"
                    >
                        <x-icon name="x" class="size-5" />
                        <span class="sr-only">{{ __('Cerrar menú') }}</span>
                    </button>
                </div>

                <div class="flex-1 overflow-y-auto px-3 pb-4">
                    <x-sidebar-nav :navigation="$navigation" />
                </div>

                <div class="border-t border-white/5 p-3">
                    <x-account-card />
                </div>
            </div>
        </div>

        <script>
            (() => {
                const drawer = document.getElementById('app-drawer');
                const trigger = document.getElementById('app-drawer-open');

                if (!drawer || !trigger) {
                    return;
                }

                const panel = drawer.querySelector('[data-drawer-panel]');
                const overlay = drawer.querySelector('[data-drawer-overlay]');

                const setOpen = (open) => {
                    drawer.classList.toggle('hidden', !open);
                    trigger.setAttribute('aria-expanded', open ? 'true' : 'false');
                    document.documentElement.classList.toggle('overflow-hidden', open);

                    requestAnimationFrame(() => {
                        panel.classList.toggle('-translate-x-full', !open);
                        overlay.classList.toggle('opacity-0', !open);
                    });
                };

                trigger.addEventListener('click', () => setOpen(true));

                drawer.querySelectorAll('[data-drawer-close], a').forEach((element) => {
                    element.addEventListener('click', () => setOpen(false));
                });

                document.addEventListener('keydown', (event) => {
                    if (event.key === 'Escape' && !drawer.classList.contains('hidden')) {
                        setOpen(false);
                    }
                });
            })();
        </script>

        @stack('scripts')
    </body>
</html>
