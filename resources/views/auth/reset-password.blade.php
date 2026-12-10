<x-guest-layout>
    <x-authentication-card>
        <x-slot name="logo">
            <x-authentication-card-logo />
        </x-slot>

        <div class="auth-head">
            <h1 class="auth-title">Nueva contraseña</h1>
            <p class="auth-sub">Define la nueva contraseña de tu cuenta.</p>
        </div>

        <x-validation-errors class="mt-4" />

        <form method="POST" action="{{ route('password.update') }}" class="mt-6">
            @csrf

            <input type="hidden" name="token" value="{{ $request->route('token') }}">

            <div class="block">
                <x-label for="email" value="Correo electrónico" />
                <x-input id="email" class="mt-1 block w-full" type="email" name="email" :value="old('email', $request->email)" required autofocus autocomplete="username" />
            </div>

            <div class="mt-4">
                <x-label for="password" value="Contraseña" />
                <x-input id="password" class="mt-1 block w-full" type="password" name="password" required autocomplete="new-password" />
            </div>

            <div class="mt-4">
                <x-label for="password_confirmation" value="Confirmar contraseña" />
                <x-input id="password_confirmation" class="mt-1 block w-full" type="password" name="password_confirmation" required autocomplete="new-password" />
            </div>

            <div class="mt-4 flex items-center justify-end">
                <x-button>
                    Guardar contraseña
                </x-button>
            </div>
        </form>
    </x-authentication-card>
</x-guest-layout>
