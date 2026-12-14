<x-form-section submit="updateProfileInformation">
    <x-slot name="title">
        {{ __('Información del perfil') }}
    </x-slot>

    <x-slot name="description">
        {{ __('Actualiza tu nombre, tu correo electrónico y tu foto de perfil.') }}
    </x-slot>

    <x-slot name="form">
        @if (Laravel\Jetstream\Jetstream::managesProfilePhotos())
            <div x-data="{ photoName: null, photoPreview: null }">
                <x-label for="photo" value="{{ __('Foto de perfil') }}" />

                <div class="mt-3 flex items-center gap-4">
                    <div class="shrink-0">
                        <img
                            x-show="! photoPreview"
                            src="{{ $this->user->profile_photo_url }}"
                            alt="{{ $this->user->name }}"
                            class="size-20 rounded-2xl object-cover ring-1 ring-slate-200"
                        >

                        <span
                            x-show="photoPreview"
                            style="display: none;"
                            class="block size-20 rounded-2xl bg-cover bg-center ring-1 ring-slate-200"
                            x-bind:style="'background-image: url(\'' + photoPreview + '\');'"
                        ></span>
                    </div>

                    <div class="min-w-0">
                        <input
                            type="file"
                            id="photo"
                            class="hidden"
                            wire:model.live="photo"
                            x-ref="photo"
                            x-on:change="
                                photoName = $refs.photo.files[0].name;
                                const reader = new FileReader();
                                reader.onload = (e) => { photoPreview = e.target.result; };
                                reader.readAsDataURL($refs.photo.files[0]);
                            "
                        >

                        <div class="flex flex-wrap gap-2">
                            <x-secondary-button type="button" x-on:click.prevent="$refs.photo.click()">
                                {{ __('Seleccionar foto') }}
                            </x-secondary-button>

                            @if ($this->user->profile_photo_path)
                                <x-secondary-button type="button" wire:click="deleteProfilePhoto">
                                    {{ __('Quitar foto') }}
                                </x-secondary-button>
                            @endif
                        </div>

                        <p class="mt-2 text-xs text-slate-500">{{ __('JPG, PNG o GIF. Máximo 1 MB.') }}</p>
                    </div>
                </div>

                <x-input-error for="photo" class="mt-2" />
            </div>
        @endif

        <div>
            <x-label for="name" value="{{ __('Nombre completo') }}" />
            <x-input id="name" type="text" class="mt-1.5 block w-full" wire:model="state.name" required autocomplete="name" />
            <x-input-error for="name" class="mt-2" />
        </div>

        <div>
            <x-label for="email" value="{{ __('Correo electrónico') }}" />
            <x-input id="email" type="email" class="mt-1.5 block w-full" wire:model="state.email" required autocomplete="username" />
            <x-input-error for="email" class="mt-2" />

            @if (Laravel\Fortify\Features::enabled(Laravel\Fortify\Features::emailVerification()) && ! $this->user->hasVerifiedEmail())
                <div class="mt-3 rounded-xl border border-amber-200 bg-amber-50 px-3 py-2">
                    <p class="text-sm text-amber-800">
                        {{ __('Tu correo electrónico no está verificado.') }}
                    </p>

                    <button
                        type="button"
                        class="mt-1 text-sm font-semibold text-amber-900 underline underline-offset-2 hover:text-amber-950"
                        wire:click.prevent="sendEmailVerification"
                    >
                        {{ __('Haz clic aquí para reenviar el correo de verificación.') }}
                    </button>

                    @if ($this->verificationLinkSent)
                        <p class="mt-2 text-sm font-medium text-emerald-700">
                            {{ __('Se envió un nuevo enlace de verificación a tu correo.') }}
                        </p>
                    @endif
                </div>
            @endif
        </div>
    </x-slot>

    <x-slot name="actions">
        <x-action-message class="me-auto" on="saved">
            {{ __('Guardado.') }}
        </x-action-message>

        <x-button wire:loading.attr="disabled" wire:target="photo">
            {{ __('Guardar cambios') }}
        </x-button>
    </x-slot>
</x-form-section>
