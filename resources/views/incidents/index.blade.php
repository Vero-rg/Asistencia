<x-layouts.app :title="__('Incidencias')">
    <div class="mx-auto w-full max-w-7xl space-y-4">
        @if (session('status'))
            <x-ios-alert tone="success">{{ session('status') }}</x-ios-alert>
        @endif

        @if (session('error'))
            <x-ios-alert tone="error">{{ session('error') }}</x-ios-alert>
        @endif

        <x-module-page
            title="Incidencias"
            description="Elige un periodo de nómina para revisar la asistencia de cada persona, registrar retardos e incidencias del día."
            icon="incidents"
            vue="periods-module"
            :vue-props="$vueProps"
            :hide-description-on-mobile="true"
        />
    </div>
</x-layouts.app>
