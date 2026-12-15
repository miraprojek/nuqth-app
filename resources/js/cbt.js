/*
 * Layar pengerjaan CBT (Zona Operasional, SPEC §15A.8): logika tampilan saja — semua penulisan lewat
 * metode Livewire (Renderless) yang menjalankan Action. Jawaban dikirim per soal (pilihan: langsung,
 * teks: debounce 700 ms) dengan antrean ulang bila jaringan putus; penghitung waktu disinkronkan
 * detak server tiap 15 detik; pindah tab dicatat tanpa memblokir layar.
 */
const JEDA_KETIK = 700;
const DETAK = 15000;

function cbtUjian({ soal, jawaban, ragu, sisa, status }) {
    return {
        soal,
        jawaban: { ...jawaban },
        ragu: { ...ragu },
        sisa,
        status,
        aktif: 0,
        sesiSah: true,
        daring: navigator.onLine,
        konfirmasi: false,
        mengumpulkan: false,
        peringatanTab: false,
        simpanStatus: 'idle',
        simpanTeks: 'Siap',
        antre: {},
        timerKetik: {},
        keluarPada: null,

        init() {
            for (const s of this.soal) {
                if (s.jenis === 'pg_kompleks' && !Array.isArray(this.jawaban[s.id])) this.jawaban[s.id] = [];
                if (s.jenis === 'menjodohkan' && (typeof this.jawaban[s.id] !== 'object' || this.jawaban[s.id] === null || Array.isArray(this.jawaban[s.id]))) this.jawaban[s.id] = {};
            }

            setInterval(() => this.detik(), 1000);
            setInterval(() => this.detakServer(), DETAK);

            document.addEventListener('visibilitychange', () => this.visibilitas());
            window.addEventListener('online', () => { this.daring = true; this.kirimSemua(); });
            window.addEventListener('offline', () => { this.daring = false; });
            window.addEventListener('beforeunload', (e) => {
                if (Object.keys(this.antre).length > 0) { e.preventDefault(); }
            });
        },

        get jam() {
            const s = Math.max(0, this.sisa);
            const j = Math.floor(s / 3600);
            const m = Math.floor((s % 3600) / 60);
            const d = s % 60;
            const dua = (n) => String(n).padStart(2, '0');
            return (j > 0 ? j + ':' : '') + dua(m) + ':' + dua(d);
        },

        get jumlahDijawab() { return this.soal.filter((s) => this.terjawab(s.id)).length; },
        get jumlahRagu() { return this.soal.filter((s) => this.ragu[s.id]).length; },

        terjawab(id) {
            const j = this.jawaban[id];
            if (j === null || j === undefined || j === '') return false;
            if (Array.isArray(j)) return j.length > 0;
            if (typeof j === 'object') return Object.values(j).some((v) => v !== '' && v !== null);
            return String(j).trim() !== '';
        },

        termasuk(id, opsi) { return Array.isArray(this.jawaban[id]) && this.jawaban[id].includes(opsi); },

        ke(i) {
            if (i < 0 || i >= this.soal.length) return;
            const lama = this.soal[this.aktif];
            if (lama && this.timerKetik[lama.id]) this.kirim(lama.id);
            this.aktif = i;
            window.scrollTo({ top: 0, behavior: 'smooth' });
        },

        pilih(id, opsi) { this.jawaban[id] = opsi; this.kirim(id); },

        centang(id, opsi) {
            const daftar = Array.isArray(this.jawaban[id]) ? [...this.jawaban[id]] : [];
            const i = daftar.indexOf(opsi);
            i >= 0 ? daftar.splice(i, 1) : daftar.push(opsi);
            this.jawaban[id] = daftar;
            this.kirim(id);
        },

        jodohkan(id, pernyataan, pasangan) {
            const peta = { ...(this.jawaban[id] || {}) };
            peta[pernyataan] = pasangan === '' ? null : Number(pasangan);
            this.jawaban[id] = peta;
            this.kirim(id);
        },

        tandaiRagu() {
            const id = this.soal[this.aktif].id;
            this.ragu[id] = !this.ragu[id];
            this.kirim(id);
        },

        ketik(id) {
            this.tandai('menyimpan', 'Mengetik…');
            clearTimeout(this.timerKetik[id]);
            this.timerKetik[id] = setTimeout(() => this.kirim(id), JEDA_KETIK);
        },

        tandai(status, teks) { this.simpanStatus = status; this.simpanTeks = teks; },

        async kirim(id) {
            clearTimeout(this.timerKetik[id]);
            delete this.timerKetik[id];
            this.antre[id] = true;

            if (!this.daring) { this.tandai('gagal', 'Menunggu koneksi'); return; }

            this.tandai('menyimpan', 'Menyimpan…');
            try {
                const hasil = await this.$wire.simpan(id, this.jawaban[id] ?? null, !!this.ragu[id]);
                if (hasil.ok) {
                    delete this.antre[id];
                    if (typeof hasil.sisa === 'number') this.sisa = hasil.sisa;
                    if (Object.keys(this.antre).length === 0) this.tandai('tersimpan', 'Tersimpan ' + (hasil.pada || ''));
                    return;
                }
                this.tanganiTolak(hasil);
            } catch (e) {
                this.tandai('gagal', 'Gagal menyimpan — mencoba lagi');
                setTimeout(() => this.kirimSemua(), 3000);
            }
        },

        kirimSemua() { Object.keys(this.antre).forEach((id) => this.kirim(Number(id))); },

        tanganiTolak(hasil) {
            if (hasil.status) this.status = hasil.status;
            if (typeof hasil.sisa === 'number') this.sisa = hasil.sisa;
            if (hasil.status === 'selesai' || this.sisa <= 0) { this.$wire.selesaikan(); return; }
            if ((hasil.pesan || '').toLowerCase().includes('sesi')) this.sesiSah = false;
            this.tandai('gagal', hasil.pesan || 'Tidak tersimpan');
        },

        detik() {
            if (this.status !== 'mengerjakan' || !this.sesiSah) return;
            if (this.sisa > 0) this.sisa--;
            if (this.sisa === 0 && !this.mengumpulkan) this.kumpulkan();
        },

        async detakServer() {
            try {
                const d = await this.$wire.detak();
                this.status = d.status;
                this.sisa = d.sisa;
                this.sesiSah = d.sesi_sah;
                this.daring = true;
                if (d.status === 'selesai') this.$wire.selesaikan();
            } catch (e) {
                this.daring = navigator.onLine;
            }
        },

        visibilitas() {
            if (document.hidden) { this.keluarPada = Date.now(); return; }
            if (this.keluarPada === null) return;
            const detik = Math.round((Date.now() - this.keluarPada) / 1000);
            this.keluarPada = null;
            this.peringatanTab = true;
            setTimeout(() => { this.peringatanTab = false; }, 5000);
            this.$wire.pindahTab(detik).catch(() => {});
        },

        async kumpulkan() {
            if (this.mengumpulkan) return;
            this.mengumpulkan = true;
            for (const id of Object.keys(this.antre)) { await this.kirim(Number(id)); }
            await this.$wire.selesaikan();
        },

        tombol(e) {
            const t = e.target;
            if (t && (t.tagName === 'INPUT' || t.tagName === 'TEXTAREA' || t.tagName === 'SELECT' || t.isContentEditable)) return;
            if (this.konfirmasi || this.status !== 'mengerjakan') return;
            if (e.key === 'ArrowRight') { e.preventDefault(); this.ke(this.aktif + 1); return; }
            if (e.key === 'ArrowLeft') { e.preventDefault(); this.ke(this.aktif - 1); return; }
            const s = this.soal[this.aktif];
            const huruf = e.key.length === 1 ? e.key.toUpperCase().charCodeAt(0) - 65 : -1;
            if (huruf < 0 || huruf > 9 || !s || (s.jenis !== 'pg' && s.jenis !== 'pg_kompleks')) return;
            const tombol = document.querySelectorAll('[x-show="aktif === ' + this.aktif + '"] .cbt-pilih')[huruf];
            if (tombol) { e.preventDefault(); tombol.click(); }
        },
    };
}

if (window.Alpine) {
    window.Alpine.data('cbtUjian', cbtUjian);
} else {
    document.addEventListener('alpine:init', () => window.Alpine.data('cbtUjian', cbtUjian));
}
