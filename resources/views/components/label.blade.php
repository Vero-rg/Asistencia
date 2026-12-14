@props(['value'])

<label {{ $attributes->merge(['class' => 'auth-field__label']) }}>
    {{ $value ?? $slot }}
</label>

