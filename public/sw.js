/*
 * PMM service worker (Phase 15, MRD Part 31). Static assets only:
 *  - build assets (/build/assets/*, content-hashed), icons and the offline page are cached;
 *  - every page, form, export, download and API request goes to the network and is never stored, so no
 *    financial data, signed-in page or file is ever kept on the device by the app;
 *  - when a page cannot be reached, the static offline page is shown. Nothing is queued or synced offline.
 * Bump VERSION when this file or the offline page changes; old caches are removed on activation.
 */
const VERSION = 'pmm-static-v2';
const PRECACHE = ['/offline.html', '/icons/icon-192.png', '/icons/icon-512.png', '/manifest.webmanifest'];

self.addEventListener('install', (event) => {
    event.waitUntil(caches.open(VERSION).then((cache) => cache.addAll(PRECACHE)));
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys()
            .then((keys) => Promise.all(keys.filter((key) => key.startsWith('pmm-') && key !== VERSION).map((key) => caches.delete(key))))
            .then(() => self.clients.claim()),
    );
});

// The page asks for the waiting version to take over only when the user clicks "Reload" (no forced reload).
self.addEventListener('message', (event) => {
    if (event.data === 'pmm:skip-waiting') {
        self.skipWaiting();
    }
});

function isStatic(url) {
    return url.origin === self.location.origin
        && (url.pathname.startsWith('/build/assets/') || url.pathname.startsWith('/icons/') || PRECACHE.includes(url.pathname));
}

self.addEventListener('fetch', (event) => {
    const request = event.request;
    if (request.method !== 'GET') {
        return; // Forms and actions: straight to the network, never touched.
    }
    const url = new URL(request.url);

    if (request.mode === 'navigate') {
        // Pages: network only; the offline page only when the network fails. The response is never cached.
        event.respondWith(fetch(request).catch(() => caches.match('/offline.html')));
        return;
    }

    if (isStatic(url)) {
        // Hashed assets never change under the same name: cache first, then the network (and keep a copy).
        event.respondWith(
            caches.match(request).then((cached) => cached || fetch(request).then((response) => {
                if (response.ok && response.type === 'basic') {
                    const copy = response.clone();
                    caches.open(VERSION).then((cache) => cache.put(request, copy));
                }
                return response;
            })),
        );
    }
    // Anything else (exports, downloads, previews, JSON): default network handling, not cached here.
});
