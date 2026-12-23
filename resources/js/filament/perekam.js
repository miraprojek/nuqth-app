/*
 * Perekam suara setoran (Tahap 12E-3, D-201): MediaRecorder mono hemat ukuran, berhenti sendiri pada batas efektif.
 * Mikrofon dilepas saat selesai atau pindah halaman (Alpine memanggil destroy). Unggah berkas tetap ada bila mikrofon ditolak.
 */
const FORMAT = ['audio/webm;codecs=opus', 'audio/webm', 'audio/mp4', 'audio/ogg;codecs=opus'];
const PERINGATAN_DETIK = 15;

export const nqPerekam = ({ berkas, durasi, maksDetik, maksDetikBerkas, maksByte, bitrate }) => {
    // Di luar objek reaktif: Proxy Alpine merusak MediaRecorder dan AudioContext.
    let perekam = null;
    let aliran = null;
    let konteks = null;
    let jam = null;
    let potongan = [];
    let terkumpul = 0;
    let sejak = 0;
    let url = null;
    let hapus = false;

    return {
        tahap: 'siap',
        detik: 0,
        ingat: '',
        galat: '',
        unggah: null,
        terunggah: false,
        sibuk: false,
        didukung: Boolean(window.MediaRecorder && navigator.mediaDevices?.getUserMedia),

        init() {
            if (!this.didukung) {
                this.ingat = 'Perekaman tidak didukung peramban atau alamat ini. Unggah berkas suara sebagai gantinya.';
            }
        },

        destroy() {
            hapus = true;
            if (perekam && perekam.state !== 'inactive') {
                perekam.stop();
            }
            this.lepas();
            this.aturSibuk(false);
            URL.revokeObjectURL(url);
        },

        waktu(d) {
            return `${Math.floor(d / 60)}:${String(Math.floor(d % 60)).padStart(2, '0')}`;
        },

        async mulai() {
            this.galat = '';
            this.ingat = '';
            try {
                aliran = await navigator.mediaDevices.getUserMedia({ audio: { channelCount: 1, echoCancellation: true, noiseSuppression: true } });
            } catch (e) {
                this.galat = e.name === 'NotFoundError' ? 'Mikrofon tidak ditemukan. Unggah berkas suara sebagai gantinya.' : 'Izin mikrofon ditolak. Izinkan di setelan peramban, atau unggah berkas suara.';
                return;
            }
            if (hapus) {
                this.lepas();
                return;
            }
            try {
                const mimeType = FORMAT.find((f) => MediaRecorder.isTypeSupported(f));
                perekam = new MediaRecorder(aliran, { audioBitsPerSecond: bitrate, ...(mimeType ? { mimeType } : {}) });
            } catch {
                this.lepas();
                this.galat = 'Perekam tidak bisa dijalankan. Unggah berkas suara sebagai gantinya.';
                return;
            }
            potongan = [];
            perekam.ondataavailable = (e) => { if (e.data.size) potongan.push(e.data); };
            perekam.onstop = () => this.selesai();
            perekam.onerror = () => { this.galat = 'Rekaman terputus. Periksa hasilnya atau rekam ulang.'; this.berhenti(); };
            // Mikrofon dicabut atau diambil aplikasi lain: simpan yang sudah terekam.
            aliran.getAudioTracks()[0].onended = () => this.berhenti();
            perekam.start(1000);
            terkumpul = 0;
            sejak = performance.now();
            this.detik = 0;
            this.tahap = 'rekam';
            this.aturSibuk(true);
            this.pasangLevel();
            jam = setInterval(() => this.detak(), 200);
        },

        detak() {
            if (this.tahap !== 'rekam') {
                return;
            }
            this.detik = (terkumpul + performance.now() - sejak) / 1000;
            const sisa = Math.ceil(maksDetik - this.detik);
            this.ingat = sisa <= PERINGATAN_DETIK && sisa > 0 ? `Rekaman berhenti sendiri dalam ${sisa} detik.` : '';
            if (sisa <= 0) {
                this.berhenti();
                this.ingat = `Rekaman berhenti di batas ${this.waktu(maksDetik)} menit.`;
            }
        },

        jedaLanjut() {
            if (this.tahap === 'rekam') {
                perekam.pause();
                terkumpul += performance.now() - sejak;
                this.tahap = 'jeda';
                this.$refs.level.style.transform = 'scaleX(0)';
            } else {
                perekam.resume();
                sejak = performance.now();
                this.tahap = 'rekam';
            }
        },

        berhenti() {
            if (!perekam || perekam.state === 'inactive') {
                return;
            }
            if (this.tahap === 'rekam') {
                terkumpul += performance.now() - sejak;
            }
            this.detik = terkumpul / 1000;
            perekam.stop();
        },

        selesai() {
            const jenis = (perekam?.mimeType || 'audio/webm').split(';')[0];
            this.lepas();
            if (hapus) {
                return;
            }
            const isi = new Blob(potongan, { type: jenis });
            potongan = [];
            if (!isi.size || this.detik < 1) {
                this.aturSibuk(false);
                this.tahap = 'siap';
                this.galat = 'Rekaman terlalu pendek. Coba lagi.';
                return;
            }
            const akhiran = { 'audio/mp4': 'm4a', 'audio/ogg': 'ogg' }[jenis] ?? 'webm';
            this.kirim(new File([isi], `setoran.${akhiran}`, { type: jenis }), Math.round(this.detik));
        },

        async pilihBerkas(e) {
            const f = e.target.files[0];
            e.target.value = '';
            if (!f) {
                return;
            }
            this.galat = '';
            this.ingat = '';
            const d = await this.ukurDurasi(f);
            if (d !== null && d > maksDetikBerkas + 5) {
                this.galat = `Durasi berkas ${this.waktu(d)}, melebihi batas ${this.waktu(maksDetikBerkas)} menit.`;
                return;
            }
            this.kirim(f, d);
        },

        ukurDurasi(f) {
            return new Promise((beres) => {
                const a = new Audio();
                const u = URL.createObjectURL(f);
                const usai = (d) => { clearTimeout(batas); URL.revokeObjectURL(u); beres(d); };
                const batas = setTimeout(() => usai(null), 4000);
                a.onloadedmetadata = () => usai(Number.isFinite(a.duration) ? Math.max(1, Math.round(a.duration)) : null);
                a.onerror = () => usai(null);
                a.src = u;
            });
        },

        kirim(f, d) {
            if (f.size > maksByte) {
                this.aturSibuk(false);
                this.tahap = 'siap';
                this.galat = `Ukuran ${(f.size / 1048576).toFixed(1).replace('.', ',')} MB, melebihi batas ${Math.floor(maksByte / 1048576)} MB.`;
                return;
            }
            URL.revokeObjectURL(url);
            url = URL.createObjectURL(f);
            this.$refs.putar.src = url;
            this.tahap = 'hasil';
            this.terunggah = false;
            this.unggah = 0;
            this.aturSibuk(true);
            this.$wire.$set(durasi, d, false);
            this.$wire.$upload(berkas, f, () => {
                this.unggah = null;
                this.terunggah = true;
                this.aturSibuk(false);
            }, () => {
                this.unggah = null;
                this.aturSibuk(false);
                this.galat = 'Unggahan gagal. Periksa sinyal, lalu rekam ulang atau pilih berkas lagi.';
            }, (e) => { this.unggah = Math.round(e.detail.progress); });
        },

        ulang() {
            if (this.unggah !== null) {
                this.$wire.$cancelUpload(berkas);
            }
            this.$refs.putar.pause();
            this.$wire.$set(berkas, null, false);
            this.$wire.$set(durasi, null, false);
            this.unggah = null;
            this.terunggah = false;
            this.aturSibuk(false);
            this.ingat = '';
            this.galat = '';
            this.detik = 0;
            this.tahap = 'siap';
        },

        pasangLevel() {
            const Konteks = window.AudioContext || window.webkitAudioContext;
            if (!Konteks) {
                return;
            }
            konteks = new Konteks();
            const analis = konteks.createAnalyser();
            analis.fftSize = 512;
            konteks.createMediaStreamSource(aliran).connect(analis);
            const data = new Uint8Array(analis.fftSize);
            const gambar = () => {
                if (!konteks) {
                    return;
                }
                if (this.tahap === 'rekam') {
                    analis.getByteTimeDomainData(data);
                    const rms = Math.sqrt(data.reduce((n, v) => n + ((v - 128) / 128) ** 2, 0) / data.length);
                    this.$refs.level.style.transform = `scaleX(${Math.min(1, rms * 4)})`;
                }
                requestAnimationFrame(gambar);
            };
            gambar();
        },

        lepas() {
            clearInterval(jam);
            aliran?.getTracks().forEach((t) => { t.onended = null; t.stop(); });
            konteks?.close().catch(() => {});
            aliran = konteks = null;
        },

        /** Hitungan perekam yang sibuk; formulir setoran menahan tombol Simpan selama belum nol. */
        aturSibuk(nilai) {
            if (nilai !== this.sibuk) {
                this.sibuk = nilai;
                window.Alpine.store('nqRekam').sibuk += nilai ? 1 : -1;
            }
        },
    };
};
