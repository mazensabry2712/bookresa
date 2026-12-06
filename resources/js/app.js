const locale = document.documentElement.lang;

document.documentElement.dir = locale === 'ar' ? 'rtl' : 'ltr';

const supportedThemes = ['light', 'dark', 'system'];
const themeMediaQuery = typeof window.matchMedia === 'function'
    ? window.matchMedia('(prefers-color-scheme: dark)')
    : null;

const getStoredTheme = () => {
    try {
        return localStorage.getItem('bookresa-theme');
    } catch {
        return null;
    }
};

const storedTheme = getStoredTheme();
const theme = supportedThemes.includes(storedTheme ?? '') ? storedTheme : 'system';

const syncThemeButtons = () => {
    document.querySelectorAll('[data-bookresa-theme]').forEach((button) => {
        const active = button.dataset.bookresaTheme === document.documentElement.dataset.theme;

        button.classList.toggle('bg-slate-900', active);
        button.classList.toggle('text-white', active);
        button.classList.toggle('dark:bg-white', active);
        button.classList.toggle('dark:text-slate-900', active);
        button.setAttribute('aria-pressed', active ? 'true' : 'false');
        button.querySelector('[data-bookresa-theme-selected]')?.classList.toggle('hidden', !active);
    });
};

const applyTheme = (nextTheme) => {
    const selectedTheme = supportedThemes.includes(nextTheme) ? nextTheme : 'system';
    const shouldUseDark = selectedTheme === 'dark'
        || (selectedTheme === 'system' && themeMediaQuery?.matches === true);
    const root = document.documentElement;

    root.classList.toggle('dark', shouldUseDark);
    root.dataset.theme = selectedTheme;
    root.style.colorScheme = shouldUseDark ? 'dark' : 'light';
};

applyTheme(theme);

window.BookResaTheme = {
    set(nextTheme) {
        const next = supportedThemes.includes(nextTheme) ? nextTheme : 'system';

        try {
            localStorage.setItem('bookresa-theme', next);
        } catch {
            // Keep theme switching functional when storage is unavailable.
        }

        applyTheme(next);
        syncThemeButtons();
    },

    current() {
        return document.documentElement.dataset.theme ?? 'system';
    },
};

// Delegate theme selection so every theme control uses the same project-wide handler,
// including controls rendered after the initial page load.
document.addEventListener('click', (event) => {
    const target = event.target;
    const button = target instanceof Element ? target.closest('[data-bookresa-theme]') : null;

    if (!button) {
        return;
    }

    event.preventDefault();
    window.BookResaTheme.set(button.dataset.bookresaTheme);
});

window.addEventListener('storage', (event) => {
    if (event.key !== 'bookresa-theme') {
        return;
    }

    const nextTheme = supportedThemes.includes(event.newValue ?? '') ? event.newValue : 'system';

    applyTheme(nextTheme);
    syncThemeButtons();
});

const setupTheme = () => {
    syncThemeButtons();

    if (!themeMediaQuery) {
        return;
    }

    const syncSystemTheme = () => {
        if (window.BookResaTheme.current() === 'system') {
            applyTheme('system');
            syncThemeButtons();
        }
    };

    if (typeof themeMediaQuery.addEventListener === 'function') {
        themeMediaQuery.addEventListener('change', syncSystemTheme);
    } else if (typeof themeMediaQuery.addListener === 'function') {
        themeMediaQuery.addListener(syncSystemTheme);
    }
};

const setupSidebar = () => {
    const shell = document.querySelector('.br-shell');
    const sidebar = document.querySelector('[data-bookresa-sidebar]');
    const backdrop = document.querySelector('[data-bookresa-sidebar-backdrop]');
    const mobileToggleButtons = document.querySelectorAll('[data-bookresa-sidebar-toggle]');
    const mobileCloseButtons = document.querySelectorAll('[data-bookresa-sidebar-close]');
    const collapseButton = document.querySelector('[data-bookresa-sidebar-collapse]');
    const userMenus = document.querySelectorAll('[data-user-menu]');
    const workspaceMenus = document.querySelectorAll('[data-workspace-switcher]');

    if (!shell || !sidebar) {
        return;
    }

    const desktopQuery = window.matchMedia('(min-width: 1024px)');
    let mobileOpen = false;

    const getCollapsed = () => {
        try {
            return localStorage.getItem('bookresa-sidebar-collapsed') === '1';
        } catch {
            return false;
        }
    };

    const setCollapsed = (collapsed, persist = true) => {
        const next = Boolean(collapsed);

        shell.classList.toggle('sidebar-collapsed', next);
        collapseButton?.setAttribute('aria-expanded', next ? 'false' : 'true');

        if (collapseButton) {
            const label = next
                ? (collapseButton.dataset.labelExpand ?? 'Expand sidebar')
                : (collapseButton.dataset.labelCollapse ?? 'Collapse sidebar');

            collapseButton.setAttribute('aria-label', label);
            collapseButton.setAttribute('title', label);
        }

        if (!persist) {
            return;
        }

        try {
            localStorage.setItem('bookresa-sidebar-collapsed', next ? '1' : '0');
        } catch {
            // Keep the sidebar usable when storage is unavailable.
        }
    };

    const syncAccessibility = () => {
        const visible = desktopQuery.matches || mobileOpen;
        sidebar.setAttribute('aria-hidden', visible ? 'false' : 'true');
    };

    const setMobileOpen = (open, restoreFocus = true) => {
        mobileOpen = Boolean(open);
        sidebar.classList.toggle('is-open', mobileOpen);
        backdrop?.classList.toggle('is-open', mobileOpen);
        document.body.classList.toggle('overflow-hidden', mobileOpen);

        mobileToggleButtons.forEach((button) => {
            button.setAttribute('aria-expanded', mobileOpen ? 'true' : 'false');
        });

        syncAccessibility();

        if (mobileOpen) {
            mobileCloseButtons[0]?.focus();
        } else if (restoreFocus) {
            mobileToggleButtons[0]?.focus();
        }
    };

    const closeMenus = (except = null) => {
        document.querySelectorAll('[data-user-menu-panel].is-open, [data-workspace-switcher-menu].is-open').forEach((panel) => {
            if (panel !== except) {
                panel.classList.remove('is-open');
            }
        });

        document.querySelectorAll('details[data-user-menu][open]').forEach((menu) => {
            const panel = menu.querySelector('[data-user-menu-panel]');

            if (panel !== except) {
                menu.open = false;
            }
        });

        document.querySelectorAll('[data-user-menu-toggle][aria-expanded="true"], [data-workspace-switcher-toggle][aria-expanded="true"]').forEach((button) => {
            const panel = button.closest('[data-user-menu], [data-workspace-switcher]')?.querySelector('[data-user-menu-panel], [data-workspace-switcher-menu]');

            if (!except || panel !== except) {
                button.setAttribute('aria-expanded', 'false');
            }
        });
    };

    const setupDropdown = (root, toggleSelector, panelSelector) => {
        const toggle = root.querySelector(toggleSelector);
        const panel = root.querySelector(panelSelector);

        if (!toggle || !panel) {
            return;
        }

        toggle.addEventListener('click', (event) => {
            event.stopPropagation();
            const open = panel.classList.contains('is-open');

            closeMenus(panel);
            panel.classList.toggle('is-open', !open);
            toggle.setAttribute('aria-expanded', !open ? 'true' : 'false');
        });
    };

    setCollapsed(desktopQuery.matches ? getCollapsed() : false);
    syncAccessibility();

    collapseButton?.addEventListener('click', () => {
        setCollapsed(!shell.classList.contains('sidebar-collapsed'));
    });

    mobileToggleButtons.forEach((button) => {
        button.addEventListener('click', () => setMobileOpen(true));
    });

    mobileCloseButtons.forEach((button) => {
        button.addEventListener('click', () => setMobileOpen(false));
    });

    backdrop?.addEventListener('click', () => setMobileOpen(false));

    sidebar.querySelectorAll('a').forEach((link) => {
        link.addEventListener('click', () => {
            if (!desktopQuery.matches) {
                setMobileOpen(false, false);
            }
        });
    });

    userMenus.forEach((root) => setupDropdown(root, '[data-user-menu-toggle]', '[data-user-menu-panel]'));
    workspaceMenus.forEach((root) => setupDropdown(root, '[data-workspace-switcher-toggle]', '[data-workspace-switcher-menu]'));

    document.addEventListener('click', (event) => {
        if (!event.target.closest('[data-user-menu], [data-workspace-switcher]')) {
            closeMenus();
        }
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            closeMenus();

            if (mobileOpen) {
                setMobileOpen(false);
            }
        }
    });

    desktopQuery.addEventListener('change', (event) => {
        if (event.matches) {
            setMobileOpen(false, false);
            setCollapsed(getCollapsed());
        } else {
            setCollapsed(false, false);
            syncAccessibility();
        }
    });
};

const setupResponsiveAdminTables = () => {
    if (!document.body.classList.contains('br-admin-shell')) {
        return;
    }

    document.querySelectorAll('main table').forEach((table) => {
        const headerCells = Array.from(table.querySelectorAll(':scope > thead > tr:last-child > th'));

        if (headerCells.length === 0) {
            return;
        }

        const headers = headerCells.map((cell) => cell.textContent.trim().replace(/\s+/g, ' '));
        table.classList.add('br-data-table');

        table.querySelectorAll(':scope > tbody > tr').forEach((row) => {
            Array.from(row.children).forEach((cell, index) => {
                if (!(cell instanceof HTMLTableCellElement) || cell.hasAttribute('colspan')) {
                    return;
                }

                const label = headers[index] ?? '';

                if (label !== '') {
                    cell.setAttribute('data-label', label);
                }
            });
        });
    });
};


const setupResponsiveAdminShell = () => {
    if (!document.body.classList.contains('br-admin-shell')) {
        return;
    }

    document.querySelectorAll('main form').forEach((form) => {
        form.classList.add('br-admin-form');
    });

    document.querySelectorAll('main [class*="space-y-6"], main [class*="space-y-5"]').forEach((container) => {
        const first = container.firstElementChild;

        if (first instanceof HTMLElement && first.querySelector(':scope > .flex')) {
            first.classList.add('br-admin-page-header');
        }
    });
};

const setupResponsiveAdminUi = () => {
    if (!document.body.classList.contains('br-admin-shell')) {
        return;
    }

    document.querySelectorAll('main form').forEach((form) => {
        form.classList.add('br-admin-form');

        if (form.method.toLowerCase() === 'get') {
            form.classList.add('br-admin-filter-form');
        }

        if (form.closest('td')) {
            form.classList.add('br-admin-table-action-form');
        }
    });

    document.querySelectorAll('main .flex').forEach((group) => {
        const children = Array.from(group.children);

        if (children.some((child) => child.matches('a, button, form'))) {
            group.classList.add('br-admin-actions');
        }
    });
};

const setupPreferenceDropdowns = () => {
    const setupDropdown = (root, toggleSelector, panelSelector) => {
        const toggle = root.querySelector(toggleSelector);
        const panel = root.querySelector(panelSelector);

        if (!toggle || !panel) {
            return;
        }

        const setOpen = (open, restoreFocus = false) => {
            panel.classList.toggle('hidden', !open);
            panel.setAttribute('aria-hidden', open ? 'false' : 'true');
            toggle.setAttribute('aria-expanded', open ? 'true' : 'false');

            if (!open && restoreFocus) {
                toggle.focus();
            }
        };

        toggle.addEventListener('click', () => {
            setOpen(panel.classList.contains('hidden'));
        });

        panel.querySelectorAll('a, button').forEach((control) => {
            control.addEventListener('click', () => {
                if (control.tagName === 'A' || control.matches('[data-bookresa-theme]')) {
                    setOpen(false);
                }
            });
        });

        document.addEventListener('click', (event) => {
            if (!root.contains(event.target)) {
                setOpen(false);
            }
        });

        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && !panel.classList.contains('hidden')) {
                setOpen(false, true);
            }
        });
    };

    document.querySelectorAll('[data-bookresa-theme-switcher]').forEach((root) => {
        setupDropdown(root, '[data-bookresa-theme-toggle]', '[data-bookresa-theme-panel]');
    });

    document.querySelectorAll('[data-bookresa-language-switcher]').forEach((root) => {
        setupDropdown(root, '[data-bookresa-language-toggle]', '[data-bookresa-language-panel]');
    });
};

const setupFormConfirmations = () => {
    document.addEventListener('submit', (event) => {
        const form = event.target;

        if (!(form instanceof HTMLFormElement)) {
            return;
        }

        const message = form.dataset.confirm;

        if (!message) {
            return;
        }

        if (!window.confirm(message)) {
            event.preventDefault();
        }
    }, true);
};

const setupBusinessProfileControls = () => {
    document.querySelectorAll('[data-bookresa-file-input]').forEach((input) => {
        if (!(input instanceof HTMLInputElement)) {
            return;
        }

        const target = document.getElementById(input.dataset.fileNameTarget ?? '');

        if (!target) {
            return;
        }

        const noFileText = input.dataset.noFileText ?? '';

        const updateFileName = () => {
            target.textContent = input.files?.[0]?.name ?? noFileText;
        };

        input.addEventListener('change', updateFileName);
        updateFileName();
    });

    document.querySelectorAll('[data-bookresa-copy-booking-url]').forEach((button) => {
        button.addEventListener('click', async () => {
            const scope = button.closest('section');
            const input = scope?.querySelector('[data-bookresa-booking-url]');
            const feedback = scope?.querySelector('[data-bookresa-copy-feedback]');

            if (!(input instanceof HTMLInputElement) || !(feedback instanceof HTMLElement)) {
                return;
            }

            let copied = false;

            if (navigator.clipboard?.writeText && window.isSecureContext) {
                try {
                    await navigator.clipboard.writeText(input.value);
                    copied = true;
                } catch {
                    copied = false;
                }
            }

            if (!copied) {
                input.focus();
                input.select();
                input.setSelectionRange(0, input.value.length);

                try {
                    copied = document.execCommand('copy');
                } catch {
                    copied = false;
                }
            }

            feedback.textContent = copied
                ? (button.dataset.copySuccessText ?? '')
                : (button.dataset.copyFallbackText ?? '');
        });
    });

    document.querySelectorAll('form[data-business-profile-editable="true"]').forEach((form) => {
        form.addEventListener('submit', () => {
            const button = form.querySelector('[data-bookresa-profile-save]');

            if (!(button instanceof HTMLButtonElement) || button.disabled) {
                return;
            }

            button.disabled = true;
            button.setAttribute('aria-busy', 'true');
            button.textContent = button.dataset.savingText ?? button.textContent;
        });
    });
};

const setupBusinessModulesControls = () => {
    document.querySelectorAll('[data-bookresa-modules-form]').forEach((form) => {
        if (!(form instanceof HTMLFormElement)) {
            return;
        }

        const toggles = Array.from(form.querySelectorAll('[data-bookresa-module-toggle]'))
            .filter((input) => input instanceof HTMLInputElement);
        const countTarget = form.querySelector('[data-bookresa-modules-count]');
        const statusTarget = form.querySelector('[data-bookresa-modules-status]');
        const resetButton = form.querySelector('[data-bookresa-modules-reset]');
        const saveButton = form.querySelector('[data-bookresa-modules-save]');
        let submitting = false;

        if (toggles.length === 0) {
            return;
        }

        const hasChanges = () => toggles.some((input) => (
            input.checked !== (input.dataset.savedChecked === '1')
        ));

        const update = () => {
            const selectedCount = toggles.filter((input) => input.checked).length;
            const changed = hasChanges();

            if (countTarget instanceof HTMLElement) {
                const template = countTarget.dataset.selectedTemplate ?? '';
                countTarget.textContent = template.replace('__COUNT__', String(selectedCount));
            }

            if (statusTarget instanceof HTMLElement) {
                statusTarget.textContent = changed
                    ? (statusTarget.dataset.dirtyText ?? '')
                    : (statusTarget.dataset.cleanText ?? '');
            }

            if (resetButton instanceof HTMLButtonElement) {
                resetButton.classList.toggle('hidden', !changed);
                resetButton.classList.toggle('inline-flex', changed);
                resetButton.disabled = submitting;
            }

            if (saveButton instanceof HTMLButtonElement) {
                saveButton.disabled = !changed || submitting;
                saveButton.setAttribute('aria-disabled', saveButton.disabled ? 'true' : 'false');
            }
        };

        toggles.forEach((input) => input.addEventListener('change', update));

        resetButton?.addEventListener('click', () => {
            if (submitting) {
                return;
            }

            toggles.forEach((input) => {
                input.checked = input.dataset.savedChecked === '1';
            });

            update();
        });

        form.addEventListener('submit', (event) => {
            if (submitting) {
                return;
            }

            if (!hasChanges()) {
                event.preventDefault();
                return;
            }

            submitting = true;

            if (saveButton instanceof HTMLButtonElement) {
                saveButton.disabled = true;
                saveButton.setAttribute('aria-busy', 'true');
                saveButton.textContent = saveButton.dataset.savingText ?? saveButton.textContent;
            }

            if (resetButton instanceof HTMLButtonElement) {
                resetButton.disabled = true;
            }
        });

        update();
    });
};


const setupPublicAssistant = () => {
    document.querySelectorAll('[data-bookresa-assistant]').forEach((root) => {
        const toggle = root.querySelector('[data-bookresa-assistant-toggle]');
        const panel = root.querySelector('[data-bookresa-assistant-panel]');
        const close = root.querySelector('[data-bookresa-assistant-close]');
        const log = root.querySelector('[data-bookresa-assistant-log]');
        const form = root.querySelector('[data-bookresa-assistant-form]');
        const input = root.querySelector('[data-bookresa-assistant-input]');
        const send = root.querySelector('[data-bookresa-assistant-send]');

        if (
            !(toggle instanceof HTMLButtonElement)
            || !(panel instanceof HTMLElement)
            || !(log instanceof HTMLElement)
            || !(form instanceof HTMLFormElement)
            || !(input instanceof HTMLTextAreaElement)
            || !(send instanceof HTMLButtonElement)
        ) {
            return;
        }

        let conversationId = '';
        let starting = false;
        let sending = false;

        const addMessage = (role, content) => {
            if (!content) return;

            const row = document.createElement('div');
            row.className = role === 'customer' ? 'flex justify-end' : 'flex justify-start';

            const bubble = document.createElement('p');
            bubble.className = role === 'customer'
                ? 'max-w-[88%] whitespace-pre-wrap break-words rounded-2xl rounded-br-md bg-indigo-600 px-3.5 py-2.5 text-sm leading-6 text-white'
                : 'max-w-[92%] whitespace-pre-wrap break-words rounded-2xl rounded-bl-md border border-slate-200 bg-slate-50 px-3.5 py-2.5 text-sm leading-6 text-slate-800 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100';
            bubble.dir = 'auto';
            bubble.textContent = content;
            row.appendChild(bubble);
            log.appendChild(row);
            log.scrollTop = log.scrollHeight;
        };

        const requestHeaders = () => ({
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': root.dataset.csrfToken ?? '',
        });

        const ensureConversation = async () => {
            if (conversationId || starting) return;
            starting = true;
            toggle.disabled = true;

            try {
                const response = await fetch(root.dataset.startUrl ?? '', {
                    method: 'POST',
                    headers: requestHeaders(),
                    credentials: 'same-origin',
                    body: '{}',
                });
                const payload = await response.json();

                if (!response.ok) {
                    throw new Error(payload.message || root.dataset.startError || '');
                }

                conversationId = payload.conversation_id ?? '';

                if (!conversationId) {
                    throw new Error(root.dataset.startError || '');
                }

                if (Array.isArray(payload.messages)) {
                    payload.messages.forEach((message) => addMessage(message.role, message.content));
                }
            } catch {
                addMessage('assistant', root.dataset.startError || root.dataset.sendError || '');
            } finally {
                starting = false;
                toggle.disabled = false;
            }
        };

        const setOpen = (open) => {
            panel.hidden = !open;
            panel.classList.toggle('hidden', !open);
            toggle.setAttribute('aria-expanded', open ? 'true' : 'false');

            if (open) {
                ensureConversation();
                input.focus();
            }
        };

        const selectedContext = () => {
            const selectedService = document.querySelector('[data-booking-service]:checked');
            const dateInput = document.querySelector('[data-booking-date]');
            const staffSelect = document.querySelector('[data-booking-staff]');

            return {
                service_id: selectedService instanceof HTMLInputElement ? selectedService.value : null,
                date: dateInput instanceof HTMLInputElement && dateInput.value ? dateInput.value : null,
                staff_id: staffSelect instanceof HTMLSelectElement && staffSelect.value ? staffSelect.value : null,
            };
        };

        toggle.addEventListener('click', () => setOpen(panel.hidden));
        close?.addEventListener('click', () => setOpen(false));

        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && !panel.hidden) {
                setOpen(false);
                toggle.focus();
            }
        });

        form.addEventListener('submit', async (event) => {
            event.preventDefault();

            const message = input.value.trim();

            if (!message || sending) return;

            if (!conversationId) {
                await ensureConversation();
            }

            if (!conversationId) return;

            sending = true;
            send.disabled = true;
            send.setAttribute('aria-busy', 'true');
            input.disabled = true;
            addMessage('customer', message);
            input.value = '';

            const messageTemplate = root.dataset.messageUrl ?? '';
            const messageUrl = messageTemplate.replace(
                '00000000-0000-0000-0000-000000000000',
                encodeURIComponent(conversationId),
            );
            const clientMessageId = window.crypto?.randomUUID
                ? window.crypto.randomUUID()
                : (Date.now().toString(36) + '-' + Math.random().toString(36).slice(2));

            try {
                const response = await fetch(messageUrl, {
                    method: 'POST',
                    headers: requestHeaders(),
                    credentials: 'same-origin',
                    body: JSON.stringify({
                        message,
                        client_message_id: clientMessageId,
                        context: selectedContext(),
                    }),
                });
                const payload = await response.json();

                if (!response.ok) {
                    const failure = response.status === 404 || response.status === 419
                        ? (root.dataset.sessionError || '')
                        : (payload.message || root.dataset.sendError || '');
                    throw new Error(failure);
                }

                addMessage('assistant', payload.message);
            } catch (error) {
                addMessage('assistant', error instanceof Error && error.message
                    ? error.message
                    : (root.dataset.sendError || ''));
            } finally {
                sending = false;
                send.disabled = false;
                send.setAttribute('aria-busy', 'false');
                input.disabled = false;
                input.focus();
            }
        });
    });
};

const setupUtilities = () => {
    setupPublicAssistant();
    setupBusinessProfileControls();
    setupBusinessModulesControls();
    setupTheme();
    setupPreferenceDropdowns();
    setupFormConfirmations();
    setupSidebar();
    setupResponsiveAdminTables();
    setupResponsiveAdminUi();
    setupResponsiveAdminShell();
};

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', setupUtilities, { once: true });
} else {
    setupUtilities();
}
