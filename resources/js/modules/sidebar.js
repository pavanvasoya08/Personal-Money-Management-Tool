/*
 * Sidebar: collapses to icons on desktop (remembered per browser) and opens as an off-canvas drawer below
 * 992px. Escape, the scrim, or choosing a link closes the drawer and returns focus to the toggle.
 */
const STORAGE_KEY = 'pmm.sidebar.collapsed';
const MOBILE = '(max-width: 991.98px)';

function readCollapsed() {
    try {
        return window.localStorage.getItem(STORAGE_KEY) === '1';
    } catch {
        return false;
    }
}

function writeCollapsed(value) {
    try {
        window.localStorage.setItem(STORAGE_KEY, value ? '1' : '0');
    } catch {
        // Storage can be unavailable (private mode); collapsing still works for this page.
    }
}

export function initSidebar(root) {
    const app = root.querySelector('[data-app-shell]');
    if (!app) {
        return;
    }
    const toggle = app.querySelector('[data-toggle-sidebar]');
    const isMobile = () => window.matchMedia(MOBILE).matches;

    app.classList.toggle('sidebar-collapsed', readCollapsed());
    // The phone tab bar's More button opens the same drawer as the header's menu button.
    app.addEventListener('click', (event) => {
        if (event.target.closest('[data-open-sidebar]')) {
            toggle?.click();
        }
    });

    const closeDrawer = () => {
        if (app.classList.contains('sidebar-open')) {
            app.classList.remove('sidebar-open');
            toggle?.setAttribute('aria-expanded', 'false');
            toggle?.focus();
        }
    };

    toggle?.addEventListener('click', () => {
        if (isMobile()) {
            const open = app.classList.toggle('sidebar-open');
            toggle.setAttribute('aria-expanded', String(open));
            if (open) {
                app.querySelector('.pmm-sidebar a, .pmm-sidebar button')?.focus();
            }
        } else {
            const collapsed = app.classList.toggle('sidebar-collapsed');
            toggle.setAttribute('aria-expanded', String(!collapsed));
            writeCollapsed(collapsed);
        }
    });

    app.addEventListener('click', (event) => {
        if (event.target.closest('[data-close-sidebar]') || (event.target.closest('.pmm-nav-link') && isMobile())) {
            closeDrawer();
        }
    });

    root.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            closeDrawer();
        }
    });
}
