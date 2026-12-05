<x-guest-layout>
    <x-authentication-card>
        <x-slot name="logo">
            <x-authentication-card-logo />
        </x-slot>

        <h1 class="text-xl font-semibold tracking-tight text-gray-900 dark:text-gray-100">Verificación en dos pasos</h1>

        <div x-data="{ recovery: false }">
            <p class="mt-1 text-sm text-gray-600 dark:text-gray-400" x-show="! recovery">
                Confirma el acceso con el código que muestra tu aplicación de autenticación.
            </p>

            <p class="mt-1 text-sm text-gray-600 dark:text-gray-400" x-cloak x-show="recovery">
                Confirma el acceso con uno de tus códigos de recuperación de emergencia.
            </p>

            <x-validation-errors class="mt-4" />

            <form method="POST" action="{{ route('two-factor.login') }}" class="mt-6">
                @csrf

                <div class="mt-4" x-show="! recovery">
                    <x-label for="code" value="Código" />
                    <x-input id="code" class="mt-1 block w-full" type="text" inputmode="numeric" name="code" autofocus x-ref="code" autocomplete="one-time-code" />
                </div>

                <div class="mt-4" x-cloak x-show="recovery">
                    <x-label for="recovery_code" value="Código de recuperación" />
                    <x-input id="recovery_code" class="mt-1 block w-full" type="text" name="recovery_code" x-ref="recovery_code" autocomplete="one-time-code" />
                </div>

                <div class="mt-4 flex items-center justify-end">
                    <button type="button" class="cursor-pointer text-sm text-gray-600 underline hover:text-gray-900 dark:text-gray-400"
                                    x-show="! recovery"
                                    x-on:click="
                                        recovery = true;
                                        $nextTick(() => { $refs.recovery_code.focus() })
                                    ">
                        Usar un código de recuperación
                    </button>

                    <button type="button" class="cursor-pointer text-sm text-gray-600 underline hover:text-gray-900 dark:text-gray-400"
                                    x-cloak
                                    x-show="recovery"
                                    x-on:click="
                                        recovery = false;
                                        $nextTick(() => { $refs.code.focus() })
                                    ">
                        Usar un código de autenticación
                    </button>

                    <x-button class="ms-4">
                        Iniciar sesión
                    </x-button>
                </div>
            </form>
        </div>
    </x-authentication-card>
</x-guest-layout>
