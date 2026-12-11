(function () {
    'use strict';
    const detailTabsRoot = document.querySelector('[data-detail-tabs]');
    if (detailTabsRoot) {
        const tabs = Array.from(detailTabsRoot.querySelectorAll('[data-detail-tab]'));
        const panels = Array.from(detailTabsRoot.querySelectorAll('[data-detail-tab-panel]'));
        const panelIds = new Set(panels.map((panel) => panel.dataset.detailTabPanel));
        const normalizeTab = (tabId) => panelIds.has(tabId) ? tabId : 'summary';
        const activateTab = (tabId) => {
            const activeTab = normalizeTab(tabId);
            tabs.forEach((tab) => {
                const isActive = tab.dataset.detailTab === activeTab;
                tab.setAttribute('aria-selected', isActive ? 'true' : 'false');
                tab.tabIndex = isActive ? 0 : -1;
            });
            panels.forEach((panel) => {
                panel.hidden = panel.dataset.detailTabPanel !== activeTab;
            });
        };
        const selectTab = (tabId) => {
            const activeTab = normalizeTab(tabId);
            if (window.location.hash !== `#${activeTab}`) {
                window.history.replaceState(null, '', `#${activeTab}`);
            }
            activateTab(activeTab);
        };
        activateTab(window.location.hash.slice(1));
        tabs.forEach((tab, index) => {
            tab.addEventListener('click', (event) => {
                event.preventDefault();
                selectTab(tab.dataset.detailTab || 'summary');
            });
            tab.addEventListener('keydown', (event) => {
                let nextIndex = index;
                if (event.key === 'ArrowRight' || event.key === 'ArrowDown') nextIndex = (index + 1) % tabs.length;
                if (event.key === 'ArrowLeft' || event.key === 'ArrowUp') nextIndex = (index - 1 + tabs.length) % tabs.length;
                if (event.key === 'Home') nextIndex = 0;
                if (event.key === 'End') nextIndex = tabs.length - 1;
                if (event.key === 'Enter' || event.key === ' ') {
                    event.preventDefault();
                    selectTab(tab.dataset.detailTab || 'summary');
                    return;
                }
                if (nextIndex !== index) {
                    event.preventDefault();
                    tabs[nextIndex].focus();
                    selectTab(tabs[nextIndex].dataset.detailTab || 'summary');
                }
            });
        });
        window.addEventListener('hashchange', () => activateTab(window.location.hash.slice(1)));
    }

    const passwordModal = document.querySelector('[data-password-modal]');
    if (passwordModal) {
        const openButton = document.querySelector('[data-password-modal-open]');
        const closeButtons = passwordModal.querySelectorAll('[data-password-modal-close]');
        let opener = null;

        const closePasswordModal = () => {
            if (typeof passwordModal.close === 'function' && passwordModal.open) passwordModal.close();
            if (opener) opener.focus();
        };

        if (openButton) {
            openButton.addEventListener('click', () => {
                opener = openButton;
                if (typeof passwordModal.showModal === 'function') {
                    passwordModal.showModal();
                    const firstField = passwordModal.querySelector('input, button');
                    if (firstField) firstField.focus();
                }
            });
        }

        closeButtons.forEach((button) => button.addEventListener('click', closePasswordModal));
        passwordModal.addEventListener('cancel', (event) => {
            event.preventDefault();
            closePasswordModal();
        });
        passwordModal.addEventListener('click', (event) => {
            if (event.target === passwordModal) closePasswordModal();
        });
    }

    const syncScopeBlock = (block) => {
        const company = block.querySelector('[data-scope-company]');
        const warehouses = Array.from(block.querySelectorAll('[data-scope-warehouse]'));
        const counter = block.querySelector('[data-scope-company-count]');
        if (!company) return;
        warehouses.forEach((input) => {
            input.disabled = !company.checked;
            if (!company.checked) input.checked = false;
        });
        if (counter) {
            counter.textContent = `${warehouses.filter((input) => input.checked).length} de ${warehouses.length} asignados`;
        }
    };
    document.querySelectorAll('[data-scope-company-block]').forEach((block) => {
        const company = block.querySelector('[data-scope-company]');
        if (company) company.addEventListener('change', () => syncScopeBlock(block));
        block.querySelectorAll('[data-scope-warehouse]').forEach((input) => input.addEventListener('change', () => {
            if (input.checked && company) company.checked = true;
            syncScopeBlock(block);
        }));
        syncScopeBlock(block);
    });
    document.querySelectorAll('form[data-confirm]').forEach((form) => form.addEventListener('submit', (event) => {
        if (!window.confirm(form.dataset.confirm || '¿Confirmar esta operación?')) event.preventDefault();
    }));

    const closeActionMenus = (except) => {
        document.querySelectorAll('[data-user-actions-menu]').forEach((menu) => {
            if (menu === except) return;
            const trigger = menu.querySelector('[data-user-actions-trigger]');
            const panel = menu.querySelector('[data-user-actions-panel]');
            if (trigger && panel) {
                trigger.setAttribute('aria-expanded', 'false');
                panel.hidden = true;
            }
        });
    };
    const positionPanel = (trigger, panel) => {
        panel.hidden = false;
        const rect = trigger.getBoundingClientRect();
        const width = panel.offsetWidth;
        const left = Math.min(rect.right - width, window.innerWidth - width - 8);
        const below = rect.bottom + panel.offsetHeight + 8 <= window.innerHeight;
        panel.style.left = `${Math.max(8, left)}px`;
        panel.style.top = `${below ? rect.bottom + 4 : Math.max(8, rect.top - panel.offsetHeight - 4)}px`;
    };
    document.querySelectorAll('[data-user-actions-menu]').forEach((menu) => {
        const trigger = menu.querySelector('[data-user-actions-trigger]');
        const panel = menu.querySelector('[data-user-actions-panel]');
        if (!trigger || !panel) return;
        trigger.addEventListener('click', () => {
            const open = trigger.getAttribute('aria-expanded') === 'true';
            closeActionMenus(menu);
            trigger.setAttribute('aria-expanded', open ? 'false' : 'true');
            if (!open) positionPanel(trigger, panel);
        });
        panel.addEventListener('click', (event) => {
            if (event.target.closest('a, button')) closeActionMenus();
        });
    });
    document.addEventListener('click', (event) => {
        if (!event.target.closest('[data-user-actions-menu]')) closeActionMenus();
    });
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            closeActionMenus();
            document.querySelector('[data-user-actions-trigger][aria-expanded="true"]')?.focus();
        }
    });
    window.addEventListener('resize', () => {
        document.querySelectorAll('[data-user-actions-menu]').forEach((menu) => {
            const trigger = menu.querySelector('[data-user-actions-trigger]');
            const panel = menu.querySelector('[data-user-actions-panel]');
            if (trigger && panel && trigger.getAttribute('aria-expanded') === 'true') positionPanel(trigger, panel);
        });
    });
}());
