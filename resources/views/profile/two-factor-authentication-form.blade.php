<x-action-section>
    <x-slot name="title">
        {{ __('Autenticación en dos pasos') }}
    </x-slot>

    <x-slot name="description">
        {{ __('Añade una capa extra de seguridad a tu cuenta.') }}
    </x-slot>

    <x-slot name="content">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div class="flex min-w-0 items-start gap-3">
                <span class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-slate-100 text-slate-600">
                    <x-icon name="lock" class="size-5" />
                </span>

                <div class="min-w-0">
                    <h3 class="text-sm font-semibold text-slate-900">
                        @if ($this->enabled)
                            @if ($showingConfirmation)
                                {{ __('Termina de activar la verificación en dos pasos.') }}
                            @else
                                {{ __('La verificación en dos pasos está activada.') }}
                            @endif
                        @else
                            {{ __('No has activado la verificación en dos pasos.') }}
                        @endif
                    </h3>

                    <p class="mt-1 max-w-xl text-sm text-slate-500">
                        {{ __('Cuando está activa, se te pedirá un código temporal al iniciar sesión, generado desde tu aplicación autenticadora.') }}
                    </p>
                </div>
            </div>

            <span
                @class([
                    'inline-flex shrink-0 items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-semibold ring-1 ring-inset',
                    'bg-emerald-50 text-emerald-700 ring-emerald-200' => $this->enabled,
                    'bg-slate-100 text-slate-600 ring-slate-200' => ! $this->enabled,
                ])
            >
                <span @class(['size-1.5 rounded-full', 'bg-emerald-500' => $this->enabled, 'bg-slate-400' => ! $this->enabled])></span>
                {{ $this->enabled ? __('Activada') : __('Inactiva') }}
            </span>
        </div>

        @if ($this->enabled && $showingQrCode)
            <div class="mt-5 rounded-2xl border border-slate-200 bg-slate-50/60 p-4">
                <p class="text-sm font-medium text-slate-700">
                    @if ($showingConfirmation)
                        {{ __('Para terminar de activarla, escanea el código QR con tu aplicación autenticadora o captura la clave de configuración y escribe el código generado.') }}
                    @else
                        {{ __('Escanea el código QR con tu aplicación autenticadora o captura la clave de configuración.') }}
                    @endif
                </p>

                <div class="mt-4 flex flex-col gap-4 sm:flex-row sm:items-start">
                    <div class="inline-flex w-fit rounded-xl bg-white p-3 ring-1 ring-slate-200">
                        {!! $this->user->twoFactorQrCodeSvg() !!}
                    </div>

                    <div class="min-w-0 flex-1">
                        <p class="text-[0.65rem] font-semibold tracking-[0.15em] text-slate-500 uppercase">{{ __('Clave de configuración') }}</p>
                        <p class="mt-1 font-mono text-sm break-all text-slate-900">{{ decrypt($this->user->two_factor_secret) }}</p>

                        @if ($showingConfirmation)
                            <div class="mt-4">
                                <x-label for="code" value="{{ __('Código de verificación') }}" />

                                <x-input
                                    id="code"
                                    type="text"
                                    name="code"
                                    class="mt-1.5 block max-w-40 text-center tracking-[0.3em]"
                                    inputmode="numeric"
                                    autofocus
                                    autocomplete="one-time-code"
                                    wire:model="code"
                                    wire:keydown.enter="confirmTwoFactorAuthentication"
                                />

                                <x-input-error for="code" class="mt-2" />
                            </div>
                        @endif
                    </div>
                </div>
            </div>
        @endif

        @if ($this->enabled && $showingRecoveryCodes)
            <div class="mt-5 rounded-2xl border border-slate-200 bg-white p-4">
                <p class="text-sm font-medium text-slate-700">
                    {{ __('Guarda estos códigos de recuperación en un gestor de contraseñas seguro. Podrás usarlos si pierdes tu dispositivo de autenticación.') }}
                </p>

                <div class="mt-3 grid gap-1 rounded-xl bg-slate-50 p-4 font-mono text-sm text-slate-700 ring-1 ring-inset ring-slate-100 sm:grid-cols-2">
                    @foreach (json_decode(decrypt($this->user->two_factor_recovery_codes), true) as $code)
                        <div>{{ $code }}</div>
                    @endforeach
                </div>
            </div>
        @endif

        <div class="mt-5 flex flex-wrap items-center gap-2">
            @if (! $this->enabled)
                <x-confirms-password wire:then="enableTwoFactorAuthentication">
                    <x-button type="button" wire:loading.attr="disabled">
                        <x-icon name="lock" class="size-4" />
                        {{ __('Activar verificación') }}
                    </x-button>
                </x-confirms-password>
            @else
                @if ($showingRecoveryCodes)
                    <x-confirms-password wire:then="regenerateRecoveryCodes">
                        <x-secondary-button>
                            {{ __('Regenerar códigos') }}
                        </x-secondary-button>
                    </x-confirms-password>
                @elseif ($showingConfirmation)
                    <x-confirms-password wire:then="confirmTwoFactorAuthentication">
                        <x-button type="button" wire:loading.attr="disabled">
                            {{ __('Confirmar') }}
                        </x-button>
                    </x-confirms-password>
                @else
                    <x-confirms-password wire:then="showRecoveryCodes">
                        <x-secondary-button>
                            {{ __('Mostrar códigos de recuperación') }}
                        </x-secondary-button>
                    </x-confirms-password>
                @endif

                @if ($showingConfirmation)
                    <x-confirms-password wire:then="disableTwoFactorAuthentication">
                        <x-secondary-button wire:loading.attr="disabled">
                            {{ __('Cancelar') }}
                        </x-secondary-button>
                    </x-confirms-password>
                @else
                    <x-confirms-password wire:then="disableTwoFactorAuthentication">
                        <x-danger-button wire:loading.attr="disabled">
                            {{ __('Desactivar') }}
                        </x-danger-button>
                    </x-confirms-password>
                @endif
            @endif
        </div>
    </x-slot>
</x-action-section>
