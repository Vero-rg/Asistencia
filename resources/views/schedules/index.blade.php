<x-layouts.app :title="__('Horarios de personal')">
    <div class="mx-auto w-full max-w-7xl space-y-4">
        @if (session('status'))
            <x-ios-alert tone="success">{{ session('status') }}</x-ios-alert>
        @endif

        @if (session('error'))
            <x-ios-alert tone="error">{{ session('error') }}</x-ios-alert>
        @endif

        <x-module-page
            title="Horarios de personal"
            description="Crea turnos con sus días laborables, entradas, salidas, tiempo de comida y total de horas por semana."
            icon="clock"
            vue="schedules-module"
            :vue-props="$vueProps"
            :hide-description-on-mobile="true"
        />
    </div>
</x-layouts.app>
