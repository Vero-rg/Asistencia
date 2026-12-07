<x-layouts.app :title="__('Horarios de personal')">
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
            title="Horarios de personal"
            description="Crea turnos con sus días laborables, entradas, salidas, tiempo de comida y total de horas por semana."
            icon="clock"
            vue="schedules-module"
            :vue-props="$vueProps"
            :hide-description-on-mobile="true"
        />
    </div>
</x-layouts.app>
