const CACHE_NAME = 'bigfinch-pwa-v4';
const OFFLINE_URL = '/offline.html';
const APP_PAGE = '/quick-add';
const SYNC_TAG = 'quick-add-sync';
const QUEUE_CONFIG = { storeUrl: '/quick-add', tokenUrl: '/quick-add/token' };
const PRECACHE_URLS = [OFFLINE_URL, '/icons/icon-192.png', '/icons/icon-512.png', '/js/quick-add.js', '/js/quick-add-queue.js', '/js/quick-add-receipt-parser.js', '/js/quick-add-ocr.js', '/js/vendor/tesseract/tesseract.min.js', '/js/vendor/tesseract/worker.min.js'];

importScripts('/js/quick-add-queue.js');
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

    // Large, versioned OCR engine and language files: cache first, only hit the network once.
    if (url.pathname.startsWith('/js/vendor/')) {
        event.respondWith(
            caches.open(CACHE_NAME).then((cache) =>
                cache.match(request).then((cached) => cached || fetch(request).then((response) => {
                    if (response.ok) {
                        cache.put(request, response.clone());
                    }

                    return response;
                }))
            )
        );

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

// Background Sync: upload the queued transactions even when the page is closed. A failed run is retried by the browser.
self.addEventListener('sync', (event) => {
    if (event.tag !== SYNC_TAG) {
        return;
    }

    event.waitUntil(
        self.QuickAddQueue.sync(QUEUE_CONFIG).then(async (status) => {
            const clients = await self.clients.matchAll({ type: 'window' });
            clients.forEach((client) => client.postMessage({ type: 'quick-add-synced', status }));

            if (status === 'failed') {
                throw new Error('Quick add sync failed');
            }
        })
    );
});
