/* Portal Santri & Wali (D-118): daftarkan service worker cangkang (/sw-portal.js, cakupan /portal). */
export function pasangPortal() {
    if (!('serviceWorker' in navigator) || !window.isSecureContext) return;
    window.addEventListener('load', () => {
        navigator.serviceWorker.register('/sw-portal.js', { scope: '/portal' }).catch(() => {});
    }, { once: true });
}
