{{--
    Interruptor de tema claro/oscuro.
    El estado visual lo resuelve el CSS a partir de `html.dark`; el JS solo
    alterna la clase y recuerda la preferencia.
    - `compact`: botón circular con el icono del modo al que se puede cambiar.
    - Sin `compact`: fila amplia con título y descripción (cajón móvil).
--}}
@props(['compact' => false])

<button
    type="button"
    data-theme-toggle
    role="switch"
    aria-checked="false"
    aria-label="{{ __('Cambiar entre tema claro y oscuro') }}"
    title="{{ __('Cambiar tema') }}"
    {{ $attributes->merge(['class' => $compact ? 'theme-toggle theme-toggle--icon' : 'theme-toggle theme-toggle--row']) }}
>
    <span class="theme-toggle__glyphs" aria-hidden="true">
        <span class="theme-toggle__glyph theme-toggle__glyph--sun">
            <x-icon name="sun" />
        </span>
        <span class="theme-toggle__glyph theme-toggle__glyph--moon">
            <x-icon name="moon" />
        </span>
    </span>

    @unless ($compact)
        <span class="theme-toggle__text" aria-hidden="true">
            <span class="theme-toggle__title theme-toggle__title--to-dark">{{ __('Modo oscuro') }}</span>
            <span class="theme-toggle__title theme-toggle__title--to-light">{{ __('Modo claro') }}</span>
            <span class="theme-toggle__hint">{{ __('Cambiar apariencia') }}</span>
        </span>
    @endunless
</button>
