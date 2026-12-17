/*
 * Plastic and Glass CRM – service worker (scope: /admin).
 *
 * PRIVACY RULES (enforced below and covered by automated tests):
 *  - Only versioned, static, public assets are cached: build files, Filament assets, fonts, PWA icons.
 *  - NEVER cached: HTML of any page (all admin pages are authenticated), Livewire / API / AJAX
 *    responses, documents, photos, downloads, anything under the deny-list, any non-GET request,
 *    any cross-origin request, any response that is not a plain 200 or is marked no-store/private.
 *  - Navigations always go to the network; when it is unreachable a generic offline page is shown.
 */
'use strict';

const VERSION = '__VERSION__';
const CACHE = 'pg-admin-static-' + VERSION;
const OFFLINE_URL = '/pwa/offline.html';
const PRECACHE = [OFFLINE_URL, '/pwa/icons/icon-192.png'];

// Explicit deny-list: checked first, wins over everything.
const DENY = [
    /^\/admin(\/|$)/,
    /^\/livewire/,
    /^\/api\//,
    /^\/storage\//,
    /^\/portal(\/|$)/,
    /^\/install(\/|$)/,
    /^\/cron\//,
    /^\/filament\//,
    /\.(php|html?|json|pdf|zip|csv|xlsx?|docx?)$/i,
];

// Allow-list of static asset locations.
const ALLOW = [
    /^\/build\/assets\/[A-Za-z0-9._-]+\.(js|css|woff2?|png|jpe?g|svg|webp|avif)$/,
    /^\/(js|css|fonts)\/filament\/.+\.(js|css|woff2?)$/,
    /^\/fonts\/.+\.(woff2?)$/,
    /^\/pwa\/icons\/[A-Za-z0-9._-]+\.png$/,
];

function isCacheable(url) {
    if (url.origin !== self.location.origin) {
        return false;
    }

    const path = url.pathname;

    if (path === OFFLINE_URL) {
        return true;
    }

    if (DENY.some((rule) => rule.test(path))) {
        return false;
    }

    return ALLOW.some((rule) => rule.test(path));
}

function isSafeResponse(response) {
    if (!response || response.status !== 200 || response.type !== 'basic') {
        return false;
    }

    const cacheControl = (response.headers.get('Cache-Control') || '').toLowerCase();
    const contentType = (response.headers.get('Content-Type') || '').toLowerCase();

    return !cacheControl.includes('no-store') && !cacheControl.includes('private') && !contentType.includes('text/html');
}

self.addEventListener('install', (event) => {
    // No skipWaiting() here: a new version only takes over after the user confirms the prompt.
    event.waitUntil(caches.open(CACHE).then((cache) => cache.addAll(PRECACHE)));
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys()
            .then((keys) => Promise.all(keys.filter((key) => key.startsWith('pg-admin-') && key !== CACHE).map((key) => caches.delete(key))))
            .then(() => self.clients.claim())
    );
});

self.addEventListener('message', (event) => {
    if (event.data && event.data.type === 'SKIP_WAITING') {
        self.skipWaiting();
    }
});

self.addEventListener('fetch', (event) => {
    const request = event.request;

    if (request.method !== 'GET') {
        return; // never touch form posts / Livewire updates
    }

    const url = new URL(request.url);

    if (request.mode === 'navigate') {
        // Pages are never cached; only the offline notice is served from the cache.
        event.respondWith(fetch(request).catch(() => caches.match(OFFLINE_URL)));

        return;
    }

    if (!isCacheable(url)) {
        return; // browser default: straight to the network, nothing stored
    }

    event.respondWith(
        caches.match(request).then((cached) => {
            if (cached) {
                return cached;
            }

            return fetch(request).then((response) => {
                if (isSafeResponse(response)) {
                    const copy = response.clone();
                    caches.open(CACHE).then((cache) => cache.put(request, copy));
                }

                return response;
            });
        })
    );
});
