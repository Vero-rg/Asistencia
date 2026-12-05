<a href="{{ url('/') }}" class="flex flex-col items-center gap-3">
    <span class="flex size-14 items-center justify-center rounded-2xl bg-indigo-600 text-xl font-bold text-white shadow-sm">
        {{ mb_substr(config('app.name', 'A'), 0, 1) }}
    </span>
    <span class="text-lg font-semibold tracking-tight text-gray-900 dark:text-gray-100">
        {{ config('app.name', 'Asistencia') }}
    </span>
</a>
