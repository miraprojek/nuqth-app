/*
 * Layar pengerjaan CBT mesin baru (Tahap 12C-1, D-146). Tiap perubahan disimpan ke localStorage, lalu yang berubah
 * dikirim berkala (30 detik + jitter agar ratusan peserta tidak serentak). Waktu dan status selalu mengikuti server.
 * Pelanggaran (TAB, BLUR, FULLSCREEN) dihitung di browser dan server; hitungan browser hanya berlaku untuk generasi
 * `pelReset` yang sama, sehingga peringatan yang dihapus pengawas tidak kembali.
 */
const SINKRON = 30000;
const JITTER = 10000;
const TERKUNCI = 8000;

function cbtRuang(awal) {
    const kunci = `nq-cbt-${awal.peserta}-${awal.mulai}`;
    const objek = (v) => (v && typeof v === 'object' && !Array.isArray(v) ? v : {});

    return {
        soal: awal.soal,
        jawaban: { ...objek(awal.jawaban) },
        ragu: { ...objek(awal.ragu) },
        kotor: {},
        aktif: 0,
        status: awal.status,
        pelanggaran: awal.pelanggaran,
        pelReset: awal.pelReset,
        maks: awal.maks,
        habis: 0,
        sisa: awal.sisa,
        simpan: { jenis: 'tersimpan', teks: 'Tersinkron' },
        peringatan: false,
        konfirmasi: false,
        nomor: false,
        mengumpulkan: false,
        terputus: false,
        penuh: !!document.fullscreenElement,
        bisaPenuh: !!document.fullscreenEnabled,
        menutup: false,
        langgarPada: 0,

        init() {
            this.aturSisa(awal.sisa);
            this.pulihkan();
            this.pewaktu = setInterval(() => this.detik(), 1000);
            this.jadwalkan();

            this.pendengar = [
                [document, 'visibilitychange', () => (document.hidden ? this.langgar('tab') : this.sinkron())],
                [window, 'blur', () => this.langgar('blur')],
                [document, 'fullscreenchange', () => this.layarPenuh()],
                [window, 'online', () => this.sinkron()],
                [window, 'offline', () => this.tandai('gagal', 'Luring, tersimpan di perangkat')],
                // Refresh/menutup halaman juga memicu visibilitychange; itu bukan pindah tab.
                [window, 'pagehide', () => { this.menutup = true; }],
                [window, 'beforeunload', () => { this.menutup = true; setTimeout(() => { this.menutup = false; }, 1500); }],
                [window, 'pageshow', () => { this.menutup = false; }],
            ];
            this.pendengar.forEach(([t, n, f]) => t.addEventListener(n, f));

            if (Object.keys(this.kotor).length > 0) this.sinkron();
        },

        destroy() {
            clearInterval(this.pewaktu);
            clearTimeout(this.pengatur);
            this.pendengar.forEach(([t, n, f]) => t.removeEventListener(n, f));
        },

        /* ---------- Jawaban ---------- */
        terjawab(id) {
            const j = this.jawaban[id];
            if (j === null || j === undefined) return false;
            return typeof j === 'string' ? j.trim() !== '' : Object.values(j).some((v) => v);
        },
        get jumlahDijawab() { return this.soal.filter((s) => this.terjawab(s.id)).length; },
        get jumlahRagu() { return this.soal.filter((s) => this.ragu[s.id]).length; },
        terpilih(id, k) { const j = this.jawaban[id]; return Array.isArray(j) ? j.includes(k) : j === k; },
        pasangan(id, kiri) { return objek(this.jawaban[id])[kiri] || null; },
        pilih(id, k) { this.jawaban[id] = k; this.ubah(id); },
        centang(id, k) {
            const j = Array.isArray(this.jawaban[id]) ? this.jawaban[id] : [];
            this.jawaban[id] = j.includes(k) ? j.filter((v) => v !== k) : [...j, k];
            this.ubah(id);
        },
        pasangkan(id, kiri, nilai) {
            this.jawaban[id] = Object.fromEntries(Object.entries({ ...objek(this.jawaban[id]), [kiri]: nilai }).filter(([, v]) => v));
            this.ubah(id);
        },
        tandaiRagu() { const { id } = this.soal[this.aktif]; this.ragu[id] = !this.ragu[id]; this.ubah(id); },
        ubah(id) {
            this.kotor[id] = (this.kotor[id] || 0) + 1;
            this.simpanLokal();
            if (navigator.onLine) this.tandai('lokal', 'Tersimpan di perangkat');
        },

        /* ---------- Simpanan lokal ---------- */
        simpanLokal() {
            const ambil = (sumber) => Object.fromEntries(Object.keys(this.kotor).map((id) => [id, sumber[id] ?? null]));
            try {
                localStorage.setItem(kunci, JSON.stringify({ j: ambil(this.jawaban), r: ambil(this.ragu), p: this.pelanggaran, g: this.pelReset }));
            } catch { /* penyimpanan penuh/diblokir: sinkron berkala tetap berjalan */ }
        },
        pulihkan() {
            let lokal = null;
            try { lokal = JSON.parse(localStorage.getItem(kunci)); } catch { /* rusak: abaikan */ }
            if (!lokal) return;
            for (const id of Object.keys(objek(lokal.j))) {
                this.jawaban[id] = lokal.j[id];
                this.ragu[id] = !!objek(lokal.r)[id];
                this.kotor[id] = 1;
            }
            if (lokal.g === this.pelReset) this.pelanggaran = Math.max(this.pelanggaran, lokal.p || 0);
        },
        tandai(jenis, teks) { this.simpan = { jenis, teks }; },

        /* ---------- Sinkron ---------- */
        muatan() {
            const [j, r] = [{}, {}];
            for (const id of Object.keys(this.kotor)) { j[id] = this.jawaban[id] ?? null; r[id] = !!this.ragu[id]; }
            return JSON.parse(JSON.stringify([j, r, this.pelanggaran, this.pelReset]));
        },
        jadwalkan() {
            clearTimeout(this.pengatur);
            this.pengatur = setTimeout(() => this.sinkron(), this.status === 'dikunci' ? TERKUNCI : SINKRON + Math.random() * JITTER);
        },
        async sinkron() {
            if (this.sedangSinkron || this.mengumpulkan || this.terputus) return;
            this.sedangSinkron = true;
            await this.kirim((m) => this.$wire.sinkron(...m));
            this.sedangSinkron = false;
            this.jadwalkan();
        },
        async kirim(panggil) {
            const versi = { ...this.kotor };
            try {
                const h = await panggil(this.muatan());
                // Saat dikunci server tidak menyimpan; jawaban tetap menunggu di perangkat.
                if (h.ok && h.status !== 'dikunci') {
                    for (const id of Object.keys(versi)) { if (this.kotor[id] === versi[id]) delete this.kotor[id]; }
                    this.simpanLokal();
                    if (Object.keys(this.kotor).length === 0) this.tandai('tersimpan', `Tersinkron ${h.pada}`);
                }
                this.terima(h);
                return h;
            } catch {
                this.tandai('gagal', 'Luring, tersimpan di perangkat');
                return null;
            }
        },
        terima(h) {
            if (h.terputus) { this.terputus = true; return; }
            if (!h.ok) { this.tandai('gagal', h.pesan || 'Belum terkirim'); return; }
            this.status = h.status;
            this.aturSisa(h.sisa);
            this.pelanggaran = h.pel_reset !== this.pelReset ? h.pelanggaran : Math.max(this.pelanggaran, h.pelanggaran);
            this.pelReset = h.pel_reset;
            this.simpanLokal();
            if (h.status === 'selesai' || h.status === 'dikick') this.berakhir();
        },
        berakhir() {
            try { localStorage.removeItem(kunci); } catch { /* abaikan */ }
            this.keluarPenuh();
            if (!this.mengumpulkan) this.$wire.tutup();
        },
        async kumpulkan() {
            if (this.mengumpulkan) return;
            this.mengumpulkan = true;
            const h = await this.kirim((m) => this.$wire.kumpulkan(...m));
            if (h && (h.ok || h.terputus)) return;
            this.mengumpulkan = false;
            this.konfirmasi = false;
            this.tandai('gagal', h ? h.pesan : 'Gagal mengumpulkan, mencoba lagi');
            if (this.sisa <= 0) setTimeout(() => this.kumpulkan(), 3000);
        },

        /* ---------- Waktu ---------- */
        aturSisa(detik) { this.habis = performance.now() + detik * 1000; this.sisa = detik; },
        detik() {
            if (this.status !== 'mengerjakan' || this.terputus) return;
            this.sisa = Math.max(0, Math.round((this.habis - performance.now()) / 1000));
            if (this.sisa === 0 && !this.waktuHabis) { this.waktuHabis = true; this.kumpulkan(); }
            if (this.sisa > 0) this.waktuHabis = false;
        },
        get jam() {
            const dua = (n) => String(n).padStart(2, '0');
            const j = Math.floor(this.sisa / 3600);
            return (j > 0 ? `${j}:` : '') + dua(Math.floor((this.sisa % 3600) / 60)) + ':' + dua(this.sisa % 60);
        },

        /* ---------- Anti-curang ---------- */
        langgar(jenis) {
            const kini = Date.now();
            // Pindah tab memicu TAB + BLUR hampir bersamaan: hitung satu.
            if (this.menutup || this.mengumpulkan || this.terputus || this.status !== 'mengerjakan' || kini - this.langgarPada < 1000) return;
            this.langgarPada = kini;
            // Muatan memakai hitungan sebelum kejadian ini; server yang menambahkannya.
            const kirim = this.kirim((m) => this.$wire.langgar(jenis, ...m));
            this.pelanggaran++;
            this.peringatan = true;
            this.simpanLokal();
            return kirim;
        },
        layarPenuh() {
            const kini = !!document.fullscreenElement;
            if (this.penuh && !kini) this.langgar('fullscreen');
            this.penuh = kini;
        },
        mintaPenuh() { if (this.bisaPenuh && !document.fullscreenElement) document.documentElement.requestFullscreen().catch(() => {}); },
        keluarPenuh() { this.penuh = false; if (document.fullscreenElement) document.exitFullscreen().catch(() => {}); },

        /* ---------- Navigasi ---------- */
        ke(i) { if (i >= 0 && i < this.soal.length) { this.aktif = i; window.scrollTo({ top: 0 }); } },
        tombol(e) {
            if (this.konfirmasi || this.status !== 'mengerjakan' || e.ctrlKey || e.metaKey || e.altKey || /^(INPUT|TEXTAREA|SELECT)$/.test(e.target.tagName)) return;
            if (e.key === 'ArrowRight') this.ke(this.aktif + 1);
            else if (e.key === 'ArrowLeft') this.ke(this.aktif - 1);
            else if (/^[a-f]$/i.test(e.key) && /^pg/.test(this.soal[this.aktif].jenis)) {
                document.querySelectorAll(`[data-soal="${this.aktif}"] .cbt-pilih`)[e.key.toUpperCase().charCodeAt(0) - 65]?.click();
            }
        },
    };
}

if (window.Alpine) {
    window.Alpine.data('cbtRuang', cbtRuang);
} else {
    document.addEventListener('alpine:init', () => window.Alpine.data('cbtRuang', cbtRuang));
}
