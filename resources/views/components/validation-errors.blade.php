@if ($errors->any())
    <div {{ $attributes->merge(['class' => 'auth-alert', 'role' => 'alert']) }}>
        <span class="auth-alert__icon" aria-hidden="true">
            <x-icon name="incidents" />
        </span>

        <div>
            <p class="auth-alert__title">
                {{ $errors->count() > 1 ? 'Revisa la información:' : 'No pudimos continuar' }}
            </p>

            <ul class="auth-alert__list">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    </div>
@endif

