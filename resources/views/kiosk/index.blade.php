@php
    $props = $vueProps ?? [];
@endphp

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full bg-slate-950">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, viewport-fit=cover">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <meta name="robots" content="noindex, nofollow">
        <meta name="theme-color" content="#0f172a">

        <title>Registro de asistencia · {{ config('app.name', 'Laravel') }}</title>

        @fonts

        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="kiosk-body h-full font-sans text-white antialiased">
        <div class="kiosk-backdrop" aria-hidden="true">
            <span class="kiosk-backdrop__glow kiosk-backdrop__glow--top"></span>
            <span class="kiosk-backdrop__glow kiosk-backdrop__glow--bottom"></span>
        </div>

        <main class="relative flex min-h-dvh flex-col">
            <header class="flex items-center justify-between gap-4 px-5 pt-6 sm:px-8 lg:px-10">
                <div class="flex min-w-0 items-center gap-3">
                    <span class="flex size-11 shrink-0 items-center justify-center rounded-2xl bg-gradient-to-br from-indigo-400 via-indigo-500 to-violet-600 text-base font-bold text-white shadow-lg shadow-indigo-950/60 ring-1 ring-inset ring-white/25">
                        {{ mb_substr(config('app.name', 'A'), 0, 1) }}
                    </span>

                    <span class="min-w-0">
                        <span class="block truncate text-sm font-semibold tracking-tight text-white">
                            {{ config('app.name', 'Laravel') }}
                        </span>
                        <span class="block truncate text-[0.6rem] font-semibold tracking-[0.22em] text-indigo-300/80 uppercase">
                            Registro de asistencia
                        </span>
                    </span>
                </div>

                <span class="hidden shrink-0 items-center gap-2 rounded-full border border-white/10 bg-white/5 px-3 py-1.5 text-xs font-medium text-slate-300 sm:inline-flex">
                    <span class="size-1.5 rounded-full bg-emerald-400"></span>
                    {{ $props['todayLabel'] ?? now()->locale('es')->translatedFormat('l j \d\e F Y') }}
                </span>
            </header>

            <div class="flex flex-1 items-stretch px-4 py-5 sm:px-6 lg:px-8 lg:py-8">
                <div class="mx-auto flex w-full max-w-3xl">
                    <div
                        class="w-full"
                        data-vue-component="kiosk-clock"
                        data-props="{{ json_encode($props, JSON_UNESCAPED_UNICODE) }}"
                    >
                        <noscript>
                            <div class="kiosk-fallback">
                                <p class="kiosk-fallback__title">Necesitas activar JavaScript</p>
                                <p class="kiosk-fallback__hint">
                                    Este kiosco registra la asistencia desde el navegador. Activa JavaScript e inténtalo de nuevo.
                                </p>
                            </div>
                        </noscript>
                    </div>
                </div>
            </div>

            <footer class="px-5 pt-2 pb-24 text-center text-[0.65rem] font-medium tracking-[0.14em] text-slate-500 uppercase sm:px-8 lg:px-10">
                {{ $props['todayLabel'] ?? '' }}
            </footer>
        </main>

        <style>
            .kiosk-body {
                background-color: #060817;
            }

            .kiosk-backdrop {
                position: fixed;
                inset: 0;
                overflow: hidden;
                pointer-events: none;
            }

            .kiosk-backdrop__glow {
                position: absolute;
                border-radius: 999px;
                filter: blur(90px);
            }

            .kiosk-backdrop__glow--top {
                top: -18rem;
                left: -6rem;
                width: 34rem;
                height: 34rem;
                background: radial-gradient(circle, rgba(99, 102, 241, 0.5), transparent 68%);
            }

            .kiosk-backdrop__glow--bottom {
                right: -8rem;
                bottom: -20rem;
                width: 38rem;
                height: 38rem;
                background: radial-gradient(circle, rgba(139, 92, 246, 0.38), transparent 70%);
            }

            .kiosk-fallback {
                border: 1px solid rgba(255, 255, 255, 0.12);
                border-radius: 1.5rem;
                background-color: rgba(15, 23, 42, 0.7);
                padding: 2rem;
                text-align: center;
            }

            .kiosk-fallback__title {
                font-size: 1.1rem;
                font-weight: 700;
            }

            .kiosk-fallback__hint {
                margin-top: 0.5rem;
                font-size: 0.85rem;
                color: rgb(148 163 184);
            }
        </style>
    </body>
</html>
