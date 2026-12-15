/*
 * Service worker NUQTH — Web Push "tickle" (D-095). Pesan push TIDAK membawa isi; worker mengambil
 * notifikasi terbaru dari server memakai sesi login yang sama, lalu menampilkannya.
 */
self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (e) => e.waitUntil(self.clients.claim()));

self.addEventListener('push', (event) => {
    event.waitUntil((async () => {
        let data = { judul: 'NUQTH', isi: 'Ada pemberitahuan baru.', url: '/admin' };
        try {
            const r = await fetch('/admin/notifikasi/terbaru', { credentials: 'include', headers: { Accept: 'application/json' } });
            if (r.ok) data = await r.json();
        } catch (e) { /* tetap tampilkan pesan umum */ }
        await self.registration.showNotification(data.judul, { body: data.isi, data: { url: data.url }, tag: 'nuqth', renotify: true });
    })());
});

self.addEventListener('notificationclick', (event) => {
    event.notification.close();
    const url = (event.notification.data && event.notification.data.url) || '/admin';
    event.waitUntil(self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((list) => {
        for (const c of list) {
            if (c.url.includes('/admin') && 'focus' in c) return c.navigate(url).then((w) => w && w.focus());
        }
        return self.clients.openWindow(url);
    }));
});
