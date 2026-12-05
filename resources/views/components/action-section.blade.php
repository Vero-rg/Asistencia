<div {{ $attributes->merge(['class' => 'overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm']) }}>
    <div class="border-b border-slate-100 bg-slate-50/60 px-5 py-4 sm:px-6">
        <h3 class="text-base font-semibold tracking-tight text-slate-900">{{ $title }}</h3>

        @if (isset($description))
            <p class="mt-1 max-w-xl text-sm text-slate-500">{{ $description }}</p>
        @endif
    </div>

    <div class="px-5 py-5 sm:px-6">
        {{ $content }}
    </div>
</div>
