/*
 * Sidebar: always open on desktop (as on the owner-approved design canvas) and an off-canvas drawer below
 * 992px. The header menu button and the phone tab bar's More button open the drawer; Escape, the scrim, or
 * choosing a link closes it and returns focus to the menu button.
 */
const MOBILE = '(max-width: 991.98px)';

export function initSidebar(root) {
    const app = root.querySelector('[data-app-shell]');
    if (!app) {
        return;
    }
    const toggle = app.querySelector('[data-toggle-sidebar]');
    const isMobile = () => window.matchMedia(MOBILE).matches;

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
        const open = app.classList.toggle('sidebar-open');
        toggle.setAttribute('aria-expanded', String(open));
        if (open) {
            app.querySelector('.pmm-sidebar a, .pmm-sidebar button')?.focus();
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
