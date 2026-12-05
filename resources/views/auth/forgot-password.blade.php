<x-guest-layout>
    <x-authentication-card>
        <x-slot name="logo">
            <x-authentication-card-logo />
        </x-slot>

        <h1 class="text-xl font-semibold tracking-tight text-gray-900 dark:text-gray-100">Recuperar contraseña</h1>
        <p class="mt-1 text-sm text-gray-600 dark:text-gray-400">
            Escribe tu correo electrónico y te enviaremos un enlace para que elijas una nueva contraseña.
        </p>

        @session('status')
            <div class="mt-4 text-sm font-medium text-green-600 dark:text-green-400">
                {{ $value }}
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
                <a class="me-4 rounded-md text-sm text-gray-600 underline hover:text-gray-900" href="{{ route('login') }}">
                    Volver a iniciar sesión
                </a>

                <x-button>
                    Enviar enlace
                </x-button>
            </div>
        </form>
    </x-authentication-card>
</x-guest-layout>
