@php
    $hadir = collect($peserta)->filter(fn ($p) => in_array($p['kehadiran'], ['hadir', 'terlambat'], true))->count();
    $label = ['hadir' => ['Hadir', 'ok'], 'terlambat' => ['Terlambat', 'warn'], 'izin' => ['Izin', 'info'], 'sakit' => ['Sakit', 'info'], 'alpa' => ['Alpa', 'danger']];
@endphp
<main class="tgs-halaman" x-data="nqModePengawas(@js(['rs' => $rs->id, 'url' => route('tugas-ujian.antrean', $rs->id), 'final' => $final, 'jsqr' => $jsqr]))">
    <header class="tgs-kepala tgs-lekat">
        <div>
            <h1>{{ $rs->ruang->nama }} · Sesi {{ $rs->sesi_ke }}</h1>
            <p class="nq-angka">{{ $rs->tanggal->translatedFormat('D, d M') }} · {{ $rs->mulai->format('H.i') }}–{{ $rs->selesai->format('H.i') }}</p>
        </div>
        <div class="tgs-sinyal" aria-live="polite">
            <span x-show="daring"><x-nq.status jenis="ok">Tersambung</x-nq.status></span>
            <span x-show="!daring" x-cloak><x-nq.status jenis="warn">Luring</x-nq.status></span>
            <small x-show="jumlahAntre > 0" x-cloak><span class="nq-angka" x-text="jumlahAntre"></span> antre</small>
        </div>
    </header>

    <div class="tgs-rekap">
        <span><strong class="nq-angka">{{ $hadir }}/{{ count($peserta) }}</strong> hadir</span>
        <span class="tgs-redup">{{ $jadwal->map(fn ($j) => $j->mapel->nama.' tk '.$j->tingkat)->join(' · ') }}</span>
    </div>

    @if ($kabar)
        <p class="tgs-kabar" role="status"><x-nq.status :jenis="$kabar['jenis']">{{ $kabar['teks'] }}</x-nq.status></p>
    @endif
    <p class="tgs-kabar" role="status" x-show="pesan" x-cloak><span class="nq-lencana" :class="kelasPesan"><span x-text="pesan"></span></span></p>

    @if ($final)
        <p class="tgs-kabar"><x-nq.status jenis="netral">Berita acara final {{ $rs->ba_final_pada->format('H.i') }} — data ruang terkunci.</x-nq.status></p>
    @else
        @if ($tugasSaya && ! $tugasSaya->hadir_pada)
            <button type="button" class="cbt-tombol tgs-penuh" wire:click="hadirSaya">Check-in saya hadir</button>
        @endif

        <div wire:ignore>
            <button type="button" class="cbt-tombol cbt-tombol-utama tgs-penuh" x-on:click="mulaiPindai()">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M4 8V6a2 2 0 0 1 2-2h2M16 4h2a2 2 0 0 1 2 2v2M20 16v2a2 2 0 0 1-2 2h-2M8 20H6a2 2 0 0 1-2-2v-2M7 12h10"/></svg>
                Pindai QR kartu
            </button>
            <div class="nq-pindai" x-show="pindaiBuka" x-cloak role="dialog" aria-modal="true" aria-label="Pindai kartu peserta" x-on:keydown.escape.window="hentiPindai()">
                <div style="font-weight:700; font-size:1.1rem">Arahkan kamera ke QR kartu peserta</div>
                <video x-ref="video" playsinline muted></video>
                <canvas x-ref="kanvas" style="display:none"></canvas>
                <input type="text" x-ref="usb" class="cbt-input" aria-label="Isi QR dari alat pemindai" placeholder="atau pindai dengan alat pemindai USB" x-on:keydown.enter.prevent="terimaPindai($event.target.value); $event.target.value = ''">
                <p role="status" x-text="pesan"></p>
                <button type="button" class="cbt-tombol cbt-tombol-utama" x-on:click="hentiPindai()">Selesai memindai</button>
            </div>
        </div>
    @endif

    <section class="cbt-kartu tgs-blok" aria-label="Daftar hadir" data-nq-tur="mode-pengawas-hadir">
        <div class="tgs-blok-kepala"><h2>Daftar hadir</h2><button type="button" class="tgs-taut" wire:click="$refresh">Muat ulang</button></div>
        <ul class="tgs-roster">
            @forelse ($peserta as $p)
                <li wire:key="p-{{ $p['id'] }}">
                    <div class="tgs-roster-nama">
                        <span class="tgs-kursi nq-angka" aria-label="Kursi">{{ $p['kursi'] ?? '–' }}</span>
                        <span><strong>{{ $p['nama'] }}</strong><small>{{ $p['kelas'] }} · {{ $p['no'] }}</small></span>
                        <span class="tgs-status">
                            <span x-show="!antreK({{ $p['id'] }})">
                                @if ($p['kelayakan'] === 'ditangguhkan')
                                    <x-nq.status jenis="danger">Ditangguhkan</x-nq.status>
                                @elseif ($p['kehadiran'])
                                    <x-nq.status :jenis="$label[$p['kehadiran']][1]">{{ $label[$p['kehadiran']][0] }}{{ $p['pada'] ? ' '.$p['pada'] : '' }}</x-nq.status>
                                @else
                                    <x-nq.status jenis="netral">Belum</x-nq.status>
                                @endif
                            </span>
                            <span x-show="antreK({{ $p['id'] }})" x-cloak class="nq-lencana nq-l-abu"><span x-text="labelK(antreK({{ $p['id'] }})) + ' · antre'"></span></span>
                        </span>
                    </div>
                    @unless ($final || $p['kelayakan'] === 'ditangguhkan')
                        <div class="tgs-pilih" role="group" aria-label="Kehadiran {{ $p['nama'] }}">
                            @foreach ($label as $k => [$teks])
                                <button type="button" x-on:click="tandai({{ $p['id'] }}, '{{ $k }}')" @class(['is-aktif' => $p['kehadiran'] === $k])>{{ $teks }}</button>
                            @endforeach
                        </div>
                    @endunless
                </li>
            @empty
                <li><x-nq.empty-state ikon="orang" judul="Belum ada peserta">Ruang ini belum punya peserta pada sesi ini.</x-nq.empty-state></li>
            @endforelse
        </ul>
    </section>

    <details class="cbt-kartu tgs-blok" @if ($amplop->isNotEmpty() && ! $final) open @endif>
        <summary><h2>Amplop naskah</h2><small class="nq-angka">{{ $amplop->count() }}</small></summary>
        @forelse ($amplop as $a)
            @php $berikut = $a->posisi->berikut(); @endphp
            <div class="tgs-amplop" wire:key="a-{{ $a->id }}" x-data="{ ljk: '' }">
                <div><strong>{{ $a->jadwal->mapel->nama }}</strong> <small class="nq-kode">{{ $a->kode }}</small></div>
                <x-nq.status :jenis="$a->posisi->lencana()">{{ $a->posisi->getLabel() }}</x-nq.status>
                @if ($berikut && ! $final)
                    @if (in_array($berikut->value, ['dikembalikan', 'diterima'], true))
                        <label class="tgs-label">Jumlah LJK<input type="number" min="0" inputmode="numeric" class="cbt-input nq-angka" x-model="ljk"></label>
                    @endif
                    <button type="button" class="cbt-tombol" x-on:click="amplop('{{ $a->kode }}', '{{ $berikut->value }}', ljk)">{{ $berikut->getLabel() }}</button>
                @endif
            </div>
        @empty
            <p class="tgs-redup">Belum ada amplop untuk ruang ini.</p>
        @endforelse
    </details>

    <details class="cbt-kartu tgs-blok">
        <summary><h2>Berita acara</h2>@if ($final)<x-nq.status jenis="ok">Final</x-nq.status>@elseif ($rs->ttd_path)<x-nq.status jenis="info">Bertanda tangan</x-nq.status>@endif</summary>
        <div class="tgs-form">
            <div class="tgs-dua">
                <label class="tgs-label">Mulai<input type="time" class="cbt-input nq-angka" wire:model="mulaiAktual" @disabled($final)></label>
                <label class="tgs-label">Selesai<input type="time" class="cbt-input nq-angka" wire:model="selesaiAktual" @disabled($final)></label>
            </div>
            <label class="tgs-label">Catatan pelaksanaan<textarea class="cbt-input" rows="3" maxlength="1000" wire:model="catatan" @disabled($final)></textarea></label>
            @unless ($final)
                <div wire:ignore class="tgs-ttd">
                    <span class="tgs-label">Tanda tangan pengawas</span>
                    <canvas x-ref="ttd" width="600" height="200" aria-label="Bidang tanda tangan; gores dengan jari"></canvas>
                    <button type="button" class="tgs-taut" x-on:click="hapusTtd()">Hapus goresan</button>
                </div>
                <div class="tgs-aksi">
                    <button type="button" class="cbt-tombol" x-on:click="simpanBa()">Simpan</button>
                    <button type="button" class="cbt-tombol cbt-tombol-utama" wire:click="finalkan" wire:confirm="Finalkan berita acara? Peserta yang belum berstatus akan dicatat alpa dan data ruang terkunci.">Finalkan</button>
                </div>
            @endunless
        </div>
    </details>

    <details class="cbt-kartu tgs-blok">
        <summary><h2>Insiden</h2><small class="nq-angka">{{ $daftarInsiden->count() }}</small></summary>
        @unless ($final)
            <div class="tgs-form">
                <div class="tgs-dua">
                    <label class="tgs-label">Jenis<select class="cbt-input" wire:model="insiden.jenis">@foreach ($jenisInsiden as $j)<option value="{{ $j->value }}">{{ $j->getLabel() }}</option>@endforeach</select></label>
                    <label class="tgs-label">Tingkat<select class="cbt-input" wire:model="insiden.tingkat">@foreach ($tingkatInsiden as $t)<option value="{{ $t->value }}">{{ $t->getLabel() }}</option>@endforeach</select></label>
                </div>
                <label class="tgs-label">Peserta (opsional)<select class="cbt-input" wire:model="insiden.peserta"><option value="">—</option>@foreach ($peserta as $p)<option value="{{ $p['id'] }}">{{ $p['nama'] }}</option>@endforeach</select></label>
                <label class="tgs-label">Kronologi<textarea class="cbt-input" rows="3" maxlength="1000" wire:model="insiden.kronologi"></textarea></label>
                <button type="button" class="cbt-tombol" wire:click="laporInsiden">Catat insiden</button>
            </div>
        @endunless
        <ul class="tgs-insiden">
            @foreach ($daftarInsiden as $i)
                <li><x-nq.status :jenis="['ringan' => 'info', 'sedang' => 'warn', 'berat' => 'danger'][$i->tingkat->value]">{{ $i->jenis->getLabel() }} · {{ $i->tingkat->getLabel() }}</x-nq.status> <small class="nq-angka">{{ $i->pada->format('H.i') }}</small><p>{{ $i->kronologi }}</p></li>
            @endforeach
        </ul>
    </details>

    <a href="{{ route('tugas-ujian.daftar') }}" class="tgs-taut tgs-kembali">← Semua tugas</a>
</main>
