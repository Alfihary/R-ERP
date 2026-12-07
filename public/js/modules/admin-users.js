(function () {
    'use strict';
    const syncScopeBlock = (block) => {
        const company = block.querySelector('[data-scope-company]');
        const warehouses = Array.from(block.querySelectorAll('[data-scope-warehouse]'));
        if (!company) return;
        warehouses.forEach((input) => {
            input.disabled = !company.checked;
            if (!company.checked) input.checked = false;
        });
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
}());
