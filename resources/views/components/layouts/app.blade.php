@props(['user' => null, 'title' => null])

@php
    $user ??= auth()->user();

    $navigation = [
        [
            'label' => null,
            'items' => [
                ['label' => 'Dashboard', 'route' => 'dashboard', 'match' => 'dashboard', 'icon' => 'home'],
            ],
        ],
        [
            'label' => 'Administración',
            'items' => [
                ['label' => 'Usuarios', 'route' => 'users.index', 'match' => 'users.*', 'icon' => 'users'],
                ['label' => 'Incidencias', 'route' => 'incidents.index', 'match' => 'incidents.*', 'icon' => 'incidents'],
                ['label' => 'Horarios de personal', 'route' => 'schedules.index', 'match' => 'schedules.*', 'icon' => 'clock'],
                ['label' => 'Días festivos', 'route' => 'holidays.index', 'match' => 'holidays.*', 'icon' => 'calendar'],
                ['label' => 'Roles y permisos', 'route' => 'roles.index', 'match' => 'roles.*', 'icon' => 'shield'],
            ],
        ],
    ];

    $allNavigationItems = collect($navigation)->flatMap(fn (array $group) => $group['items']);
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
    </head>
    <body class="h-full font-sans text-slate-900 antialiased">
        <div class="flex min-h-screen">
            {{-- Sidebar --}}
            <aside class="hidden w-64 shrink-0 flex-col border-r border-slate-200 bg-slate-950 lg:flex">
                <div class="flex h-16 items-center gap-2.5 px-6">
                    <span class="flex size-9 items-center justify-center rounded-lg bg-indigo-500 text-sm font-bold text-white">
                        {{ mb_substr(config('app.name', 'A'), 0, 1) }}
                    </span>
                    <span class="text-base font-semibold tracking-tight text-white">
                        {{ config('app.name', 'Laravel') }}
                    </span>
                </div>

                <nav class="flex-1 space-y-6 overflow-y-auto px-3 py-4">
                    @foreach ($navigation as $group)
                        <div>
                            @if ($group['label'])
                                <p class="px-3 pb-2 text-[0.65rem] font-semibold uppercase tracking-widest text-slate-500">
                                    {{ __($group['label']) }}
                                </p>
                            @endif

                            <div class="space-y-1">
                                @foreach ($group['items'] as $item)
                                    @php($active = request()->routeIs($item['match']))
                                    <a
                                        href="{{ route($item['route']) }}"
                                        @class([
                                            'flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium transition',
                                            'bg-indigo-500/15 text-white' => $active,
                                            'text-slate-400 hover:bg-white/5 hover:text-white' => ! $active,
                                        ])
                                    >
                                        <x-icon :name="$item['icon']" class="size-5" />
                                        {{ __($item['label']) }}
                                    </a>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                </nav>

                <div class="border-t border-white/10 p-4">
                    <div class="rounded-lg bg-white/5 p-3">
                        <p class="truncate text-sm font-medium text-white">{{ $user?->name }}</p>
                        <p class="mt-0.5 truncate text-xs text-slate-400">{{ $user?->email }}</p>
                    </div>
                </div>
            </aside>

            {{-- Main --}}
            <div class="flex min-w-0 flex-1 flex-col">
                <header class="flex h-16 items-center justify-between gap-4 border-b border-slate-200 bg-white px-4 sm:px-6 lg:px-8">
                    <div class="flex items-center gap-3">
                        <a href="{{ route('dashboard') }}" class="text-sm font-semibold text-slate-900 lg:hidden">
                            {{ config('app.name', 'Laravel') }}
                        </a>
                        <div class="hidden lg:block">
                            <p class="text-sm font-medium text-slate-500">{{ __('Panel administrativo') }}</p>
                        </div>
                    </div>

                    <div class="flex items-center gap-4">
                        <div class="hidden text-right sm:block">
                            <p class="text-sm font-medium text-slate-900">{{ $user?->name }}</p>
                            <p class="text-xs text-slate-500">{{ $user?->email }}</p>
                        </div>

                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button
                                type="submit"
                                class="inline-flex items-center gap-2 rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-sm font-medium text-slate-700 shadow-sm transition hover:bg-slate-50 focus:outline-none focus:ring-4 focus:ring-indigo-500/15"
                            >
                                <x-icon name="logout" class="size-4" />
                                {{ __('Cerrar sesión') }}
                            </button>
                        </form>
                    </div>
                </header>

                {{-- Mobile navigation --}}
                <nav class="flex gap-1 overflow-x-auto border-b border-slate-200 bg-white px-4 py-2 lg:hidden">
                    @foreach ($allNavigationItems as $item)
                        <a
                            href="{{ route($item['route']) }}"
                            @class([
                                'flex shrink-0 items-center gap-2 rounded-lg px-3 py-1.5 text-sm font-medium transition',
                                'bg-indigo-600 text-white' => request()->routeIs($item['match']),
                                'text-slate-600 hover:bg-slate-100' => ! request()->routeIs($item['match']),
                            ])
                        >
                            <x-icon :name="$item['icon']" class="size-4" />
                            {{ __($item['label']) }}
                        </a>
                    @endforeach
                </nav>

                <main class="flex-1 px-4 py-8 sm:px-6 lg:px-8">
                    {{ $slot }}
                </main>
            </div>
        </div>
    </body>
</html>
