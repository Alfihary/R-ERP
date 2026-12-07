(function () {
    'use strict';
    const form = document.querySelector('[data-context-switcher]');
    const company = form ? form.querySelector('[data-context-company]') : null;
    const warehouse = form ? form.querySelector('[data-context-warehouse]') : null;
    if (!form || !company || !warehouse) return;
    const sync = () => {
        const companyId = company.value;
        let selected = false;
        Array.from(warehouse.options).forEach((option) => {
            const visible = option.dataset.companyId === companyId;
            option.hidden = !visible;
            option.disabled = !visible;
            if (visible && option.selected) selected = true;
        });
        if (!selected) {
            const first = Array.from(warehouse.options).find((option) => !option.disabled);
            warehouse.value = first ? first.value : '';
        }
    };
    company.addEventListener('change', sync);
    sync();
}());
