/*
 * Budget and goal forms (Phase 8). Convenience only — the server applies every rule again.
 * - [data-repeater]: add and remove rows from a <template> (budget categories).
 * - [data-budget-form]: shows the end date only for Custom periods and the "repeats" switch otherwise, and
 *   shows the sum of the category limits.
 * - [data-goal-entry]: shows the account picker only when "Also move the money" is on.
 */
export function initPlanning(root) {
    root.querySelectorAll('[data-repeater]').forEach(initRepeater);
    root.querySelectorAll('[data-budget-form]').forEach(initBudgetForm);
    root.querySelectorAll('[data-goal-entry]').forEach(initGoalEntry);
}

function initRepeater(box) {
    const rows = box.querySelector('[data-repeater-rows]');
    const template = box.querySelector('template[data-repeater-template]');
    const add = box.querySelector('[data-repeater-add]');
    if (!rows || !template) {
        return;
    }
    const min = Number(box.dataset.repeaterMin || 1);
    let next = rows.querySelectorAll('[data-repeater-row]').length;
    const refresh = () => {
        const many = rows.querySelectorAll('[data-repeater-row]').length > Math.max(min, 1);
        rows.querySelectorAll('[data-repeater-remove]').forEach((button) => {
            button.hidden = !many;
        });
        box.dispatchEvent(new Event('repeater:change', { bubbles: true }));
    };
    add?.addEventListener('click', () => {
        rows.insertAdjacentHTML('beforeend', template.innerHTML.replaceAll('__INDEX__', String(next)));
        next += 1;
        rows.lastElementChild?.querySelector('select, input')?.focus();
        refresh();
    });
    rows.addEventListener('click', (event) => {
        const button = event.target.closest('[data-repeater-remove]');
        if (button) {
            button.closest('[data-repeater-row]')?.remove();
            refresh();
        }
    });
    refresh();
}

function initBudgetForm(form) {
    const type = form.querySelector('[data-budget-type]');
    const sum = form.querySelector('[data-line-sum]');
    const apply = () => {
        const custom = type?.value === 'custom';
        form.querySelectorAll('[data-show-when="custom"]').forEach((el) => {
            el.hidden = !custom;
            el.querySelectorAll('input').forEach((i) => {
                i.disabled = !custom;
            });
        });
        form.querySelectorAll('[data-show-unless="custom"]').forEach((el) => {
            el.hidden = custom;
        });
    };
    const total = () => {
        if (!sum) {
            return;
        }
        let paise = 0;
        let any = false;
        form.querySelectorAll('[data-line-limit]').forEach((input) => {
            const clean = input.value.replace(/[₹,\s]/g, '');
            if (/^\d+(\.\d{1,2})?$/.test(clean)) {
                const [whole, fraction = ''] = clean.split('.');
                paise += Number(whole) * 100 + Number(fraction.padEnd(2, '0'));
                any = true;
            }
        });
        sum.textContent = any ? `Categories add up to ₹${Math.floor(paise / 100).toLocaleString('en-IN')}.${String(paise % 100).padStart(2, '0')}` : '';
    };
    type?.addEventListener('change', apply);
    form.addEventListener('input', total);
    form.addEventListener('repeater:change', total);
    apply();
    total();
}

function initGoalEntry(form) {
    const toggle = form.querySelector('[data-move-money]');
    const target = form.querySelector('[data-move-account]');
    const direction = form.querySelector('input[name="direction"]');
    const label = target?.querySelector('label');
    if (!toggle || !target) {
        return;
    }
    const apply = () => {
        target.hidden = !toggle.checked;
        target.querySelectorAll('select').forEach((s) => {
            s.disabled = !toggle.checked;
        });
        const out = direction?.value === 'withdrawal';
        if (label?.firstChild) {
            label.firstChild.textContent = out ? 'Move it to ' : 'Move it from ';
        }
    };
    toggle.addEventListener('change', apply);
    direction?.addEventListener('change', apply);
    apply();
}
