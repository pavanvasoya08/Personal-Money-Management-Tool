/*
 * Report period picker: shows the date field for month / quarter / year periods, or the From and To fields for
 * a custom range. Hidden fields are disabled so they are not submitted. The server resolves the period.
 * Selects marked data-auto-submit outside a data table (report groupings) submit their form on change.
 */
export function initReports(root) {
    root.querySelectorAll('[data-report-period]').forEach((form) => {
        const type = form.querySelector('[data-period-type]');
        if (!type) {
            return;
        }
        const sync = () => {
            form.querySelectorAll('[data-period-show]').forEach((block) => {
                const show = block.dataset.periodShow.split(' ').includes(type.value);
                block.hidden = !show;
                block.querySelectorAll('input, select').forEach((input) => {
                    input.disabled = !show;
                });
            });
        };
        type.addEventListener('change', sync);
        sync();
    });

    root.querySelectorAll('select[data-auto-submit]').forEach((select) => {
        if (!select.closest('[data-table]')) {
            select.addEventListener('change', () => select.form?.requestSubmit());
        }
    });
}
