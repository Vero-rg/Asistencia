<x-layouts.app :title="__('Incidencias')">
    <div class="mx-auto w-full max-w-7xl space-y-4">
        @if (session('status'))
            <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-700">
                {{ session('status') }}
            </div>
        @endif

        @if (session('error'))
            <div class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm font-medium text-rose-700">
                {{ session('error') }}
            </div>
        @endif

        <x-module-page
            title="Incidencias"
            description="Retardos, faltas, permisos y registros de asistencia de todo el personal, organizados por periodo de nómina."
            icon="incidents"
            vue="incidents-module"
            :vue-props="$vueProps"
        />
    </div>
</x-layouts.app>
