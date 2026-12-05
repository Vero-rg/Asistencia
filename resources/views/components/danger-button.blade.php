<button {{ $attributes->merge(['type' => 'button', 'class' => 'inline-flex items-center justify-center gap-2 rounded-xl bg-rose-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm shadow-rose-600/25 transition hover:bg-rose-500 focus:outline-none focus-visible:ring-4 focus-visible:ring-rose-500/25 active:bg-rose-700 disabled:cursor-not-allowed disabled:opacity-60']) }}>
    {{ $slot }}
</button>
