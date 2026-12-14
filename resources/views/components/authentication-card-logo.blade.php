@props(['compact' => true])

{{-- La marca sólo se ve en la tarjeta cuando no hay panel lateral (móvil). --}}
<a href="{{ url('/') }}" class="auth-lockup" aria-label="{{ config('app.name', 'Asistencia') }}">
    <span class="auth-lockup__mark" aria-hidden="true">
        <x-icon name="calendar-clock" />
    </span>
    <span class="auth-lockup__text">
        <span class="auth-lockup__name">{{ config('app.name', 'Asistencia') }}</span>
        <span class="auth-lockup__hint">Control de asistencia</span>
    </span>
</a>

