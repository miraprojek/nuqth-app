/*
 * Mode Pengawas di HP (Tahap 12C-2, D-155). Presensi dan kejadian amplop masuk antrean localStorage ber-UUID lebih
 * dulu, lalu dikirim berkelompok ke server (tiap 15 detik, saat tersambung lagi, dan segera setelah dicatat). Server
 * yang memutuskan: HMAC QR, penugasan, ruang, jendela waktu. Entri dihapus dari antrean hanya bila server sudah
 * menjawabnya (diterima atau ditolak permanen); gagal jaringan/sesi berakhir = tetap di antrean.
 * Halaman harus sudah terbuka saat sinyal hilang: aplikasi belum memakai service worker untuk halaman ini.
 */
const LABEL = { hadir: 'Hadir', terlambat: 'Terlambat', izin: 'Izin', sakit: 'Sakit', alpa: 'Alpa' };
const KELAS = { ok: 'nq-l-hijau', warn: 'nq-l-kuning', danger: 'nq-l-merah', info: 'nq-l-biru' };

// crypto.randomUUID hanya ada di konteks aman (HTTPS/localhost); pondok sering memakai IP LAN biasa.
function uuid() {
    if (window.isSecureContext && crypto.randomUUID) return crypto.randomUUID();
    const b = crypto.getRandomValues(new Uint8Array(16));
    b[6] = (b[6] & 15) | 64;
    b[8] = (b[8] & 63) | 128;
    const h = [...b].map((x) => x.toString(16).padStart(2, '0')).join('');
    return `${h.slice(0, 8)}-${h.slice(8, 12)}-${h.slice(12, 16)}-${h.slice(16, 20)}-${h.slice(20)}`;
}

function nqModePengawas(awal) {
    const kunci = `nq-awas-${awal.rs}`;

    return {
        antre: { presensi: [], amplop: [] },
        daring: navigator.onLine,
        mengirim: false,
        pesan: '',
        jenisPesan: 'info',
        pindaiBuka: false,
        aliran: null,
        detektor: null,
        sibuk: false,
        terakhir: '',
        ttdIsi: false,

        init() {
            try {
                const s = JSON.parse(localStorage.getItem(kunci) || 'null');
                if (s) this.antre = { presensi: s.presensi || [], amplop: s.amplop || [] };
            } catch (e) { /* antrean rusak: mulai kosong */ }

            this.dengar = [
                [window, 'online', () => { this.daring = true; this.kirim(); }],
                [window, 'offline', () => { this.daring = false; }],
            ];
            this.dengar.forEach(([t, n, f]) => t.addEventListener(n, f));
            this.pewaktu = setInterval(() => this.kirim(), 15000);
            this.$nextTick(() => this.siapkanTtd());
            this.kirim();
        },

        destroy() {
            clearInterval(this.pewaktu);
            this.dengar.forEach(([t, n, f]) => t.removeEventListener(n, f));
            this.hentiPindai();
        },

        get jumlahAntre() { return this.antre.presensi.length + this.antre.amplop.length; },
        get kelasPesan() { return KELAS[this.jenisPesan] || 'nq-l-abu'; },
        antreK(id) { return this.antre.presensi.findLast((e) => e.peserta_id === id)?.kehadiran ?? null; },
        labelK(k) { return LABEL[k] || ''; },
        kabar(jenis, teks) { this.jenisPesan = jenis; this.pesan = teks; },
        simpan() { localStorage.setItem(kunci, JSON.stringify(this.antre)); },

        tandai(id, kehadiran) {
            if (awal.final) return;
            this.antre.presensi = this.antre.presensi.filter((e) => e.peserta_id !== id);
            this.antre.presensi.push({ klien_uuid: uuid(), peserta_id: id, kehadiran, pada: new Date().toISOString() });
            this.simpan();
            this.kirim();
        },

        amplop(kode, kejadian, jumlah) {
            if (['dikembalikan', 'diterima'].includes(kejadian) && (jumlah === '' || jumlah === null)) {
                this.kabar('warn', 'Isi jumlah LJK lebih dulu.');
                return;
            }
            this.antre.amplop.push({ klien_uuid: uuid(), kode, kejadian, jumlah_ljk: jumlah === '' ? null : Number(jumlah), pada: new Date().toISOString() });
            this.simpan();
            this.kabar('info', 'Amplop dicatat, mengirim…');
            this.kirim();
        },

        async kirim() {
            if (this.mengirim || this.jumlahAntre === 0) return;
            if (!navigator.onLine) { this.daring = false; return; }
            this.mengirim = true;
            const paket = { presensi: this.antre.presensi.slice(0, 300), amplop: this.antre.amplop.slice(0, 50) };

            try {
                const r = await fetch(awal.url, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        'Content-Type': 'application/json',
                        Accept: 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '',
                    },
                    body: JSON.stringify(paket),
                });
                this.daring = true;

                if (r.status === 401 || r.status === 419) { this.kabar('danger', 'Sesi masuk berakhir. Muat ulang halaman; antrean tetap tersimpan di perangkat.'); return; }
                if (r.status === 403) { this.kabar('danger', (await r.json().catch(() => ({}))).pesan || 'Anda tidak bertugas di ruang ini.'); return; }
                if (!r.ok) { this.kabar('warn', 'Server sibuk, dicoba lagi otomatis.'); return; }

                const j = await r.json();
                const dijawab = new Set([...(j.presensi || []), ...(j.amplop || [])].map((h) => h.klien_uuid));
                const gagal = [...(j.presensi || []), ...(j.amplop || [])].filter((h) => !h.ok);
                const terakhir = [...(j.presensi || []), ...(j.amplop || [])].at(-1);

                if (gagal.length) this.kabar('danger', gagal.map((h) => h.pesan).join(' · '));
                else if (terakhir) this.kabar(terakhir.selisih ? 'warn' : 'ok', terakhir.pesan + (terakhir.selisih ? ` (selisih ${terakhir.selisih})` : ''));
                navigator.vibrate?.(gagal.length ? [80, 60, 80] : 60);

                this.antre.presensi = this.antre.presensi.filter((e) => !dijawab.has(e.klien_uuid));
                this.antre.amplop = this.antre.amplop.filter((e) => !dijawab.has(e.klien_uuid));
                this.simpan();
                this.$wire.$refresh();
            } catch (e) {
                this.daring = false;
            } finally {
                this.mengirim = false;
            }
        },

        // ---- Pindai QR (BarcodeDetector bila ada, selain itu jsQR; alat pemindai USB lewat kolom teks) ----
        async mulaiPindai() {
            this.pindaiBuka = true;
            this.$nextTick(() => this.$refs.usb?.focus());
            try {
                this.aliran = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' }, audio: false });
                if (!this.pindaiBuka) { this.hentiPindai(); return; }
                this.$refs.video.srcObject = this.aliran;
                await this.$refs.video.play();
                if ('BarcodeDetector' in window) {
                    this.detektor = new window.BarcodeDetector({ formats: ['qr_code'] });
                } else if (!window.jsQR) {
                    await new Promise((ok, gagal) => { const s = document.createElement('script'); s.src = awal.jsqr; s.onload = ok; s.onerror = gagal; document.head.appendChild(s); });
                }
                this.putar();
            } catch (e) {
                this.kabar('warn', 'Kamera tidak tersedia. Gunakan pemindai USB atau tandai manual.');
            }
        },
        async putar() {
            if (!this.pindaiBuka) return;
            const v = this.$refs.video;
            if (v.readyState >= 2 && !this.sibuk) {
                this.sibuk = true;
                const isi = this.detektor ? (await this.detektor.detect(v).catch(() => []))[0]?.rawValue : this.bacaKanvas(v);
                if (isi) this.terimaPindai(isi);
                this.sibuk = false;
            }
            setTimeout(() => this.putar(), 200);
        },
        bacaKanvas(v) {
            const k = this.$refs.kanvas;
            k.width = v.videoWidth; k.height = v.videoHeight;
            const c = k.getContext('2d', { willReadFrequently: true });
            c.drawImage(v, 0, 0, k.width, k.height);
            return window.jsQR?.(c.getImageData(0, 0, k.width, k.height).data, k.width, k.height, { inversionAttempts: 'dontInvert' })?.data;
        },
        terimaPindai(kode) {
            kode = (kode || '').trim();
            if (kode === '' || kode === this.terakhir) return;
            this.terakhir = kode;
            setTimeout(() => { if (this.terakhir === kode) this.terakhir = ''; }, 2500);
            this.antre.presensi.push({ klien_uuid: uuid(), qr: kode, pada: new Date().toISOString() });
            this.simpan();
            this.kabar('info', navigator.onLine ? 'Kartu terbaca, mengirim…' : 'Kartu terbaca, disimpan di perangkat.');
            this.kirim();
        },
        hentiPindai() {
            this.pindaiBuka = false;
            this.aliran?.getTracks().forEach((t) => t.stop());
            this.aliran = null;
        },

        // ---- Tanda tangan di kanvas (pointer events: jari, pena, tetikus) ----
        siapkanTtd() {
            const k = this.$refs.ttd;
            if (!k) return;
            const c = k.getContext('2d');
            c.lineWidth = 2.5; c.lineCap = 'round'; c.lineJoin = 'round'; c.strokeStyle = '#161A19';
            let aktif = false;
            const titik = (e) => { const r = k.getBoundingClientRect(); return [(e.clientX - r.left) * k.width / r.width, (e.clientY - r.top) * k.height / r.height]; };
            k.addEventListener('pointerdown', (e) => { aktif = true; k.setPointerCapture(e.pointerId); const [x, y] = titik(e); c.beginPath(); c.moveTo(x, y); this.ttdIsi = true; });
            k.addEventListener('pointermove', (e) => { if (!aktif) return; const [x, y] = titik(e); c.lineTo(x, y); c.stroke(); });
            ['pointerup', 'pointercancel'].forEach((n) => k.addEventListener(n, () => { aktif = false; }));
        },
        hapusTtd() {
            const k = this.$refs.ttd;
            k?.getContext('2d').clearRect(0, 0, k.width, k.height);
            this.ttdIsi = false;
        },
        simpanBa() {
            this.$wire.simpanBa(this.ttdIsi ? this.$refs.ttd.toDataURL('image/png') : null);
        },
    };
}

if (window.Alpine) {
    window.Alpine.data('nqModePengawas', nqModePengawas);
} else {
    document.addEventListener('alpine:init', () => window.Alpine.data('nqModePengawas', nqModePengawas));
}
