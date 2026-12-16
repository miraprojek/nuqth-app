/*
 * Service worker Portal Santri & Wali (Fase 10, D-118) — cakupan /portal.
 * Hanya menyimpan CANGKANG statis: aset Vite ber-hash (/build/…), ikon, dan halaman luring.
 * Halaman HTML & data pribadi TIDAK PERNAH disimpan: navigasi selalu ke jaringan, cadangannya halaman luring.
 */
const CACHE = 'nuqth-portal-v1';
const LURING = '/portal/luring';

self.addEventListener('install', (event) => {
    event.waitUntil(caches.open(CACHE).then((c) => c.addAll([LURING, '/images/publik/ikon/ikon-192.png'])).then(() => self.skipWaiting()));
});

self.addEventListener('activate', (event) => {
    event.waitUntil(caches.keys()
        .then((kunci) => Promise.all(kunci.filter((k) => k.startsWith('nuqth-portal-') && k !== CACHE).map((k) => caches.delete(k))))
        .then(() => self.clients.claim()));
});

self.addEventListener('fetch', (event) => {
    const req = event.request;
    if (req.method !== 'GET') return;
    const url = new URL(req.url);
    if (url.origin !== self.location.origin) return;

    if (req.mode === 'navigate') {
        event.respondWith(fetch(req).catch(() => caches.match(LURING)));
        return;
    }

    if (url.pathname.startsWith('/build/') || url.pathname.startsWith('/images/publik/ikon/')) {
        event.respondWith(caches.match(req).then((ada) => ada || fetch(req).then((res) => {
            if (res.ok) {
                const salin = res.clone();
                caches.open(CACHE).then((c) => c.put(req, salin));
            }
            return res;
        })));
    }
});
