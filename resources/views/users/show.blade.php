<x-layouts.app :title="__('Ficha del usuario')">
    <div class="mx-auto w-full max-w-6xl space-y-4 sm:space-y-6">
        {{-- Barra de acciones --}}
        <div class="flex flex-wrap items-center justify-between gap-3">
            <a href="{{ $detail['index_url'] }}" class="ios-pill">
                <x-icon name="arrow-left" class="size-4" />
                {{ __('Volver al listado') }}
            </a>

            <div class="flex w-full flex-wrap items-center gap-2 sm:w-auto">
                <a
                    href="{{ $detail['edit_url'] }}"
                    class="ios-button ios-button--primary flex-1 sm:flex-none"
                >
                    <x-icon name="pencil" class="size-4 shrink-0" />
                    <span class="sm:hidden">{{ __('Editar') }}</span>
                    <span class="hidden sm:inline">{{ __('Editar usuario') }}</span>
                </a>

                @unless ($detail['is_self'])
                    <form
                        method="POST"
                        action="{{ $detail['delete_url'] }}"
                        class="min-w-0 flex-1 sm:flex-none"
                        onsubmit="return confirm(@js(__('Se eliminará la cuenta de :name. Esta acción no se puede deshacer.', ['name' => $user->name])));"
                    >
                        @csrf
                        @method('DELETE')

                        <button type="submit" class="ios-button ios-button--danger w-full">
                            <x-icon name="trash" class="size-4 shrink-0" />
                            <span class="sm:hidden">{{ __('Eliminar') }}</span>
                            <span class="hidden sm:inline">{{ __('Eliminar usuario') }}</span>
                        </button>
                    </form>
                @endunless
            </div>
        </div>

        {{-- Mensajes de sesión --}}
        @if (session('status'))
            <x-ios-alert tone="success">{{ session('status') }}</x-ios-alert>
        @endif

        @if (session('error'))
            <x-ios-alert tone="error">{{ session('error') }}</x-ios-alert>
        @endif

        {{-- Contraseña temporal recién generada --}}
        @if (session('generated_password'))
            <div class="overflow-hidden rounded-2xl border border-amber-200/80 bg-gradient-to-br from-amber-50 via-white to-white px-4 py-4 shadow-sm">
                <div class="flex items-start gap-3">
                    <span class="flex size-9 shrink-0 items-center justify-center rounded-xl bg-amber-100 text-amber-600">
                        <x-icon name="key" class="size-4" />
                    </span>
                    <div class="min-w-0 flex-1">
                        <p class="text-sm font-semibold text-slate-900">{{ __('Contraseña temporal generada') }}</p>
                        <p class="mt-0.5 text-[0.78rem] leading-relaxed text-slate-500">
                            {{ __('Compártela con el empleado: por seguridad no volverá a mostrarse.') }}
                        </p>
                        <div class="mt-3 flex flex-wrap items-center gap-2">
                            <code
                                data-generated-password
                                class="rounded-xl border border-dashed border-amber-300 bg-white px-3 py-2 font-mono text-[0.9rem] font-semibold tracking-[0.08em] text-slate-800"
                            >{{ session('generated_password') }}</code>
                            <button
                                type="button"
                                data-copy-password
                                class="inline-flex items-center gap-1.5 rounded-xl bg-slate-900 px-3 py-2 text-[0.75rem] font-semibold text-white transition hover:bg-slate-700"
                            >
                                <x-icon name="copy" class="size-3.5" />
                                <span data-copy-label>{{ __('Copiar') }}</span>
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        @endif

        {{-- Identidad del empleado --}}
        <section class="relative overflow-hidden rounded-[1.75rem] bg-gradient-to-br from-slate-950 via-indigo-950 to-indigo-700 p-4 text-indigo-50 shadow-xl sm:p-8">
            <div class="pointer-events-none absolute -top-24 -right-16 size-64 rounded-full bg-indigo-500/25 blur-3xl"></div>
            <div class="pointer-events-none absolute -bottom-24 left-1/4 size-56 rounded-full bg-violet-500/20 blur-3xl"></div>

            <div class="relative flex flex-col gap-4 sm:flex-row sm:items-center sm:gap-6">
                @if ($detail['photo_url'])
                    <img
                        src="{{ $detail['photo_url'] }}"
                        alt="{{ $detail['name'] }}"
                        class="size-16 shrink-0 rounded-2xl object-cover ring-4 ring-white/10 sm:size-24 sm:rounded-3xl"
                    >
                @else
                    <span class="flex size-16 shrink-0 items-center justify-center rounded-2xl bg-white/10 text-xl font-semibold text-white ring-4 ring-white/10 sm:size-24 sm:rounded-3xl sm:text-3xl">
                        {{ $detail['initials'] }}
                    </span>
                @endif

                <div class="min-w-0 flex-1">
                    <div class="flex flex-wrap items-center gap-2">
                        <h1 class="min-w-0 break-words text-xl font-semibold tracking-tight text-white sm:text-3xl">
                            {{ $detail['name'] }}
                        </h1>

                        <span @class([
                            'inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-semibold',
                            'bg-emerald-400/15 text-emerald-200 ring-1 ring-emerald-300/30' => $user->isActive(),
                            'bg-white/10 text-indigo-200 ring-1 ring-white/15' => ! $user->isActive(),
                        ])>
                            <span class="size-1.5 rounded-full {{ $user->isActive() ? 'bg-emerald-400' : 'bg-slate-400' }}"></span>
                            {{ $detail['status_label'] }}
                        </span>

                        @if ($detail['is_self'])
                            <span class="inline-flex items-center rounded-full bg-white/10 px-2.5 py-1 text-xs font-semibold text-indigo-100 ring-1 ring-white/15">
                                {{ __('Tú') }}
                            </span>
                        @endif
                    </div>

                    <p class="mt-1 text-sm text-indigo-200">
                        {{ $detail['position'] ?? __('Sin puesto registrado') }}
                        <span class="text-indigo-400/60">·</span>
                        {{ __('Núm. empleado') }} #{{ $detail['employee_number'] ?? '—' }}
                    </p>

                    <div class="mt-3 flex flex-wrap gap-1.5 sm:mt-4 sm:gap-2">
                        <span class="inline-flex items-center gap-1.5 rounded-full bg-white/10 px-2.5 py-1 text-[0.68rem] font-medium text-indigo-100 ring-1 ring-white/10 sm:px-3 sm:text-xs">
                            <x-icon name="clock" class="size-3.5" />
                            {{ $detail['schedule_name'] ?? __('Sin horario') }}
                        </span>

                        <span class="inline-flex items-center gap-1.5 rounded-full bg-white/10 px-2.5 py-1 text-[0.68rem] font-medium text-indigo-100 ring-1 ring-white/10 sm:px-3 sm:text-xs">
                            <x-icon name="calendar" class="size-3.5" />
                            {{ __('Ingreso') }} {{ $detail['hire_date_label'] ?? '—' }}
                        </span>

                        <span class="inline-flex items-center gap-1.5 rounded-full bg-white/10 px-2.5 py-1 text-[0.68rem] font-medium text-indigo-100 ring-1 ring-white/10 sm:px-3 sm:text-xs">
                            <x-icon name="shield" class="size-3.5" />
                            {{ $detail['role_name'] ?? __('Sin rol') }}
                        </span>
                    </div>
                </div>

                @if ($detail['last_login_label'])
                    <div class="hidden w-full shrink-0 rounded-2xl bg-white/10 px-4 py-3 ring-1 ring-white/10 sm:block sm:w-52">
                        <p class="text-[0.62rem] font-semibold uppercase tracking-widest text-indigo-200">
                            {{ __('Último acceso') }}
                        </p>
                        <p class="mt-1 text-sm font-semibold text-white">{{ $detail['last_login_label'] }}</p>
                        @if ($detail['last_login_ip'])
                            <p class="mt-0.5 text-xs text-indigo-200">{{ $detail['last_login_ip'] }}</p>
                        @endif
                    </div>
                @endif
            </div>
        </section>

        <div class="grid gap-4 sm:gap-6 lg:grid-cols-2">
            {{-- Datos laborales --}}
            <section class="ios-card p-4 sm:p-6">
                <header class="flex items-center gap-2.5">
                    <span class="flex size-9 items-center justify-center rounded-xl bg-indigo-50 text-indigo-600">
                        <x-icon name="briefcase" class="size-4" />
                    </span>
                    <h2 class="text-sm font-semibold text-slate-900">{{ __('Datos laborales') }}</h2>
                </header>

                <dl class="mt-2 divide-y divide-slate-100 text-[0.82rem] sm:mt-3 sm:text-sm">
                    <div class="flex items-start justify-between gap-4 py-2.5 sm:py-3">
                        <dt class="text-slate-500">{{ __('Puesto') }}</dt>
                        <dd class="text-right font-medium text-slate-900">{{ $detail['position'] ?? '—' }}</dd>
                    </div>

                    <div class="flex items-start justify-between gap-4 py-2.5 sm:py-3">
                        <dt class="text-slate-500">{{ __('Número de empleado') }}</dt>
                        <dd class="text-right font-medium text-slate-900">{{ $detail['employee_number'] ?? '—' }}</dd>
                    </div>

                    <div class="flex items-start justify-between gap-4 py-2.5 sm:py-3">
                        <dt class="text-slate-500">{{ __('Fecha de ingreso') }}</dt>
                        <dd class="text-right font-medium text-slate-900">{{ $detail['hire_date_label'] ?? '—' }}</dd>
                    </div>

                    <div class="flex items-start justify-between gap-4 py-2.5 sm:py-3">
                        <dt class="text-slate-500">{{ __('Estatus') }}</dt>
                        <dd class="text-right">
                            <span @class([
                                'inline-flex items-center rounded-full px-2.5 py-1 text-xs font-semibold',
                                'bg-emerald-50 text-emerald-700' => $user->isActive(),
                                'bg-slate-100 text-slate-600' => ! $user->isActive(),
                            ])>
                                {{ $detail['status_label'] }}
                            </span>
                        </dd>
                    </div>

                    <div class="flex items-start justify-between gap-4 py-2.5 sm:py-3">
                        <dt class="text-slate-500">{{ __('Horario') }}</dt>
                        <dd class="text-right font-medium text-slate-900">
                            {{ $detail['schedule_name'] ?? __('Sin horario asignado') }}
                        </dd>
                    </div>
                </dl>
            </section>

            {{-- Horario asignado --}}
            <section class="ios-card p-4 sm:p-6">
                <header class="flex items-center gap-2.5">
                    <span class="flex size-9 items-center justify-center rounded-xl bg-violet-50 text-violet-600">
                        <x-icon name="clock" class="size-4" />
                    </span>
                    <h2 class="text-sm font-semibold text-slate-900">{{ __('Horario asignado') }}</h2>
                </header>

                @if ($detail['schedule_name'])
                    <div class="mt-4 flex items-end justify-between gap-4">
                        <div>
                            <p class="text-lg font-semibold text-slate-900">{{ $detail['schedule_name'] }}</p>
                            <p class="mt-0.5 text-sm text-slate-500">{{ $detail['schedule_days_summary'] }}</p>
                        </div>
                        <div class="text-right">
                            <p class="text-2xl font-bold leading-none text-indigo-600">{{ $detail['schedule_weekly_hours'] }}</p>
                            <p class="mt-1 text-[0.62rem] font-semibold uppercase tracking-widest text-slate-400">
                                {{ __('por semana') }}
                            </p>
                        </div>
                    </div>

                    <div class="mt-3 flex flex-wrap gap-1.5 sm:mt-4 sm:gap-2">
                        <span class="inline-flex items-center gap-1.5 rounded-full bg-slate-100 px-3 py-1 text-xs font-medium text-slate-600">
                            {{ $detail['schedule_time_range'] }}
                        </span>
                        <span class="inline-flex items-center gap-1.5 rounded-full bg-slate-100 px-3 py-1 text-xs font-medium text-slate-600">
                            {{ $detail['schedule_working_days'] }} {{ __('día(s) laborable(s)') }}
                        </span>
                    </div>
                @else
                    <div class="mt-4 flex flex-col items-center justify-center gap-2 rounded-xl border border-dashed border-slate-200 bg-slate-50 px-4 py-8 text-center">
                        <x-icon name="clock" class="size-6 text-slate-300" />
                        <p class="text-sm font-medium text-slate-500">{{ __('Sin horario asignado') }}</p>
                        <p class="text-xs text-slate-400">{{ __('Asigna un horario para calcular entradas, salidas y retardos.') }}</p>
                    </div>
                @endif
            </section>

            {{-- Acceso al sistema --}}
            <section class="ios-card p-4 sm:p-6">
                <header class="flex items-center gap-2.5">
                    <span class="flex size-9 items-center justify-center rounded-xl bg-amber-50 text-amber-600">
                        <x-icon name="key" class="size-4" />
                    </span>
                    <h2 class="text-sm font-semibold text-slate-900">{{ __('Acceso al sistema') }}</h2>
                </header>

                @if ($detail['has_system_access'])
                    <dl class="mt-2 divide-y divide-slate-100 text-[0.82rem] sm:mt-3 sm:text-sm">
                        <div class="flex items-start justify-between gap-4 py-2.5 sm:py-3">
                            <dt class="text-slate-500">{{ __('Correo electrónico') }}</dt>
                            <dd class="break-all text-right font-medium text-slate-900">{{ $detail['email_label'] }}</dd>
                        </div>

                        <div class="flex items-start justify-between gap-4 py-2.5 sm:py-3">
                            <dt class="text-slate-500">{{ __('Rol') }}</dt>
                            <dd class="text-right font-medium text-slate-900">
                                {{ $detail['role_name'] ?? __('Sin rol') }}
                                @if ($detail['role_permissions_count'] > 0)
                                    <span class="ml-1 inline-flex items-center rounded-full bg-indigo-50 px-2 py-0.5 text-[0.62rem] font-semibold text-indigo-600">
                                        {{ $detail['role_permissions_count'] }} {{ __('permisos') }}
                                    </span>
                                @endif
                                @if ($detail['role_description'])
                                    <span class="mt-0.5 block text-xs font-normal text-slate-500">
                                        {{ $detail['role_description'] }}
                                    </span>
                                @endif
                            </dd>
                        </div>

                        <div class="flex items-start justify-between gap-4 py-2.5 sm:py-3">
                            <dt class="text-slate-500">{{ __('Correo verificado') }}</dt>
                            <dd class="text-right font-medium text-slate-900">
                                {{ $detail['email_verified_label'] ?? __('Pendiente') }}
                            </dd>
                        </div>
                    </dl>
                @else
                    <div class="mt-4 flex flex-col items-center justify-center gap-2 rounded-xl border border-dashed border-slate-200 bg-slate-50 px-4 py-8 text-center">
                        <x-icon name="lock" class="size-6 text-slate-300" />
                        <p class="text-sm font-medium text-slate-500">
                            {{ __('Este empleado no tiene acceso al sistema') }}
                        </p>
                        <p class="text-xs text-slate-400">
                            {{ __('No cuenta con correo, contraseña ni rol asignado.') }}
                        </p>
                    </div>
                @endif
            </section>

            {{-- Seguridad de la cuenta --}}
            <section class="ios-card p-4 sm:p-6">
                <header class="flex items-center gap-2.5">
                    <span class="flex size-9 items-center justify-center rounded-xl bg-emerald-50 text-emerald-600">
                        <x-icon name="check-circle" class="size-4" />
                    </span>
                    <h2 class="text-sm font-semibold text-slate-900">{{ __('Seguridad de la cuenta') }}</h2>
                </header>

                <dl class="mt-2 divide-y divide-slate-100 text-[0.82rem] sm:mt-3 sm:text-sm">
                    <div class="flex items-start justify-between gap-4 py-2.5 sm:py-3">
                        <dt class="text-slate-500">{{ __('Último acceso') }}</dt>
                        <dd class="text-right font-medium text-slate-900">
                            {{ $detail['last_login_label'] ?? __('Todavía no inicia sesión') }}
                            @if ($detail['last_login_ip'])
                                <span class="mt-0.5 block text-xs font-normal text-slate-500">{{ $detail['last_login_ip'] }}</span>
                            @endif
                        </dd>
                    </div>

                    <div class="flex items-start justify-between gap-4 py-2.5 sm:py-3">
                        <dt class="text-slate-500">{{ __('Autenticación en dos pasos') }}</dt>
                        <dd class="text-right font-medium text-slate-900">
                            {{ $detail['two_factor_enabled'] ? __('Activada') : __('Desactivada') }}
                        </dd>
                    </div>

                    <div class="flex items-start justify-between gap-4 py-2.5 sm:py-3">
                        <dt class="text-slate-500">{{ __('Correo verificado') }}</dt>
                        <dd class="text-right font-medium text-slate-900">
                            {{ $detail['email_verified_label'] ?? __('Pendiente') }}
                        </dd>
                    </div>
                </dl>
            </section>

            {{-- Registro --}}
            <section class="ios-card p-4 sm:p-6 lg:col-span-2">
                <header class="flex items-center gap-2.5">
                    <span class="flex size-9 items-center justify-center rounded-xl bg-slate-100 text-slate-600">
                        <x-icon name="home" class="size-4" />
                    </span>
                    <h2 class="text-sm font-semibold text-slate-900">{{ __('Registro') }}</h2>
                </header>

                <dl class="mt-3 grid gap-3 text-sm sm:grid-cols-2">
                    <div class="flex items-start justify-between gap-4 py-1">
                        <dt class="text-slate-500">{{ __('Creado') }}</dt>
                        <dd class="text-right font-medium text-slate-900">{{ $detail['created_label'] ?? '—' }}</dd>
                    </div>

                    <div class="flex items-start justify-between gap-4 py-1">
                        <dt class="text-slate-500">{{ __('Última actualización') }}</dt>
                        <dd class="text-right font-medium text-slate-900">{{ $detail['updated_label'] ?? '—' }}</dd>
                    </div>
                </dl>
            </section>
        </div>
    </div>

    @push('scripts')
        <script>
            document.addEventListener('DOMContentLoaded', () => {
                const button = document.querySelector('[data-copy-password]');
                const source = document.querySelector('[data-generated-password]');
                const label = document.querySelector('[data-copy-label]');

                if (!button || !source) {
                    return;
                }

                const markCopied = () => {
                    if (!label) {
                        return;
                    }

                    label.textContent = 'Copiado';

                    window.setTimeout(() => {
                        label.textContent = 'Copiar';
                    }, 2000);
                };

                const fallbackCopy = () => {
                    const range = document.createRange();
                    range.selectNodeContents(source);

                    const selection = window.getSelection();
                    selection.removeAllRanges();
                    selection.addRange(range);

                    try {
                        document.execCommand('copy');
                        markCopied();
                    } finally {
                        selection.removeAllRanges();
                    }
                };

                button.addEventListener('click', () => {
                    const value = (source.textContent || '').trim();

                    if (!value) {
                        return;
                    }

                    if (navigator.clipboard && window.isSecureContext) {
                        navigator.clipboard.writeText(value).then(markCopied).catch(fallbackCopy);

                        return;
                    }

                    fallbackCopy();
                });
            });
        </script>
    @endpush
</x-layouts.app>
