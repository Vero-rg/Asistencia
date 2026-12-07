const THEME_KEY = 'asistencia-theme';

const isDarkTheme = () => document.documentElement.classList.contains('dark');

/**
 * Aplica el tema en `<html>` y mantiene sincronizados los interruptores.
 */
const applyTheme = (theme, { persist = true } = {}) => {
    const dark = theme === 'dark';

    document.documentElement.classList.toggle('dark', dark);
    document.documentElement.dataset.theme = dark ? 'dark' : 'light';

    document.querySelectorAll('[data-theme-toggle]').forEach((toggle) => {
        const label = dark ? 'Cambiar a tema claro' : 'Cambiar a tema oscuro';

        toggle.setAttribute('aria-checked', String(dark));
        toggle.setAttribute('aria-label', label);
        toggle.setAttribute('title', label);
    });

    if (persist) {
        try {
            localStorage.setItem(THEME_KEY, theme);
        } catch (error) {
            /* Sin almacenamiento la preferencia solo dura la sesión. */
        }
    }
};

const storedTheme = () => {
    try {
        return localStorage.getItem(THEME_KEY);
    } catch (error) {
        return null;
    }
};

applyTheme(isDarkTheme() ? 'dark' : 'light', { persist: false });

document.addEventListener('click', (event) => {
    if (!event.target.closest('[data-theme-toggle]')) {
        return;
    }

    applyTheme(isDarkTheme() ? 'light' : 'dark');
});

/* Otra pestaña cambió el tema. */
window.addEventListener('storage', (event) => {
    if (event.key === THEME_KEY && event.newValue) {
        applyTheme(event.newValue === 'dark' ? 'dark' : 'light', { persist: false });
    }
});

/* Sin preferencia guardada seguimos al sistema. */
const colorScheme = window.matchMedia('(prefers-color-scheme: dark)');

colorScheme.addEventListener('change', (event) => {
    if (!storedTheme()) {
        applyTheme(event.matches ? 'dark' : 'light', { persist: false });
    }
});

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
