<x-filament-panels::page>
    @include('filament.pages.kehadiran._gaya')
    @include('filament.pages.kehadiran._gaya-kamera')

    <div class="nq" x-data="nqDaftarWajah({ urlFaceApi: @js($urlFaceApi), urlModel: @js($urlModel), urlWajahJs: @js($urlWajahJs), santri: @js($santri) })">
        <div class="nq-kartu">
            <div class="nq-kartu-atas">
                <div>
                    <div class="nq-redup">{{ $santri ? istilah('santri') : 'Pegawai' }}</div>
                    <div class="nq-judul">{{ $nama }}</div>
                </div>
                <span class="nq-lencana {{ $jumlahLama > 0 ? 'nq-l-hijau' : 'nq-l-abu' }}">{{ $jumlahLama > 0 ? 'Sudah terdaftar' : 'Belum terdaftar' }}</span>
            </div>
            <p class="nq-redup" style="margin-top:.5rem">Ambil 3 foto wajah (lurus, sedikit kiri, sedikit kanan). Foto tidak disimpan — hanya kode angka wajah yang dikirim dan disimpan terenkripsi.@if ($jumlahLama > 0) Data wajah lama akan diganti.@endif</p>
        </div>

        @if (! $bolehWajah)
            <div class="nq-kosong" style="margin-top:1rem">Belum ada persetujuan {{ mb_strtolower(istilah('wali')) }} untuk data wajah. Catat persetujuan lebih dulu di <a href="{{ \App\Filament\Pages\PersetujuanDataWali::getUrl() }}" style="text-decoration:underline">Persetujuan Data {{ istilah('wali') }}</a>.</div>
        @else
            <div style="margin-top:1rem; display:flex; flex-direction:column; align-items:center; gap:.75rem">
                <div class="nq-kamera" x-show="aktif" x-cloak>
                    <video x-ref="video" playsinline muted></video>
                    <div class="nq-oval" x-bind:class="{ 'nq-oval-ok': sampel.length > 0 }"></div>
                </div>
                <div class="nq-redup" x-text="pesan"></div>
                <div style="display:flex; gap:.5rem">
                    <template x-for="i in 3"><span class="nq-lencana" x-bind:class="sampel.length >= i ? 'nq-l-hijau' : 'nq-l-abu'" x-text="'Sampel ' + i"></span></template>
                </div>

                @unless ($santri)
                    <label style="display:flex; gap:.5rem; align-items:flex-start; font-size:.85rem">
                        <input type="checkbox" x-model="persetujuanDiri" style="margin-top:.2rem">
                        <span>Pegawai yang bersangkutan sudah setuju data wajahnya dipakai untuk absensi.</span>
                    </label>
                @endunless

                <div style="display:flex; gap:.5rem; flex-wrap:wrap; justify-content:center">
                    <button type="button" class="nq-tombol" x-show="! aktif" x-on:click="mulai()">📷 Nyalakan kamera</button>
                    <button type="button" class="nq-tombol nq-tombol-utama" x-show="aktif && sampel.length < 3" x-on:click="ambil()" x-bind:disabled="sibuk">Ambil sampel</button>
                    <button type="button" class="nq-tombol" x-show="sampel.length > 0" x-on:click="sampel = []; pesan = 'Sampel dihapus.'">Ulangi</button>
                    <button type="button" class="nq-tombol nq-tombol-utama" x-show="sampel.length > 0" x-on:click="simpan()" x-bind:disabled="sibuk">Simpan wajah</button>
                </div>
            </div>
        @endif

        <div style="margin-top:1.5rem"><a href="{{ $kembali }}" class="nq-redup" style="text-decoration:underline">← Kembali</a></div>
    </div>

    @script
    <script>
        Alpine.data('nqDaftarWajah', ({ urlFaceApi, urlModel, urlWajahJs, santri }) => ({
            aktif: false, sibuk: false, pesan: '', sampel: [], aliran: null, persetujuanDiri: false,

            async mulai() {
                try {
                    this.pesan = 'Menyiapkan kamera…';
                    if (! window.NqWajah) {
                        await new Promise((ok, gagal) => { const s = document.createElement('script'); s.src = urlWajahJs; s.onload = ok; s.onerror = gagal; document.head.appendChild(s); });
                    }
                    this.aktif = true;
                    this.aliran = await NqWajah.kamera(this.$refs.video, 'user');
                    this.pesan = 'Memuat pengenal wajah…';
                    await NqWajah.muat(urlFaceApi, urlModel);
                    this.pesan = 'Siap. Hadapkan wajah lurus ke kamera lalu tekan "Ambil sampel".';
                } catch (e) {
                    this.aktif = false;
                    this.pesan = e.message || 'Kamera tidak tersedia.';
                }
            },

            async ambil() {
                this.sibuk = true;
                try {
                    for (let i = 0; i < 12; i++) {
                        const d = await NqWajah.deskriptor(this.$refs.video);
                        if (d) {
                            this.sampel.push(d.deskriptor);
                            this.pesan = ['', 'Bagus. Sekarang tolehkan sedikit ke kiri.', 'Bagus. Sekarang tolehkan sedikit ke kanan.', 'Tiga sampel siap. Tekan "Simpan wajah".'][this.sampel.length];
                            return;
                        }
                        await new Promise(r => setTimeout(r, 250));
                    }
                    this.pesan = 'Wajah tidak terbaca. Pastikan cahaya cukup dan hanya satu wajah di kamera.';
                } finally { this.sibuk = false; }
            },

            async simpan() {
                this.sibuk = true;
                try {
                    const h = await $wire.simpan(this.sampel, this.persetujuanDiri);
                    this.pesan = h.pesan + ((h.peringatan || []).length ? ' ' + h.peringatan.join(' ') : '');
                    if (h.ok) { this.sampel = []; NqWajah.berhenti(this.aliran); this.aktif = false; $wire.$refresh(); }
                } finally { this.sibuk = false; }
            },

            destroy() { window.NqWajah?.berhenti(this.aliran); },
        }));
    </script>
    @endscript
</x-filament-panels::page>
