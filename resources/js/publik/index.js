/*
 * Memasang modul publik sesuai elemen yang ada. Satu cek prefers-reduced-motion: bila "reduce", efek berat
 * (sapuan, parallax, gulir, terbang, kursor) tidak dipasang — tampilan statis dari CSS tetap utuh.
 */
import { pasangNavbar } from './navbar.js';
import { pasangHero } from './hero.js';
import { pasangRel } from './rel.js';
import { pasangGulir } from './gulir.js';
import { pasangBilah } from './bilah.js';
import { pasangTerbang } from './terbang.js';
import { pasangMunculKartu } from './muncul-kartu.js';
import { pasangKursor } from './kursor.js';
import { pasangSimpan } from './simpan.js';
import { pasangLangkah } from './langkah.js';

export function pasangPublik() {
    const html = document.documentElement;
    const reduksi = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    html.classList.add('nq-js');

    pasangNavbar();
    pasangBilah();
    pasangSimpan();
    pasangMunculKartu(reduksi);
    document.querySelectorAll('[data-nq-langkah-form]').forEach((f) => pasangLangkah(f));

    const hero = document.querySelector('[data-nq-hero]');
    if (hero) {
        const kendali = pasangHero(hero, reduksi);
        pasangRel(hero, kendali);
        if (!reduksi) pasangGulir(hero);
    }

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
