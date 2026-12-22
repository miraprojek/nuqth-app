<x-filament-panels::page>
    <div class="nq-akd nq-uj">
        {{-- 1. Pengaturan --}}
        <section class="nq-akd-lembar" aria-label="Pengaturan ujian lisan" data-nq-tur="lisan-atur">
            <div class="nq-akd-bilah"><strong>1 · Pengaturan</strong>
                <span class="nq-ringkas-ket"><span class="nq-angka">{{ count($atur['hari']) }}</span> hari ·
                    @foreach ($atur['slot'] as $s)sesi {{ $loop->iteration }} <span class="nq-angka">{{ $s['mulai'] }}–{{ $s['selesai'] }}</span>@if (! $loop->last), @endif @endforeach
                    · jeda <span class="nq-angka">{{ $atur['jeda_menit'] }}</span> menit</span>
            </div>
            <p class="nq-uj-catatan">{{ collect($atur['hari'])->map(fn ($h) => \Illuminate\Support\Carbon::parse($h)->translatedFormat('D d M'))->implode(' · ') }}</p>
        </section>

        {{-- 2. Template --}}
        <section class="nq-akd-lembar" aria-label="Template penilaian" data-nq-tur="lisan-template">
            <div class="nq-akd-bilah"><strong>2 · Template penilaian</strong><span class="nq-angka">{{ $template->count() }}</span></div>
            @if ($template->isEmpty())
                <x-nq.empty-state ikon="kosong" judul="Belum ada template">Tekan Template baru: isi aspek (mis. Kelancaran, Tajwid), skala 3–8, dan predikat.</x-nq.empty-state>
            @else
                <ul class="nq-uj-temuan">
                    @foreach ($template as $t)
                        <li wire:key="tpl-{{ $t->id }}"><span><strong>{{ $t->nama }}</strong> <small>skala <span class="nq-angka">{{ $t->skala_min }}–{{ $t->skala_maks }}</span> · {{ strtoupper($t->bahasa) }}</small></span>
                            <span>@foreach ($t->aspek as $a){{ $a['nama'] }}@if (! empty($a['nama_arab'])) <span dir="rtl" lang="ar" class="nq-arab">{{ $a['nama_arab'] }}</span>@endif @if (! $loop->last) · @endif @endforeach</span></li>
                    @endforeach
                </ul>
            @endif
        </section>

        {{-- 3. Pos --}}
        <section class="nq-akd-lembar" aria-label="Pos ujian lisan" data-nq-tur="lisan-pos">
            <div class="nq-akd-bilah"><strong>3 · Pos</strong>
                @if ($kelola && $template->isNotEmpty())<x-filament::button size="sm" wire:click="mountAction('pos')">Tambah pos</x-filament::button>@endif
            </div>
            @if ($pos->isEmpty())
                <x-nq.empty-state ikon="kosong" judul="Belum ada pos">Satu pos = satu mata uji untuk putra atau putri, dengan ruang dan penguji sendiri.</x-nq.empty-state>
            @else
                <table class="nq-uj-tabel">
                    <thead><tr><th scope="col">Kode</th><th scope="col">Mata uji</th><th scope="col">Kelompok</th><th scope="col">Ruang</th><th scope="col" class="nq-angka">Penguji</th><th scope="col" class="nq-angka">Menit × peserta</th><th scope="col"><span class="sr-only">Aksi</span></th></tr></thead>
                    <tbody>
                        @foreach ($pos as $p)
                            <tr wire:key="pos-{{ $p->id }}">
                                <td class="nq-kode">{{ $p->kode }}</td><td>{{ $p->mapel->nama }} <small>{{ $p->template_json['nama'] ?? '' }}</small></td>
                                <td>{{ $atur['sebutan'][$p->jk->value] }}</td>
                                <td>@if ($p->ruang){{ $p->ruang->nama }}@else<x-nq.status jenis="warn">Belum ada ruang</x-nq.status>@endif</td>
                                <td class="nq-angka">{{ $p->maks_penguji }}</td><td class="nq-angka">{{ $p->menit }} × {{ $p->per_giliran }}</td>
                                <td>@if ($kelola)<button type="button" class="nq-uj-taut" wire:click="mountAction('pos', { id: {{ $p->id }} })">Ubah</button>
                                    <button type="button" class="nq-uj-taut" wire:click="mountAction('hapusPos', { id: {{ $p->id }} })">Hapus</button>@endif</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </section>

        {{-- 4. Kelompok --}}
        <section class="nq-akd-lembar" aria-label="Kelompok" data-nq-tur="lisan-kelompok">
            <div class="nq-akd-bilah"><strong>4 · Kelompok</strong>
                <span class="nq-ringkas-ket"><span class="nq-angka">{{ $kelompok->count() }}</span> kelompok
                    @if ($tanpaKelompok > 0) · <x-nq.status jenis="warn"><span class="nq-angka">{{ $tanpaKelompok }}</span> peserta belum berkelompok</x-nq.status>@endif</span>
                @if ($kelola)<x-filament::button size="sm" color="gray" wire:click="mountAction('kelompok')">Susun kelompok</x-filament::button>@endif
            </div>
            @if ($kelompok->isNotEmpty())
                <div class="nq-uj-ubin-daftar">
                    @foreach ($kelompok as $k)
                        <details class="nq-uj-ubin" wire:key="kel-{{ $k->id }}">
                            <summary><strong>{{ $k->nama }}</strong> <small><span class="nq-angka">{{ $k->peserta->count() }}</span> peserta</small></summary>
                            <ol class="nq-uj-anggota">
                                @foreach ($k->peserta as $p)
                                    <li>{{ $p->santri->nama }} <small>{{ $p->kelas->nama }}</small>
                                        @if ($kelola)<button type="button" class="nq-uj-taut" wire:click="mountAction('pindah', { id: {{ $p->id }} })">Pindah</button>@endif</li>
                                @endforeach
                            </ol>
                        </details>
                    @endforeach
                </div>
            @endif
        </section>

        {{-- 5. Rotasi --}}
        <section class="nq-akd-lembar" aria-label="Rotasi" data-nq-tur="lisan-rotasi">
            <div class="nq-akd-bilah"><strong>5 · Rotasi</strong>
                @if ($kelola && $pos->isNotEmpty() && $kelompok->isNotEmpty())<x-filament::button size="sm" color="gray" wire:click="mountAction('rotasi')">Susun rotasi</x-filament::button>@endif
            </div>
            @if ($rotasi->isEmpty())
                <x-nq.empty-state ikon="kalender" judul="Rotasi belum disusun">Setelah pos dan kelompok siap, tekan Susun rotasi.</x-nq.empty-state>
            @else
                <div class="nq-akd-gulir" role="region" aria-label="Rotasi per sesi" tabindex="0">
                    <table class="nq-uj-tabel">
                        <thead><tr><th scope="col">Sesi</th>@foreach ($pos as $p)<th scope="col" class="nq-kode">{{ $p->kode }}</th>@endforeach</tr></thead>
                        <tbody>
                            @foreach ($rotasi as $kunci => $daftar)
                                @php $m0 = $daftar->first(); $diPos = $daftar->keyBy('ujian_lisan_pos_id'); @endphp
                                <tr wire:key="rot-{{ $kunci }}"><th scope="row">{{ $m0->tanggal->translatedFormat('D d M') }} <small>sesi {{ $m0->sesi_ke }} · {{ $m0->mulai->format('H.i') }}</small></th>
                                    @foreach ($pos as $p)<td>@if ($m = $diPos[$p->id] ?? null){{ $m->kelompok->nama }} <small class="nq-angka">{{ $m->giliran_count }}</small>@else<small>istirahat</small>@endif</td>@endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>

        {{-- 6. Penguji --}}
        <section class="nq-akd-lembar" aria-label="Penguji" data-nq-tur="lisan-penguji">
            <div class="nq-akd-bilah"><strong>6 · Penguji</strong>
                @if ($kelola && $hariPos->isNotEmpty())<x-filament::button size="sm" color="gray" wire:click="mountAction('pengujiOtomatis')">Isi otomatis</x-filament::button>@endif
            </div>
            @if ($hariPos->isEmpty())
                <x-nq.empty-state ikon="kosong" judul="Penguji mengikuti rotasi">Susun rotasi dulu; penguji diatur per pos per hari.</x-nq.empty-state>
            @else
                <table class="nq-uj-tabel">
                    <thead><tr><th scope="col">Hari</th><th scope="col">Pos</th><th scope="col">Penguji</th><th scope="col"><span class="sr-only">Aksi</span></th></tr></thead>
                    <tbody>
                        @foreach ($hariPos as $m)
                            @php $p = $pos->firstWhere('id', $m->ujian_lisan_pos_id); $daftar = $penguji[$m->ujian_lisan_pos_id.'|'.$m->tanggal->toDateString()] ?? collect(); @endphp
                            <tr wire:key="pj-{{ $m->ujian_lisan_pos_id }}-{{ $m->tanggal->toDateString() }}">
                                <td>{{ $m->tanggal->translatedFormat('D d M') }}</td><td class="nq-kode">{{ $p?->kode }}</td>
                                <td>
                                    @if (! $daftar->contains('peran', \App\Enums\PeranPenguji::Ketua))<x-nq.status jenis="danger">Belum ada ketua</x-nq.status>@endif
                                    @foreach ($daftar->sortBy(fn ($u) => $u->peran->value === 'ketua' ? 0 : 1) as $u)
                                        <span class="nq-uj-orang">{{ $u->nama() }} <small>{{ $u->peran->getLabel() }}{{ $u->santri_id ? ' · santri' : '' }}</small>
                                            @if ($kelola)<button type="button" class="nq-uj-taut" aria-label="Hapus {{ $u->nama() }}" wire:click="mountAction('hapusPenguji', { id: {{ $u->id }} })">×</button>@endif</span>
                                    @endforeach
                                </td>
                                <td>@if ($kelola && $p && $daftar->count() < $p->maks_penguji)<button type="button" class="nq-uj-taut" wire:click="mountAction('penguji', { pos: {{ $p->id }}, tanggal: '{{ $m->tanggal->toDateString() }}' })">Tambah</button>@endif</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </section>
    </div>
</x-filament-panels::page>
