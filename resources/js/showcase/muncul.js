/*
 * Gerak Zona Showcase (SPEC v1.3 §15A.8, D-112) dengan Motion vanilla (`motion/mini` + `inView`, sudah terpasang).
 * Dimuat lewat import() dinamis dari admin.js hanya bila halaman memuat penanda showcase.
 *
 *  [data-nq-tampak]  → anak-anaknya muncul bertahap saat wadah terlihat (inView + stagger).
 *  [data-nq-cincin]  → cincin skor SVG: busur .nq-cincin-isi digambar dari 0 ke nilai akhir.
 *  [data-nq-grafik]  → batang grafik tumbuh (scaleY) bertahap saat terlihat.
 *
 * Aman terhadap morphing Livewire: nilai akhir selalu sudah dirender server (tanpa JS tetap benar);
 * JS hanya menganimasikan transform/opacity/stroke-dashoffset sekali per elemen (WeakSet, bertahan saat morph).
 * prefers-reduced-motion: tidak ada yang dianimasikan.
 */
import { animate } from 'motion/mini'; // WAAPI ±3 kB; hybrid tidak diperlukan untuk opacity/transform/stroke
import { inView } from 'motion';

/* Animasi beruntun: satu animate() per elemen dengan jeda bertingkat (setara stagger()). */
function beruntun(daftar, keyframes, opsi, jeda) {
    return Promise.all(daftar.map((el, i) => animate(el, keyframes, { ...opsi, delay: (opsi.delay ?? 0) + i * jeda })));
}

const LEMBUT = [0.22, 1, 0.36, 1];
const sudah = new WeakSet(); // bukan atribut: morph Livewire menghapus atribut yang tidak dari server
const kurangiGerak = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches;

function sekaliSaatTerlihat(el, aksi, amount = 0.2) {
    const henti = inView(el, () => {
        aksi();
        henti();
    }, { amount });
}

function tampak(akar) {
    akar.querySelectorAll('[data-nq-tampak]').forEach((wadah) => {
        if (sudah.has(wadah)) {
            return;
        }
        sudah.add(wadah);
        const anak = [...wadah.children];
        if (anak.length === 0) {
            return;
        }
        anak.forEach((el) => { el.style.opacity = '0'; });
        sekaliSaatTerlihat(wadah, () => {
            beruntun(anak, { opacity: [0, 1], transform: ['translateY(14px)', 'none'] }, { duration: 0.5, ease: LEMBUT }, 0.05)
                .then(() => anak.forEach((el) => { el.style.removeProperty('opacity'); el.style.removeProperty('transform'); }));
        }, 0.12);
    });
}

function cincin(akar) {
    akar.querySelectorAll('[data-nq-cincin]').forEach((el) => {
        if (sudah.has(el)) {
            return;
        }
        sudah.add(el);
        const busur = el.querySelector('.nq-cincin-isi');
        const nilai = Number(el.dataset.nqCincin);
        if (!busur || !Number.isFinite(nilai) || nilai <= 0) {
            return;
        }
        const akhir = 100 - Math.max(0, Math.min(100, nilai));
        const asli = busur.style.strokeDashoffset; // nilai akhir dari server: dipulihkan setelah animasi
        busur.style.strokeDashoffset = '100';
        sekaliSaatTerlihat(el, () => {
            animate(busur, { strokeDashoffset: [100, akhir] }, { duration: 1.1, ease: LEMBUT, delay: 0.15 })
                .then(() => { busur.style.strokeDashoffset = asli || String(akhir); });
        }, 0.4);
    });
}

function grafik(akar) {
    akar.querySelectorAll('[data-nq-grafik]').forEach((el) => {
        if (sudah.has(el)) {
            return;
        }
        sudah.add(el);
        const batang = [...el.querySelectorAll('.nq-grafik-batang')];
        if (batang.length === 0) {
            return;
        }
        batang.forEach((b) => { b.style.transform = 'scaleY(0)'; });
        sekaliSaatTerlihat(el, () => {
            beruntun(batang, { transform: ['scaleY(0)', 'scaleY(1)'] }, { duration: 0.6, ease: LEMBUT }, 0.03)
                .then(() => batang.forEach((b) => b.style.removeProperty('transform')));
        }, 0.3);
    });
}

export function pasangMuncul(akar = document) {
    if (kurangiGerak()) {
        return;
    }
    try {
        tampak(akar);
        cincin(akar);
        grafik(akar);
    } catch {
        /* hiasan: nilai akhir sudah tampil dari server */
    }
}
