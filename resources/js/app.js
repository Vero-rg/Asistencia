const islands = document.querySelectorAll('[data-vue-component]');

if (islands.length > 0) {
    import('./vue/islands')
        .then(({ mountIslands }) => mountIslands(islands))
        .catch((error) => console.error('[Vue] No se pudo cargar Element Plus.', error));
}

document.querySelectorAll('[data-toggle-password]').forEach((button) => {
    button.addEventListener('click', () => {
        const input = button.parentElement?.querySelector('[data-password-input]');

        if (!input) {
            return;
        }

        const showPassword = input.type === 'password';

        input.type = showPassword ? 'text' : 'password';
        button.setAttribute('aria-pressed', showPassword ? 'true' : 'false');
    });
});
