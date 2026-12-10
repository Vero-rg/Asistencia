<x-guest-layout>
    <x-authentication-card>
        <x-slot name="logo">
            <x-authentication-card-logo />
        </x-slot>

        <div class="auth-head">
            <h1 class="auth-title">Iniciar sesión</h1>
            <p class="auth-sub">Usa tu correo institucional para entrar al panel de asistencia.</p>
        </div>

        <x-validation-errors class="mt-4" />

        @session('status')
            <div class="auth-note">
                <x-icon name="check-circle" />
                <span>{{ $value }}</span>
            </div>
        @endsession

        <form method="POST" action="{{ route('login') }}" class="auth-form" data-auth-form>
            @csrf

            <div class="auth-field">
                <label class="auth-field__label" for="email">Correo electrónico</label>

                <div class="auth-input">
                    <span class="auth-input__icon" aria-hidden="true">
                        <x-icon name="mail" />
                    </span>
                    <input
                        id="email"
                        type="email"
                        name="email"
                        class="auth-input__control"
                        value="{{ old('email') }}"
                        placeholder="nombre@empresa.mx"
                        required
                        autofocus
                        autocomplete="username"
                        spellcheck="false"
                        @error('email') aria-invalid="true" @enderror
                    >
                </div>
            </div>

            <div class="auth-field">
                <div class="auth-field__row">
                    <label class="auth-field__label" for="password">Contraseña</label>

                    @if (Route::has('password.request'))
                        <a class="auth-link auth-link--sm" href="{{ route('password.request') }}">
                            ¿Olvidaste tu contraseña?
                        </a>
                    @endif
                </div>

                <div class="auth-input">
                    <span class="auth-input__icon" aria-hidden="true">
                        <x-icon name="lock" />
                    </span>
                    <input
                        id="password"
                        type="password"
                        name="password"
                        class="auth-input__control auth-input__control--trail"
                        placeholder="••••••••"
                        required
                        autocomplete="current-password"
                        data-password-input
                        @error('password') aria-invalid="true" @enderror
                    >
                    <button
                        type="button"
                        class="auth-input__trail"
                        data-toggle-password
                        aria-pressed="false"
                        aria-label="Mostrar contraseña"
                        title="Mostrar contraseña"
                    >
                        <span class="auth-eye--on" aria-hidden="true">
                            <x-icon name="eye" />
                        </span>
                        <span class="auth-eye--off" aria-hidden="true">
                            <x-icon name="eye-off" />
                        </span>
                    </button>
                </div>
            </div>

            <label class="auth-remember" for="remember_me">
                <input id="remember_me" name="remember" type="checkbox" class="ios-switch-input sr-only">
                <span class="ios-switch" aria-hidden="true"></span>
                <span class="auth-remember__text">Mantener mi sesión abierta</span>
            </label>

            <button type="submit" class="auth-submit" data-auth-submit>
                <span class="auth-submit__label">Entrar al panel</span>
                <span class="auth-submit__spinner" aria-hidden="true"></span>
                <x-icon name="arrow-right" class="auth-submit__arrow" />
            </button>
        </form>

        <p class="auth-foot">Acceso restringido al personal autorizado.</p>
    </x-authentication-card>
</x-guest-layout>

