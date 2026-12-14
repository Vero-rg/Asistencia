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
    <body class="kiosk-body h-full overflow-hidden font-sans text-white antialiased">
        <div class="kiosk-backdrop" aria-hidden="true">
            <span class="kiosk-backdrop__glow kiosk-backdrop__glow--top"></span>
            <span class="kiosk-backdrop__glow kiosk-backdrop__glow--bottom"></span>
        </div>

        {{-- Sin encabezado ni pie de página: el kiosco dedica toda la altura a las teclas. --}}
        <main class="relative mx-auto flex h-dvh max-h-dvh w-full max-w-3xl flex-col overflow-hidden px-3 py-3 sm:px-5 sm:py-4">
            <div
                class="flex min-h-0 w-full flex-1"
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
