/*
 * Transaction form: shows the fields that fit the chosen type and offers only matching choices
 * (income → accounts and income categories; expense → accounts and cards, expense categories; transfer →
 * from/to). Hidden fields are disabled so they are not submitted. The split editor (Phase 7) adds and removes
 * parts and shows how much of the amount is still unassigned. Convenience only: the server applies every rule
 * again (including that the parts add up exactly), and without JavaScript all fields stay visible.
 */
export function initTransactionForm(root) {
    root.querySelectorAll('[data-txn-form]').forEach((form) => {
        const typeInput = form.querySelector('input[name="type"]');
        if (!typeInput) {
            return;
        }
        const split = initSplitEditor(form);

        const apply = () => {
            const type = typeInput.value || 'expense';

            form.querySelectorAll('[data-show-for]').forEach((group) => {
                const visible = group.dataset.showFor.split(' ').includes(type);
                group.hidden = !visible;
                group.querySelectorAll('input, select, textarea').forEach((control) => {
                    control.disabled = !visible;
                });
            });

            const kind = type === 'income' ? 'income' : 'expense';
            form.querySelectorAll('select[data-category-select]').forEach((select) => {
                filterOptions(select, (option) => option.dataset.kind === kind);
            });

            const holding = form.querySelector('select[name="holding"]');
            if (holding) {
                filterOptions(holding, (option) => type !== 'income' || option.dataset.kind === 'account');
            }

            split?.apply();
        };

        typeInput.addEventListener('change', apply);
        apply();
    });
}

function initSplitEditor(form) {
    const toggle = form.querySelector('[data-split-toggle]');
    const on = form.querySelector('[data-split-on]');
    const off = form.querySelector('[data-split-off]');
    const rows = form.querySelector('[data-split-rows]');
    const template = form.querySelector('template[data-split-template]');
    const add = form.querySelector('[data-split-add]');
    const remaining = form.querySelector('[data-split-remaining]');
    const total = form.querySelector('[data-split-total]');
    if (!toggle || !on || !off || !rows || !template) {
        return null;
    }
    let next = rows.querySelectorAll('[data-split-row]').length;

    const paise = (value) => {
        const clean = String(value || '').replace(/[₹,\s]/g, '');
        if (!/^\d+(\.\d{1,2})?$/.test(clean)) {
            return null;
        }
        const [whole, fraction = ''] = clean.split('.');
        return Number(whole) * 100 + Number(fraction.padEnd(2, '0'));
    };
    const rupees = (p) => {
        const sign = p < 0 ? '−' : '';
        const abs = Math.abs(p);
        return `${sign}₹${Math.floor(abs / 100).toLocaleString('en-IN')}.${String(abs % 100).padStart(2, '0')}`;
    };

    const refresh = () => {
        const parts = [...rows.querySelectorAll('[data-split-amount]')].map((input) => paise(input.value)).filter((p) => p !== null);
        const assigned = parts.reduce((sum, p) => sum + p, 0);
        const amount = paise(total?.value);
        if (remaining) {
            if (amount === null) {
                remaining.textContent = `Parts: ${rupees(assigned)}`;
                remaining.className = 'fs-sm text-muted';
            } else {
                const left = amount - assigned;
                remaining.textContent = left === 0 ? `Parts add up to ${rupees(amount)} ✓` : `${rupees(left)} ${left > 0 ? 'still to assign' : 'over the amount'}`;
                remaining.className = `fs-sm ${left === 0 ? 'text-success' : 'text-danger'}`;
            }
        }
        const many = rows.querySelectorAll('[data-split-row]').length > 2;
        rows.querySelectorAll('[data-split-remove]').forEach((button) => {
            button.hidden = !many;
        });
    };

    const apply = () => {
        const enabled = toggle.checked && !toggle.disabled;
        on.hidden = !enabled;
        off.hidden = enabled;
        on.querySelectorAll('input, select').forEach((control) => {
            control.disabled = !enabled;
        });
        off.querySelectorAll('select').forEach((control) => {
            control.disabled = enabled || toggle.disabled;
        });
        if (add) {
            add.hidden = !enabled;
        }
        refresh();
    };

    toggle.addEventListener('change', apply);
    rows.addEventListener('input', refresh);
    total?.addEventListener('input', refresh);
    rows.addEventListener('click', (event) => {
        const button = event.target.closest('[data-split-remove]');
        if (button) {
            button.closest('[data-split-row]')?.remove();
            refresh();
        }
    });
    add?.addEventListener('click', () => {
        const html = template.innerHTML.replaceAll('__INDEX__', String(next));
        next += 1;
        rows.insertAdjacentHTML('beforeend', html);
        const row = rows.lastElementChild;
        const type = form.querySelector('input[name="type"]')?.value || 'expense';
        const kind = type === 'income' ? 'income' : 'expense';
        row.querySelectorAll('select[data-category-select]').forEach((select) => filterOptions(select, (option) => option.dataset.kind === kind));
        row.querySelector('select')?.focus();
        refresh();
    });

    return { apply };
}

function filterOptions(select, keep) {
    select.querySelectorAll('option[data-kind]').forEach((option) => {
        const allowed = keep(option);
        option.hidden = !allowed;
        option.disabled = !allowed;
        if (!allowed && option.selected) {
            select.value = '';
        }
    });
    select.querySelectorAll('optgroup').forEach((group) => {
        group.hidden = ![...group.querySelectorAll('option')].some((option) => !option.hidden);
    });
}
