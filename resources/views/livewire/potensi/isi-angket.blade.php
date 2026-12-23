<main class="tgs-halaman pot-angket">
    @if ($butir === null)
        <header class="tgs-kepala">
            <div><h1>{{ $instrumen->nama }}</h1><p>{{ $sesi->nama }} · {{ $santri->nama }}</p></div>
            <a href="{{ $kembali }}" class="cbt-tombol">Kembali</a>
        </header>
        @if ($kabar)<p class="tgs-kabar" role="status"><x-nq.status :jenis="$kabar['jenis']">{{ $kabar['teks'] }}</x-nq.status></p>@endif
        <section class="cbt-kartu pot-pembuka">
            <h2>Sebelum mulai</h2>
            <p>{!! nl2br(e($instrumen->petunjuk)) !!}</p>
            <p class="tgs-redup"><span class="nq-angka">{{ $jumlah }}</span> {{ $instrumen->batas_waktu_menit ? 'soal, waktu '.$instrumen->batas_waktu_menit.' menit. Jawaban tersimpan otomatis.' : 'pernyataan. Jawaban tersimpan otomatis, jadi boleh dilanjutkan nanti selama sesi masih dibuka.' }}</p>
            <p class="tgs-redup">{{ $instrumen->disclaimer }}</p>
            <button type="button" class="cbt-tombol cbt-tombol-utama tgs-penuh" wire:click="mulai" wire:loading.attr="disabled">Mulai mengisi</button>
        </section>
    @else
        <div wire:ignore x-data="{
            butir: @js($butir), skala: @js($skala), sisa: @js($sisa), jawab: Object.assign({}, @js($jawaban)), hal: 0, per: 10, status: 'tersimpan', pesan: '', jadwal: null, kirim: false, konfirmasi: false, versi: 0,
            get jumlah() { return this.butir.length },
            get terjawab() { return this.butir.filter(b => this.jawab[b.id] !== undefined).length },
            get persen() { return Math.floor(this.terjawab * 100 / this.jumlah) },
            get jumlahHal() { return Math.ceil(this.jumlah / this.per) },
            get tampil() { return this.butir.slice(this.hal * this.per, (this.hal + 1) * this.per) },
            get jam() { return `${Math.floor(this.sisa / 60)}:${String(this.sisa % 60).padStart(2, '0')}` },
            init() { if (this.sisa !== null) { const batas = Date.now() + this.sisa * 1000; const detak = setInterval(() => { this.sisa = Math.max(0, Math.ceil((batas - Date.now()) / 1000)); if (this.sisa === 0) { clearInterval(detak); this.selesai() } }, 1000) } const i = this.butir.findIndex(b => this.jawab[b.id] === undefined); this.hal = i < 0 ? this.jumlahHal - 1 : Math.floor(i / this.per) },
            pilih(id, v) { this.jawab[id] = v; this.status = 'menunggu'; this.versi++; clearTimeout(this.jadwal); this.jadwal = setTimeout(() => this.simpan(), 700) },
            async simpan() {
                clearTimeout(this.jadwal); if (this.kirim) return; const v = this.versi; this.status = 'menyimpan';
                try { const r = await $wire.simpan({ ...this.jawab }); this.pesan = r.pesan ?? ''; this.status = r.ok ? (v === this.versi ? 'tersimpan' : 'menunggu') : 'gagal' }
                catch (e) { this.status = 'gagal'; this.pesan = 'Koneksi terputus. Jawaban dicoba simpan lagi.'; this.jadwal = setTimeout(() => this.simpan(), 5000) }
            },
            ke(h) { if (this.status !== 'tersimpan') this.simpan(); this.hal = h; window.scrollTo({ top: 0 }) },
            kosongPertama() { const i = this.butir.findIndex(b => this.jawab[b.id] === undefined); if (i >= 0) { this.konfirmasi = false; this.ke(Math.floor(i / this.per)) } },
            async selesai() { this.kirim = true; clearTimeout(this.jadwal); try { await $wire.selesai({ ...this.jawab }, this.terjawab < this.jumlah) } finally { this.kirim = false } },
        }" x-on:beforeunload.window="if (status === 'menunggu' || status === 'gagal') $event.preventDefault()">
            <header class="tgs-lekat">
                <div class="tgs-tugas-kepala">
                    <h1 class="pot-judul">{{ $santri->nama }}</h1>
                    <span class="tgs-redup" role="status" aria-live="polite" x-text="{ tersimpan: '✓ Tersimpan', menunggu: '… Belum tersimpan', menyimpan: '… Menyimpan', gagal: '! ' + (pesan || 'Gagal menyimpan') }[status]"></span>
                </div>
                <div class="pot-progres">
                    <div class="pot-bilah" role="progressbar" aria-label="Progres pengisian" aria-valuemin="0" aria-valuemax="100" :aria-valuenow="persen"><span :style="`width: ${persen}%`"></span></div>
                    <span class="nq-angka tgs-redup" x-text="`${terjawab}/${jumlah} · ${persen}%`"></span>
                </div>
                @if ($sisa !== null)<p class="tgs-redup nq-angka" role="timer">Sisa waktu <strong x-text="jam"></strong></p>@endif
            </header>
            <ol class="pot-daftar" :start="hal * per + 1">
                <template x-for="(b, i) in tampil" :key="b.id">
                    <li class="cbt-kartu pot-butir" role="group" :aria-labelledby="`t-${b.id}`">
                        <p :id="`t-${b.id}`"><span class="nq-angka tgs-redup" x-text="`${hal * per + i + 1}.`"></span> <span x-text="b.teks"></span></p>
                        <div @class(['pot-pilih', 'pot-pilih-empat' => str_starts_with($instrumen->skala, 'LIKERT'), 'pot-pilih-satu' => $instrumen->skala === 'PILIHAN_GANDA'])>
                            <template x-for="o in (b.opsi ?? skala)" :key="o.v">
                                <button type="button" :class="{ 'is-aktif': jawab[b.id] === o.v }" :aria-pressed="jawab[b.id] === o.v" x-on:click="pilih(b.id, o.v)"><span aria-hidden="true" x-show="jawab[b.id] === o.v">✓</span> <span x-text="o.t"></span></button>
                            </template>
                        </div>
                    </li>
                </template>
            </ol>
            <nav class="pot-kaki" aria-label="Halaman angket">
                <button type="button" class="cbt-tombol" x-on:click="ke(hal - 1)" :disabled="hal === 0">Sebelumnya</button>
                <span class="nq-angka tgs-redup" x-text="`${hal + 1}/${jumlahHal}`"></span>
                <button type="button" class="cbt-tombol cbt-tombol-utama" x-show="hal < jumlahHal - 1" x-on:click="ke(hal + 1)">Lanjut</button>
                <button type="button" class="cbt-tombol cbt-tombol-utama" x-show="hal === jumlahHal - 1" x-on:click="konfirmasi = true">Kirim</button>
            </nav>
            <div class="pot-lapis" x-show="konfirmasi" x-cloak x-transition.opacity x-on:keydown.escape.window="konfirmasi = false">
                <div class="cbt-kartu pot-dialog" role="dialog" aria-modal="true" aria-labelledby="judul-kirim" x-trap.noscroll="konfirmasi">
                    <h2 id="judul-kirim">Kirim jawaban?</h2>
                    <p x-show="terjawab === jumlah">Semua pernyataan sudah dijawab. Setelah dikirim, jawaban tidak bisa diubah.</p>
                    <p x-show="terjawab < jumlah"><x-nq.status jenis="warn"><span x-text="`${jumlah - terjawab} belum dijawab`"></span></x-nq.status> Hasil akan diberi catatan tidak lengkap.</p>
                    <div class="tgs-aksi">
                        <button type="button" class="cbt-tombol cbt-tombol-utama tgs-penuh" x-show="terjawab < jumlah" x-on:click="kosongPertama()">Lengkapi dulu</button>
                        <button type="button" class="cbt-tombol tgs-penuh" :class="terjawab === jumlah && 'cbt-tombol-utama'" x-on:click="selesai()" :disabled="kirim || terjawab === 0" x-text="kirim ? 'Mengirim…' : (terjawab === jumlah ? 'Kirim sekarang' : 'Tetap kirim')"></button>
                        <button type="button" class="tgs-taut" x-on:click="konfirmasi = false">Batal</button>
                    </div>
                </div>
            </div>
        </div>
        @if ($kabar && $kabar['jenis'] !== 'ok')<p class="tgs-kabar" role="alert"><x-nq.status :jenis="$kabar['jenis']">{{ $kabar['teks'] }}</x-nq.status></p>@endif
    @endif
</main>
