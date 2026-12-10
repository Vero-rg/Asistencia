@props([
    'component',
    'props' => [],
])

{{-- Monta una isla Vue (Element Plus) en medio de una vista Blade. --}}
<div
    data-vue-component="{{ $component }}"
    data-props="{{ json_encode($props, JSON_UNESCAPED_UNICODE) }}"
    {{ $attributes }}
></div>
