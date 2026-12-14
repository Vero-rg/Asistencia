{{--
    Estado de la barra lateral (expandida / colapsada).
    - Antes del primer pintado aplica la preferencia guardada para evitar
      cualquier salto, igual que `x-theme-script`.
    - El botón del pie alterna el estado y lo recuerda en localStorage.
    - En modo iconos muestra un tooltip con el nombre de cada enlace.
--}}
<script>
    (() => {
        const key = 'asistencia-sidebar';
        const root = document.documentElement;
        const collapsedClass = 'sidebar-collapsed';

        try {
            if (localStorage.getItem(key) === 'collapsed') {
                root.classList.add(collapsedClass);
            }
        } catch (error) {
            /* Si el almacenamiento está bloqueado la barra queda expandida. */
        }

        document.addEventListener('DOMContentLoaded', () => {
            const sidebar = document.getElementById('app-sidebar');
            const toggle = document.getElementById('sidebar-toggle');

            if (!sidebar || !toggle) {
                return;
            }

            const isCollapsed = () => root.classList.contains(collapsedClass);

            let tooltip = null;

            const tooltipElement = () => {
                if (!tooltip) {
                    tooltip = document.createElement('div');
                    tooltip.className = 'sidebar-tooltip';
                    tooltip.setAttribute('role', 'tooltip');
                    tooltip.setAttribute('aria-hidden', 'true');
                    document.body.appendChild(tooltip);
                }

                return tooltip;
            };

            const hideTooltip = () => {
                if (tooltip) {
                    tooltip.classList.remove('is-visible');
                }
            };

            /*
             * Tarjetita de cuenta: en modo iconos el avatar abre un menú fijo
             * con el perfil y el cierre de sesión. Vive al final del <body>
             * porque la barra recorta cualquier contenido que la desborde.
             */
            const accountTrigger = sidebar.querySelector('[data-account-trigger]');
            const accountPopover = sidebar.querySelector('[data-account-popover]');

            const isAccountOpen = () => Boolean(accountPopover?.classList.contains('is-open'));

            const closeAccount = () => {
                if (!isAccountOpen()) {
                    return;
                }

                accountPopover.classList.remove('is-open');
                accountPopover.setAttribute('inert', '');
                accountTrigger?.setAttribute('aria-expanded', 'false');
            };

            const openAccount = () => {
                if (!accountPopover || !accountTrigger) {
                    return;
                }

                const asideRect = sidebar.getBoundingClientRect();
                const rect = accountTrigger.getBoundingClientRect();
                const height = accountPopover.offsetHeight;
                const top = Math.min(
                    Math.max(12, rect.top + rect.height / 2 - height / 2),
                    Math.max(12, window.innerHeight - height - 12),
                );

                accountPopover.style.left = `${Math.round(asideRect.right + 12)}px`;
                accountPopover.style.top = `${Math.round(top)}px`;
                accountPopover.classList.add('is-open');
                accountPopover.removeAttribute('inert');
                accountTrigger.setAttribute('aria-expanded', 'true');
                hideTooltip();
            };

            const showTooltip = (target) => {
                const text = target.dataset.sidebarTooltip;

                if (!text || !isCollapsed() || isAccountOpen()) {
                    return;
                }

                const element = tooltipElement();
                const asideRect = sidebar.getBoundingClientRect();
                const rect = target.getBoundingClientRect();

                element.textContent = text;
                element.style.top = `${Math.round(rect.top + rect.height / 2)}px`;
                element.style.left = `${Math.round(asideRect.right + 10)}px`;
                element.classList.add('is-visible');
            };

            /*
             * Submenús desplegables (Configuraciones): al hacer clic en un
             * elemento con hijos se muestra u oculta la lista de secciones.
             * El estado vive en `data-submenu-open` para que `aria-expanded`
             * pueda reflejar el flyout cuando la barra está colapsada.
             */
            const submenuTriggers = document.querySelectorAll('[data-sidebar-submenu-trigger]');

            submenuTriggers.forEach((trigger) => {
                const submenu = trigger.parentElement?.querySelector('[data-sidebar-submenu]');

                if (!submenu) {
                    return;
                }

                trigger.addEventListener('click', () => {
                    if (trigger.closest('#app-sidebar') && root.classList.contains(collapsedClass)) {
                        return;
                    }

                    const open = trigger.dataset.submenuOpen !== 'true';

                    trigger.dataset.submenuOpen = open ? 'true' : 'false';
                    trigger.setAttribute('aria-expanded', open ? 'true' : 'false');
                    submenu.hidden = !open;
                });
            });

            const syncSubmenuAria = () => {
                submenuTriggers.forEach((trigger) => {
                    if (trigger.closest('#app-sidebar') && root.classList.contains(collapsedClass)) {
                        return;
                    }

                    trigger.setAttribute('aria-expanded', trigger.dataset.submenuOpen === 'true' ? 'true' : 'false');
                });
            };

            /*
             * Recuadro de subsecciones (Configuraciones): en modo iconos el
             * clic sobre un elemento con hijos abre un menú flotante al costado
             * en lugar de desplegar el submenú. Igual que la tarjeta de cuenta,
             * se mueve al final del <body> para que la barra no lo recorte.
             */
            const flyoutTrigger = sidebar.querySelector('[data-sidebar-flyout-trigger]');
            const flyout = sidebar.querySelector('[data-sidebar-flyout]');

            const isFlyoutOpen = () => Boolean(flyout?.classList.contains('is-open'));

            const closeFlyout = () => {
                if (!isFlyoutOpen()) {
                    return;
                }

                flyout.classList.remove('is-open');
                flyout.setAttribute('inert', '');
                flyoutTrigger?.setAttribute('aria-expanded', 'false');
            };

            const openFlyout = () => {
                if (!flyout || !flyoutTrigger) {
                    return;
                }

                const asideRect = sidebar.getBoundingClientRect();
                const rect = flyoutTrigger.getBoundingClientRect();
                const height = flyout.offsetHeight;
                const top = Math.min(
                    Math.max(12, rect.top + rect.height / 2 - height / 2),
                    Math.max(12, window.innerHeight - height - 12),
                );

                flyout.style.left = `${Math.round(asideRect.right + 12)}px`;
                flyout.style.top = `${Math.round(top)}px`;
                flyout.classList.add('is-open');
                flyout.removeAttribute('inert');
                flyoutTrigger.setAttribute('aria-expanded', 'true');
                hideTooltip();
            };

            if (flyout && flyoutTrigger) {
                document.body.appendChild(flyout);
                flyout.setAttribute('inert', '');

                flyoutTrigger.addEventListener('click', (event) => {
                    if (!isCollapsed()) {
                        return;
                    }

                    event.preventDefault();
                    event.stopPropagation();

                    if (isFlyoutOpen()) {
                        closeFlyout();
                    } else {
                        openFlyout();
                    }
                });

                flyout.addEventListener('click', (event) => {
                    if (event.target.closest('[data-sidebar-flyout-link]')) {
                        closeFlyout();
                    }
                });

                document.addEventListener('click', (event) => {
                    if (isFlyoutOpen() && !event.target.closest('[data-sidebar-flyout]')) {
                        closeFlyout();
                    }
                });

                document.addEventListener('keydown', (event) => {
                    if (event.key === 'Escape' && isFlyoutOpen()) {
                        closeFlyout();
                        flyoutTrigger.focus();
                    }
                });

                window.addEventListener('scroll', closeFlyout, true);
                window.addEventListener('resize', closeFlyout);
            }

            const syncToggle = () => {
                const collapsed = isCollapsed();

                toggle.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
                toggle.setAttribute('title', collapsed ? toggle.dataset.labelExpand : toggle.dataset.labelCollapse);
                hideTooltip();
                closeAccount();
                closeFlyout();
                syncSubmenuAria();
            };

            toggle.addEventListener('click', () => {
                const collapsed = !isCollapsed();

                root.classList.toggle(collapsedClass, collapsed);

                try {
                    localStorage.setItem(key, collapsed ? 'collapsed' : 'expanded');
                } catch (error) {
                    /* Sin persistencia, pero el estado actual sigue funcionando. */
                }

                syncToggle();
            });

            sidebar.addEventListener('pointerover', (event) => {
                const target = event.target.closest('[data-sidebar-tooltip]');

                if (target) {
                    showTooltip(target);
                }
            });

            sidebar.addEventListener('pointerout', (event) => {
                if (event.target.closest('[data-sidebar-tooltip]')) {
                    hideTooltip();
                }
            });

            sidebar.addEventListener('focusin', (event) => {
                const target = event.target.closest('[data-sidebar-tooltip]');

                if (target) {
                    showTooltip(target);
                }
            });

            sidebar.addEventListener('focusout', hideTooltip);
            sidebar.addEventListener('click', hideTooltip);
            window.addEventListener('scroll', hideTooltip, true);
            window.addEventListener('resize', hideTooltip);

            if (accountPopover && accountTrigger) {
                document.body.appendChild(accountPopover);

                accountTrigger.addEventListener('click', (event) => {
                    event.stopPropagation();

                    if (!isCollapsed()) {
                        return;
                    }

                    if (isAccountOpen()) {
                        closeAccount();
                    } else {
                        openAccount();
                    }
                });

                document.addEventListener('click', (event) => {
                    if (isAccountOpen() && !event.target.closest('[data-account-popover]')) {
                        closeAccount();
                    }
                });

                document.addEventListener('keydown', (event) => {
                    if (event.key === 'Escape' && isAccountOpen()) {
                        closeAccount();
                        accountTrigger.focus();
                    }
                });

                window.addEventListener('scroll', closeAccount, true);
                window.addEventListener('resize', closeAccount);
            }

            syncToggle();
        });
    })();
</script>
