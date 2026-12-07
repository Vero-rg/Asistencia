@props([
    'label',
    'name' => null,
    'hint' => null,
])

<div {{ $attributes->merge(['class' => 'grid gap-1.5 px-5 py-3.5 sm:grid-cols-[minmax(0,9.5rem)_minmax(0,1fr)] sm:items-start sm:gap-4']) }}>
    <label
        @if ($name) for="{{ $name }}" @endif
        class="text-[0.82rem] font-semibold text-slate-700 sm:pt-2.5"
    >{{ $label }}</label>

    <div class="min-w-0">
        {{ $slot }}

        @if ($hint)
            <p class="mt-1.5 text-[0.72rem] leading-relaxed text-slate-400">{{ $hint }}</p>
        @endif

        @if ($name)
            @error($name)
                <p class="mt-1.5 text-[0.74rem] font-medium text-rose-600">{{ $message }}</p>
            @enderror
        @endif
    </div>
</div>
