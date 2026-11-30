// Minimal service worker: makes the app installable and speeds up static
// assets. Everything else (pages, API calls) always goes to the network,
// since this inbox must never show stale conversations or order data.
const STATIC_CACHE = 'luprah-static-v1';

self.addEventListener('install', (event) => {
    self.skipWaiting();
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys().then((keys) => Promise.all(
            keys.filter((key) => key !== STATIC_CACHE).map((key) => caches.delete(key))
        )).then(() => self.clients.claim())
    );
});

function isStaticAsset(url) {
    return /\/(css|js|images)\//.test(url.pathname);
}

self.addEventListener('fetch', (event) => {
    const url = new URL(event.request.url);
    if (event.request.method !== 'GET' || url.origin !== self.location.origin || !isStaticAsset(url)) {
        return; // let the browser handle it normally (always fresh)
    }

    event.respondWith(
        caches.open(STATIC_CACHE).then((cache) => cache.match(event.request).then((cached) => {
            const fetchPromise = fetch(event.request).then((response) => {
                if (response.ok) cache.put(event.request, response.clone());
                return response;
            }).catch(() => cached);
            return cached || fetchPromise;
        }))
    );
});
