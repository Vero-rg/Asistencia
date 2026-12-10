@props(['tone' => 'success'])

@php
    $tones = [
        'success' => [
            'icon' => 'check-circle',
            'iconClass' => 'bg-emerald-50 text-emerald-600',
            'ring' => 'ring-emerald-200/70',
        ],
        'error' => [
            'icon' => 'incidents',
            'iconClass' => 'bg-rose-50 text-rose-600',
            'ring' => 'ring-rose-200/70',
        ],
        'warning' => [
            'icon' => 'bell',
            'iconClass' => 'bg-amber-50 text-amber-600',
            'ring' => 'ring-amber-200/70',
        ],
    ];

    $tone = $tones[$tone] ?? $tones['success'];
@endphp

<div {{ $attributes->merge(['class' => 'flex items-start gap-3 rounded-2xl bg-white/90 px-4 py-3 text-sm font-medium text-slate-700 shadow-sm ring-1 backdrop-blur ' . $tone['ring']]) }}>
    <span class="flex size-8 shrink-0 items-center justify-center rounded-xl {{ $tone['iconClass'] }}">
        <x-icon :name="$tone['icon']" class="size-4" />
    </span>
    <div class="min-w-0 flex-1 self-center">{{ $slot }}</div>
</div>
