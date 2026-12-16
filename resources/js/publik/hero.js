/*
 * Hero sinematik: sapuan kabut kanan → kiri (--sapu 0 → 116 selama --nq-dur-sapu 1,25 s, easeInOutCubic) pada slide
 * masuk + pita kabut (--kabut-o mengikuti sin). Bukan crossfade opacity. Ken Burns setelah mendarat, parallax pointer,
 * maju otomatis ±5,2 s; jeda saat tab tersembunyi, pointer/fokus di hero, atau setelah interaksi pengguna.
 */
const DURASI_SAPU = 1250;
const JEDA_OTOMATIS = 5200;
const JEDA_INTERAKSI = 12000;

const easeInOutKubik = (t) => (t < 0.5 ? 4 * t * t * t : 1 - Math.pow(-2 * t + 2, 3) / 2);

export function pasangHero(hero, reduksi) {
    const slides = [...hero.querySelectorAll('[data-nq-slide]')];
    const kabut = hero.querySelector('[data-nq-kabut]');
    const status = hero.querySelector('[data-nq-hero-status]');
    let aktif = Math.max(0, slides.findIndex((s) => s.classList.contains('is-aktif')));
    let sibuk = false;
    let timer = 0;
    let jedaSampai = 0;
    let diatas = false;
    const pendengar = new Set();

    slides.forEach((s, i) => s.setAttribute('aria-hidden', String(i !== aktif)));
    if (!reduksi) slides[aktif]?.classList.add('is-tenang');

    const umumkan = () => {
        pendengar.forEach((fn) => fn(aktif));
        if (status) status.textContent = `Slide ${aktif + 1} dari ${slides.length}: ${slides[aktif]?.dataset.judul ?? ''}`;
    };

    const jadwalkan = () => {
        clearTimeout(timer);
        if (reduksi || slides.length < 2) return;
        const tunggu = Math.max(JEDA_OTOMATIS, jedaSampai - Date.now());
        timer = setTimeout(() => {
            if (document.hidden || diatas || hero.contains(document.activeElement)) {
                jadwalkan();
                return;
            }
            ke((aktif + 1) % slides.length);
        }, tunggu);
    };

    function ke(i, dariPengguna = false) {
        if (sibuk || i === aktif || !slides[i]) return;
        if (dariPengguna) jedaSampai = Date.now() + JEDA_INTERAKSI;

        const lama = slides[aktif];
        const baru = slides[i];
        aktif = i;
        umumkan();

        if (reduksi) {
            lama.classList.remove('is-aktif');
            lama.setAttribute('aria-hidden', 'true');
            baru.classList.add('is-aktif');
            baru.setAttribute('aria-hidden', 'false');
            return;
        }

        sibuk = true;
        lama.classList.add('is-keluar');
        baru.classList.remove('is-tenang');
        baru.style.setProperty('--sapu', '0');
        baru.classList.add('is-masuk');
        hero.style.setProperty('--sapu', '0');

        const mulai = performance.now();
        let teksMasuk = false;
        const langkah = (kini) => {
            const t = Math.min(1, (kini - mulai) / DURASI_SAPU);
            const nilai = (easeInOutKubik(t) * 116).toFixed(2);
            baru.style.setProperty('--sapu', nilai);
            hero.style.setProperty('--sapu', nilai);
            kabut?.style.setProperty('--kabut-o', Math.sin(Math.PI * t).toFixed(3));
            if (!teksMasuk && t > 0.42) {
                teksMasuk = true;
                baru.classList.add('is-teks-masuk');
            }
            if (t < 1) {
                requestAnimationFrame(langkah);
                return;
            }
            lama.classList.remove('is-aktif', 'is-keluar', 'is-tenang');
            lama.setAttribute('aria-hidden', 'true');
            baru.classList.remove('is-masuk', 'is-teks-masuk');
            baru.classList.add('is-aktif', 'is-tenang');
            baru.setAttribute('aria-hidden', 'false');
            baru.style.removeProperty('--sapu');
            kabut?.style.setProperty('--kabut-o', '0');
            sibuk = false;
            jadwalkan();
        };
        requestAnimationFrame(langkah);
    }

    // Parallax pointer (hanya penunjuk presisi).
    if (!reduksi && window.matchMedia('(pointer: fine)').matches) {
        let tujuan = { x: 0, y: 0 };
        let kini = { x: 0, y: 0 };
        let jalan = false;
        const gerak = () => {
            kini.x += (tujuan.x - kini.x) * 0.08;
            kini.y += (tujuan.y - kini.y) * 0.08;
            hero.style.setProperty('--px', kini.x.toFixed(4));
            hero.style.setProperty('--py', kini.y.toFixed(4));
            if (Math.abs(tujuan.x - kini.x) + Math.abs(tujuan.y - kini.y) > 0.001) {
                requestAnimationFrame(gerak);
            } else {
                jalan = false;
            }
        };
        hero.addEventListener('pointermove', (e) => {
            const r = hero.getBoundingClientRect();
            tujuan = { x: (e.clientX - r.left) / r.width * 2 - 1, y: (e.clientY - r.top) / r.height * 2 - 1 };
            if (!jalan) {
                jalan = true;
                requestAnimationFrame(gerak);
            }
        });
        hero.addEventListener('pointerleave', () => {
            tujuan = { x: 0, y: 0 };
            if (!jalan) {
                jalan = true;
                requestAnimationFrame(gerak);
            }
        });
    }

    hero.addEventListener('pointerenter', () => { diatas = true; });
    hero.addEventListener('pointerleave', () => { diatas = false; });
    hero.addEventListener('keydown', (e) => {
        if (e.target.closest('input, select, textarea, [role="listbox"]')) return;
        if (e.key === 'ArrowRight') ke((aktif + 1) % slides.length, true);
        if (e.key === 'ArrowLeft') ke((aktif - 1 + slides.length) % slides.length, true);
    });
    document.addEventListener('visibilitychange', () => {
        if (!document.hidden) jadwalkan();
    });

    jadwalkan();

    return {
        ke,
        aktif: () => aktif,
        jumlah: slides.length,
        saatGanti: (fn) => pendengar.add(fn),
    };
}
