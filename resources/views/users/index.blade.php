<x-layouts.app :title="__('Usuarios')">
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
            title="Usuarios"
            description="Alta, edición y control de las cuentas del personal que utiliza el sistema de asistencia."
            icon="users"
            vue="users-module"
            :vue-props="$vueProps"
        />
    </div>
</x-layouts.app>
