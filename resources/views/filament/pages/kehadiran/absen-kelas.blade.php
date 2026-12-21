<x-filament-panels::page>

    @php
        $warna = ['hadir' => 'H', 'sakit' => 'S', 'izin' => 'I', 'alpa' => 'A', 'dispensasi' => 'D'];
    @endphp

    <div class="nq"
        x-data="nqAbsen({ status: @js($status), keterangan: @js($keterangan), urlJsqr: @js(asset('js/nuqth/jsQR.js')) })"
        wire:key="absen-{{ $this->jadwal ?? 'k'.$this->kelas }}-{{ $this->tanggal }}">

        @if ($konteks)
            <x-nq.konteks-rombel :konteks="$konteks" style="margin-bottom:.75rem" />
        @endif

        <div class="nq-alat">
            <a href="{{ $urlKembali }}" class="nq-tombol" wire:navigate>← Kembali</a>
            <button type="button" class="nq-tombol" x-on:click="mulaiPindai()">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M4 8V6a2 2 0 0 1 2-2h2M16 4h2a2 2 0 0 1 2 2v2M20 16v2a2 2 0 0 1-2 2h-2M8 20H6a2 2 0 0 1-2-2v-2M7 12h10"/></svg>
                Pindai kartu
            </button>
            @if ($bolehPilihTanggal)
                <input type="date" class="nq-input nq-angka" style="width:auto" aria-label="Tanggal absen"
                    value="{{ $this->tanggal }}" max="{{ now()->toDateString() }}"
                    x-on:change="window.location = @js(request()->url()) + '?' + new URLSearchParams({ {{ $this->jadwal !== null ? 'jadwal' : 'kelas' }}: @js($this->jadwal ?? $this->kelas), tanggal: $event.target.value })">
            @endif
        </div>

        {{-- Aksi utama alur < 30 detik (SPEC §15A.5 B): satu ketukan, lalu ubah yang tidak hadir saja. --}}
        <button type="button" class="nq-tombol nq-tombol-utama nq-semua-hadir" style="margin-bottom:.75rem" x-on:click="semua('hadir')"
            @disabled($tidakEfektif || $santri->isEmpty())>
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 12.5l4.5 4.5L20 6"/></svg>
            Tandai Semua Hadir
        </button>

        @if ($tidakEfektif)
            <div class="nq-kartu nq-kartu-peringatan" style="margin-bottom:.75rem" role="status">
                <x-nq.status jenis="warn">Hari tidak efektif</x-nq.status>
                <div style="margin-top:.35rem">{{ $tidakEfektif }} Absen tidak dapat disimpan dan tidak dihitung alpa.</div>
            </div>
        @endif

        @if ($this->koreksi)
            <div class="nq-kartu" style="margin-bottom:.75rem">
                <label class="nq-label" for="alasan-koreksi">Alasan koreksi (wajib, tercatat di audit)</label>
                <input id="alasan-koreksi" type="text" class="nq-input" wire:model="alasan" maxlength="255" placeholder="mis. susulan dari buku kelas">
            </div>
        @elseif ($sudahTersimpan)
            <div class="nq-redup" style="margin-bottom:.5rem">Sudah pernah disimpan hari ini — perubahan akan memperbarui data.</div>
        @endif

        {{-- Pindai QR: kamera (BarcodeDetector, cadangan jsQR) + pemindai USB (keyboard). --}}
        <div class="nq-pindai" x-show="pindai" x-cloak x-on:keydown.escape.window="hentikanPindai()">
            <div style="font-weight:700; font-size:1.1rem">Arahkan kamera ke QR kartu {{ mb_strtolower(istilah('santri')) }}</div>
            <video x-ref="video" playsinline muted></video>
            <canvas x-ref="kanvas" style="display:none"></canvas>
            <input type="text" x-ref="usb" class="nq-input"
                placeholder="atau pindai dengan alat pemindai USB" x-on:keydown.enter.prevent="terima($event.target.value); $event.target.value = ''">
            <div class="nq-toast" x-text="pesanPindai"></div>
            <div class="nq-angka" x-text="'Terpindai: ' + jumlahQr + ' · Belum: ' + hitung().alpa"></div>
            <button type="button" class="nq-tombol nq-tombol-utama" x-on:click="hentikanPindai()">Selesai memindai</button>
        </div>

        <div class="nq-daftar" style="gap:.5rem">
            @forelse ($santri as $s)
                <div class="nq-baris" wire:key="s-{{ $s->id }}" x-bind:data-status="status[{{ $s->id }}]">
                    <div class="nq-baris-hp">
                        <div class="nq-baris-atas" x-on:click="buka[{{ $s->id }}] = ! buka[{{ $s->id }}]" style="cursor:pointer">
                            <div>
                                <div class="nq-nama">{{ $s->nama }}</div>
                                <div class="nq-redup" style="font-size:.75rem">
                                    {{ $s->nis }}
                                    @isset($labelIzin[$s->id])
                                        · <x-nq.status jenis="warn">{{ $labelIzin[$s->id] }}</x-nq.status>
                                    @endisset
                                    <span x-show="metode[{{ $s->id }}] === 'qr'" x-cloak class="nq-lencana nq-l-hijau">QR</span>
                                    <span x-show="keterangan[{{ $s->id }}]" x-cloak>· ✎</span>
                                </div>
                            </div>
                        </div>
                        <div class="nq-pilih" role="radiogroup" aria-label="Status {{ $s->nama }}">
                            @foreach ($pilihanStatus as $p)
                                <button type="button" role="radio" title="{{ $p->getLabel() }}"
                                    x-bind:aria-checked="status[{{ $s->id }}] === '{{ $p->value }}'"
                                    x-bind:class="status[{{ $s->id }}] === '{{ $p->value }}' && 'aktif-{{ $p->value }}'"
                                    x-on:click="pilih({{ $s->id }}, '{{ $p->value }}')">{{ $p->singkatan() }}</button>
                            @endforeach
                        </div>
                    </div>
                    <div class="nq-rinci" x-show="buka[{{ $s->id }}]" x-cloak>
                        <input type="text" class="nq-input" maxlength="255" placeholder="Keterangan (opsional)" x-model="keterangan[{{ $s->id }}]" aria-label="Keterangan {{ $s->nama }}">
                    </div>
                </div>
            @empty
                <x-nq.empty-state ikon="orang" judul="Belum ada {{ mb_strtolower(istilah('santri')) }} aktif di kelas ini">
                    Tempatkan {{ mb_strtolower(istilah('santri')) }} ke kelas lewat menu Kelas agar bisa diabsen.
                </x-nq.empty-state>
            @endforelse
        </div>

        @if ($bolehJurnal)
            <div class="nq-bagian">Jurnal mengajar</div>
            <div class="nq-kartu">
                @if ($jurnalTerkunci)
                    <div class="nq-redup" style="margin-bottom:.5rem">Jurnal sudah diverifikasi dan tidak dapat diubah.</div>
                @endif
                <label class="nq-label" for="materi">Materi yang diajarkan</label>
                <input id="materi" type="text" class="nq-input" wire:model="materi" maxlength="500" placeholder="mis. Bab 3 — Thaharah" @disabled($jurnalTerkunci)>
                <label class="nq-label" for="catatan" style="margin-top:.6rem">Catatan kelas (opsional)</label>
                <textarea id="catatan" class="nq-input" wire:model="catatan" maxlength="2000" @disabled($jurnalTerkunci)></textarea>
                @if (! $this->koreksi)
                    <a class="nq-tombol" style="margin-top:.75rem" href="{{ \App\Filament\Pages\IsiJurnal::getUrl(['jadwal' => $this->jadwal]) }}" wire:navigate>Jurnal lengkap: foto, butir silabus, ketercapaian</a>
                @endif
            </div>
        @endif

        <div class="nq-bawah">
            <div class="nq-bawah-isi">
                <div class="nq-hitung">
                    @foreach ($warna as $nilai => $huruf)
                        <span data-s="{{ $nilai }}" x-text="'{{ $huruf }} ' + hitung().{{ $nilai }}"></span>
                    @endforeach
                </div>
                {{-- Luring: tombol menunggu sinyal; isian tetap di state Alpine (antrean kirim-ulang = Fase 10). --}}
                <button type="button" class="nq-tombol nq-tombol-utama nq-simpan"
                    x-on:click="$wire.simpan(status, keterangan, metode)" wire:loading.attr="disabled" wire:target="simpan"
                    @disabled($tidakEfektif || $santri->isEmpty())
                    x-bind:disabled="{{ $tidakEfektif || $santri->isEmpty() ? 'true' : 'false' }} || $store.nqJaringan?.luring">
                    <span wire:loading.remove wire:target="simpan" x-text="$store.nqJaringan?.luring ? 'Menunggu sinyal…' : 'Simpan'">Simpan</span>
                    <span wire:loading wire:target="simpan">Menyimpan…</span>
                </button>
            </div>
        </div>
    </div>

    @script
    <script>
        Alpine.data('nqAbsen', ({ status, keterangan, urlJsqr }) => ({
            status, keterangan, urlJsqr,
            metode: {}, buka: {}, pindai: false, pesanPindai: '', jumlahQr: 0, aliran: null, detektor: null, sibuk: false, terakhir: '',

            pilih(id, nilai) { this.status[id] = nilai; if (nilai !== 'hadir') { this.metode[id] = 'manual'; } },
            semua(nilai) { Object.keys(this.status).forEach((id) => { this.status[id] = nilai; }); },
            hitung() {
                const h = { hadir: 0, sakit: 0, izin: 0, alpa: 0, dispensasi: 0 };
                Object.values(this.status).forEach((s) => { h[s] = (h[s] ?? 0) + 1; });
                return h;
            },

            async mulaiPindai() {
                // Mode pindai: yang belum terpindai dianggap alpa (izin/sakit dari surat izin tetap).
                Object.keys(this.status).forEach((id) => { if (this.status[id] === 'hadir' && this.metode[id] !== 'qr') { this.status[id] = 'alpa'; } });
                this.pindai = true;
                this.pesanPindai = '';
                this.$nextTick(() => this.$refs.usb.focus());

                try {
                    this.aliran = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' }, audio: false });
                    this.$refs.video.srcObject = this.aliran;
                    await this.$refs.video.play();
                    if ('BarcodeDetector' in window) {
                        this.detektor = new BarcodeDetector({ formats: ['qr_code'] });
                    } else if (! window.jsQR) {
                        await new Promise((ok, gagal) => { const s = document.createElement('script'); s.src = this.urlJsqr; s.onload = ok; s.onerror = gagal; document.head.appendChild(s); });
                    }
                    this.putar();
                } catch (e) {
                    this.pesanPindai = 'Kamera tidak tersedia — gunakan pemindai USB atau isi manual.';
                }
            },

            putar() {
                if (! this.pindai) { return; }
                const video = this.$refs.video;
                const lanjut = () => setTimeout(() => this.putar(), 200);
                if (video.readyState < 2 || this.sibuk) { return lanjut(); }

                if (this.detektor) {
                    this.detektor.detect(video).then((hasil) => { if (hasil[0]) { this.terima(hasil[0].rawValue); } }).finally(lanjut);
                    return;
                }

                const k = this.$refs.kanvas;
                k.width = video.videoWidth; k.height = video.videoHeight;
                const ctx = k.getContext('2d', { willReadFrequently: true });
                ctx.drawImage(video, 0, 0, k.width, k.height);
                const kode = window.jsQR ? window.jsQR(ctx.getImageData(0, 0, k.width, k.height).data, k.width, k.height, { inversionAttempts: 'dontInvert' }) : null;
                if (kode) { this.terima(kode.data); }
                lanjut();
            },

            async terima(kode) {
                kode = (kode || '').trim();
                if (kode === '' || kode === this.terakhir) { return; }
                this.terakhir = kode;
                setTimeout(() => { if (this.terakhir === kode) { this.terakhir = ''; } }, 2500);
                this.sibuk = true;
                try {
                    const s = await $wire.cariKartu(kode);
                    if (! s) { this.pesanPindai = '✗ Kartu bukan anggota kelas ini'; navigator.vibrate?.([80, 60, 80]); return; }
                    if (this.metode[s.id] === 'qr' && this.status[s.id] === 'hadir') { this.pesanPindai = '• ' + s.nama + ' sudah terpindai'; return; }
                    this.status[s.id] = 'hadir'; this.metode[s.id] = 'qr'; this.jumlahQr++;
                    this.pesanPindai = '✓ ' + s.nama;
                    navigator.vibrate?.(60);
                } finally { this.sibuk = false; }
            },

            hentikanPindai() {
                this.pindai = false;
                this.aliran?.getTracks().forEach((t) => t.stop());
                this.aliran = null;
            },

            destroy() { this.hentikanPindai(); },
        }));
    </script>
    @endscript
</x-filament-panels::page>
