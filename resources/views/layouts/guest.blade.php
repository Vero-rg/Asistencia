<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ config('app.name', 'Asistencia') }}</title>

        <x-theme-script />

        @fonts

        @vite(['resources/css/app.css', 'resources/js/app.js'])

        @livewireStyles
    </head>
    <body class="font-sans antialiased">
        <div class="text-gray-900 dark:text-gray-100">
            <div class="pointer-events-none fixed inset-x-0 top-4 z-50 flex justify-end px-4 sm:px-6">
                <x-theme-toggle compact class="pointer-events-auto" />
            </div>

            {{ $slot }}
        </div>

        @livewireScripts
    </body>
</html>
