@props(['id' => null, 'maxWidth' => null])

<x-modal :id="$id" :maxWidth="$maxWidth" {{ $attributes }}>
    <div class="px-6 py-5">
        <h2 class="text-lg font-semibold tracking-tight text-slate-900">
            {{ $title }}
        </h2>

        <div class="mt-2 text-sm text-slate-600">
            {{ $content }}
        </div>
    </div>

    <div class="flex flex-row justify-end gap-3 border-t border-slate-100 bg-slate-50/70 px-6 py-4">
        {{ $footer }}
    </div>
</x-modal>
