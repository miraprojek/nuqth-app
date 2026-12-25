import './bootstrap';
import './formulir';
import './cbt';
import './cbt-ruang';
import './tugas-ujian';

/* Latar konstelasi Canvas 2D untuk hero publik (UI v2, D-112): dimuat hanya bila ada kanvasnya. */
if (document.querySelector('canvas[data-nq-latar]')) {
    import('./showcase/latar.js').then(({ pasangLatar }) => pasangLatar()).catch(() => {});
}

/* Portal Santri & Wali (Fase 10, D-118): service worker cangkang PWA, hanya di halaman portal. */
if (document.querySelector('[data-nq-portal]')) {
    import('./portal.js').then(({ pasangPortal }) => pasangPortal()).catch(() => {});
}

/* Fase 12 (D-129…D-131): Tur Interaktif + lembar Bantuan (Pemandu AI) + AI Tutor di portal — dimuat bila datanya ada. */
if (document.getElementById('nq-tur-data')) {
    import('./tur/mesin.js').then(({ mesinTur }) => mesinTur()).catch(() => {});
}
if (document.querySelector('[data-nq-bantuan]') || document.querySelector('[data-nq-tutor]')) {
    import('./portal-ai.js').then(({ pasangPortalAi }) => pasangPortalAi()).catch(() => {});
}

// Sidik jari / wajah (Tahap 12A): modul WebAuthn dimuat hanya saat dipakai (Keamanan Akun portal).
window.nqPasskey = (aksi, opsi) => import('./auth/passkey.js').then((m) => m[aksi](opsi));
