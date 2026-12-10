/*
 * Toasts and tooltips. Server-flashed toasts are rendered into the toast stack by Blade and shown here;
 * other scripts can raise one with: document.dispatchEvent(new CustomEvent('pmm:toast', { detail })).
 */
import { Toast, Tooltip } from 'bootstrap';

const ICONS = {
    success: 'bi-check-circle-fill text-success',
    danger: 'bi-x-octagon-fill text-danger',
    warning: 'bi-exclamation-triangle-fill text-warning',
    info: 'bi-info-circle-fill text-info',
};

function buildToast({ title, message = '', tone = 'success' }) {
    const toast = document.createElement('div');
    toast.className = 'toast';
    toast.setAttribute('role', tone === 'danger' ? 'alert' : 'status');
    toast.setAttribute('aria-live', tone === 'danger' ? 'assertive' : 'polite');
    toast.setAttribute('aria-atomic', 'true');
    const body = document.createElement('div');
    body.className = 'toast-body d-flex gap-2 align-items-start';
    const icon = document.createElement('i');
    icon.className = `bi ${ICONS[tone] ?? ICONS.info} fs-5`;
    icon.setAttribute('aria-hidden', 'true');
    const text = document.createElement('div');
    text.className = 'flex-grow-1';
    const heading = document.createElement('div');
    heading.className = 'fw-semibold';
    heading.textContent = title;
    text.append(heading);
    if (message) {
        const detail = document.createElement('div');
        detail.className = 'text-muted';
        detail.textContent = message;
        text.append(detail);
    }
    const close = document.createElement('button');
    close.type = 'button';
    close.className = 'btn-close';
    close.setAttribute('data-bs-dismiss', 'toast');
    close.setAttribute('aria-label', 'Close');
    body.append(icon, text, close);
    toast.append(body);
    return toast;
}

export function initFeedback(root) {
    const stack = root.querySelector('[data-toast-stack]');

    stack?.querySelectorAll('.toast').forEach((element) => Toast.getOrCreateInstance(element, { delay: 5000 }).show());

    root.addEventListener('pmm:toast', (event) => {
        if (!stack) {
            return;
        }
        const element = buildToast(event.detail ?? {});
        stack.append(element);
        element.addEventListener('hidden.bs.toast', () => element.remove());
        Toast.getOrCreateInstance(element, { delay: 5000 }).show();
    });

    root.querySelectorAll('[data-bs-toggle="tooltip"]').forEach((element) => Tooltip.getOrCreateInstance(element));
}
