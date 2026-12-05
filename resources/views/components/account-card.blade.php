@props(['user' => null, 'role' => null])

@php
    $user ??= auth()->user();
    $roleLabel = $role ?: ($user?->role?->name ?? 'Sin rol asignado');
@endphp

<div {{ $attributes->merge(['class' => 'rounded-2xl bg-white/[0.04] p-3 ring-1 ring-inset ring-white/10']) }}>
    <div class="flex items-center gap-2.5">
        <span class="flex size-9 shrink-0 items-center justify-center rounded-full bg-gradient-to-br from-indigo-400 to-violet-600 text-[0.7rem] font-bold text-white ring-2 ring-white/10">
            {{ $user?->initials() ?? '?' }}
        </span>

        <div class="min-w-0 flex-1">
            <p class="truncate text-sm font-semibold text-white">{{ $user?->name }}</p>
            <p class="truncate text-[0.7rem] text-slate-400">{{ __($roleLabel) }}</p>
        </div>
    </div>

    <div class="mt-3 grid grid-cols-2 gap-2">
        <a
            href="{{ route('profile.show') }}"
            class="flex items-center justify-center gap-1.5 rounded-lg bg-white/5 px-2 py-1.5 text-[0.7rem] font-medium text-slate-300 transition hover:bg-white/10 hover:text-white"
        >
            <x-icon name="user" class="size-3.5" />
            {{ __('Mi perfil') }}
        </a>

        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button
                type="submit"
                class="flex w-full items-center justify-center gap-1.5 rounded-lg bg-white/5 px-2 py-1.5 text-[0.7rem] font-medium text-slate-300 transition hover:bg-rose-500/15 hover:text-rose-200"
            >
                <x-icon name="logout" class="size-3.5" />
                {{ __('Salir') }}
            </button>
        </form>
    </div>
</div>
