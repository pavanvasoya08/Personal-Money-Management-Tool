/*
 * Data tables: search, filters, sorting and pagination are server-side (links and GET forms, so they work
 * without JavaScript). This module adds row selection, select-all on the current page, the bulk-action
 * bar, and auto-submitting page-size and filter selects.
 */
export function initTables(root) {
    root.querySelectorAll('[data-table]').forEach((table) => {
        const bulkbar = table.querySelector('[data-bulkbar]');
        const count = table.querySelector('[data-selcount]');
        const rows = () => [...table.querySelectorAll('[data-row-select]')];
        const selectAll = table.querySelector('[data-select-all]');

        const refresh = () => {
            const selected = rows().filter((box) => box.checked);
            selected.forEach((box) => box.closest('tr')?.classList.add('is-selected'));
            rows().filter((box) => !box.checked).forEach((box) => box.closest('tr')?.classList.remove('is-selected'));
            if (count) {
                count.textContent = String(selected.length);
            }
            bulkbar?.classList.toggle('show', selected.length > 0);
            if (selectAll) {
                selectAll.checked = selected.length > 0 && selected.length === rows().length;
                selectAll.indeterminate = selected.length > 0 && selected.length < rows().length;
            }
            table.dispatchEvent(new CustomEvent('pmm:selection', { detail: { values: selected.map((box) => box.value) } }));
        };

        table.addEventListener('change', (event) => {
            if (event.target.matches('[data-select-all]')) {
                rows().forEach((box) => {
                    box.checked = event.target.checked;
                });
                refresh();
            } else if (event.target.matches('[data-row-select]')) {
                refresh();
            } else if (event.target.matches('[data-auto-submit]')) {
                event.target.form?.requestSubmit();
            }
        });

        table.addEventListener('click', (event) => {
            if (event.target.closest('[data-clear-selection]')) {
                rows().forEach((box) => {
                    box.checked = false;
                });
                refresh();
            }
        });

        refresh();
    });
}
