<x-filament-panels::page>
    <div class="nq-akd nq-uj">
        <div class="nq-uj-bento">
            <section class="nq-ringkas nq-uj-token" aria-label="Token ujian">
                <span class="nq-ringkas-label">Token ujian</span>
                @if (! $ujian->pakai_token)
                    <strong class="nq-ringkas-nilai">Tanpa token</strong>
                    <span class="nq-ringkas-ket">Peserta bisa langsung mulai saat sesinya dibuka.</span>
                @elseif ($token === null)
                    <strong class="nq-ringkas-nilai">Belum tersedia</strong>
                    <span class="nq-ringkas-ket">Muncul 30 menit sebelum sesi pertama sampai sesi terakhir berakhir.</span>
                @else
                    <strong class="nq-ringkas-nilai nq-kode" aria-live="polite">{{ $token['token'] }}</strong>
                    <span class="nq-ringkas-ket" wire:key="token-{{ $token['token'] }}-{{ $token['sisa'] }}" x-data="{ s: {{ $token['sisa'] }}, t: null }" x-init="t = setInterval(() => { s = Math.max(0, s - 1) }, 1000)" x-on:livewire:navigating.window="clearInterval(t)">
                        Berganti dalam <span class="nq-angka" x-text="Math.floor(s / 60) + ':' + String(s % 60).padStart(2, '0')">{{ intdiv($token['sisa'], 60) }}:{{ str_pad((string) ($token['sisa'] % 60), 2, '0', STR_PAD_LEFT) }}</span>. Token sebelumnya masih diterima satu putaran.
                    </span>
                @endif
            </section>
            <x-nq.ringkas-angka label="Sedang mengerjakan" :nilai="$r['mengerjakan'] + $r['dikunci']" :ket="$r['selesai'] + $r['dikick'].' selesai · '.$r['belum'].' belum mulai'">
                <x-nq.progres :nilai="$r['total'] > 0 ? round(($r['selesai'] + $r['dikick']) / $r['total'] * 100) : 0" label="Peserta selesai" />
            </x-nq.ringkas-angka>
            <x-nq.ringkas-angka label="Hadir" :nilai="$r['hadir'].'/'.$r['total']" :ket="$sesi ? 'Sesi '.$sesi['ke'].' · '.$sesi['mulai']->translatedFormat('d M H.i').'–'.$sesi['selesai']->format('H.i') : 'Semua sesi sudah berakhir'">
                <div class="nq-uj-lencana">
                    <x-nq.status :jenis="$r['melanggar'] > 0 ? 'warn' : 'ok'">{{ $r['melanggar'] }} dengan pelanggaran</x-nq.status>
                    @if ($r['luring'] > 0)<x-nq.status jenis="warn">{{ $r['luring'] }} luring</x-nq.status>@endif
                    @if ($r['dikunci'] > 0)<x-nq.status jenis="danger">{{ $r['dikunci'] }} terkunci</x-nq.status>@endif
                </div>
            </x-nq.ringkas-angka>
        </div>

        @if ($ujian->ujian_event_id)
            <div wire:ignore x-data="nqPindaiUjian(@js(asset('js/nuqth/jsQR.js')))">
                <button type="button" class="nq-tombol" x-on:click="mulai()">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M4 8V6a2 2 0 0 1 2-2h2M16 4h2a2 2 0 0 1 2 2v2M20 16v2a2 2 0 0 1-2 2h-2M8 20H6a2 2 0 0 1-2-2v-2M7 12h10"/></svg>
                    Pindai kartu peserta
                </button>
                <div class="nq-pindai" x-show="buka" x-cloak role="dialog" aria-modal="true" aria-label="Pindai kartu peserta" x-on:keydown.escape.window="henti()">
                    <div style="font-weight:700; font-size:1.1rem">Arahkan kamera ke QR kartu peserta</div>
                    <video x-ref="video" playsinline muted></video>
                    <canvas x-ref="kanvas" style="display:none"></canvas>
                    <input type="text" x-ref="usb" class="nq-input" aria-label="Isi QR dari alat pemindai" placeholder="atau pindai dengan alat pemindai USB" x-on:keydown.enter.prevent="terima($event.target.value); $event.target.value = ''">
                    <div class="nq-toast" role="status" x-text="pesan"></div>
                    <button type="button" class="nq-tombol nq-tombol-utama" x-on:click="henti()">Selesai memindai</button>
                </div>
            </div>
        @endif

        {{ $this->table }}
    </div>

    @script
    <script>
        Alpine.data('nqPindaiUjian', (urlJsqr) => ({
            buka: false, pesan: '', aliran: null, detektor: null, sibuk: false, terakhir: '',

            async mulai() {
                this.buka = true;
                this.pesan = '';
                this.$nextTick(() => this.$refs.usb.focus());
                try {
                    this.aliran = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' }, audio: false });
                    if (! this.buka) { return this.henti(); }
                    this.$refs.video.srcObject = this.aliran;
                    await this.$refs.video.play();
                    if ('BarcodeDetector' in window) {
                        this.detektor = new BarcodeDetector({ formats: ['qr_code'] });
                    } else if (! window.jsQR) {
                        await new Promise((ok, gagal) => { const s = document.createElement('script'); s.src = urlJsqr; s.onload = ok; s.onerror = gagal; document.head.appendChild(s); });
                    }
                    this.putar();
                } catch (e) {
                    this.pesan = 'Kamera tidak tersedia. Gunakan pemindai USB atau tandai manual dari tabel.';
                }
            },
            async putar() {
                if (! this.buka) { return; }
                const v = this.$refs.video;
                if (v.readyState >= 2 && ! this.sibuk) {
                    const isi = this.detektor ? (await this.detektor.detect(v).catch(() => []))[0]?.rawValue : this.bacaKanvas(v);
                    if (isi) { await this.terima(isi); }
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
            async terima(kode) {
                kode = (kode || '').trim();
                if (kode === '' || kode === this.terakhir) { return; }
                this.terakhir = kode;
                setTimeout(() => { if (this.terakhir === kode) { this.terakhir = ''; } }, 2500);
                this.sibuk = true;
                try {
                    const h = await $wire.pindaiKartu(kode);
                    this.pesan = (h.ok ? '✓ ' : '✗ ') + h.pesan;
                    navigator.vibrate?.(h.ok ? 60 : [80, 60, 80]);
                } finally { this.sibuk = false; }
            },
            henti() {
                this.buka = false;
                this.aliran?.getTracks().forEach((t) => t.stop());
                this.aliran = null;
            },
            destroy() { this.henti(); },
        }));
    </script>
    @endscript
</x-filament-panels::page>
