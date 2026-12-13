/*
 * Reconciliation work screen: recalculates the cleared balance and the difference as entries are ticked or the
 * statement balance is typed, and enables "Complete" only at ₹0.00. Convenience only: the server works the
 * figures out again from the ticked entries and refuses to complete unless the difference is ₹0.00.
 * Amounts are handled in integer paise, never floating-point rupees.
 */
export function initReconciliation(root) {
    const form = root.querySelector('[data-rec-form]');
    const figures = root.querySelector('[data-rec-figures]');
    if (!form || !figures) {
        return;
    }
    const paise = (value) => {
        const text = String(value || '').trim();
        const negative = /^[-−]/.test(text);
        const clean = text.replace(/[^0-9.]/g, '');
        if (!/^\d+(\.\d{1,2})?$/.test(clean)) {
            return null;
        }
        const [whole, fraction = ''] = clean.split('.');
        const p = Number(whole) * 100 + Number(fraction.padEnd(2, '0'));
        return negative ? -p : p;
    };
    const rupees = (p, signed = false) => {
        const abs = Math.abs(p);
        const sign = p < 0 ? '−' : signed && p > 0 ? '+' : '';
        return `${sign}₹${Math.floor(abs / 100).toLocaleString('en-IN')}.${String(abs % 100).padStart(2, '0')}`;
    };

    const start = paise(figures.dataset.start) ?? 0;
    const statementInput = form.querySelector('[data-rec-statement]');
    const ticks = [...form.querySelectorAll('[data-rec-tick]')];
    const all = form.querySelector('[data-rec-all]');
    const complete = form.querySelector('[data-rec-complete]');
    const out = {
        statement: figures.querySelector('[data-rec-statement-figure]'),
        cleared: figures.querySelector('[data-rec-cleared]'),
        difference: figures.querySelector('[data-rec-difference]'),
        count: figures.querySelector('[data-rec-count]'),
    };

    const refresh = () => {
        const ticked = ticks.filter((t) => t.checked);
        const cleared = ticked.reduce((sum, t) => sum + (paise(t.dataset.signed) ?? 0), start);
        const statement = paise(statementInput?.value);
        ticks.forEach((t) => t.closest('tr')?.classList.toggle('is-ticked', t.checked));
        if (out.cleared) out.cleared.textContent = rupees(cleared);
        if (out.count) out.count.textContent = String(ticked.length);
        if (statement !== null) {
            const difference = statement - cleared;
            if (out.statement) out.statement.textContent = rupees(statement);
            if (out.difference) {
                out.difference.textContent = rupees(difference, true);
                out.difference.classList.toggle('text-danger', difference !== 0);
            }
            if (complete) complete.disabled = difference !== 0;
        }
        if (all) {
            all.checked = ticks.length > 0 && ticked.length === ticks.length;
            all.indeterminate = ticked.length > 0 && ticked.length < ticks.length;
        }
    };

    form.addEventListener('change', refresh);
    statementInput?.addEventListener('input', refresh);
    all?.addEventListener('change', () => {
        ticks.forEach((t) => {
            t.checked = all.checked;
        });
        refresh();
    });
    refresh();
}
