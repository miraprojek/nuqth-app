/* Rel thumbnail: klik → hero.ke(i); cincin konsentris & caption mengikuti --rel-i (transisi CSS 0,9 s). */
export function pasangRel(hero, kendali) {
    const rel = hero.querySelector('[data-nq-rel]');
    if (!rel) return;

    const jempol = [...rel.querySelectorAll('[data-nq-rel-ke]')];
    const teks = rel.querySelector('[data-nq-rel-teks]');
    const nomor = rel.querySelector('[data-nq-rel-nomor]');
    const nama = rel.querySelector('[data-nq-rel-nama]');

    const tandai = (i) => {
        rel.style.setProperty('--rel-i', String(i));
        jempol.forEach((b, j) => b.setAttribute('aria-current', String(i === j)));
        if (teks && nama && nomor) {
            nomor.textContent = `${String(i + 1).padStart(2, '0')} / ${String(jempol.length).padStart(2, '0')}`;
            nama.textContent = jempol[i]?.dataset.judul ?? '';
            teks.classList.add('is-ulang');
            void teks.offsetWidth; // mulai ulang animasi clip-path
            teks.classList.remove('is-ulang');
        }
    };

    jempol.forEach((b) => b.addEventListener('click', () => kendali.ke(Number(b.dataset.nqRelKe), true)));
    kendali.saatGanti(tandai);
}
