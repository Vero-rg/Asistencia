{{--
    Aplica el tema antes de pintar para evitar el destello blanco (FOUC).
    Prioridad: preferencia guardada -> preferencia del sistema.
--}}
<script>
    (() => {
        const key = 'asistencia-theme';

        try {
            const stored = localStorage.getItem(key);
            const prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;
            const dark = stored ? stored === 'dark' : prefersDark;

            document.documentElement.classList.toggle('dark', dark);
            document.documentElement.dataset.theme = dark ? 'dark' : 'light';
        } catch (error) {
            /* Si el almacenamiento está bloqueado seguimos en el tema claro. */
        }
    })();
</script>
