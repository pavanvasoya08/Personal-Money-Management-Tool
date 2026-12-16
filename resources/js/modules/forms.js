/*
 * Form behaviour: show/hide password, INR amount formatting on blur (display only — the server validates
 * and stores the exact decimal), segmented controls, and focusing the first invalid field.
 */
const inr = new Intl.NumberFormat('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

export function formatInr(raw) {
    const text = String(raw).trim();
    // A leading minus (or the typographic −) is kept: some balances are negative (an overdrawn account).
    const negative = /^[-\u2212]/.test(text);
    const clean = text.replace(/[^0-9.]/g, '');
    if (clean === '' || !/^\d*\.?\d{0,2}$/.test(clean)) {
        return null;
    }
    const [whole, paise = ''] = clean.split('.');
    const grouped = inr.format(Number(whole || '0')).split('.')[0];
    return `${negative ? '-' : ''}${grouped}.${paise.padEnd(2, '0')}`;
}

/*
 * UX-012: a form marked data-warn-unsaved asks before the page is left with changes that were not saved
 * (closing the tab, a link, Back). Submitting the form, or the user's own edits being undone, lifts it.
 */
function initUnsavedWarning(root) {
    const dirty = new Set();
    const snapshot = (form) => new URLSearchParams(new FormData(form)).toString();
    const initial = new WeakMap();
    root.querySelectorAll('form[data-warn-unsaved]').forEach((form) => {
        // Taken after the other form scripts (type switch, splits, selects) have set the form up.
        setTimeout(() => initial.set(form, snapshot(form)), 0);
        const check = () => (!initial.has(form) || snapshot(form) === initial.get(form) ? dirty.delete(form) : dirty.add(form));
        form.addEventListener('input', check);
        form.addEventListener('change', check);
        form.addEventListener('submit', () => dirty.delete(form));
    });
    if (root.querySelector('form[data-warn-unsaved]')) {
        window.addEventListener('beforeunload', (event) => {
            if (dirty.size > 0) {
                event.preventDefault();
                event.returnValue = '';
            }
        });
    }
}

export function initForms(root) {
    initUnsavedWarning(root);
    // A file or select that submits its own form as soon as it changes (e.g. the profile photo picker).
    root.addEventListener('change', (event) => {
        if (event.target.matches?.('[data-submit-on-change]')) {
            event.target.form?.requestSubmit();
        }
    });

    root.addEventListener('click', (event) => {
        const toggle = event.target.closest('[data-toggle-password]');
        if (toggle) {
            const input = root.getElementById(toggle.dataset.togglePassword);
            if (!input) {
                return;
            }
            const show = input.type === 'password';
            input.type = show ? 'text' : 'password';
            toggle.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
            toggle.setAttribute('aria-pressed', String(show));
            toggle.querySelector('i')?.classList.replace(show ? 'icon-eye' : 'icon-eye-off', show ? 'icon-eye-off' : 'icon-eye');
            return;
        }

        const segment = event.target.closest('[data-segment]');
        if (segment) {
            const group = segment.closest('.pmm-segmented');
            group?.querySelectorAll('[data-segment]').forEach((button) => {
                const active = button === segment;
                button.classList.toggle('active', active);
                button.setAttribute('aria-pressed', String(active));
            });
            const target = group?.dataset.input ? root.getElementById(group.dataset.input) : null;
            if (target) {
                target.value = segment.dataset.segment;
                target.dispatchEvent(new Event('change', { bubbles: true }));
            }
        }
    });

    root.addEventListener('focusout', (event) => {
        if (event.target.matches?.('[data-currency]')) {
            const formatted = formatInr(event.target.value);
            if (formatted !== null) {
                event.target.value = formatted;
            }
        }
    });

    // Before submit, send the plain decimal (no grouping commas) for currency inputs.
    root.addEventListener('submit', (event) => {
        event.target.querySelectorAll?.('[data-currency]').forEach((input) => {
            input.value = String(input.value).replace(/,/g, '');
        });
        const busy = event.target.querySelector('[type="submit"][data-loading-text]');
        if (busy) {
            busy.disabled = true;
            busy.setAttribute('aria-busy', 'true');
        }
    });

    const firstInvalid = root.querySelector('.is-invalid');
    if (firstInvalid && typeof firstInvalid.focus === 'function') {
        firstInvalid.focus({ preventScroll: false });
    }
}
