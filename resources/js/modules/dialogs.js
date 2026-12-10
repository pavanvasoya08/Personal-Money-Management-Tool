/*
 * Confirmation dialogs. A permanent-delete confirmation keeps its confirm button disabled until the exact
 * phrase (for example DELETE) is typed. Opening a dialog moves focus to its first field or its cancel
 * button; Bootstrap restores focus to the trigger when it closes.
 */
export function initDialogs(root) {
    root.addEventListener('input', (event) => {
        const input = event.target.closest('[data-confirm-phrase]');
        if (!input) {
            return;
        }
        const button = input.closest('.modal')?.querySelector('[data-confirm-submit]');
        if (button) {
            button.disabled = input.value.trim() !== input.dataset.confirmPhrase;
        }
    });

    root.addEventListener('shown.bs.modal', (event) => {
        const target = event.target.querySelector('[data-confirm-phrase], [data-autofocus], [data-bs-dismiss="modal"]');
        target?.focus();
    });

    root.addEventListener('hidden.bs.modal', (event) => {
        event.target.querySelectorAll('[data-confirm-phrase]').forEach((input) => {
            input.value = '';
        });
        event.target.querySelectorAll('[data-confirm-submit][data-requires-phrase]').forEach((button) => {
            button.disabled = true;
        });
    });
}
