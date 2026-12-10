@props(['navigation' => []])

<nav {{ $attributes->merge(['class' => 'space-y-7']) }} data-sidebar-nav>
    @foreach ($navigation as $group)
        <div data-sidebar-group>
            @if ($group['label'])
                <p class="mb-2 flex items-center gap-2 px-3 text-[0.6rem] font-semibold uppercase tracking-[0.2em] text-slate-500">
                    <span data-sidebar-label>{{ __($group['label']) }}</span>
                    <span class="h-px flex-1 bg-gradient-to-r from-white/10 to-transparent"></span>
                </p>
            @endif

            <ul class="space-y-1">
                @foreach ($group['items'] as $item)
                    @php($active = request()->routeIs($item['match']))
                    <li>
                        <a
                            href="{{ route($item['route']) }}"
                            @if ($item['target'] ?? null) target="{{ $item['target'] }}" rel="noopener" @endif
                            @if ($active) aria-current="page" @endif
                            data-sidebar-link
                            data-sidebar-tooltip="{{ __($item['label']) }}"
                            @class([
                                'group relative flex items-center gap-3 rounded-xl px-2.5 py-2 text-sm font-medium transition duration-150',
                                'bg-gradient-to-r from-indigo-500/25 via-indigo-500/10 to-transparent text-white ring-1 ring-inset ring-indigo-400/25' => $active,
                                'text-slate-400 hover:bg-white/5 hover:text-white' => ! $active,
                            ])
                        >
                            @if ($active)
                                <span class="absolute top-1/2 -left-0.5 h-7 w-[3px] -translate-y-1/2 rounded-full bg-gradient-to-b from-indigo-300 to-violet-400"></span>
                            @endif

                            <span
                                @class([
                                    'flex size-8 shrink-0 items-center justify-center rounded-lg transition',
                                    'bg-indigo-500/20 text-indigo-200 ring-1 ring-inset ring-indigo-400/30' => $active,
                                    'bg-white/[0.04] text-slate-400 group-hover:bg-white/10 group-hover:text-slate-200' => ! $active,
                                ])
                            >
                                <x-icon :name="$item['icon']" class="size-[1.05rem]" />
                            </span>

                            <span class="truncate" data-sidebar-label>{{ __($item['label']) }}</span>
                        </a>
                    </li>
                @endforeach
            </ul>
        </div>
    @endforeach
</nav>
