/*
 * Group selection for permission lists: a button with data-check-group="<name>" and data-checked="1|0"
 * ticks or clears every enabled checkbox with data-group="<name>". Disabled (Reserved) boxes are never
 * changed. The server validates every submitted key again.
 */
export function initCheckGroups(root) {
    root.addEventListener('click', (event) => {
        const button = event.target.closest('[data-check-group]');
        if (!button) {
            return;
        }
        const name = button.dataset.checkGroup;
        const checked = button.dataset.checked === '1';
        root.querySelectorAll(`input[type="checkbox"][data-group="${CSS.escape(name)}"]:not(:disabled)`).forEach((box) => {
            box.checked = checked;
        });
    });
}
