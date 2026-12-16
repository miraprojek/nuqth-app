/*
 * Layar Bel & Kiosk Buku Tamu (Fase 8, Zona Showcase §15A.8). Tanpa dependensi: fetch + CSS.
 * Layar bel: polling 15 detik ke /layar-bel/status (server menjalankan jadwal bel secara idempoten),
 * memutar audio bel atau TTS (speechSynthesis id-ID). Hormati prefers-reduced-motion lewat CSS.
 */
const body = document.body;
const $ = (id) => document.getElementById(id);
const dua = (n) => String(n).padStart(2, '0');

function jalankanJam() {
    const jam = $('jam');
    const tik = () => { const d = new Date(); jam.textContent = `${dua(d.getHours())}.${dua(d.getMinutes())}`; };
    tik();
    setInterval(tik, 1000);
}

function layarBel() {
    const urlStatus = body.dataset.status;
    let terakhir = null; // null = tarikan pertama: tampilkan riwayat, jangan putar bel lama
    let siapSuara = false;

    const putar = (bel) => {
        $('deringLabel').textContent = bel.label;
        $('dering').hidden = false;
        setTimeout(() => { $('dering').hidden = true; }, 12000);
        if (!siapSuara) return;
        if (bel.audio) {
            new Audio(bel.audio).play().catch(() => {});
        } else if (bel.tts && 'speechSynthesis' in window) {
            const u = new SpeechSynthesisUtterance(bel.tts);
            u.lang = 'id-ID';
            window.speechSynthesis.speak(u);
        }
    };

    const render = (d) => {
        $('tanggalHijriah').textContent = d.hijriah;
        $('berikut').textContent = d.berikut ? `Bel berikutnya ${d.berikut.jam} · ${d.berikut.label}` : 'Tidak ada bel lagi hari ini';
        const sekarang = `${dua(new Date().getHours())}:${dua(new Date().getMinutes())}`;
        const nama = { imsak: 'Imsak', subuh: 'Subuh', terbit: 'Terbit', dzuhur: 'Dzuhur', ashar: 'Ashar', maghrib: 'Maghrib', isya: 'Isya' };
        const kunci = Object.keys(d.salat);
        const aktif = kunci.find((k) => d.salat[k] > sekarang);
        $('salat').innerHTML = kunci.map((k) => `<li${k === aktif ? ' class="nq-bel-aktif"' : ''}><span>${nama[k]}</span><b>${d.salat[k]}</b></li>`).join('');
        $('riwayat').innerHTML = d.riwayat.length
            ? d.riwayat.map((r) => `<li><b>${r.jam}</b><span>${r.label.replace(/</g, '&lt;')}</span>${r.manual ? '<em>manual</em>' : ''}</li>`).join('')
            : '<li class="nq-bel-kosong">Belum ada bel berbunyi.</li>';
        $('ticker').textContent = d.ticker.length ? d.ticker.join('   •   ') : 'Tidak ada pengumuman.';
    };

    const tarik = async () => {
        try {
            const r = await fetch(terakhir === null ? urlStatus : `${urlStatus}?sejak=${terakhir}`, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
            if (!r.ok) throw new Error(String(r.status));
            const d = await r.json();
            $('luring').hidden = true;
            if (terakhir !== null) d.bunyi.forEach(putar);
            terakhir = d.terakhir_id ?? terakhir ?? 0;
            render(d);
        } catch {
            $('luring').hidden = false;
        }
    };

    $('tombolMulai').addEventListener('click', () => {
        siapSuara = true;
        $('mulai').hidden = true;
        document.documentElement.requestFullscreen?.().catch(() => {});
    });

    tarik();
    setInterval(tarik, 15000);
}

function bukuTamu() {
    const form = $('formTamu');
    const pesan = $('pesan');
    const token = document.querySelector('meta[name="csrf-token"]').content;

    form.addEventListener('submit', async (e) => {
        e.preventDefault();
        const data = Object.fromEntries(new FormData(form).entries());
        pesan.dataset.keadaan = '';
        pesan.textContent = 'Menyimpan…';
        try {
            const r = await fetch(body.dataset.kirim, {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': token },
                body: JSON.stringify(data),
            });
            const d = await r.json();
            pesan.dataset.keadaan = r.ok ? 'ok' : 'gagal';
            pesan.textContent = (r.ok ? '✓ ' : '✗ ') + (d.message || 'Tidak dapat disimpan.');
            if (r.ok) {
                form.reset();
                setTimeout(() => { pesan.textContent = ''; }, 8000);
            }
        } catch {
            pesan.dataset.keadaan = 'gagal';
            pesan.textContent = '✗ Koneksi terputus. Coba lagi atau lapor ke petugas.';
        }
    });
}

jalankanJam();
if (body.dataset.nqLayar === 'bel') layarBel();
if (body.dataset.nqLayar === 'tamu') bukuTamu();

/* Latar konstelasi Canvas 2D di layar mulai (UI v2, D-112): dimuat hanya bila ada kanvasnya. */
if (document.querySelector('canvas[data-nq-latar]')) {
    import('./showcase/latar.js').then(({ pasangLatar }) => pasangLatar()).catch(() => {});
}
