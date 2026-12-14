/*
 * Lembar input nilai (SPEC §6.3, §15A.8 Zona Operasional). Alpine murni, tanpa render ulang Livewire:
 * sel yang berubah disimpan otomatis (jeda 900 ms) lewat metode Renderless `simpan`, lalu nilai akhir,
 * rapor & ketuntasan diperbarui di tempat sehingga fokus/kursor ustadz tidak pernah hilang.
 */
const JEDA = 900;
const POLA = /^(\d{1,3})([.,]\d{0,2})?$/;

export function nqGridNilai({ boleh }) {
    return {
        boleh,
        kotor: {},
        asli: {},
        sedang: false,
        status: 'tersimpan',
        teks: 'Semua tersimpan',
        timer: null,

        get jumlahKotor() { return Object.keys(this.kotor).length; },

        init() {
            this.$root.querySelectorAll('.nq-akd-input').forEach((el) => { this.asli[this.kunci(el)] = el.value; });
            this.keluar = (e) => { if (this.jumlahKotor > 0) { e.preventDefault(); } };
            window.addEventListener('beforeunload', this.keluar);
        },

        destroy() { window.removeEventListener('beforeunload', this.keluar); clearTimeout(this.timer); },

        kunci(el) { return el.dataset.santri + ':' + el.dataset.komponen; },

        sel(r, c) { return this.$root.querySelector(`.nq-akd-input[data-r="${r}"][data-c="${c}"]`); },

        fokus(e) { if (this.boleh) e.target.select(); },

        ubah(e) {
            const el = e.target;
            const v = el.value.trim();
            const sah = v === '' || (POLA.test(v) && parseFloat(v.replace(',', '.')) <= 100);
            el.classList.toggle('nq-akd-salah', !sah);
            el.setAttribute('aria-invalid', sah ? 'false' : 'true');
            el.title = sah ? '' : 'Isi angka 0–100 (maks. 2 desimal)';
            if (!sah) { this.tandai('gagal', 'Ada isian tidak valid'); return; }

            const k = this.kunci(el);
            if (v === (this.asli[k] ?? '')) { delete this.kotor[k]; el.classList.remove('nq-akd-kotor'); }
            else { this.kotor[k] = { el, angka: v === '' ? null : v }; el.classList.add('nq-akd-kotor'); }

            this.perbaruiStatus();
            clearTimeout(this.timer);
            this.timer = setTimeout(() => this.simpanSekarang(), JEDA);
        },

        lepas() { if (this.jumlahKotor > 0) { clearTimeout(this.timer); this.timer = setTimeout(() => this.simpanSekarang(), 250); } },

        tombol(e) {
            const el = e.target;
            const r = Number(el.dataset.r);
            const c = Number(el.dataset.c);
            let tujuan = null;

            if (e.key === 'Enter') { tujuan = this.sel(e.shiftKey ? r - 1 : r + 1, c); }
            else if (e.key === 'ArrowDown') { tujuan = this.sel(r + 1, c); }
            else if (e.key === 'ArrowUp') { tujuan = this.sel(r - 1, c); }
            else if (e.key === 'ArrowRight' && el.selectionStart === el.value.length && el.selectionEnd === el.value.length) { tujuan = this.sel(r, c + 1); }
            else if (e.key === 'ArrowLeft' && el.selectionStart === 0 && el.selectionEnd === 0) { tujuan = this.sel(r, c - 1); }
            else if (e.key === 'Escape') {
                el.value = this.asli[this.kunci(el)] ?? '';
                el.dispatchEvent(new Event('input'));
                e.preventDefault();
                return;
            } else { return; }

            e.preventDefault();
            if (tujuan) { tujuan.focus(); }
            else if (e.key === 'Enter') { this.simpanSekarang(); }
        },

        tandai(status, teks) { this.status = status; this.teks = teks; },

        perbaruiStatus() {
            if (this.sedang) return;
            if (this.jumlahKotor === 0) this.tandai('tersimpan', 'Semua tersimpan');
            else this.tandai('kotor', this.jumlahKotor + ' sel belum tersimpan');
        },

        async simpanSekarang() {
            clearTimeout(this.timer);
            if (!this.boleh || this.sedang || this.jumlahKotor === 0) return;
            if (this.$root.querySelector('.nq-akd-salah')) { this.tandai('gagal', 'Perbaiki isian bertanda merah'); return; }

            const kiriman = { ...this.kotor };
            const entri = Object.entries(kiriman).map(([k, x]) => {
                const [santri, komponen] = k.split(':');
                return { santri_id: Number(santri), komponen_nilai_id: Number(komponen), angka: x.angka };
            });

            this.sedang = true;
            this.tandai('menyimpan', 'Menyimpan ' + entri.length + ' sel…');

            try {
                const hasil = await this.$wire.simpan(entri);
                this.sedang = false;

                if (!hasil.ok) {
                    for (const [k, pesan] of Object.entries(hasil.galat || {})) {
                        const el = kiriman[k]?.el;
                        if (el) { el.classList.add('nq-akd-salah'); el.title = pesan; }
                    }
                    this.tandai('gagal', hasil.pesan || 'Gagal menyimpan');
                    return;
                }

                for (const [k, x] of Object.entries(kiriman)) {
                    // Hanya bersihkan bila sel tidak diubah lagi selama penyimpanan berlangsung.
                    if (this.kotor[k] === x) delete this.kotor[k];
                    this.asli[k] = x.angka === null ? '' : x.angka;
                    if (!this.kotor[k]) {
                        x.el.classList.remove('nq-akd-kotor');
                        this.kilat(x.el.parentElement);
                    }
                }

                this.terapkan(hasil.baris || {});
                this.perbaruiStatus();
                if (this.jumlahKotor > 0) this.timer = setTimeout(() => this.simpanSekarang(), JEDA);
            } catch (err) {
                this.sedang = false;
                this.tandai('gagal', navigator.onLine ? 'Gagal menyimpan — coba lagi' : 'Luring — akan disimpan saat tersambung');
                if (!navigator.onLine) window.addEventListener('online', () => this.simpanSekarang(), { once: true });
            }
        },

        terapkan(baris) {
            for (const [santri, b] of Object.entries(baris)) {
                const akhir = this.$root.querySelector(`[data-akhir="${santri}"]`);
                const rapor = this.$root.querySelector(`[data-rapor="${santri}"]`);
                const st = this.$root.querySelector(`[data-status-santri="${santri}"]`);
                if (akhir && akhir.textContent.trim() !== b.akhir) { akhir.textContent = b.akhir; this.kilat(akhir); }
                if (rapor) {
                    const node = rapor.firstChild;
                    if (node && node.nodeType === Node.TEXT_NODE) node.textContent = b.rapor + ' ';
                    else rapor.prepend(document.createTextNode(b.rapor + ' '));
                }
                if (st && st.dataset.status !== b.status) { st.dataset.status = b.status; this.kilat(st); }
            }
        },

        kilat(el) {
            if (!el) return;
            el.classList.remove('nq-akd-kilat');
            void el.offsetWidth; // mulai ulang animasi
            el.classList.add('nq-akd-kilat');
        },
    };
}
