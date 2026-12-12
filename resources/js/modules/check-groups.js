/*
 * Permission lists.
 * - A button with data-check-group="<name>" and data-checked="1|0" ticks or clears every enabled checkbox with
 *   data-group="<name>". Disabled (Reserved) boxes are never changed.
 * - Role matrix (rows with data-perm-row): the "All" box of a row ticks or clears that module; a column button
 *   (data-perm-col) ticks or clears that action for every module; ticking an action also ticks View, and
 *   clearing View clears the module's other actions — the same rule the server applies when saving.
 * The server validates every submitted key again.
 */
const rowBoxes = (row) => [...row.querySelectorAll('input[type="checkbox"][data-perm-action]:not(:disabled)')];

function refreshRow(row) {
    const all = row.querySelector('[data-perm-all]');
    if (!all) {
        return;
    }
    const boxes = rowBoxes(row);
    const ticked = boxes.filter((box) => box.checked).length;
    all.checked = boxes.length > 0 && ticked === boxes.length;
    all.indeterminate = ticked > 0 && ticked < boxes.length;
}

function refreshAll(root) {
    root.querySelectorAll('[data-perm-row]').forEach(refreshRow);
}

function applyViewRule(box) {
    const row = box.closest('[data-perm-row]');
    if (!row) {
        return;
    }
    const view = row.querySelector('input[data-perm-action="view"]:not(:disabled)');
    if (!view) {
        return;
    }
    if (box === view && !view.checked) {
        rowBoxes(row).forEach((other) => { other.checked = false; });
    } else if (box !== view && box.checked) {
        view.checked = true;
    }
}

export function initCheckGroups(root) {
    root.addEventListener('click', (event) => {
        const groupButton = event.target.closest('[data-check-group]');
        if (groupButton) {
            const name = groupButton.dataset.checkGroup;
            const checked = groupButton.dataset.checked === '1';
            root.querySelectorAll(`input[type="checkbox"][data-group="${CSS.escape(name)}"]:not(:disabled)`).forEach((box) => {
                box.checked = checked;
            });
            refreshAll(root);
            return;
        }

        const columnButton = event.target.closest('[data-perm-col]');
        if (columnButton) {
            const table = columnButton.closest('table');
            const boxes = [...table.querySelectorAll(`input[data-perm-action="${CSS.escape(columnButton.dataset.permCol)}"]:not(:disabled)`)];
            const tick = boxes.some((box) => !box.checked);
            boxes.forEach((box) => {
                box.checked = tick;
                applyViewRule(box);
            });
            refreshAll(table);
        }
    });

    root.addEventListener('change', (event) => {
        const target = event.target;
        if (target.matches?.('[data-perm-all]')) {
            const row = target.closest('[data-perm-row]');
            rowBoxes(row).forEach((box) => { box.checked = target.checked; });
            refreshRow(row);
        } else if (target.matches?.('input[data-perm-action]')) {
            applyViewRule(target);
            refreshRow(target.closest('[data-perm-row]'));
        }
    });

    refreshAll(root);
}
