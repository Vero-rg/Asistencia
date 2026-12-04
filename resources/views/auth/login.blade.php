<x-layouts.guest :title="__('Iniciar sesión')">
    <div class="flex min-h-screen">
        {{-- Branding --}}
        <aside class="relative hidden w-1/2 flex-col justify-between overflow-hidden bg-slate-950 p-12 lg:flex">
            <div class="pointer-events-none absolute -left-24 -top-24 size-96 rounded-full bg-indigo-600/30 blur-3xl"></div>
            <div class="pointer-events-none absolute -bottom-32 -right-16 size-96 rounded-full bg-sky-500/20 blur-3xl"></div>

            <div class="relative flex items-center gap-2.5">
                <span class="flex size-9 items-center justify-center rounded-lg bg-indigo-500 text-sm font-bold text-white">
                    {{ mb_substr(config('app.name', 'A'), 0, 1) }}
                </span>
                <span class="text-base font-semibold tracking-tight text-white">{{ config('app.name', 'Laravel') }}</span>
            </div>

            <div class="relative max-w-md">
                <h1 class="text-3xl font-semibold leading-tight tracking-tight text-white">
                    Control de asistencia, <span class="text-indigo-400">simple y ordenado.</span>
                </h1>
                <p class="mt-4 text-sm leading-relaxed text-slate-400">
                    Ingresa al panel administrativo para consultar el resumen del sistema, administrar usuarios y dar seguimiento a los registros de asistencia.
                </p>
            </div>

            <p class="relative text-xs text-slate-500">
                &copy; {{ date('Y') }} {{ config('app.name', 'Laravel') }}. Todos los derechos reservados.
            </p>
        </aside>

        {{-- Form --}}
        <main class="flex w-full items-center justify-center px-4 py-12 sm:px-8 lg:w-1/2">
            <div class="w-full max-w-md">
                <div class="mb-8 flex items-center gap-2.5 lg:hidden">
                    <span class="flex size-9 items-center justify-center rounded-lg bg-indigo-600 text-sm font-bold text-white">
                        {{ mb_substr(config('app.name', 'A'), 0, 1) }}
                    </span>
                    <span class="text-base font-semibold tracking-tight text-slate-900">{{ config('app.name', 'Laravel') }}</span>
                </div>

                <h2 class="text-2xl font-semibold tracking-tight text-slate-900">{{ __('Iniciar sesión') }}</h2>
                <p class="mt-2 text-sm text-slate-500">
                    {{ __('Accede al panel administrativo con tu correo y contraseña.') }}
                </p>

                @if (session('status'))
                    <div class="mt-6 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-700">
                        {{ session('status') }}
                    </div>
                @endif

                <form method="POST" action="{{ route('login') }}" class="mt-8 space-y-5">
                    @csrf

                    <div>
                        <label for="email" class="block text-sm font-medium text-slate-700">
                            {{ __('Correo electrónico') }}
                        </label>
                        <input
                            id="email"
                            type="email"
                            name="email"
                            value="{{ old('email') }}"
                            required
                            autofocus
                            autocomplete="username"
                            placeholder="admin@asistencia.test"
                            @class([
                                'mt-2 block w-full rounded-lg border bg-white px-3.5 py-2.5 text-sm text-slate-900 shadow-sm outline-none transition placeholder:text-slate-400 focus:ring-4',
                                'border-slate-300 focus:border-indigo-500 focus:ring-indigo-500/15' => ! $errors->has('email'),
                                'border-red-400 focus:border-red-500 focus:ring-red-500/15' => $errors->has('email'),
                            ])
                        >
                        @error('email')
                            <p class="mt-2 text-sm text-red-600">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <div class="flex items-center justify-between">
                            <label for="password" class="block text-sm font-medium text-slate-700">
                                {{ __('Contraseña') }}
                            </label>
                            @if (Route::has('password.request'))
                                <a href="{{ route('password.request') }}" class="text-sm font-medium text-indigo-600 hover:text-indigo-500">
                                    {{ __('¿Olvidaste tu contraseña?') }}
                                </a>
                            @endif
                        </div>
                        <div class="relative mt-2">
                            <input
                                id="password"
                                type="password"
                                name="password"
                                required
                                autocomplete="current-password"
                                placeholder="••••••••"
                                data-password-input
                                @class([
                                    'block w-full rounded-lg border bg-white px-3.5 py-2.5 pr-11 text-sm text-slate-900 shadow-sm outline-none transition placeholder:text-slate-400 focus:ring-4',
                                    'border-slate-300 focus:border-indigo-500 focus:ring-indigo-500/15' => ! $errors->has('password'),
                                    'border-red-400 focus:border-red-500 focus:ring-red-500/15' => $errors->has('password'),
                                ])
                            >
                            <button
                                type="button"
                                data-toggle-password
                                class="absolute inset-y-0 right-0 flex w-11 items-center justify-center rounded-r-lg text-slate-400 transition hover:text-slate-600 focus:outline-none focus-visible:text-indigo-600"
                                aria-label="{{ __('Mostrar u ocultar contraseña') }}"
                            >
                                <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <path d="M2.5 12S6 5.5 12 5.5 21.5 12 21.5 12 18 18.5 12 18.5 2.5 12 2.5 12Z" />
                                    <circle cx="12" cy="12" r="3" />
                                </svg>
                            </button>
                        </div>
                        @error('password')
                            <p class="mt-2 text-sm text-red-600">{{ $message }}</p>
                        @enderror
                    </div>

                    <label for="remember" class="flex cursor-pointer items-center gap-2.5 text-sm text-slate-600">
                        <input
                            id="remember"
                            type="checkbox"
                            name="remember"
                            class="size-4 rounded border-slate-300 text-indigo-600 shadow-sm focus:ring-indigo-500"
                        >
                        {{ __('Mantener la sesión iniciada') }}
                    </label>

                    <button
                        type="submit"
                        class="flex w-full items-center justify-center gap-2 rounded-lg bg-indigo-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-indigo-500 focus:outline-none focus:ring-4 focus:ring-indigo-500/25"
                    >
                        {{ __('Entrar al panel') }}
                        <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M5 12h14" />
                            <path d="m13 6 6 6-6 6" />
                        </svg>
                    </button>
                </form>

                <p class="mt-8 text-center text-xs text-slate-400">
                    &copy; {{ date('Y') }} {{ config('app.name', 'Laravel') }}
                </p>
            </div>
        </main>
    </div>
</x-layouts.guest>
