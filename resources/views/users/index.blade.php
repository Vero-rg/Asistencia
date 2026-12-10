<x-layouts.app :title="__('Usuarios')">
    <div class="mx-auto w-full max-w-7xl space-y-4">
        @if (session('status'))
            <x-ios-alert tone="success">{{ session('status') }}</x-ios-alert>
        @endif

        @if (session('error'))
            <x-ios-alert tone="error">{{ session('error') }}</x-ios-alert>
        @endif

        <x-module-page
            title="Usuarios"
            description="Alta, edición y control de las cuentas del personal que utiliza el sistema de asistencia."
            icon="users"
            vue="users-module"
            :vue-props="$vueProps"
            :hide-description-on-mobile="true"
        />
    </div>
</x-layouts.app>
