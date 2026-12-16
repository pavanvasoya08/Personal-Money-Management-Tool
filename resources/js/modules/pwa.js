/*
 * PWA (Phase 15): registers the static-asset service worker (public/sw.js) and, when a new version has been
 * installed, shows a small notice with a "Reload" button. The new version takes over only when the user asks;
 * nothing reloads by itself. No push notifications, no background sync.
 */
function showUpdateNotice(worker) {
    if (document.getElementById('pmm-update-notice')) {
        return;
    }
    const notice = document.createElement('div');
    notice.id = 'pmm-update-notice';
    notice.className = 'pmm-update-notice';
    notice.setAttribute('role', 'status');
    notice.setAttribute('aria-live', 'polite');
    const text = document.createElement('span');
    text.textContent = 'A new version of the app is available.';
    const reload = document.createElement('button');
    reload.type = 'button';
    reload.className = 'btn btn-sm btn-primary';
    reload.textContent = 'Reload';
    reload.addEventListener('click', () => {
        reload.disabled = true;
        worker.postMessage('pmm:skip-waiting');
    });
    const later = document.createElement('button');
    later.type = 'button';
    later.className = 'btn btn-sm btn-plain';
    later.textContent = 'Later';
    later.addEventListener('click', () => notice.remove());
    notice.append(text, reload, later);
    document.body.append(notice);
}

export function initPwa() {
    if (!('serviceWorker' in navigator) || !window.isSecureContext) {
        return;
    }
    let reloading = false;
    const start = () => {
        navigator.serviceWorker.register('/sw.js', { scope: '/' }).then((registration) => {
            if (registration.waiting && navigator.serviceWorker.controller) {
                showUpdateNotice(registration.waiting);
            }
            registration.addEventListener('updatefound', () => {
                const installing = registration.installing;
                installing?.addEventListener('statechange', () => {
                    if (installing.state === 'installed' && navigator.serviceWorker.controller) {
                        showUpdateNotice(installing);
                    }
                });
            });
        }).catch(() => { /* The app works the same without it. */ });
        // Only after the user chose "Reload" does a new worker take control; reload once then.
        navigator.serviceWorker.addEventListener('controllerchange', () => {
            if (reloading) {
                return;
            }
            reloading = true;
            window.location.reload();
        });
    };
    if (document.readyState === 'complete') {
        start();
    } else {
        window.addEventListener('load', start, { once: true });
    }
}
