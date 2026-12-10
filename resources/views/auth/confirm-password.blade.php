<x-guest-layout>
    <x-authentication-card>
        <x-slot name="logo">
            <x-authentication-card-logo />
        </x-slot>

        <div class="auth-head">
            <h1 class="auth-title">Confirmar contraseña</h1>
            <p class="auth-sub">
                Esta es un área segura del sistema. Confirma tu contraseña para continuar.
            </p>
        </div>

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
