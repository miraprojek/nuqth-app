/* Tombol simpan kartu: penanda lokal (localStorage) tanpa akun — tidak menyimpan data pribadi. */
const KUNCI = 'nq-publik-simpan';

export function pasangSimpan() {
    const tombol = [...document.querySelectorAll('[data-nq-simpan]')];
    if (!tombol.length) return;

    let simpanan;
    try {
        simpanan = new Set(JSON.parse(localStorage.getItem(KUNCI) ?? '[]'));
    } catch {
        simpanan = new Set();
    }

    tombol.forEach((b) => {
        const slug = b.dataset.nqSimpan;
        b.setAttribute('aria-pressed', String(simpanan.has(slug)));
        b.addEventListener('click', (e) => {
            e.preventDefault();
            e.stopPropagation();
            simpanan.has(slug) ? simpanan.delete(slug) : simpanan.add(slug);
            document.querySelectorAll(`[data-nq-simpan="${CSS.escape(slug)}"]`).forEach((x) => x.setAttribute('aria-pressed', String(simpanan.has(slug))));
            try {
                localStorage.setItem(KUNCI, JSON.stringify([...simpanan]));
            } catch {
                /* mode privat: abaikan */
            }
        });
    });
}
