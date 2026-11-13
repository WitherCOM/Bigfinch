const CACHE_NAME = 'bigfinch-pwa-v2';
const OFFLINE_URL = '/offline.html';
const APP_PAGE = '/quick-add';
const PRECACHE_URLS = [OFFLINE_URL, '/icons/icon-192.png', '/icons/icon-512.png', '/js/quick-add.js'];
const STATIC_PREFIXES = ['/build/', '/css/', '/js/', '/fonts/', '/icons/'];

self.addEventListener('install', (event) => {
    event.waitUntil(caches.open(CACHE_NAME).then((cache) => cache.addAll(PRECACHE_URLS)));
    self.skipWaiting();
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys()
            .then((keys) => Promise.all(keys.filter((key) => key !== CACHE_NAME).map((key) => caches.delete(key))))
            .then(() => self.clients.claim())
    );
});

self.addEventListener('fetch', (event) => {
    const { request } = event;
    const url = new URL(request.url);

    if (request.method !== 'GET' || url.origin !== self.location.origin) {
        return;
    }

    if (request.mode === 'navigate') {
        // The quick-add page is the offline app: network first, keep the last good copy for offline use.
        if (url.pathname === APP_PAGE) {
            event.respondWith(
                fetch(request)
                    .then((response) => {
                        if (response.ok && !response.redirected) {
                            const copy = response.clone();
                            caches.open(CACHE_NAME).then((cache) => cache.put(APP_PAGE, copy));
                        }

                        return response;
                    })
                    .catch(() => caches.match(APP_PAGE).then((cached) => cached || caches.match(OFFLINE_URL)))
            );

            return;
        }

        // Everything else is authenticated and dynamic: network only, with an offline fallback.
        event.respondWith(fetch(request).catch(() => caches.match(OFFLINE_URL)));

        return;
    }

    // Static assets: serve from cache and refresh it in the background.
    if (STATIC_PREFIXES.some((prefix) => url.pathname.startsWith(prefix))) {
        event.respondWith(
            caches.open(CACHE_NAME).then((cache) =>
                cache.match(request).then((cached) => {
                    const network = fetch(request).then((response) => {
                        if (response.ok) {
                            cache.put(request, response.clone());
                        }

                        return response;
                    });

                    return cached || network;
                })
            )
        );
    }
});
