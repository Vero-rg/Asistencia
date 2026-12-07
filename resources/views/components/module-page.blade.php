@props([
    'title',
    'description' => null,
    'icon' => 'home',
    'vue' => 'module-placeholder',
    'vueProps' => [],
    'hideDescriptionOnMobile' => false,
])

<div {{ $attributes->merge(['class' => 'mx-auto w-full max-w-7xl space-y-6']) }}>
    <div class="flex items-start gap-3 sm:gap-4">
        <span class="flex size-9 shrink-0 items-center justify-center rounded-xl bg-indigo-50 text-indigo-600 sm:size-11">
            <x-icon :name="$icon" class="size-4 sm:size-5" />
        </span>
        <div class="min-w-0">
            <h1 class="text-xl font-semibold tracking-tight text-slate-900 sm:text-2xl">{{ $title }}</h1>
            @if ($description)
                <p @class([
                    'mt-1 max-w-4xl text-sm text-pretty text-slate-500',
                    'hidden sm:block' => $hideDescriptionOnMobile,
                ])>{{ $description }}</p>
            @endif
        </div>
    </div>

    <div
        data-vue-component="{{ $vue }}"
        data-props="{{ json_encode($vueProps, JSON_UNESCAPED_UNICODE) }}"
    ></div>
</div>
