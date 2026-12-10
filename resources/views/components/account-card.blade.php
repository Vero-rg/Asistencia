@props(['user' => null, 'role' => null])

@php
    $user ??= auth()->user();
    $roleLabel = $role ?: ($user?->role?->name ?? __('Sin rol asignado'));
    $accountName = $user?->name ?? __('Invitado');
    $accountInitials = $user?->initials() ?? '?';
    $accountPhoto = $user?->photoUrl();
@endphp

<div data-sidebar-account {{ $attributes->merge(['class' => 'relative rounded-2xl bg-white/[0.04] p-2 ring-1 ring-inset ring-white/10']) }}>
    {{-- Vista amplia: barra expandida y cajón móvil. --}}
    <div class="flex items-center gap-2.5 px-1 py-1" data-sidebar-account-head>
        <span class="flex size-9 shrink-0 items-center justify-center overflow-hidden rounded-full bg-gradient-to-br from-indigo-400 to-violet-600 text-[0.7rem] font-bold text-white ring-2 ring-white/10">
            @if ($accountPhoto)
                <img src="{{ $accountPhoto }}" alt="{{ $accountName }}" class="size-full object-cover">
            @else
                {{ $accountInitials }}
            @endif
        </span>

        <div class="min-w-0 flex-1" data-sidebar-label>
            <p class="truncate text-sm font-semibold text-white">{{ $accountName }}</p>
            <p class="truncate text-[0.7rem] text-slate-400">{{ __($roleLabel) }}</p>
        </div>
    </div>

    <div class="mt-2 grid grid-cols-2 gap-2" data-sidebar-account-actions>
        <a
            href="{{ route('profile.show') }}"
            data-sidebar-action
            class="flex items-center justify-center gap-1.5 rounded-lg bg-white/5 px-2 py-1.5 text-[0.7rem] font-medium text-slate-300 transition hover:bg-white/10 hover:text-white"
        >
            <x-icon name="user" class="size-3.5" />
            <span data-sidebar-label>{{ __('Mi perfil') }}</span>
        </a>

        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button
                type="submit"
                data-sidebar-action
                class="flex w-full items-center justify-center gap-1.5 rounded-lg bg-white/5 px-2 py-1.5 text-[0.7rem] font-medium text-slate-300 transition hover:bg-rose-500/15 hover:text-rose-200"
            >
                <x-icon name="logout" class="size-3.5" />
                <span data-sidebar-label>{{ __('Salir') }}</span>
            </button>
        </form>
    </div>

    {{-- Modo iconos: solo el avatar; al pulsarlo abre la tarjetita de cuenta. --}}
    <button
        type="button"
        data-account-trigger
        aria-haspopup="dialog"
        aria-expanded="false"
        aria-label="{{ __('Abrir menú de cuenta') }}"
        title="{{ $accountName }}"
        class="account-trigger"
    >
        <span class="account-trigger__avatar">
            @if ($accountPhoto)
                <img src="{{ $accountPhoto }}" alt="{{ $accountName }}">
            @else
                {{ $accountInitials }}
            @endif
        </span>
    </button>

    {{--
        Tarjetita de cuenta. El script de la barra la mueve al final del <body>
        para que no la recorte el `overflow-hidden` de la barra lateral.
    --}}
    <div class="account-popover" data-account-popover role="dialog" aria-label="{{ __('Tu cuenta') }}" inert>
        <p class="account-popover__eyebrow">{{ __('Tu cuenta') }}</p>

        <div class="account-popover__head">
            <span class="account-popover__avatar">
                @if ($accountPhoto)
                    <img src="{{ $accountPhoto }}" alt="{{ $accountName }}">
                @else
                    {{ $accountInitials }}
                @endif
            </span>

            <span class="min-w-0">
                <span class="account-popover__name">{{ $accountName }}</span>
                <span class="account-popover__role">{{ __($roleLabel) }}</span>
            </span>
        </div>

        <div class="account-popover__actions">
            <a href="{{ route('profile.show') }}" class="account-popover__item">
                <x-icon name="user" />
                <span class="account-popover__item-label">{{ __('Mi perfil') }}</span>
                <x-icon name="chevron-right" class="account-popover__chevron" />
            </a>

            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="account-popover__item account-popover__item--danger">
                    <x-icon name="logout" />
                    <span class="account-popover__item-label">{{ __('Cerrar sesión') }}</span>
                    <x-icon name="chevron-right" class="account-popover__chevron" />
                </button>
            </form>
        </div>
    </div>
</div>
