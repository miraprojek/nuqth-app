{{-- Isi Jurnal (Tahap 12B, D-142). Pratinjau stempel hanya bayangan; stempel sebenarnya dibuat server saat disimpan. --}}
<x-filament-panels::page>
    <div class="nq nq-jurnal" x-data="nqJurnal({ urlLokasiJs: @js(asset('js/nuqth/wajah.js')) })" x-on:nq-jurnal-tersimpan.window="foto = null; pesan = ''">
        <div class="nq-alat">
            <a href="{{ $urlKembali }}" class="nq-tombol" wire:navigate>← Kembali</a>
            @if ($urlAbsen)
                <a href="{{ $urlAbsen }}" class="nq-tombol nq-angka" wire:navigate>Absen peserta {{ $tercatat }}/{{ count($konteks['peserta']) }}</a>
            @endif
        </div>

        <x-nq.konteks-rombel :konteks="$konteks" />

        @if ($tidakEfektif)
            <div class="nq-kartu nq-kartu-peringatan" role="status">
                <x-nq.status jenis="warn">Hari tidak efektif</x-nq.status>
                <div style="margin-top:.35rem">{{ $tidakEfektif }} Jurnal tidak dapat disimpan.</div>
            </div>
        @elseif ($terkunci)
            <div class="nq-kartu" role="status"><x-nq.status jenis="info">Jurnal sudah diverifikasi dan tidak dapat diubah</x-nq.status></div>
        @endif

        <section class="nq-kartu" aria-labelledby="jurnal-foto">
            <h2 id="jurnal-foto" class="nq-judul">Foto kelas</h2>
            <div class="nq-jurnal-foto">
                <template x-if="foto"><img x-bind:src="foto" alt="Pratinjau foto kelas"></template>
                @if ($urlFoto)
                    <img x-show="! foto" src="{{ $urlFoto }}" alt="Foto kelas yang sudah distempel" loading="lazy">
                @else
                    <div class="nq-jurnal-kosong" x-show="! foto">Belum ada foto</div>
                @endif
                <div class="nq-jurnal-stempel" x-show="foto" x-cloak>
                    <span class="nq-angka" x-text="jam"></span>
                    <span class="nq-angka" x-text="teksGps()"></span>
                    <span>{{ $guru }}</span>
                    <span data-nq-stempel-rombel>{{ $rombel }}</span>
                </div>
            </div>
            <p class="nq-redup" x-show="foto" x-cloak>Pratinjau. Jam pada foto akhir memakai jam server saat disimpan.</p>
            @unless ($terkunci || $tidakEfektif)
                <input type="file" accept="image/*" capture="environment" class="sr-only" x-ref="berkas" tabindex="-1" aria-hidden="true" x-on:change="ambil($event.target)">
                <button type="button" class="nq-tombol" style="margin-top:.75rem" x-on:click="$refs.berkas.click()" x-bind:disabled="sibuk">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 8h3l2-3h6l2 3h3v11H4z"/><circle cx="12" cy="13" r="3.5"/></svg>
                    {{ $urlFoto ? 'Ganti foto kelas' : 'Ambil foto kelas' }}
                </button>
            @endunless
            <p class="nq-redup" role="status" aria-live="polite" x-text="pesan" x-show="pesan" x-cloak style="margin-top:.5rem"></p>
        </section>

        <section class="nq-kartu" aria-labelledby="jurnal-materi">
            <h2 id="jurnal-materi" class="nq-judul">Materi yang diajarkan</h2>
            <fieldset @disabled($terkunci) class="nq-jurnal-isian">
                @if ($daftarRencana->isNotEmpty())
                    <div>
                        <label class="nq-label" for="jurnal-rencana">Rencana ajar (RPP / I'dad) yang dipakai</label>
                        <select id="jurnal-rencana" class="nq-input" wire:model.live="rencana">
                            <option value="">Tanpa rencana ajar</option>
                            @foreach ($daftarRencana as $r)<option value="{{ $r->id }}">{{ $r->judul }}</option>@endforeach
                        </select>
                    </div>
                @endif

                @if ($daftarButir->isNotEmpty())
                    <div role="group" aria-labelledby="jurnal-butir">
                        <span class="nq-label" id="jurnal-butir">Butir silabus</span>
                        <div class="nq-jurnal-butir">
                            @foreach ($daftarButir as $b)
                                <label wire:key="butir-{{ $b->id }}">
                                    <input type="checkbox" value="{{ $b->id }}" wire:model="butir">
                                    <x-nq.materi :teks="$b->materi" />
                                </label>
                            @endforeach
                        </div>
                    </div>
                    <div role="radiogroup" aria-labelledby="jurnal-capai">
                        <span class="nq-label" id="jurnal-capai">Ketercapaian</span>
                        <div class="nq-jurnal-capai">
                            @foreach ($pilihanKetercapaian as $k)
                                <label><input type="radio" name="ketercapaian" value="{{ $k->value }}" wire:model="ketercapaian"><x-nq.status :jenis="$k->status()">{{ $k->getLabel() }}</x-nq.status></label>
                            @endforeach
                        </div>
                    </div>
                @else
                    <x-nq.status jenis="info" class="nq-l-lebar">Silabus {{ $mapel->nama }} untuk kelas ini belum diisi. Tulis materinya di bawah.</x-nq.status>
                @endif

                <div>
                    <label class="nq-label" for="jurnal-ringkas">Ringkasan materi {{ $daftarButir->isNotEmpty() ? '(kosongkan untuk memakai butir silabus)' : '' }}</label>
                    <input id="jurnal-ringkas" type="text" class="nq-input" dir="auto" wire:model="materi" maxlength="500">
                </div>
                <div>
                    <label class="nq-label" for="jurnal-catatan">Catatan kelas (opsional)</label>
                    <textarea id="jurnal-catatan" class="nq-input" dir="auto" wire:model="catatan" maxlength="2000" rows="3"></textarea>
                </div>
            </fieldset>
        </section>

        @unless ($terkunci || $tidakEfektif)
            <button type="button" class="nq-tombol nq-tombol-utama nq-simpan" wire:loading.attr="disabled" wire:target="simpan" x-bind:disabled="sibuk"
                x-on:click="$wire.simpan(foto, gps?.lat ?? null, gps?.lng ?? null, gps?.akurasi ?? null)">
                <span wire:loading.remove wire:target="simpan">Simpan jurnal</span>
                <span wire:loading wire:target="simpan">Menyimpan…</span>
            </button>
        @endunless
    </div>

    @script
    <script>
        Alpine.data('nqJurnal', ({ urlLokasiJs }) => ({
            foto: null, gps: null, jam: '', pesan: '', sibuk: false,

            teksGps() { return this.gps ? `GPS ${this.gps.lat.toFixed(5)}, ${this.gps.lng.toFixed(5)} (±${Math.round(this.gps.akurasi)} m)` : 'GPS tidak tersedia'; },

            async ambil(input) {
                const berkas = input.files[0];
                input.value = '';
                if (! berkas) { return; }
                this.sibuk = true;
                this.pesan = 'Menyiapkan foto dan membaca lokasi…';
                try {
                    const foto = await this.kecilkan(berkas);
                    this.gps = await this.lokasi();
                    this.jam = new Date().toLocaleString('id-ID', { dateStyle: 'full', timeStyle: 'medium' });
                    this.foto = foto;
                    this.pesan = this.gps ? 'Foto siap disimpan.' : 'Lokasi tidak terbaca. Jurnal tetap bisa disimpan, tetapi ditandai "GPS tidak tersedia".';
                } catch (e) {
                    this.pesan = 'Foto tidak dapat dibaca. Gunakan gambar JPG atau PNG.';
                } finally { this.sibuk = false; }
            },

            /* Sisi terpanjang 1280 px dan di bawah 560 KB, supaya ringan di sinyal lemah (batas server 600 KB). */
            async kecilkan(berkas) {
                const url = URL.createObjectURL(berkas);
                try {
                    const img = new Image();
                    img.src = url;
                    await img.decode();
                    const skala = Math.min(1, 1280 / Math.max(img.naturalWidth, img.naturalHeight));
                    const k = document.createElement('canvas');
                    k.width = Math.round(img.naturalWidth * skala);
                    k.height = Math.round(img.naturalHeight * skala);
                    k.getContext('2d').drawImage(img, 0, 0, k.width, k.height);
                    let hasil = '';
                    for (const mutu of [0.8, 0.65, 0.5, 0.35]) {
                        hasil = k.toDataURL('image/jpeg', mutu);
                        if (hasil.length * 0.75 < 560 * 1024) { break; }
                    }
                    return hasil;
                } finally { URL.revokeObjectURL(url); }
            },

            async lokasi() {
                try {
                    if (! window.NqWajah) {
                        await new Promise((ok, gagal) => { const s = document.createElement('script'); s.src = urlLokasiJs; s.onload = ok; s.onerror = gagal; document.head.appendChild(s); });
                    }
                    return await window.NqWajah.lokasi();
                } catch (e) { return null; }
            },
        }));
    </script>
    @endscript
</x-filament-panels::page>
