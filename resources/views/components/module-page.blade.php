@props([
    'title',
    'description' => null,
    'icon' => 'home',
    'vue' => 'module-placeholder',
    'vueProps' => [],
])

<div {{ $attributes->merge(['class' => 'mx-auto w-full max-w-7xl space-y-6']) }}>
    <div class="flex items-start gap-4">
        <span class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-indigo-50 text-indigo-600">
            <x-icon :name="$icon" class="size-5" />
        </span>
        <div>
            <h1 class="text-2xl font-semibold tracking-tight text-slate-900">{{ $title }}</h1>
            @if ($description)
                <p class="mt-1 max-w-2xl text-sm text-slate-500">{{ $description }}</p>
            @endif
        </div>
    </div>

    <div
        data-vue-component="{{ $vue }}"
        data-props="{{ json_encode($vueProps, JSON_UNESCAPED_UNICODE) }}"
    ></div>
</div>
