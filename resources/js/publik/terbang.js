/*
 * Foto kartu "terbang" ke layar detail (shared element, 900 ms easeInOutCubic) — D-117.
 *
 * Penjagaan (permintaan pemilik):
 * - Animasi dimulai SEKETIKA dari foto kartu yang sudah termuat; fetch isi detail & dekode foto_detail berjalan
 *   paralel dan baru ditukar setelah foto mendarat — tidak pernah menahan awal terbang.
 * - Tombol Back browser/HP (popstate) menutup layar detail dengan animasi balik ke kartu, memulihkan posisi gulir
 *   yang disimpan sebelum membuka, dan SELALU melepas kunci gulir (blok finally) — juga bila ditutup saat masih terbang.
 * - Tanpa JS / reduced-motion (modul tidak dipasang) / klik dengan Ctrl-Cmd / gagal fetch = tautan biasa ke /program/{slug}.
 */
const DURASI = 900;
const DURASI_BALIK = 700;
const EASE = 'cubic-bezier(0.65, 0, 0.35, 1)';

let keadaan = null; // { lapis, kartu, scrollY, anim, kembaliKe }

const kotak = (r) => ({ left: `${r.left}px`, top: `${r.top}px`, width: `${r.width}px`, height: `${r.height}px` });
const tunggu = (ms) => new Promise((r) => setTimeout(r, ms));

export function pasangTerbang() {
    const tpl = document.getElementById('nq-tpl-detail');
    if (!tpl || !('animate' in Element.prototype)) return;

    document.addEventListener('click', (e) => {
        const tutupEl = e.target.closest('[data-nq-tutup]');
        if (tutupEl && keadaan) {
            e.preventDefault();
            history.back();
            return;
        }

        const a = e.target.closest('a[data-nq-terbang]');
        if (!a || e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
        if (e.target.closest('[data-nq-simpan]')) return;
        if (keadaan) {
            // Kartu "serupa" di dalam layar detail: navigasi biasa.
            if (keadaan.lapis.contains(a)) return;
            e.preventDefault();
            return;
        }

        e.preventDefault();
        buka(a, tpl);
    });

    window.addEventListener('popstate', (e) => {
        if (keadaan) {
            tutup();
        } else if (e.state && e.state.nqDetail) {
            // Maju (Forward) ke entri detail: muat halaman detail penuh.
            window.location.reload();
        }
    });

    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && keadaan) history.back();
    });
}

function isiKerangka(lapis, kartu, img) {
    const d = kartu.dataset;
    lapis.querySelectorAll('[data-nq-k="judul"]').forEach((el) => { el.textContent = d.judul ?? ''; });
    lapis.querySelectorAll('[data-nq-k="sub"]').forEach((el) => { el.textContent = d.sub ?? ''; });
    lapis.querySelectorAll('[data-nq-k="kategori"]').forEach((el) => { el.textContent = d.kategori ?? ''; });

    const foto = lapis.querySelector('[data-nq-detail-foto]');
    foto.style.setProperty('--warna', d.warna ?? '');
    const fotoImg = foto.querySelector('img');
    fotoImg.src = img.currentSrc || img.src;
    fotoImg.alt = img.alt;

    return fotoImg;
}

/** Tukar ke foto_detail setelah terdekode (tanpa kedip: kotak & object-fit sama). */
function tingkatkanFoto(fotoImg, url) {
    if (!url || fotoImg.dataset.src === url) return;
    fotoImg.dataset.src = url;
    const besar = new Image();
    besar.src = url;
    besar.decode().then(() => {
        if (fotoImg.dataset.src === url) fotoImg.src = url;
    }).catch(() => {});
}

async function buka(kartu, tpl) {
    const img = kartu.querySelector('img');
    if (!img) {
        window.location.href = kartu.href;
        return;
    }

    const url = kartu.href;
    const scrollY = window.scrollY;

    // 1) Ambil isi detail paralel — tidak ditunggu sebelum terbang.
    const ambil = fetch(url, { headers: { 'X-NQ-Terbang': '1' }, credentials: 'same-origin' })
        .then((r) => (r.ok ? r.text() : Promise.reject(new Error(String(r.status)))))
        .then((html) => new DOMParser().parseFromString(html, 'text/html').querySelector('[data-nq-detail-isi]'));
    ambil.catch(() => {});

    // 2) Kerangka layar detail (struktur identik dengan halaman penuh → posisi foto tujuan pasti).
    const lapis = tpl.content.firstElementChild.cloneNode(true);
    const fotoImg = isiKerangka(lapis, kartu, img);
    tingkatkanFoto(fotoImg, kartu.dataset.fotoDetail);
    document.body.append(lapis);
    document.documentElement.classList.add('nq-kunci');

    const kotakFoto = lapis.querySelector('[data-nq-detail-foto]');
    const r0 = img.getBoundingClientRect();
    const r1 = kotakFoto.getBoundingClientRect();
    const radius0 = getComputedStyle(kartu).borderRadius;
    const radius1 = getComputedStyle(kotakFoto).borderRadius;

    // 3) Klon foto kartu yang sudah termuat → terbang.
    const klon = document.createElement('img');
    klon.className = 'nq-foto-terbang';
    klon.src = img.currentSrc || img.src;
    klon.alt = '';
    Object.assign(klon.style, kotak(r0), { borderRadius: radius0 });
    document.body.append(klon);
    kartu.classList.add('is-terbang');

    history.pushState({ nqDetail: true, nqY: scrollY }, '', url);
    keadaan = { lapis, kartu, scrollY, anim: null };
    const milik = keadaan;

    requestAnimationFrame(() => lapis.classList.add('is-tampil'));
    const anim = klon.animate(
        [{ ...kotak(r0), borderRadius: radius0 }, { ...kotak(r1), borderRadius: radius1 }],
        { duration: DURASI, easing: EASE, fill: 'forwards' },
    );
    milik.anim = anim;

    try {
        await anim.finished;
    } catch {
        // dibatalkan oleh tutup() saat masih terbang
    }

    if (keadaan !== milik) {
        klon.remove();
        return;
    }

    lapis.classList.add('is-mendarat');
    requestAnimationFrame(() => klon.remove());
    lapis.querySelector('[data-nq-tutup]')?.focus({ preventScroll: true });

    // 4) Tukar isi setelah mendarat.
    try {
        const isi = await ambil;
        if (keadaan !== milik) return;
        if (!isi) throw new Error('isi kosong');

        const fotoBaru = isi.querySelector('[data-nq-detail-foto] img');
        const urlDetail = fotoBaru?.getAttribute('src');
        fotoBaru?.replaceWith(fotoImg);
        lapis.querySelector('[data-nq-detail-isi]').replaceWith(isi);
        tingkatkanFoto(fotoImg, urlDetail);
        requestAnimationFrame(() => lapis.classList.add('is-isi'));
        document.title = isi.dataset.judulHalaman || document.title;
    } catch {
        if (keadaan === milik) window.location.reload(); // URL sudah /program/{slug}: muat halaman penuh
    }
}

async function tutup() {
    const k = keadaan;
    if (!k) return;
    keadaan = null;

    const { lapis, kartu, scrollY, anim } = k;
    let klon = null;

    try {
        anim?.cancel();
        document.querySelectorAll('.nq-foto-terbang').forEach((el) => el.remove());
        lapis.scrollTop = 0;
        window.scrollTo(0, scrollY);

        const fotoEl = lapis.querySelector('[data-nq-detail-foto] img');
        const kartuImg = kartu.querySelector('img');
        const r1 = fotoEl?.getBoundingClientRect();
        const r0 = kartuImg?.getBoundingClientRect();
        const terlihat = r0 && r1 && r0.bottom > 0 && r0.top < window.innerHeight && r1.width > 0;

        lapis.classList.remove('is-tampil');
        lapis.classList.add('is-tutup');

        if (terlihat) {
            klon = document.createElement('img');
            klon.className = 'nq-foto-terbang';
            klon.src = fotoEl.currentSrc || fotoEl.src;
            klon.alt = '';
            const radius1 = getComputedStyle(fotoEl.parentElement).borderRadius;
            const radius0 = getComputedStyle(kartu).borderRadius;
            Object.assign(klon.style, kotak(r1), { borderRadius: radius1 });
            document.body.append(klon);
            lapis.classList.remove('is-mendarat');
            await klon.animate(
                [{ ...kotak(r1), borderRadius: radius1 }, { ...kotak(r0), borderRadius: radius0 }],
                { duration: DURASI_BALIK, easing: EASE, fill: 'forwards' },
            ).finished;
        } else {
            await tunggu(400);
        }
    } catch {
        // tetap bersihkan di finally
    } finally {
        lapis.remove();
        klon?.remove();
        kartu.classList.remove('is-terbang');
        document.documentElement.classList.remove('nq-kunci');
        window.scrollTo(0, scrollY);
        kartu.focus({ preventScroll: true });
    }
}
