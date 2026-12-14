@props(['compact' => false])

{{-- Lockup de marca: usa el nombre real de la aplicación. --}}
<div {{ $attributes->merge(['class' => 'auth-lockup' . ($compact ? ' auth-lockup--compact' : '')]) }}>
    <span class="auth-lockup__mark" aria-hidden="true">
        <x-icon name="calendar-clock" />
    </span>
    <span class="auth-lockup__text">
        <span class="auth-lockup__name">{{ config('app.name', 'Asistencia') }}</span>
        <span class="auth-lockup__hint">Control de asistencia</span>
    </span>
</div>
