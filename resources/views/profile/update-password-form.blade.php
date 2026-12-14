<x-form-section submit="updatePassword">
    <x-slot name="title">
        {{ __('Actualizar contraseña') }}
    </x-slot>

    <x-slot name="description">
        {{ __('Usa una contraseña larga y aleatoria para mantener tu cuenta segura.') }}
    </x-slot>

    <x-slot name="form">
        <div>
            <x-label for="current_password" value="{{ __('Contraseña actual') }}" />
            <x-input id="current_password" type="password" class="mt-1.5 block w-full" wire:model="state.current_password" autocomplete="current-password" />
            <x-input-error for="current_password" class="mt-2" />
        </div>

        <div>
            <x-label for="password" value="{{ __('Nueva contraseña') }}" />
            <x-input id="password" type="password" class="mt-1.5 block w-full" wire:model="state.password" autocomplete="new-password" />
            <x-input-error for="password" class="mt-2" />
        </div>

        <div>
            <x-label for="password_confirmation" value="{{ __('Confirmar contraseña') }}" />
            <x-input id="password_confirmation" type="password" class="mt-1.5 block w-full" wire:model="state.password_confirmation" autocomplete="new-password" />
            <x-input-error for="password_confirmation" class="mt-2" />
        </div>

        <p class="flex items-start gap-2 rounded-xl bg-slate-50 px-3 py-2 text-xs text-slate-500 ring-1 ring-inset ring-slate-100">
            <x-icon name="lock" class="mt-0.5 size-3.5 shrink-0 text-slate-400" />
            {{ __('Recomendado: al menos 12 caracteres, con mayúsculas, números y símbolos.') }}
        </p>
    </x-slot>

    <x-slot name="actions">
        <x-action-message class="me-auto" on="saved">
            {{ __('Guardado.') }}
        </x-action-message>

        <x-button>
            {{ __('Actualizar contraseña') }}
        </x-button>
    </x-slot>
</x-form-section>
