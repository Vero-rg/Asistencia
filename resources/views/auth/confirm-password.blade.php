<x-guest-layout>
    <x-authentication-card>
        <x-slot name="logo">
            <x-authentication-card-logo />
        </x-slot>

        <h1 class="text-xl font-semibold tracking-tight text-gray-900 dark:text-gray-100">Confirmar contraseña</h1>
        <p class="mt-1 text-sm text-gray-600 dark:text-gray-400">
            Esta es un área segura del sistema. Confirma tu contraseña para continuar.
        </p>

        <x-validation-errors class="mt-4" />

        <form method="POST" action="{{ route('password.confirm') }}" class="mt-6">
            @csrf

            <div>
                <x-label for="password" value="Contraseña" />
                <x-input id="password" class="mt-1 block w-full" type="password" name="password" required autocomplete="current-password" autofocus />
            </div>

            <div class="mt-4 flex justify-end">
                <x-button class="ms-4">
                    Confirmar
                </x-button>
            </div>
        </form>
    </x-authentication-card>
</x-guest-layout>
