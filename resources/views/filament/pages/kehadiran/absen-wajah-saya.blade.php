<x-filament-panels::page>

    @php
        $sudahMasuk = $hariIni?->jam_masuk !== null;
        $sudahPulang = $hariIni?->jam_pulang !== null;
        $statusLain = $hariIni !== null && ! in_array($hariIni->status->value, ['hadir', 'dinas_luar'], true);
    @endphp

    <div class="nq" x-data="nqAbsenWajah({ urlFaceApi: @js($urlFaceApi), urlModel: @js($urlModel), urlWajahJs: @js($urlWajahJs) })">
        <div class="nq-kartu">
            <div class="nq-kartu-atas">
                <div>
                    <div class="nq-redup">Hari ini</div>
                    <div class="nq-jam" style="font-size:1.4rem">
                        Masuk {{ $hariIni?->jam_masuk ? substr($hariIni->jam_masuk, 0, 5) : '—' }}
                        · Pulang {{ $hariIni?->jam_pulang ? substr($hariIni->jam_pulang, 0, 5) : '—' }}
                    </div>
                </div>
                @if ($hariIni)
                    <span class="nq-lencana {{ $statusLain ? 'nq-l-kuning' : 'nq-l-hijau' }}">{{ $hariIni->status->getLabel() }}</span>
                @endif
            </div>
        </div>

        @if (! $terdaftar)
            <x-nq.empty-state ikon="kamera" judul="Wajah Anda belum didaftarkan" style="margin-top:1rem">Minta admin mendaftarkan wajah Anda (sekali saja, di kantor).</x-nq.empty-state>
        @elseif (! $adaGeofence)
            <x-nq.empty-state ikon="lokasi" judul="Titik lokasi pondok belum diatur" style="margin-top:1rem">Hubungi admin (Pengaturan Pondok → Kehadiran).</x-nq.empty-state>
        @elseif ($statusLain)
            <x-nq.empty-state ikon="centang" style="margin-top:1rem">Hari ini Anda tercatat {{ $hariIni->status->getLabel() }}.</x-nq.empty-state>
        @else
            <button type="button" class="nq-tombol nq-tombol-utama nq-simpan" style="width:100%; margin-top:1rem" x-on:click="mulai()" x-bind:disabled="layar">
                📷 {{ $sudahMasuk ? ($sudahPulang ? 'Perbarui jam pulang' : 'Absen pulang') : 'Absen masuk' }}
            </button>
            <p class="nq-redup" style="margin-top:.5rem">Kamera membaca wajah di HP Anda; yang dikirim hanya kode angka wajah dan lokasi, bukan foto. Foto hanya diminta bila Anda di luar area pondok.</p>
        @endif

        <div class="nq-bagian">Riwayat</div>
        <div class="nq-daftar" style="gap:.5rem">
            @forelse ($riwayat as $r)
                <div class="nq-baris">
                    <div class="nq-baris-atas">
                        <div>
                            <div class="nq-nama">{{ $r->tujuan->getLabel() }} · {{ $r->waktu->translatedFormat('D, d M H.i') }}</div>
                            <div class="nq-redup" style="font-size:.75rem">
                                {{ $r->di_geofence === null ? 'Kiosk' : ($r->di_geofence ? 'Di area '.$r->nama_geofence : '±'.$r->jarak_m.' m dari '.$r->nama_geofence) }}
                                @if ($r->alasan_tolak) · Ditolak: {{ $r->alasan_tolak }} @endif
                            </div>
                        </div>
                        <span class="nq-lencana {{ match ($r->status_persetujuan->value) { 'menunggu' => 'nq-l-kuning', 'ditolak' => 'nq-l-merah', 'disetujui' => 'nq-l-hijau', default => 'nq-l-abu' } }}">{{ $r->status_persetujuan->getLabel() }}</span>
                    </div>
                </div>
            @empty
                <x-nq.empty-state ikon="kamera">Belum ada absen wajah. Riwayat muncul di sini setelah absen pertama.</x-nq.empty-state>
            @endforelse
        </div>

        {{-- Layar kamera --}}
        <div class="nq-pindai" x-show="layar" x-cloak x-on:keydown.escape.window="tutup()">
            <div class="nq-kamera">
                <video x-ref="video" playsinline muted></video>
                <div class="nq-oval" x-bind:class="{ 'nq-oval-ok': deskriptor }"></div>
            </div>
            <div class="nq-toast" x-text="pesan"></div>

            <template x-if="perluBukti">
                <div style="width:100%; max-width:28rem; display:flex; flex-direction:column; gap:.5rem">
                    <img x-bind:src="foto" alt="Foto bukti" style="width:100%; border-radius:.75rem" x-show="foto">
                    <textarea class="nq-input" style="background:#fff; color:#111" x-model="keterangan" maxlength="255" placeholder="Keterangan, mis. tugas mengantar santri ke rumah sakit"></textarea>
                    <button type="button" class="nq-tombol nq-tombol-utama" x-on:click="kirimBukti()" x-bind:disabled="sibuk">Kirim untuk persetujuan</button>
                </div>
            </template>

            <div style="display:flex; gap:.5rem">
                <button type="button" class="nq-tombol" style="background:#fff; color:#111" x-show="gagal" x-on:click="ulang()">Coba lagi</button>
                <button type="button" class="nq-tombol" style="background:#fff; color:#111" x-on:click="tutup()">Tutup</button>
            </div>
        </div>
    </div>

    @script
    <script>
        Alpine.data('nqAbsenWajah', ({ urlFaceApi, urlModel, urlWajahJs }) => ({
            layar: false, pesan: '', sibuk: false, gagal: false, perluBukti: false,
            aliran: null, deskriptor: null, lokasi: null, foto: null, keterangan: '', berjalan: false,

            async siapkan() {
                if (! window.NqWajah) {
                    await new Promise((ok, gagal) => { const s = document.createElement('script'); s.src = urlWajahJs; s.onload = ok; s.onerror = gagal; document.head.appendChild(s); });
                }
            },

            async mulai() {
                this.layar = true; this.gagal = false; this.perluBukti = false; this.deskriptor = null; this.foto = null; this.keterangan = '';
                try {
                    this.pesan = 'Menyiapkan kamera…';
                    await this.siapkan();
                    this.aliran = await NqWajah.kamera(this.$refs.video, 'user');
                    this.pesan = 'Memuat pengenal wajah & membaca lokasi…';
                    const [_, lokasi] = await Promise.all([NqWajah.muat(urlFaceApi, urlModel), NqWajah.lokasi()]);
                    this.lokasi = lokasi;
                    this.pesan = 'Arahkan wajah ke dalam oval…';
                    this.berjalan = true;
                    this.cari(0);
                } catch (e) {
                    this.pesan = e.message || 'Kamera atau lokasi tidak tersedia.';
                    this.gagal = true;
                }
            },

            async cari(ke) {
                if (! this.berjalan) { return; }
                if (ke > 40) { this.pesan = 'Wajah tidak terbaca. Pastikan cahaya cukup dan hanya satu wajah.'; this.gagal = true; this.berjalan = false; return; }
                const d = await NqWajah.deskriptor(this.$refs.video);
                if (! d) { setTimeout(() => this.cari(ke + 1), 250); return; }
                this.berjalan = false;
                this.deskriptor = d.deskriptor;
                this.foto = NqWajah.foto(this.$refs.video);
                await this.kirim(false);
            },

            async kirim(denganBukti) {
                this.sibuk = true;
                this.pesan = 'Mengirim…';
                try {
                    const l = this.lokasi;
                    const h = await $wire.kirim(this.deskriptor, l.lat, l.lng, l.akurasi, !! l.mocked, denganBukti ? this.foto : null, denganBukti ? this.keterangan : null);
                    this.pesan = (h.ok ? '✓ ' : '') + h.pesan;
                    if (h.ok) {
                        this.perluBukti = false;
                        navigator.vibrate?.(80);
                        setTimeout(() => { this.tutup(); $wire.$refresh(); }, 1800);
                    } else if (h.perluBukti) {
                        this.perluBukti = true;
                    } else {
                        this.gagal = true;
                    }
                } finally { this.sibuk = false; }
            },

            kirimBukti() {
                if (this.keterangan.trim() === '') { this.pesan = 'Tulis keterangan lebih dulu.'; return; }
                this.kirim(true);
            },

            ulang() { this.berhenti(); this.mulai(); },

            berhenti() { this.berjalan = false; NqWajah?.berhenti(this.aliran); this.aliran = null; },

            tutup() { this.berhenti(); this.layar = false; },

            destroy() { this.berhenti(); },
        }));
    </script>
    @endscript
</x-filament-panels::page>
