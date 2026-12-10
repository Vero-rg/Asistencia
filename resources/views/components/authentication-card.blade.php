<div class="auth-card">
    @isset($logo)
        <div class="auth-card__brand">
            {{ $logo }}
        </div>
    @endisset

    {{ $slot }}
</div>

