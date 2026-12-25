/*
 * Latar Zona Showcase (SPEC v1.3 §15A.8, D-112): konstelasi titik + garis sirkuit + bintang-8 Kuningan
 * di Canvas 2D, tanpa library. Dimuat lewat import() dinamis hanya bila ada <canvas data-nq-latar>.
 *
 * - Hanya hiasan: kanvas aria-hidden, dibungkus wire:ignore di Blade.
 * - Berhenti saat tab tersembunyi / kanvas di luar layar / kanvas dilepas dari DOM (wire:navigate).
 * - prefers-reduced-motion: satu bingkai statis, tanpa loop; loop yang sedang berjalan ikut berhenti bila setelan berubah.
 * - DPR dibatasi 2 dan jumlah titik dibatasi luas layar agar ringan di tablet gerbang.
 */

const gerakMinim = window.matchMedia('(prefers-reduced-motion: reduce)');
const kurangiGerak = () => gerakMinim.matches;

function warnaToken(nama, cadangan) {
    const v = getComputedStyle(document.documentElement).getPropertyValue(nama).trim();
    return v || cadangan;
}

function hexKeRgb(hex) {
    const h = hex.replace('#', '');
    const n = parseInt(h.length === 3 ? h.split('').map((c) => c + c).join('') : h, 16);
    return [(n >> 16) & 255, (n >> 8) & 255, n & 255];
}

function bintangDelapan(ctx, x, y, r, sudut) {
    // Dua persegi yang diputar 45° (motif rub el hizb).
    for (let k = 0; k < 2; k++) {
        ctx.beginPath();
        for (let i = 0; i < 4; i++) {
            const a = sudut + k * (Math.PI / 4) + i * (Math.PI / 2) + Math.PI / 4;
            const px = x + Math.cos(a) * r;
            const py = y + Math.sin(a) * r;
            if (i === 0) { ctx.moveTo(px, py); } else { ctx.lineTo(px, py); }
        }
        ctx.closePath();
        ctx.stroke();
    }
}

function hidupkan(kanvas) {
    const ctx = kanvas.getContext('2d');
    if (!ctx) {
        return;
    }

    const [zr, zg, zb] = hexKeRgb(warnaToken('--nq-sc-primary', '#F0D27A'));
    const [kr, kg, kb] = hexKeRgb(warnaToken('--nuqth-gold', '#E0BE55'));
    const kepadatan = Number(kanvas.dataset.nqKepadatan || 1);

    let lebar = 0;
    let tinggi = 0;
    let titik = [];
    let bintang = [];
    let jalan = false;
    let terlihat = true;
    let bingkai = 0;
    let terakhir = 0;

    function susun() {
        const kotak = kanvas.getBoundingClientRect();
        const dpr = Math.min(2, window.devicePixelRatio || 1);
        lebar = Math.max(1, kotak.width);
        tinggi = Math.max(1, kotak.height);
        kanvas.width = Math.round(lebar * dpr);
        kanvas.height = Math.round(tinggi * dpr);
        ctx.setTransform(dpr, 0, 0, dpr, 0, 0);

        const jumlah = Math.min(90, Math.round((lebar * tinggi) / 16000 * kepadatan));
        titik = Array.from({ length: jumlah }, () => ({
            x: Math.random() * lebar,
            y: Math.random() * tinggi,
            vx: (Math.random() - 0.5) * 0.12,
            vy: (Math.random() - 0.5) * 0.12,
            r: Math.random() * 1.4 + 0.6,
        }));

        const besar = Math.min(lebar, tinggi);
        bintang = [
            { x: lebar * 0.86, y: tinggi * 0.16, r: besar * 0.22, s: 0, v: 0.00018 },
            { x: lebar * 0.1, y: tinggi * 0.82, r: besar * 0.13, s: 0.4, v: -0.00024 },
            { x: lebar * 0.6, y: tinggi * 0.9, r: besar * 0.06, s: 0.2, v: 0.0004 },
        ];
    }

    function gambar(dt) {
        ctx.clearRect(0, 0, lebar, tinggi);

        // Bintang-8 Kuningan, berputar sangat pelan.
        ctx.lineWidth = 1;
        for (const b of bintang) {
            b.s += b.v * dt;
            ctx.strokeStyle = `rgba(${kr}, ${kg}, ${kb}, 0.16)`;
            bintangDelapan(ctx, b.x, b.y, b.r, b.s);
            ctx.strokeStyle = `rgba(${kr}, ${kg}, ${kb}, 0.08)`;
            bintangDelapan(ctx, b.x, b.y, b.r * 0.62, -b.s);
        }

        // Titik melayang + garis penghubung bergaya sirkuit (siku).
        const batas = Math.min(150, Math.max(lebar, tinggi) * 0.14);
        for (const t of titik) {
            t.x += t.vx * dt * 0.06;
            t.y += t.vy * dt * 0.06;
            if (t.x < -10) { t.x = lebar + 10; } else if (t.x > lebar + 10) { t.x = -10; }
            if (t.y < -10) { t.y = tinggi + 10; } else if (t.y > tinggi + 10) { t.y = -10; }
        }

        for (let i = 0; i < titik.length; i++) {
            const a = titik[i];
            for (let j = i + 1; j < titik.length; j++) {
                const b = titik[j];
                const dx = a.x - b.x;
                const dy = a.y - b.y;
                const d = Math.hypot(dx, dy);
                if (d < batas) {
                    ctx.strokeStyle = `rgba(${zr}, ${zg}, ${zb}, ${(1 - d / batas) * 0.22})`;
                    ctx.beginPath();
                    ctx.moveTo(a.x, a.y);
                    ctx.lineTo(b.x, a.y);
                    ctx.lineTo(b.x, b.y);
                    ctx.stroke();
                }
            }
        }

        for (const t of titik) {
            ctx.fillStyle = `rgba(${zr}, ${zg}, ${zb}, 0.55)`;
            ctx.beginPath();
            ctx.arc(t.x, t.y, t.r, 0, Math.PI * 2);
            ctx.fill();
        }
    }

    function langkah(t) {
        if (!kanvas.isConnected || kurangiGerak()) {
            berhenti();
            return;
        }
        const dt = terakhir ? Math.min(64, t - terakhir) : 16;
        terakhir = t;
        gambar(dt);
        bingkai = requestAnimationFrame(langkah);
    }

    function mulai() {
        if (jalan || kurangiGerak() || document.hidden || !terlihat) {
            return;
        }
        jalan = true;
        terakhir = 0;
        bingkai = requestAnimationFrame(langkah);
    }

    function berhenti() {
        jalan = false;
        cancelAnimationFrame(bingkai);
    }

    susun();
    gambar(16);
    kanvas.classList.add('nq-siap');

    const ro = new ResizeObserver(() => {
        susun();
        gambar(16);
    });
    ro.observe(kanvas);

    const io = new IntersectionObserver(([e]) => {
        terlihat = e.isIntersecting;
        if (terlihat) { mulai(); } else { berhenti(); }
    });
    io.observe(kanvas);

    const keVisibilitas = () => (document.hidden ? berhenti() : mulai());
    document.addEventListener('visibilitychange', keVisibilitas);

    // Bersihkan saat kanvas dilepas (wire:navigate mengganti body).
    const bersih = () => {
        if (kanvas.isConnected) {
            return;
        }
        berhenti();
        ro.disconnect();
        io.disconnect();
        document.removeEventListener('visibilitychange', keVisibilitas);
        document.removeEventListener('livewire:navigated', bersih);
    };
    document.addEventListener('livewire:navigated', bersih);

    mulai();
}

const sudah = new WeakSet();

export function pasangLatar(akar = document) {
    akar.querySelectorAll('canvas[data-nq-latar]').forEach((kanvas) => {
        if (sudah.has(kanvas)) {
            return;
        }
        sudah.add(kanvas);
        try {
            hidupkan(kanvas);
        } catch {
            /* hiasan: SVG statis tetap tampil bila kanvas gagal */
        }
    });
}
