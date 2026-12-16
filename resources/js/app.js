import './bootstrap';
import './cbt';

/* Latar konstelasi Canvas 2D untuk hero publik (UI v2, D-112): dimuat hanya bila ada kanvasnya. */
if (document.querySelector('canvas[data-nq-latar]')) {
    import('./showcase/latar.js').then(({ pasangLatar }) => pasangLatar()).catch(() => {});
}

/* Portal Santri & Wali (Fase 10, D-118): service worker cangkang PWA, hanya di halaman portal. */
if (document.querySelector('[data-nq-portal]')) {
    import('./portal.js').then(({ pasangPortal }) => pasangPortal()).catch(() => {});
}
