<x-guest-layout>
    <x-authentication-card>
        <x-slot name="logo">
            <x-authentication-card-logo />
        </x-slot>

        <div class="auth-head">
            <h1 class="auth-title">Recuperar contraseña</h1>
            <p class="auth-sub">
                Escribe tu correo electrónico y te enviaremos un enlace para que elijas una nueva contraseña.
            </p>
        </div>

        @session('status')
            <div class="auth-note">
                <x-icon name="check-circle" />
                <span>{{ $value }}</span>
            </div>
        @endsession

        <x-validation-errors class="mt-4" />

        <form method="POST" action="{{ route('password.email') }}" class="mt-6">
            @csrf

            <div class="block">
                <x-label for="email" value="Correo electrónico" />
                <x-input id="email" class="mt-1 block w-full" type="email" name="email" :value="old('email')" required autofocus autocomplete="username" />
            </div>

            <div class="mt-4 flex items-center justify-end">
                <a class="auth-link auth-link--sm me-4" href="{{ route('login') }}">
                    Volver a iniciar sesión
                </a>

                <x-button>
                    Enviar enlace
                </x-button>
            </div>
        </form>
    </x-authentication-card>
</x-guest-layout>
