/*
 * Recycle Bin bulk actions. The table module tracks the selected rows; this copies them into the bulk restore
 * and bulk delete forms when they are submitted, or sends all=1 (with the current filters, already in the form
 * action) after "Select all N records". The server re-checks every record.
 */
export function initRecycleBin(root) {
    const table = root.querySelector('[data-table]');
    if (!table) {
        return;
    }
    let selected = [];
    let matching = false;
    const matchButton = table.querySelector('[data-bin-select-matching]');

    table.addEventListener('pmm:selection', (event) => {
        selected = event.detail.values;
        if (selected.length === 0) {
            matching = false;
        }
        if (matchButton) {
            matchButton.textContent = matching ? 'All ' + matchButton.dataset.total + ' records selected' : 'Select all ' + matchButton.dataset.total + ' records';
            matchButton.setAttribute('aria-pressed', matching ? 'true' : 'false');
        }
    });
    matchButton?.addEventListener('click', () => {
        matching = !matching;
        table.dispatchEvent(new CustomEvent('pmm:selection', { detail: { values: selected } }));
    });

    ['#bin-bulk-restore form', '#bin-bulk-delete form'].forEach((selector) => {
        const form = root.querySelector(selector);
        form?.addEventListener('submit', (event) => {
            form.querySelectorAll('[data-bin-key]').forEach((input) => input.remove());
            const values = matching ? ['1'] : selected;
            if (values.length === 0) {
                event.preventDefault();
                return;
            }
            values.forEach((value) => {
                const input = document.createElement('input');
                input.type = 'hidden';
                input.name = matching ? 'all' : 'keys[]';
                input.value = value;
                input.dataset.binKey = '';
                form.appendChild(input);
            });
        });
    });
}
