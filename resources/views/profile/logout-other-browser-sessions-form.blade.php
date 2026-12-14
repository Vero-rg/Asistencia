<x-action-section>
    <x-slot name="title">
        {{ __('Sesiones del navegador') }}
    </x-slot>

    <x-slot name="description">
        {{ __('Administra y cierra tus sesiones activas en otros navegadores y dispositivos.') }}
    </x-slot>

    <x-slot name="content">
        <p class="max-w-xl text-sm text-slate-500">
            {{ __('Si lo necesitas, puedes cerrar sesión en todos tus otros navegadores y dispositivos. Abajo se muestran tus sesiones recientes. Si crees que tu cuenta fue comprometida, cambia también tu contraseña.') }}
        </p>

        @if (count($this->sessions) > 0)
            <div class="mt-4 divide-y divide-slate-100 rounded-2xl border border-slate-200">
                @foreach ($this->sessions as $session)
                    <div class="flex items-center gap-3 px-4 py-3">
                        <span class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-slate-100 text-slate-600">
                            <x-icon :name="$session->agent->isDesktop() ? 'monitor' : 'smartphone'" class="size-5" />
                        </span>

                        <div class="min-w-0 flex-1">
                            <p class="truncate text-sm font-medium text-slate-900">
                                {{ $session->agent->platform() ?: __('Desconocido') }} · {{ $session->agent->browser() ?: __('Desconocido') }}
                            </p>

                            <p class="truncate text-xs text-slate-500">
                                {{ $session->ip_address }},

                                @if ($session->is_current_device)
                                    <span class="font-semibold text-emerald-600">{{ __('Este dispositivo') }}</span>
                                @else
                                    {{ __('Última actividad') }} {{ $session->last_active }}
                                @endif
                            </p>
                        </div>

                        @if ($session->is_current_device)
                            <span class="hidden shrink-0 items-center gap-1 rounded-full bg-emerald-50 px-2 py-0.5 text-[0.7rem] font-semibold text-emerald-700 ring-1 ring-inset ring-emerald-200 sm:inline-flex">
                                <span class="size-1.5 rounded-full bg-emerald-500"></span>
                                {{ __('Actual') }}
                            </span>
                        @endif
                    </div>
                @endforeach
            </div>
        @endif

        <div class="mt-5 flex flex-wrap items-center gap-3">
            <x-button wire:click="confirmLogout" wire:loading.attr="disabled">
                <x-icon name="logout" class="size-4" />
                {{ __('Cerrar las otras sesiones') }}
            </x-button>

            <x-action-message class="sm:ms-1" on="loggedOut">
                {{ __('Listo.') }}
            </x-action-message>
        </div>

        <!-- Log Out Other Devices Confirmation Modal -->
        <x-dialog-modal wire:model.live="confirmingLogout">
            <x-slot name="title">
                {{ __('Cerrar las otras sesiones') }}
            </x-slot>

            <x-slot name="content">
                {{ __('Escribe tu contraseña para confirmar que quieres cerrar sesión en tus otros navegadores y dispositivos.') }}

                <div class="mt-4" x-data="{}" x-on:confirming-logout-other-browser-sessions.window="setTimeout(() => $refs.password.focus(), 250)">
                    <x-input type="password" class="mt-1 block w-3/4"
                                autocomplete="current-password"
                                placeholder="{{ __('Contraseña') }}"
                                x-ref="password"
                                wire:model="password"
                                wire:keydown.enter="logoutOtherBrowserSessions" />

                    <x-input-error for="password" class="mt-2" />
                </div>
            </x-slot>

            <x-slot name="footer">
                <x-secondary-button wire:click="$toggle('confirmingLogout')" wire:loading.attr="disabled">
                    {{ __('Cancelar') }}
                </x-secondary-button>

                <x-button class="ms-3"
                            wire:click="logoutOtherBrowserSessions"
                            wire:loading.attr="disabled">
                    {{ __('Cerrar las otras sesiones') }}
                </x-button>
            </x-slot>
        </x-dialog-modal>
    </x-slot>
</x-action-section>
