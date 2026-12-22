/*
 * Layar Ruang Tunggu ujian lisan (Tahap 12C-2, D-158): tarik data tiap 5 detik dan tulis ulang kartu pos.
 * Hanya textContent (nama kelompok/mapel adalah isian pengguna). Bila jaringan putus, tampilan terakhir dipertahankan.
 */
const akar = document.querySelector('[data-nq-layar-lisan]');

function isi(li, p) {
    const teks = {
        pos: p.pos,
        mapel: p.mapel,
        kelompok: p.kelompok,
        label: p.final ? '✓ Selesai' : 'Sedang diuji',
        sekarang: p.final ? '' : String(p.sekarang ?? '–'),
        dipanggil: p.dipanggil.length ? `Dipanggil: ${p.dipanggil.join(', ')}` : '',
        berikut: p.final ? '' : `Berikutnya ${p.berikut ?? '–'} · sisa ${p.sisa}`,
    };
    for (const [k, v] of Object.entries(teks)) {
        const el = li.querySelector(`[data-f="${k}"]`);
        if (el && el.textContent !== v) el.textContent = v;
    }
}

function kartuBaru(templat) {
    const li = templat ? templat.cloneNode(true) : document.createElement('li');
    if (!templat) {
        li.className = 'nq-ll-pos';
        li.innerHTML = '<div class="nq-ll-pos-kepala"><strong class="nq-kode" data-f="pos"></strong> <span data-f="mapel"></span></div>'
            + '<p class="nq-ll-kelompok" data-f="kelompok"></p><p class="nq-ll-ket" data-f="label"></p>'
            + '<p class="nq-angka nq-ll-nomor" data-f="sekarang"></p><p class="nq-ll-ket" data-f="dipanggil"></p><p class="nq-ll-ket" data-f="berikut"></p>';
    }
    return li;
}

async function segarkan() {
    try {
        const r = await fetch(akar.dataset.nqLayarLisan, { headers: { Accept: 'application/json' }, cache: 'no-store' });
        if (!r.ok) return;
        const d = await r.json();
        const daftar = akar.querySelector('[data-ll-daftar]');
        const ada = new Map([...daftar.children].map((li) => [li.dataset.pos, li]));
        const urut = d.pos.map((p) => {
            const li = ada.get(p.pos) ?? kartuBaru(daftar.firstElementChild);
            li.dataset.pos = p.pos;
            isi(li, p);
            return li;
        });
        daftar.replaceChildren(...urut);
        akar.querySelector('[data-ll-kosong]').hidden = urut.length > 0;
        akar.querySelector('[data-ll-jam]').textContent = d.jam;
    } catch {
        // Jaringan putus: biarkan tampilan terakhir.
    }
}

if (akar) setInterval(segarkan, 5000);
