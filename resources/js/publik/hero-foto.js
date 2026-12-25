/*
 * Foto hero beranda lebih dari satu (D-251): crossfade, titik pilihan, dan tombol jeda. Tanpa JS hanya foto pertama
 * yang tampil dan kontrolnya tetap tersembunyi.
 */
const JEDA_MS = 7000;

export function pasangHeroFoto() {
    const kartu = document.querySelector('[data-nq-hero-foto]');
    if (!kartu) return;

    const slide = [...kartu.querySelectorAll('[data-nq-hero-slide]')];
    const titik = [...kartu.querySelectorAll('[data-nq-hero-ke]')];
    const tombol = kartu.querySelector('[data-nq-hero-jeda]');
    const reduksi = window.matchMedia('(prefers-reduced-motion: reduce)');
    let aktif = 0;
    let tuju = 0;
    let mode = 'otomatis'; // otomatis: berhenti saat disorot atau difokus; terus: diputar pengguna; jeda

    const ke = async (i) => {
        tuju = i;
        const img = slide[i].querySelector('img');
        // Lepas hidden dulu: foto lazy di dalam elemen display:none tidak pernah diunduh. Slide masih visibility:hidden.
        slide[i].hidden = false;
        img.loading = 'eager';
        await img.decode().catch(() => {}); // foto rusak tidak boleh mengunci perpindahan
        if (tuju !== i) return;

        aktif = i;
        slide.forEach((s, n) => s.classList.toggle('is-aktif', n === i));
        titik.forEach((t, n) => t.setAttribute('aria-current', String(n === i)));
    };

    const atur = (baru) => {
        mode = baru;
        const jeda = mode === 'jeda';
        tombol.classList.toggle('is-jeda', jeda);
        tombol.setAttribute('aria-label', jeda ? 'Putar pergantian foto' : 'Jeda pergantian foto');
    };

    titik.forEach((t, i) => t.addEventListener('click', () => {
        atur('jeda');
        ke(i);
    }));
    tombol.addEventListener('click', () => atur(mode === 'jeda' ? 'terus' : 'jeda'));

    const sesuaikanGerak = () => { tombol.hidden = reduksi.matches; };
    reduksi.addEventListener('change', sesuaikanGerak);
    sesuaikanGerak();
    kartu.querySelector('[data-nq-hero-kendali]').hidden = false;

    setInterval(() => {
        if (reduksi.matches || document.hidden || mode === 'jeda') return;
        if (mode === 'otomatis' && kartu.matches(':hover, :focus-within')) return;
        ke((aktif + 1) % slide.length);
    }, JEDA_MS);
}
