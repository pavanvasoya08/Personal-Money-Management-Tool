/*
 * Styled dropdown for every single-choice <select class="form-select"> (reference UI "Select": a white rounded
 * panel with a soft shadow, semibold options, a highlighted choice, a search box on long lists). A browser's
 * own option list cannot be styled, so the list is drawn here, while the real <select> stays in the form
 * (visually hidden): it is what is submitted and validated, and every change is passed back to it with a
 * 'change' event, so auto-submit filters and the transaction form keep working. Options hidden or disabled by
 * other scripts are respected each time the list opens. Without JavaScript the native select is used.
 *
 * Keyboard: Enter, Space or ↓ opens; ↑/↓, Home and End move; Enter picks; Esc or Tab closes; typing jumps to an
 * option (or filters, when the list has a search box). Opt out with data-native on a select.
 */
const SEARCH_FROM = 9;
// data-searchable (UX-004): lists people pick from often (category, account or card, payee) search from 5.
const SEARCH_FROM_SEARCHABLE = 5;
const states = new WeakMap();
let open = null;
let uid = 0;

export function initSelects(root) {
    enhanceWithin(root);
    if (!initSelects.watching) {
        initSelects.watching = true;
        new MutationObserver((mutations) => {
            mutations.forEach((m) => m.addedNodes.forEach((node) => node.nodeType === 1 && enhanceWithin(node)));
        }).observe(document.body, { childList: true, subtree: true });
        document.addEventListener('mousedown', (event) => {
            if (open && !open.wrap.contains(event.target) && !open.panel?.contains(event.target)) {
                close(open, false);
            }
        });
        window.addEventListener('resize', () => open && place(open));
        document.addEventListener('scroll', (event) => {
            if (open && !open.panel?.contains(event.target)) {
                place(open);
            }
        }, true);
    }
}

function enhanceWithin(node) {
    const list = node.matches?.('select.form-select') ? [node] : [...(node.querySelectorAll?.('select.form-select') ?? [])];
    list.forEach(enhance);
}

function enhance(select) {
    if (states.has(select) || select.multiple || select.size > 1 || 'native' in select.dataset || select.closest('template, .pmm-select')) {
        return;
    }
    const wrap = document.createElement('div');
    wrap.className = 'pmm-select';
    ['w-auto', 'form-select-sm', 'form-select-lg'].forEach((c) => select.classList.contains(c) && wrap.classList.add(c === 'w-auto' ? 'pmm-select-auto' : c));
    select.parentNode.insertBefore(wrap, select);
    wrap.appendChild(select);
    select.classList.add('pmm-select-native');
    select.tabIndex = -1;
    select.setAttribute('aria-hidden', 'true');

    const trigger = document.createElement('button');
    trigger.type = 'button';
    trigger.className = 'form-select pmm-select-trigger';
    ['form-select-sm', 'form-select-lg'].forEach((c) => select.classList.contains(c) && trigger.classList.add(c));
    trigger.setAttribute('aria-haspopup', 'listbox');
    trigger.setAttribute('aria-expanded', 'false');
    trigger.innerHTML = '<span class="pmm-select-value"></span>';
    const label = select.id ? document.querySelector(`label[for="${CSS.escape(select.id)}"]`) : null;
    if (label) {
        label.id ||= `pmm-select-label-${(uid += 1)}`;
        trigger.setAttribute('aria-labelledby', `${label.id} ${(trigger.id = `pmm-select-trigger-${(uid += 1)}`)}`);
    } else if (select.getAttribute('aria-label')) {
        trigger.setAttribute('aria-label', select.getAttribute('aria-label'));
    }
    if (select.getAttribute('aria-describedby')) {
        trigger.setAttribute('aria-describedby', select.getAttribute('aria-describedby'));
    }
    wrap.appendChild(trigger);

    const state = { select, wrap, trigger, panel: null, items: [], active: -1, search: null, typed: '', typedAt: 0 };
    states.set(select, state);
    sync(state);

    select.addEventListener('change', () => sync(state));
    select.addEventListener('focus', () => trigger.focus());
    new MutationObserver(() => sync(state)).observe(select, { attributes: true, subtree: true, childList: true, attributeFilter: ['class', 'disabled', 'hidden', 'selected'] });

    trigger.addEventListener('click', () => (open === state ? close(state) : show(state)));
    trigger.addEventListener('keydown', (event) => {
        if (['ArrowDown', 'ArrowUp', 'Enter', ' '].includes(event.key)) {
            event.preventDefault();
            show(state);
        } else if (event.key.length === 1 && !event.ctrlKey && !event.metaKey && !event.altKey) {
            show(state);
            typeAhead(state, event.key);
        }
    });
}

function sync(state) {
    const { select, trigger } = state;
    const option = select.selectedOptions[0];
    trigger.querySelector('.pmm-select-value').textContent = option ? option.textContent.trim() : '';
    trigger.classList.toggle('is-placeholder', (!option || option.value === '') && !select.hasAttribute('data-auto-submit'));
    trigger.classList.toggle('is-invalid', select.classList.contains('is-invalid'));
    trigger.disabled = select.disabled;
}

function show(state) {
    if (state.select.disabled) {
        return;
    }
    if (open) {
        close(open, false);
    }
    open = state;
    const panel = document.createElement('div');
    panel.className = 'pmm-select-panel';
    panel.id = `pmm-select-panel-${(uid += 1)}`;
    panel.setAttribute('role', 'listbox');
    panel.tabIndex = -1;
    if (state.trigger.getAttribute('aria-labelledby')) {
        panel.setAttribute('aria-labelledby', state.trigger.getAttribute('aria-labelledby'));
    }
    state.panel = panel;

    const visible = [...state.select.options].filter((o) => !o.hidden && !o.parentElement.hidden);
    if (visible.length >= ('searchable' in state.select.dataset ? SEARCH_FROM_SEARCHABLE : SEARCH_FROM)) {
        const search = document.createElement('input');
        search.type = 'search';
        search.className = 'form-control pmm-select-search';
        search.placeholder = 'Search…';
        search.setAttribute('aria-label', 'Search the list');
        search.setAttribute('aria-controls', panel.id);
        // Its keys reach the panel's own keydown handler.
        search.addEventListener('input', () => filter(state, search.value));
        panel.appendChild(search);
        state.search = search;
    } else {
        state.search = null;
    }
    const list = document.createElement('div');
    list.className = 'pmm-select-list';
    panel.appendChild(list);

    state.items = [];
    const addOption = (option) => {
        if (option.hidden) {
            return;
        }
        const item = document.createElement('div');
        item.className = 'pmm-select-option';
        item.id = `${panel.id}-o${option.index}`;
        item.setAttribute('role', 'option');
        item.setAttribute('aria-selected', String(option.selected));
        item.textContent = option.textContent.trim() || ' ';
        item.dataset.index = String(option.index);
        if (option.disabled) {
            item.setAttribute('aria-disabled', 'true');
        }
        item.addEventListener('mousemove', () => activate(state, state.items.indexOf(item), false));
        item.addEventListener('click', () => !option.disabled && choose(state, option.index));
        list.appendChild(item);
        state.items.push(item);
    };
    [...state.select.children].forEach((child) => {
        if (child.tagName === 'OPTGROUP') {
            const options = [...child.children].filter((o) => !o.hidden);
            if (child.hidden || options.length === 0) {
                return;
            }
            const head = document.createElement('div');
            head.className = 'pmm-select-group';
            head.setAttribute('role', 'presentation');
            head.textContent = child.label;
            list.appendChild(head);
            options.forEach(addOption);
        } else {
            addOption(child);
        }
    });
    const empty = document.createElement('div');
    empty.className = 'pmm-select-empty';
    empty.textContent = 'No matches';
    empty.hidden = state.items.length > 0;
    list.appendChild(empty);

    panel.addEventListener('keydown', (event) => onKey(state, event));
    // Inside a drawer or dialog the panel stays within it, so their focus trap allows the search box.
    (state.wrap.closest('.offcanvas, .modal') ?? document.body).appendChild(panel);
    state.wrap.classList.add('is-open');
    state.trigger.setAttribute('aria-expanded', 'true');
    state.trigger.setAttribute('aria-controls', panel.id);
    place(state);

    const selected = state.items.findIndex((i) => i.getAttribute('aria-selected') === 'true');
    activate(state, selected >= 0 ? selected : nextEnabled(state, -1, 1), true);
    (state.search ?? panel).focus({ preventScroll: true });
}

function close(state, refocus = true) {
    state.panel?.remove();
    state.panel = null;
    state.wrap.classList.remove('is-open');
    state.trigger.setAttribute('aria-expanded', 'false');
    state.trigger.removeAttribute('aria-controls');
    if (open === state) {
        open = null;
    }
    if (refocus) {
        state.trigger.focus();
    }
}

function choose(state, index) {
    const { select } = state;
    if (select.selectedIndex !== index) {
        select.selectedIndex = index;
        select.dispatchEvent(new Event('input', { bubbles: true }));
        select.dispatchEvent(new Event('change', { bubbles: true }));
    }
    sync(state);
    close(state);
}

function place(state) {
    const { panel, trigger } = state;
    if (!panel) {
        return;
    }
    const rect = trigger.getBoundingClientRect();
    const gap = 6;
    const below = window.innerHeight - rect.bottom - gap - 8;
    const above = rect.top - gap - 8;
    const wanted = Math.min(panel.scrollHeight, 320);
    const up = below < Math.min(wanted, 200) && above > below;
    panel.style.maxHeight = `${Math.max(120, Math.min(320, up ? above : below))}px`;
    panel.style.minWidth = `${Math.max(rect.width, 200)}px`;
    panel.style.left = `${Math.max(8, Math.min(rect.left, window.innerWidth - Math.max(rect.width, 200) - 8))}px`;
    panel.style.top = up ? '' : `${rect.bottom + gap}px`;
    panel.style.bottom = up ? `${window.innerHeight - rect.top + gap}px` : '';
}

function activate(state, index, scroll) {
    state.items.forEach((item, i) => item.classList.toggle('is-active', i === index));
    state.active = index;
    const item = state.items[index];
    (state.search ?? state.panel)?.setAttribute('aria-activedescendant', item ? item.id : '');
    if (item && scroll) {
        item.scrollIntoView({ block: 'nearest' });
    }
}

function nextEnabled(state, from, step) {
    for (let i = from + step; i >= 0 && i < state.items.length; i += step) {
        const item = state.items[i];
        if (!item.hidden && item.getAttribute('aria-disabled') !== 'true') {
            return i;
        }
    }
    return from;
}

function onKey(state, event) {
    switch (event.key) {
        case 'ArrowDown':
            event.preventDefault();
            activate(state, nextEnabled(state, state.active, 1), true);
            break;
        case 'ArrowUp':
            event.preventDefault();
            activate(state, nextEnabled(state, state.active, -1), true);
            break;
        case 'Home':
            if (!state.search) {
                event.preventDefault();
                activate(state, nextEnabled(state, -1, 1), true);
            }
            break;
        case 'End':
            if (!state.search) {
                event.preventDefault();
                activate(state, nextEnabled(state, state.items.length, -1), true);
            }
            break;
        case 'Enter': {
            event.preventDefault();
            const item = state.items[state.active];
            if (item && !item.hidden && item.getAttribute('aria-disabled') !== 'true') {
                choose(state, Number(item.dataset.index));
            }
            break;
        }
        case 'Escape':
            event.preventDefault();
            event.stopPropagation();
            close(state);
            break;
        case 'Tab':
            close(state, false);
            break;
        default:
            if (!state.search && event.key.length === 1 && !event.ctrlKey && !event.metaKey && !event.altKey) {
                typeAhead(state, event.key);
            }
    }
}

function typeAhead(state, key) {
    const now = Date.now();
    state.typed = now - state.typedAt > 700 ? key.toLowerCase() : state.typed + key.toLowerCase();
    state.typedAt = now;
    const index = state.items.findIndex((item) => item.getAttribute('aria-disabled') !== 'true' && item.textContent.trim().toLowerCase().replace(/^[—\s]+/, '').startsWith(state.typed));
    if (index >= 0) {
        activate(state, index, true);
    }
}

function filter(state, text) {
    const term = text.trim().toLowerCase();
    let shown = 0;
    state.items.forEach((item) => {
        const match = term === '' || item.textContent.toLowerCase().includes(term);
        item.hidden = !match;
        shown += match ? 1 : 0;
    });
    state.panel.querySelectorAll('.pmm-select-group').forEach((head) => {
        let next = head.nextElementSibling;
        let any = false;
        while (next && next.classList.contains('pmm-select-option')) {
            any ||= !next.hidden;
            next = next.nextElementSibling;
        }
        head.hidden = !any;
    });
    state.panel.querySelector('.pmm-select-empty').hidden = shown > 0;
    const first = nextEnabled(state, -1, 1);
    activate(state, state.items[first] && !state.items[first].hidden ? first : -1, true);
}
