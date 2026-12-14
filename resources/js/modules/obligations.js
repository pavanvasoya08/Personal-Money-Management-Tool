/*
 * Lending, EMI, subscription and recurring forms (Phase 9). Convenience only — the server checks everything again.
 * - [data-show-for="field=value1,value2"]: shown only while the field (a select with data-toggle-source, or a
 *   hidden input with data-toggle-value="field") has one of the values. Fields inside a hidden part are
 *   disabled, so they are not sent (for example the income and expense category pickers share one name).
 * - [data-emi-form]: suggests the EMI from amount, rate and months (asks the server; nothing is stored).
 * - [data-purchase-amount]: shows the total of the purchases paid by the lender.
 */
import { formatInr } from './forms.js';

export function initObligations(root) {
    root.querySelectorAll('form[data-obligation-form]').forEach((form) => {
        initToggles(form);
        if (form.hasAttribute('data-emi-form')) {
            initEmiPreview(form);
            initPurchaseSum(form);
        }
    });
}

function initToggles(form) {
    const parts = [...form.querySelectorAll('[data-show-for]')];
    if (parts.length === 0) {
        return;
    }
    form.querySelectorAll('input, select, textarea, button').forEach((field) => {
        if (field.disabled) {
            field.dataset.alwaysDisabled = '1';
        }
    });
    const values = () => {
        const current = {};
        form.querySelectorAll('select[data-toggle-source]').forEach((select) => {
            current[select.name] = select.value;
        });
        form.querySelectorAll('input[data-toggle-value]').forEach((input) => {
            current[input.dataset.toggleValue] = input.value;
        });
        return current;
    };
    const matches = (el, current) => {
        const [key, list] = el.dataset.showFor.split('=');
        return list.split(',').includes(current[key] ?? '');
    };
    const apply = () => {
        const current = values();
        parts.forEach((el) => {
            el.hidden = !matches(el, current);
        });
        form.querySelectorAll('input, select, textarea').forEach((field) => {
            if (field.dataset.alwaysDisabled || field.type === 'hidden' && !field.closest('[data-show-for]')) {
                return;
            }
            const hidden = field.closest('[data-show-for][hidden]') !== null;
            field.disabled = hidden;
        });
    };
    form.addEventListener('change', (event) => {
        if (event.target.matches('[data-toggle-source]')) {
            apply();
        }
    });
    apply();
}

function initEmiPreview(form) {
    const url = form.dataset.calculateUrl;
    const preview = form.querySelector('[data-emi-preview]');
    const emiInput = form.querySelector('input[name="emi_amount"]');
    if (!url || !preview) {
        return;
    }
    let timer = null;
    const read = (name) => (form.querySelector(`[name="${name}"]`)?.value || '').replace(/[₹,\s]/g, '');
    const update = () => {
        const params = new URLSearchParams({ principal: read('principal'), interest_rate_annual: read('interest_rate_annual'), tenure_months: read('tenure_months') });
        if (!params.get('principal') || params.get('interest_rate_annual') === '' || !params.get('tenure_months')) {
            preview.textContent = '';
            return;
        }
        fetch(`${url}?${params}`, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
            .then((response) => (response.ok ? response.json() : null))
            .then((data) => {
                if (data?.emi) {
                    preview.textContent = `Calculated EMI ${data.emi_text} · total interest ${data.interest_text}`;
                    if (emiInput) {
                        emiInput.placeholder = formatInr(data.emi);
                    }
                } else {
                    preview.textContent = '';
                }
            })
            .catch(() => {
                preview.textContent = '';
            });
    };
    form.addEventListener('input', (event) => {
        if (event.target.closest('[data-emi-input]') || event.target.matches('[data-emi-input]')) {
            clearTimeout(timer);
            timer = setTimeout(update, 350);
        }
    });
    update();
}

function initPurchaseSum(form) {
    const out = form.querySelector('[data-purchase-sum]');
    if (!out) {
        return;
    }
    const paise = (value) => {
        const clean = (value || '').replace(/[₹,\s]/g, '');
        if (!/^\d+(\.\d{1,2})?$/.test(clean)) {
            return 0;
        }
        const [rupees, fraction = ''] = clean.split('.');
        return Number(rupees) * 100 + Number((fraction + '00').slice(0, 2));
    };
    const update = () => {
        let total = 0;
        form.querySelectorAll('[data-purchase-amount]').forEach((input) => {
            total += paise(input.value);
        });
        const principal = paise(form.querySelector('[name="principal"]')?.value);
        const text = (p) => formatInr(`${Math.floor(p / 100)}.${String(p % 100).padStart(2, '0')}`);
        out.textContent = principal ? `Total ₹${text(total)} of ₹${text(principal)}` : `Total ₹${text(total)}`;
    };
    form.addEventListener('input', update);
    form.addEventListener('repeater:change', update);
    update();
}
