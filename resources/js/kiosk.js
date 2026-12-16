/*
 * Kiosk Gerbang — presentasi umpan balik scan (Zona Showcase, SPEC §15A.8).
 * Hanya tampilan: logika fetch/wajah/RFID tetap di resources/views/kiosk/layar.blade.php.
 * Motion (motion/mini, Web Animations API) dipakai hanya di sini; bila pengguna meminta
 * gerak dikurangi, panel cukup muncul/hilang dengan pudar CSS.
 */
import { animate } from 'motion/mini';

const kurangiGerak = window.matchMedia('(prefers-reduced-motion: reduce)');
const PEGAS = [0.34, 1.56, 0.64, 1];
const LEMBUT = [0.22, 1, 0.36, 1];
const LAMA_TAMPIL = 3000;

let timer = null;

function gerak(el, keyframes, opsi) {
    if (!el || kurangiGerak.matches) {
        return;
    }
    try {
        animate(el, keyframes, opsi);
    } catch {
        /* animasi bersifat hiasan: abaikan bila peramban tidak mendukung */
    }
}

function tampil(jenis, judul, sub) {
    const panel = document.getElementById('hasil');
    if (!panel) {
        return;
    }

    panel.dataset.jenis = jenis;
    panel.querySelector('[data-judul]').textContent = judul;
    panel.querySelector('[data-sub]').textContent = sub || '';
    panel.classList.add('tampil');

    gerak(panel, { transform: ['translateY(32px) scale(0.96)', 'none'] }, { duration: 0.42, ease: PEGAS });

    const ikon = panel.querySelector('.nq-k-ikon');
    gerak(ikon, { transform: ['scale(0.5)', 'scale(1)'] }, { duration: 0.4, ease: PEGAS, delay: 0.05 });
    gerak(panel.querySelector('[data-judul]'), { opacity: [0, 1], transform: ['translateY(10px)', 'none'] }, { duration: 0.3, ease: LEMBUT, delay: 0.1 });
    gerak(panel.querySelector('[data-sub]'), { opacity: [0, 1], transform: ['translateY(10px)', 'none'] }, { duration: 0.3, ease: LEMBUT, delay: 0.18 });

    if (jenis === 'ok') {
        gerak(panel.querySelector('[data-ikon="ok"] path'), { strokeDashoffset: [1, 0] }, { duration: 0.45, ease: LEMBUT, delay: 0.15 });
        gerak(panel.querySelector('.nq-k-cincin'), { opacity: [0.8, 0], transform: ['scale(1)', 'scale(1.7)'] }, { duration: 0.8, ease: LEMBUT, delay: 0.1 });
    } else if (jenis === 'gagal') {
        gerak(ikon, { transform: ['translateX(0)', 'translateX(-10px)', 'translateX(10px)', 'translateX(-6px)', 'translateX(6px)', 'translateX(0)'] }, { duration: 0.45, delay: 0.2 });
    }

    clearTimeout(timer);
    timer = setTimeout(() => panel.classList.remove('tampil'), LAMA_TAMPIL);
}

window.NqKiosk = { tampil };

/* Latar konstelasi Canvas 2D di layar mulai (UI v2, D-112): dimuat hanya bila ada kanvasnya. */
if (document.querySelector('canvas[data-nq-latar]')) {
    import('./showcase/latar.js').then(({ pasangLatar }) => pasangLatar()).catch(() => {});
}
