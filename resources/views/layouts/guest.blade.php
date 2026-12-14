<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <meta name="theme-color" content="#0b0f17" media="(prefers-color-scheme: dark)">
        <meta name="theme-color" content="#eef3fd" media="(prefers-color-scheme: light)">

        <title>{{ config('app.name', 'Asistencia') }}</title>

        <x-theme-script />

        @fonts

        @vite(['resources/css/app.css', 'resources/js/app.js'])

        @livewireStyles
    </head>
    <body class="auth-body font-sans antialiased">
        <div class="auth-body__glow auth-body__glow--a" aria-hidden="true"></div>
        <div class="auth-body__glow auth-body__glow--b" aria-hidden="true"></div>
        <div class="auth-body__glow auth-body__glow--c" aria-hidden="true"></div>
        <div class="auth-body__grid" aria-hidden="true"></div>

        <div class="pointer-events-none fixed inset-x-0 top-4 z-50 flex justify-end px-4 sm:px-6">
            <x-theme-toggle compact class="pointer-events-auto" />
        </div>

        <div class="auth-frame">
            <aside class="auth-brand">
                <x-auth-lockup />

                <span class="auth-brand__eyebrow">
                    <span class="auth-brand__dot" aria-hidden="true"></span>
                    Acceso administrativo
                </span>

                <h2 class="auth-brand__title">
                    Cada entrada, cada incidencia, <em>en su lugar</em>.
                </h2>

                <p class="auth-brand__lead">
                    Registra checadas, controla retardos con tolerancia automática y genera los recibos
                    del periodo sin salir del panel.
                </p>

                <ul class="auth-brand__features">
                    <li class="auth-brand__feature">
                        <span class="auth-brand__feature-icon" aria-hidden="true">
                            <x-icon name="clock" />
                        </span>
                        <span>
                            <span class="auth-brand__feature-title">Checador con tolerancia</span>
                            <span class="auth-brand__feature-text">
                                Entradas y salidas contra el horario de cada persona.
                            </span>
                        </span>
                    </li>

                    <li class="auth-brand__feature">
                        <span class="auth-brand__feature-icon" aria-hidden="true">
                            <x-icon name="incidents" />
                        </span>
                        <span>
                            <span class="auth-brand__feature-title">Incidencias en un tablero</span>
                            <span class="auth-brand__feature-text">
                                Faltas, permisos y retardos derivados del registro real.
                            </span>
                        </span>
                    </li>

                    <li class="auth-brand__feature">
                        <span class="auth-brand__feature-icon" aria-hidden="true">
                            <x-icon name="document" />
                        </span>
                        <span>
                            <span class="auth-brand__feature-title">Recibos por persona</span>
                            <span class="auth-brand__feature-text">
                                El periodo se resume en recibos listos para imprimir o guardar en PDF.
                            </span>
                        </span>
                    </li>
                </ul>

                <p class="auth-brand__foot">
                    &copy; {{ now()->year }} {{ config('app.name', 'Asistencia') }} · Hecho para Recursos Humanos.
                </p>
            </aside>

            <main class="auth-panel">
                {{ $slot }}
            </main>
        </div>

        @livewireScripts
    </body>
</html>

