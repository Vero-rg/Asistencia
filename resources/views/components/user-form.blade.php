@props([
    'user' => null,
    'roles' => [],
    'schedules' => [],
    'action',
    'method' => 'POST',
    'title' => 'Nuevo usuario',
    'description' => null,
    'eyebrow' => 'Alta de personal',
    'submitLabel' => 'Crear usuario',
    'backUrl' => null,
    'backLabel' => 'Usuarios',
    'cancelUrl' => null,
    'formId' => 'user-form',
])

@php
    $editing = $user !== null;

    $backUrl = $backUrl ?? route('users.index');
    $cancelUrl = $cancelUrl ?? $backUrl;

    $values = [
        'name' => old('name', $editing ? $user->name : ''),
        'employee_number' => old('employee_number', $editing ? $user->employee_number : ''),
        'hire_date' => old('hire_date', $editing ? $user->hire_date?->toDateString() : now()->toDateString()),
        'position' => old('position', $editing ? $user->position : ''),
        'schedule_id' => old('schedule_id', $editing ? $user->schedule_id : ''),
        'email' => old('email', $editing ? $user->email : ''),
        'role_id' => old('role_id', $editing ? $user->role_id : ''),
    ];

    $rawName = trim((string) $values['name']);
    $initials = collect(preg_split('/\s+/u', $rawName) ?: [])
        ->filter()
        ->take(2)
        ->map(fn (string $part): string => mb_strtoupper(mb_substr($part, 0, 1)))
        ->implode('');
    $initials = $initials !== '' ? $initials : '?';

    $accessEnabled = (string) old('has_system_access', $editing ? (int) (bool) $user->has_system_access : '1') !== '0';
    $currentStatus = old('status', $editing ? $user->status : 'active');
    $photoUrl = $editing ? $user->photoUrl() : null;

    $scheduleOptions = collect($schedules)
        ->map(fn ($schedule): array => ['value' => (string) $schedule->id, 'label' => $schedule->label()])
        ->values()
        ->all();

    $roleOptions = collect($roles)
        ->map(fn ($role): array => ['value' => (string) $role->id, 'label' => $role->name])
        ->values()
        ->all();

    $scheduleLabel = collect($scheduleOptions)->first(fn (array $option): bool => $option['value'] === (string) $values['schedule_id'])['label'] ?? null;
    $roleLabel = collect($roleOptions)->first(fn (array $option): bool => $option['value'] === (string) $values['role_id'])['label'] ?? null;
@endphp

<div class="mx-auto w-full max-w-6xl pb-28 lg:pb-6">
    {{-- Navegación --}}
    <div class="mb-4 flex items-center justify-between gap-3">
        <a href="{{ $backUrl }}" class="ios-pill">
            <x-icon name="arrow-left" class="size-4" />
            {{ $backLabel }}
        </a>

        <span class="hidden items-center gap-2 rounded-full bg-white/80 px-3 py-1.5 text-[0.7rem] font-semibold text-slate-500 shadow-sm ring-1 ring-slate-200/70 backdrop-blur sm:inline-flex">
            <span class="size-1.5 rounded-full bg-emerald-500"></span>
            {{ $eyebrow }}
        </span>
    </div>

    {{-- Encabezado --}}
    <header class="mb-5 sm:mb-6">
        <h1 class="text-3xl font-bold tracking-tight text-slate-900 sm:text-4xl">{{ $title }}</h1>
        @if ($description)
            <p class="mt-1.5 max-w-2xl text-sm leading-relaxed text-slate-500">{{ $description }}</p>
        @endif
    </header>

    @if ($errors->any())
        <div class="mb-5 flex items-start gap-3 rounded-2xl border border-rose-200/80 bg-rose-50/90 px-4 py-3.5 text-rose-700 shadow-sm">
            <span class="mt-0.5 flex size-8 shrink-0 items-center justify-center rounded-xl bg-rose-100 text-rose-600">
                <x-icon name="incidents" class="size-4" />
            </span>
            <div class="min-w-0 text-sm">
                <p class="font-semibold">{{ __('Revisa los datos del formulario') }}</p>
                <ul class="mt-1 list-disc space-y-0.5 pl-4 text-[0.8rem] leading-relaxed">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        </div>
    @endif

    <form
        id="{{ $formId }}"
        method="POST"
        action="{{ $action }}"
        enctype="multipart/form-data"
        class="grid items-start gap-5 lg:grid-cols-[minmax(0,1fr)_19rem] xl:grid-cols-[minmax(0,1fr)_21rem]"
    >
        @csrf
        @method($method)
        <input type="hidden" name="has_system_access" value="0">
        <input type="hidden" name="remove_photo" value="0" data-photo-remove-input>

        <div class="min-w-0 space-y-5">
            {{-- Datos del empleado --}}
            <section class="ios-card">
                <header class="flex items-center gap-3 border-b border-slate-100 px-5 py-4">
                    <span class="flex size-9 shrink-0 items-center justify-center rounded-xl bg-primary-50 text-primary-600">
                        <x-icon name="user" class="size-4" />
                    </span>
                    <div class="min-w-0">
                        <h2 class="text-[0.95rem] font-semibold text-slate-900">{{ __('Datos del empleado') }}</h2>
                        <p class="text-[0.72rem] text-slate-400">{{ __('Información general del personal') }}</p>
                    </div>
                </header>

                {{-- Fotografía --}}
                <div class="flex flex-col items-center gap-3 border-b border-slate-100 bg-gradient-to-b from-slate-50/90 to-white px-5 py-6">
                    <label for="photo" class="group relative cursor-pointer">
                        <span class="block size-28 rounded-full bg-gradient-to-br from-primary-100 via-violet-100 to-primary-50 p-1 shadow-inner ring-1 ring-white transition group-hover:from-primary-200 group-hover:to-violet-200">
                            <span class="flex size-full items-center justify-center overflow-hidden rounded-full bg-white text-2xl font-semibold text-primary-500 ring-1 ring-slate-100">
                                <img
                                    data-photo-preview
                                    @if ($photoUrl) src="{{ $photoUrl }}" @endif
                                    alt=""
                                    @class(['hidden' => ! $photoUrl, 'size-full object-cover'])
                                >
                                <span data-photo-initials @class(['hidden' => (bool) $photoUrl])>{{ $initials }}</span>
                            </span>
                        </span>
                        <span class="absolute -right-0.5 -bottom-0.5 flex size-9 items-center justify-center rounded-full bg-white text-primary-600 shadow-md ring-1 ring-slate-100 transition group-hover:scale-105">
                            <x-icon name="camera" class="size-4" />
                        </span>
                    </label>

                    <div class="text-center">
                        <p class="text-[0.85rem] font-semibold text-slate-700">{{ __('Fotografía del empleado') }}</p>
                        <p class="mt-0.5 text-[0.72rem] text-slate-400">
                            {{ __('Toca el círculo para subir una imagen · JPG, PNG o WEBP (máx. 2 MB)') }}
                        </p>
                    </div>

                    <button
                        type="button"
                        data-photo-remove
                        @class([
                            'rounded-full bg-slate-100 px-3 py-1 text-[0.7rem] font-semibold text-slate-500 transition hover:bg-slate-200 hover:text-slate-700',
                            'hidden' => ! $photoUrl,
                        ])
                    >
                        {{ __('Quitar foto') }}
                    </button>

                    <input
                        id="photo"
                        name="photo"
                        type="file"
                        accept="image/jpeg,image/png,image/webp"
                        class="sr-only"
                    >

                    <p data-photo-error class="hidden text-[0.74rem] font-medium text-rose-600"></p>
                    @error('photo')
                        <p class="text-[0.74rem] font-medium text-rose-600">{{ $message }}</p>
                    @enderror
                </div>

                <div class="divide-y divide-slate-100">
                    <x-ios-field label="Nombre completo" name="name">
                        <input
                            id="name"
                            name="name"
                            type="text"
                            value="{{ $values['name'] }}"
                            maxlength="120"
                            autocomplete="name"
                            placeholder="Ej. Ana López Martínez"
                            class="ios-field"
                            required
                        >
                    </x-ios-field>

                    <x-ios-field label="Número de empleado" name="employee_number">
                        <input
                            id="employee_number"
                            name="employee_number"
                            type="text"
                            inputmode="numeric"
                            pattern="[0-9]*"
                            value="{{ $values['employee_number'] }}"
                            maxlength="30"
                            placeholder="Ej. 0001"
                            class="ios-field"
                            required
                        >
                    </x-ios-field>

                    <x-ios-field label="Fecha de ingreso" name="hire_date">
                        <x-vue-island
                            component="el-field"
                            class="el-field-island"
                            :props="[
                                'type' => 'date',
                                'name' => 'hire_date',
                                'value' => (string) $values['hire_date'],
                                'placeholder' => __('Selecciona la fecha'),
                                'required' => true,
                            ]"
                        />
                    </x-ios-field>

                    <x-ios-field label="Puesto" name="position">
                        <input
                            id="position"
                            name="position"
                            type="text"
                            value="{{ $values['position'] }}"
                            maxlength="120"
                            placeholder="Ej. Analista de sistemas"
                            class="ios-field"
                            required
                        >
                    </x-ios-field>

                    <x-ios-field label="Horario" name="schedule_id">
                        <x-vue-island
                            component="el-field"
                            class="el-field-island"
                            :props="[
                                'type' => 'select',
                                'name' => 'schedule_id',
                                'value' => (string) $values['schedule_id'],
                                'placeholder' => __('Selecciona un horario'),
                                'options' => $scheduleOptions,
                                'required' => true,
                                'filterable' => true,
                            ]"
                        />
                    </x-ios-field>

                    <x-ios-field label="Estatus" name="status">
                        <div class="flex rounded-2xl bg-slate-100/80 p-1 ring-1 ring-slate-200/70 ring-inset">
                            <label class="relative flex-1 cursor-pointer">
                                <input type="radio" name="status" value="active" class="peer sr-only" @checked($currentStatus === 'active')>
                                <span class="block rounded-xl px-3 py-2 text-center text-[0.8rem] font-semibold text-slate-500 transition peer-checked:bg-white peer-checked:text-primary-600 peer-checked:shadow-sm peer-focus-visible:ring-2 peer-focus-visible:ring-primary-400/50">
                                    {{ __('Activo') }}
                                </span>
                            </label>
                            <label class="relative flex-1 cursor-pointer">
                                <input type="radio" name="status" value="inactive" class="peer sr-only" @checked($currentStatus === 'inactive')>
                                <span class="block rounded-xl px-3 py-2 text-center text-[0.8rem] font-semibold text-slate-500 transition peer-checked:bg-white peer-checked:text-primary-600 peer-checked:shadow-sm peer-focus-visible:ring-2 peer-focus-visible:ring-primary-400/50">
                                    {{ __('Inactivo') }}
                                </span>
                            </label>
                        </div>
                    </x-ios-field>
                </div>
            </section>

            {{-- Acceso al sistema --}}
            <section class="ios-card">
                <header class="flex items-center justify-between gap-4 px-5 py-4">
                    <div class="flex min-w-0 items-center gap-3">
                        <span class="flex size-9 shrink-0 items-center justify-center rounded-xl bg-amber-50 text-amber-600">
                            <x-icon name="key" class="size-4" />
                        </span>
                        <div class="min-w-0">
                            <h2 class="text-[0.95rem] font-semibold text-slate-900">{{ __('Acceso al sistema') }}</h2>
                            <p class="text-[0.72rem] text-slate-400">{{ __('Inicio de sesión con correo y contraseña') }}</p>
                        </div>
                    </div>

                    <label class="inline-flex shrink-0 cursor-pointer items-center gap-2.5">
                        <span
                            data-access-state
                            class="hidden text-[0.62rem] font-bold tracking-[0.08em] uppercase sm:block {{ $accessEnabled ? 'text-emerald-600' : 'text-slate-400' }}"
                        >
                            {{ $accessEnabled ? __('Habilitado') : __('Deshabilitado') }}
                        </span>
                        <input
                            id="has_system_access"
                            name="has_system_access"
                            type="checkbox"
                            value="1"
                            class="ios-switch-input sr-only"
                            @checked($accessEnabled)
                        >
                        <span class="ios-switch" aria-hidden="true"></span>
                    </label>
                </header>

                <div data-access-fields class="{{ $accessEnabled ? 'divide-y divide-slate-100' : 'hidden' }}">
                    <x-ios-field label="Correo electrónico" name="email">
                        <input
                            id="email"
                            name="email"
                            type="email"
                            value="{{ $values['email'] }}"
                            autocomplete="off"
                            placeholder="usuario@empresa.com"
                            class="ios-field"
                            data-access-required
                            @if ($accessEnabled) required @endif
                        >
                    </x-ios-field>

                    <x-ios-field label="Rol en el sistema" name="role_id">
                        <x-vue-island
                            component="el-field"
                            class="el-field-island"
                            :props="[
                                'type' => 'select',
                                'name' => 'role_id',
                                'value' => (string) $values['role_id'],
                                'placeholder' => __('Selecciona un rol'),
                                'options' => $roleOptions,
                                'required' => $accessEnabled,
                                'accessRequired' => true,
                            ]"
                        />
                    </x-ios-field>

                    @if ($editing)
                        <x-ios-field
                            label="Nueva contraseña"
                            name="password"
                            hint="{{ __('Opcional. Si capturas una contraseña aquí, reemplazará la actual y el empleado podrá iniciar sesión con ella.') }}"
                        >
                            <input
                                id="password"
                                name="password"
                                type="password"
                                autocomplete="new-password"
                                minlength="8"
                                maxlength="72"
                                placeholder="{{ __('Deja vacío para conservar la actual') }}"
                                class="ios-field"
                                data-access-optional
                            >
                        </x-ios-field>
                    @else
                        <div class="flex items-start gap-3 px-5 py-4">
                            <span class="flex size-8 shrink-0 items-center justify-center rounded-xl bg-primary-50 text-primary-500">
                                <x-icon name="lock" class="size-4" />
                            </span>
                            <div class="min-w-0">
                                <p class="text-[0.8rem] font-semibold text-slate-700">{{ __('Contraseña temporal') }}</p>
                                <p class="mt-0.5 text-[0.74rem] leading-relaxed text-slate-400">
                                    {{ __('Al guardar generaremos una contraseña temporal y la mostraremos una sola vez en la ficha del empleado para que la compartas.') }}
                                </p>
                            </div>
                        </div>
                    @endif
                </div>

                <div data-access-off class="{{ $accessEnabled ? 'hidden' : '' }} px-5 py-5">
                    <div class="flex items-start gap-3 rounded-2xl border border-dashed border-slate-200 bg-slate-50/80 px-4 py-4">
                        <span class="flex size-8 shrink-0 items-center justify-center rounded-xl bg-white text-slate-400 ring-1 ring-slate-200">
                            <x-icon name="lock" class="size-4" />
                        </span>
                        <div class="min-w-0">
                            <p class="text-[0.8rem] font-semibold text-slate-600">{{ __('Sin acceso al sistema') }}</p>
                            <p class="mt-0.5 text-[0.74rem] leading-relaxed text-slate-400">
                                {{ __('El empleado quedará registrado en el directorio del personal, pero no podrá iniciar sesión.') }}
                            </p>
                        </div>
                    </div>
                </div>
            </section>
        </div>

        {{-- Vista previa / acciones (escritorio) --}}
        <aside class="hidden lg:block">
            <div class="sticky top-24 space-y-4">
                <section class="relative overflow-hidden rounded-[1.6rem] bg-gradient-to-br from-slate-950 via-primary-950 to-primary-700 p-5 text-primary-50 shadow-xl">
                    <div class="pointer-events-none absolute -top-16 -right-10 size-40 rounded-full bg-primary-500/30 blur-3xl"></div>
                    <div class="pointer-events-none absolute -bottom-20 -left-10 size-36 rounded-full bg-violet-500/25 blur-3xl"></div>

                    <div class="relative">
                        <p class="text-[0.6rem] font-semibold tracking-[0.22em] text-primary-300/80 uppercase">{{ __('Vista previa') }}</p>

                        <div class="mt-4 flex items-center gap-3">
                            <span class="flex size-14 shrink-0 items-center justify-center overflow-hidden rounded-2xl bg-white/10 ring-2 ring-white/15">
                                <img
                                    data-photo-preview
                                    @if ($photoUrl) src="{{ $photoUrl }}" @endif
                                    alt=""
                                    @class(['hidden' => ! $photoUrl, 'size-full object-cover'])
                                >
                                <span data-photo-initials @class(['hidden' => (bool) $photoUrl, 'text-lg font-semibold text-white'])>{{ $initials }}</span>
                            </span>
                            <div class="min-w-0">
                                <p data-preview-name class="truncate text-[0.95rem] font-semibold text-white">
                                    {{ $values['name'] ?: __('Nombre del empleado') }}
                                </p>
                                <p data-preview-position class="truncate text-[0.76rem] text-primary-200">
                                    {{ $values['position'] ?: __('Puesto') }}
                                </p>
                                <p class="mt-0.5 text-[0.68rem] text-primary-300/80">
                                    #<span data-preview-number>{{ $values['employee_number'] ?: '0000' }}</span>
                                </p>
                            </div>
                        </div>

                        <div class="mt-4 flex flex-wrap gap-1.5">
                            <span class="inline-flex items-center gap-1.5 rounded-full bg-white/10 px-2.5 py-1 text-[0.68rem] font-medium text-primary-100 ring-1 ring-white/10">
                                <x-icon name="clock" class="size-3" />
                                <span data-preview-schedule>{{ $scheduleLabel ?: __('Sin horario') }}</span>
                            </span>
                            <span class="inline-flex items-center gap-1.5 rounded-full bg-white/10 px-2.5 py-1 text-[0.68rem] font-medium text-primary-100 ring-1 ring-white/10">
                                <x-icon name="shield" class="size-3" />
                                <span data-preview-role>{{ $accessEnabled ? ($roleLabel ?: __('Sin rol')) : __('Sin acceso') }}</span>
                            </span>
                            <span class="inline-flex items-center gap-1.5 rounded-full bg-white/10 px-2.5 py-1 text-[0.68rem] font-medium text-primary-100 ring-1 ring-white/10">
                                <span class="size-1.5 rounded-full bg-emerald-400"></span>
                                <span data-preview-status>{{ $currentStatus === 'inactive' ? __('Inactivo') : __('Activo') }}</span>
                            </span>
                        </div>
                    </div>
                </section>

                <div class="flex flex-col gap-2">
                    <button
                        type="submit"
                        form="{{ $formId }}"
                        class="ios-button ios-button--primary w-full py-3"
                    >
                        <x-icon name="check" class="size-4" />
                        {{ $submitLabel }}
                    </button>
                    <a
                        href="{{ $cancelUrl }}"
                        class="ios-button ios-button--secondary w-full py-3"
                    >
                        {{ __('Cancelar') }}
                    </a>
                </div>
            </div>
        </aside>
    </form>
</div>

{{-- Acciones fijas en móvil --}}
<div class="fixed inset-x-0 bottom-0 z-30 border-t border-slate-200/80 bg-white/85 px-4 pt-3 pb-[calc(0.85rem+env(safe-area-inset-bottom))] backdrop-blur-xl lg:hidden">
    <div class="mx-auto flex max-w-3xl items-center gap-3">
        <a
            href="{{ $cancelUrl }}"
            class="flex-1 rounded-2xl border border-slate-200 bg-white px-4 py-3 text-center text-sm font-semibold text-slate-600 transition hover:bg-slate-50"
        >
            {{ __('Cancelar') }}
        </a>
        <button
            type="submit"
            form="{{ $formId }}"
            class="flex-[1.5] rounded-2xl bg-primary-600 px-4 py-3 text-center text-sm font-semibold text-white shadow-lg shadow-primary-600/25 transition hover:bg-primary-500 active:scale-[0.99]"
        >
            {{ $submitLabel }}
        </button>
    </div>
</div>

@push('scripts')
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const form = document.getElementById(@js($formId));

            if (!form) {
                return;
            }

            const accessInput = form.querySelector('#has_system_access');
            const accessFields = form.querySelector('[data-access-fields]');
            const accessOff = form.querySelector('[data-access-off]');
            const stateLabel = form.querySelector('[data-access-state]');
            const photoInput = form.querySelector('#photo');
            const photoError = form.querySelector('[data-photo-error]');
            const removePhoto = form.querySelector('[data-photo-remove]');
            const removeInput = form.querySelector('[data-photo-remove-input]');
            const previews = document.querySelectorAll('[data-photo-preview]');
            const initials = document.querySelectorAll('[data-photo-initials]');
            const hadPhoto = @js((bool) $photoUrl);

            let photoUrl = null;

            const setRemoveFlag = (value) => {
                if (removeInput) {
                    removeInput.value = value ? '1' : '0';
                }
            };

            const syncAccess = () => {
                const enabled = Boolean(accessInput && accessInput.checked);

                if (accessFields) {
                    accessFields.classList.toggle('hidden', !enabled);
                }

                if (accessOff) {
                    accessOff.classList.toggle('hidden', enabled);
                }

                if (stateLabel) {
                    stateLabel.textContent = enabled ? 'Habilitado' : 'Deshabilitado';
                    stateLabel.classList.toggle('text-emerald-600', enabled);
                    stateLabel.classList.toggle('text-slate-400', !enabled);
                }

                // Se consulta en vivo porque las islas de Element Plus
                // crean sus inputs después de DOMContentLoaded.
                form.querySelectorAll('[data-access-required]').forEach((field) => {
                    if (enabled) {
                        field.setAttribute('required', 'required');
                    } else {
                        field.removeAttribute('required');
                    }
                });

                // La contraseña opcional no viaja si el acceso está apagado.
                form.querySelectorAll('[data-access-optional]').forEach((field) => {
                    field.disabled = !enabled;
                });
            };

            const initialsFor = (value) =>
                (value || '')
                    .trim()
                    .split(/\s+/)
                    .filter(Boolean)
                    .slice(0, 2)
                    .map((part) => part.charAt(0).toUpperCase())
                    .join('') || '?';

            const paintPhoto = (url) => {
                previews.forEach((image) => {
                    if (url) {
                        image.src = url;
                        image.classList.remove('hidden');
                    } else {
                        image.removeAttribute('src');
                        image.classList.add('hidden');
                    }
                });

                initials.forEach((element) => element.classList.toggle('hidden', Boolean(url)));

                if (removePhoto) {
                    removePhoto.classList.toggle('hidden', !url);
                }
            };

            const setText = (selector, value) => {
                document.querySelectorAll(selector).forEach((element) => {
                    element.textContent = value;
                });
            };

            const fieldByName = (name) => form.querySelector(`[name="${name}"]`);

            // Devuelve la etiqueta visible del valor actual, ya venga de un
            // select nativo o de una isla de Element Plus (data-label).
            const labelOf = (element) => {
                if (!element || !element.value) {
                    return '';
                }

                const fromDataset = (element.dataset?.label || '').trim();

                if (fromDataset) {
                    return fromDataset;
                }

                const option = element.selectedOptions && element.selectedOptions[0];

                return option ? option.textContent.trim() : '';
            };

            const syncPreview = () => {
                const nameField = fieldByName('name');
                const positionField = fieldByName('position');
                const numberField = fieldByName('employee_number');
                const scheduleField = fieldByName('schedule_id');
                const roleField = fieldByName('role_id');
                const statusField = form.querySelector('[name="status"]:checked');
                const hasAccess = Boolean(accessInput && accessInput.checked);

                const name = nameField ? nameField.value.trim() : '';
                const position = positionField ? positionField.value.trim() : '';
                const number = numberField ? numberField.value.trim() : '';

                setText('[data-preview-name]', name || 'Nombre del empleado');
                setText('[data-preview-position]', position || 'Puesto');
                setText('[data-preview-number]', number || '0000');
                setText('[data-preview-schedule]', labelOf(scheduleField) || 'Sin horario');
                setText('[data-preview-role]', hasAccess ? labelOf(roleField) || 'Sin rol' : 'Sin acceso');
                setText('[data-preview-status]', statusField && statusField.value === 'inactive' ? 'Inactivo' : 'Activo');

                if (!photoUrl) {
                    initials.forEach((element) => {
                        element.textContent = initialsFor(name);
                    });
                }
            };

            const employeeNumberField = fieldByName('employee_number');

            if (employeeNumberField) {
                employeeNumberField.addEventListener('input', () => {
                    const digits = employeeNumberField.value.replace(/\D+/g, '');

                    if (digits !== employeeNumberField.value) {
                        employeeNumberField.value = digits;
                    }
                });
            }

            if (accessInput) {
                accessInput.addEventListener('change', () => {
                    syncAccess();
                    syncPreview();
                });
            }

            form.addEventListener('input', syncPreview);
            form.addEventListener('change', syncPreview);

            const showPhotoError = (message) => {
                if (!photoError) {
                    return;
                }

                photoError.textContent = message;
                photoError.classList.toggle('hidden', message === '');
            };

            if (photoInput) {
                photoInput.addEventListener('change', () => {
                    const file = photoInput.files && photoInput.files[0];

                    showPhotoError('');

                    if (!file) {
                        return;
                    }

                    if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type)) {
                        photoInput.value = '';
                        showPhotoError('La imagen debe ser JPG, PNG o WEBP.');

                        return;
                    }

                    if (file.size > 2 * 1024 * 1024) {
                        photoInput.value = '';
                        showPhotoError('La imagen no debe pesar más de 2 MB.');

                        return;
                    }

                    if (photoUrl) {
                        URL.revokeObjectURL(photoUrl);
                    }

                    photoUrl = URL.createObjectURL(file);
                    setRemoveFlag(false);
                    paintPhoto(photoUrl);
                    syncPreview();
                });
            }

            if (removePhoto) {
                removePhoto.addEventListener('click', () => {
                    if (photoUrl) {
                        URL.revokeObjectURL(photoUrl);
                        photoUrl = null;
                    }

                    if (photoInput) {
                        photoInput.value = '';
                    }

                    setRemoveFlag(hadPhoto);
                    paintPhoto(null);
                    syncPreview();
                });
            }

            syncAccess();
            syncPreview();
        });
    </script>
@endpush

