<x-layouts.app :title="__('Mi perfil')">
    @push('styles')
        @livewireStyles
    @endpush

    @push('scripts')
        @livewireScripts
    @endpush

    @php($profileUser = auth()->user())

    <div class="mx-auto w-full max-w-5xl space-y-6">
        <section class="relative overflow-hidden rounded-3xl bg-gradient-to-br from-slate-950 via-indigo-950 to-indigo-700 p-6 text-indigo-50 shadow-xl sm:p-8">
            <div class="pointer-events-none absolute -top-24 -right-16 size-64 rounded-full bg-indigo-500/25 blur-3xl"></div>
            <div class="pointer-events-none absolute -bottom-24 left-1/3 size-56 rounded-full bg-violet-500/20 blur-3xl"></div>

            <div class="relative flex flex-col gap-6 sm:flex-row sm:items-center">
                <img
                    src="{{ $profileUser->profile_photo_url }}"
                    alt="{{ $profileUser->name }}"
                    class="size-20 shrink-0 rounded-3xl object-cover ring-4 ring-white/15 sm:size-24"
                >

                <div class="min-w-0 flex-1">
                    <p class="text-[0.65rem] font-semibold tracking-[0.2em] text-indigo-300 uppercase">
                        {{ __('Mi cuenta') }}
                    </p>

                    <h1 class="mt-1.5 truncate text-2xl font-semibold tracking-tight text-white sm:text-3xl">
                        {{ $profileUser->name }}
                    </h1>

                    <div class="mt-2 flex flex-wrap items-center gap-x-3 gap-y-1 text-sm text-indigo-200">
                        <span class="inline-flex items-center gap-1.5">
                            <x-icon name="briefcase" class="size-4 text-indigo-300" />
                            {{ $profileUser->position ?? __('Sin puesto registrado') }}
                        </span>

                        <span class="hidden text-indigo-400/60 sm:inline">·</span>

                        <span class="inline-flex min-w-0 items-center gap-1.5">
                            <x-icon name="mail" class="size-4 shrink-0 text-indigo-300" />
                            <span class="truncate">{{ $profileUser->email }}</span>
                        </span>
                    </div>
                </div>
            </div>

            <div class="relative mt-5 flex flex-wrap gap-2">
                <span class="inline-flex items-center gap-1.5 rounded-full bg-white/10 px-3 py-1 text-xs font-medium text-indigo-100 ring-1 ring-white/10">
                    <x-icon name="shield" class="size-3.5" />
                    {{ $profileUser->role?->name ?? __('Sin rol asignado') }}
                </span>

                <span class="inline-flex items-center gap-1.5 rounded-full bg-white/10 px-3 py-1 text-xs font-medium text-indigo-100 ring-1 ring-white/10">
                    <span @class([
                        'size-1.5 rounded-full',
                        'bg-emerald-400' => $profileUser->isActive(),
                        'bg-rose-400' => ! $profileUser->isActive(),
                    ])></span>
                    {{ $profileUser->statusLabel() }}
                </span>

                <span class="inline-flex items-center gap-1.5 rounded-full bg-white/10 px-3 py-1 text-xs font-medium text-indigo-100 ring-1 ring-white/10">
                    <x-icon name="calendar-clock" class="size-3.5" />
                    {{ $profileUser->schedule?->name ?? __('Sin horario asignado') }}
                </span>

                @if ($profileUser->last_login_at)
                    <span class="inline-flex items-center gap-1.5 rounded-full bg-white/10 px-3 py-1 text-xs font-medium text-indigo-100 ring-1 ring-white/10">
                        <x-icon name="log-in" class="size-3.5" />
                        {{ __('Último acceso') }} {{ $profileUser->last_login_at->format('d/m/Y H:i') }}
                    </span>
                @endif
            </div>
        </section>

        <div class="grid grid-cols-1 gap-6 xl:grid-cols-2 xl:items-start">
            @if (Laravel\Fortify\Features::canUpdateProfileInformation())
                @livewire('profile.update-profile-information-form')
            @endif

            @if (Laravel\Fortify\Features::enabled(Laravel\Fortify\Features::updatePasswords()))
                @livewire('profile.update-password-form')
            @endif
        </div>

        @if (Laravel\Fortify\Features::canManageTwoFactorAuthentication())
            @livewire('profile.two-factor-authentication-form')
        @endif

        @livewire('profile.logout-other-browser-sessions-form')

        @if (Laravel\Jetstream\Jetstream::hasAccountDeletionFeatures())
            @livewire('profile.delete-user-form')
        @endif
    </div>
</x-layouts.app>
