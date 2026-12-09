(function () {
    'use strict';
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
