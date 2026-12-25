/*
 * Memasang modul publik sesuai elemen yang ada. Satu cek prefers-reduced-motion: bila "reduce", efek berat
 * (terbang, kursor) tidak dipasang — tampilan statis dari CSS tetap utuh.
 */
import { pasangHeroFoto } from './hero-foto.js';
import { pasangNavbar } from './navbar.js';
import { pasangTerbang } from './terbang.js';
import { pasangMunculKartu } from './muncul-kartu.js';
import { pasangKursor } from './kursor.js';
import { pasangSimpan } from './simpan.js';
import { pasangLangkah } from './langkah.js';

export function pasangPublik() {
    const html = document.documentElement;
    const reduksi = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    // Pengamat dipasang sebelum .nq-js menyembunyikan kartu, supaya galat modul lain tidak membuat kartu macet tersembunyi.
    pasangMunculKartu(reduksi);
    html.classList.add('nq-js');

    pasangNavbar();
    pasangHeroFoto();
    pasangSimpan();
    document.querySelectorAll('[data-nq-langkah-form]').forEach((f) => pasangLangkah(f));

    if (!reduksi) {
        pasangTerbang();
        pasangKursor();
    }
}

/* Thumbnail layar detail → ganti foto utama (halaman penuh & lapisan terbang). */
document.addEventListener('click', (e) => {
    const b = e.target.closest('[data-nq-ganti-foto]');
    if (!b) return;
    const img = b.closest('[data-nq-detail-isi]')?.querySelector('[data-nq-detail-foto] img');
    if (img) img.src = b.dataset.nqGantiFoto;
});
