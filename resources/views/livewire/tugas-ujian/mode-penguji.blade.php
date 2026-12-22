@php
    $aktif = $giliran->first(fn ($g) => $g->status === \App\Enums\StatusGiliran::Berlangsung);
    $dipanggil = $giliran->filter(fn ($g) => $g->status === \App\Enums\StatusGiliran::Dipanggil);
    $selesai = $giliran->filter(fn ($g) => $g->status === \App\Enums\StatusGiliran::Selesai)->count();
@endphp
<main class="tgs-halaman">
    <header class="tgs-kepala tgs-lekat">
        <div>
            <h1>{{ $m->pos->kode }} · {{ $m->pos->mapel->nama }}</h1>
            <p class="nq-angka">{{ $m->kelompok->nama }} · {{ $m->tanggal->translatedFormat('D, d M') }} · {{ $m->mulai->format('H.i') }}–{{ $m->selesai->format('H.i') }}</p>
        </div>
        <div class="tgs-sinyal">
            <x-nq.status :jenis="$ketua ? 'info' : 'netral'">{{ $saya->peran->getLabel() }}</x-nq.status>
            <small><span class="nq-angka">{{ $selesai }}/{{ $giliran->count() }}</span> selesai</small>
        </div>
    </header>

    @if ($kabar)
        <p class="tgs-kabar" role="status"><x-nq.status :jenis="$kabar['jenis']">{{ $kabar['teks'] }}</x-nq.status></p>
    @endif
    @if ($final)
        <p class="tgs-kabar"><x-nq.status jenis="ok">Majelis sudah final — nilai terkunci.</x-nq.status></p>
    @endif

    @if ($aktif && ! $final)
        <section class="cbt-kartu tgs-blok tgs-form" aria-label="Menilai {{ $aktif->peserta->santri->nama }}" wire:key="nilai-{{ $aktif->id }}">
            <h2>Giliran {{ $aktif->nomor }} · {{ $aktif->peserta->santri->nama }}</h2>
            @foreach ($aspek as $a)
                <fieldset>
                    <legend class="tgs-label">{{ $a['nama'] }} @if (! empty($a['nama_arab']))<span class="nq-arab" dir="rtl" lang="ar">{{ $a['nama_arab'] }}</span>@endif</legend>
                    <div class="tgs-pilih tgs-skala" role="group" aria-label="Nilai {{ $a['nama'] }}">
                        @foreach ($skala as $v)
                            <button type="button" wire:click="$set('nilai.{{ $aktif->id }}.{{ $a['kode'] }}', {{ $v }})" @class(['is-aktif' => (float) ($nilai[$aktif->id][$a['kode']] ?? -1) === (float) $v])>
<span class="nq-angka">{{ $v }}</span></button>
                        @endforeach
                    </div>
                </fieldset>
            @endforeach
            @php $isi = array_filter($nilai[$aktif->id] ?? [], fn ($v) => $v !== null && $v !== ''); @endphp
            <p class="tgs-redup">Rata-rata saya: <strong class="nq-angka">{{ $isi ? number_format(round(array_sum($isi) / count($isi), 1), 1, ',', '.') : '—' }}</strong>
                @if ($isi) → <span class="nq-angka">{{ number_format(round(array_sum($isi) / count($isi), 1) * 10, 0) }}</span>@endif</p>
            <div class="tgs-aksi">
                <button type="button" class="cbt-tombol" wire:click="simpan({{ $aktif->id }})" wire:loading.attr="disabled">Simpan</button>
                <button type="button" class="cbt-tombol cbt-tombol-utama" wire:click="simpan({{ $aktif->id }}, true)" wire:loading.attr="disabled">Selesai &amp; panggil berikutnya</button>
            </div>
        </section>
    @endif

    @if ($koreksi['giliran'])
        <section class="cbt-kartu tgs-blok tgs-form" aria-label="Koreksi ketua">
            <h2>Koreksi ketua</h2>
            <label class="tgs-label">Nilai skala (kosong = hapus koreksi)<input type="text" inputmode="decimal" wire:model="koreksi.koreksi" class="cbt-input nq-angka"></label>
            <label class="tgs-label">Alasan<textarea class="cbt-input" rows="2" wire:model="koreksi.alasan" maxlength="200"></textarea></label>
            <div class="tgs-aksi"><button type="button" class="cbt-tombol" wire:click="$set('koreksi.giliran', null)">Batal</button>
                <button type="button" class="cbt-tombol cbt-tombol-utama" wire:click="simpanKoreksi">Simpan koreksi</button></div>
        </section>
    @endif

    <section class="cbt-kartu tgs-blok" aria-label="Antrean">
        <div class="tgs-blok-kepala"><h2>Antrean</h2><button type="button" class="tgs-taut" wire:click="$refresh">Muat ulang</button></div>
        <ol class="tgs-roster">
            @foreach ($giliran as $g)
                <li wire:key="g-{{ $g->id }}"><div class="tgs-roster-nama">
                    <span class="tgs-kursi nq-angka" aria-label="Giliran">{{ $g->nomor }}</span>
                    <span><strong>{{ $g->peserta->santri->nama }}</strong>
                        @if ($g->nilai !== null)<small class="nq-angka">{{ number_format((float) $g->nilai, 0) }}{{ $g->koreksi_ketua !== null ? ' (koreksi)' : '' }}</small>@endif</span>
                    <x-nq.status :jenis="$g->kehadiran && ! in_array($g->kehadiran->value, ['hadir', 'terlambat'], true) ? $g->kehadiran->lencana() : $g->status->lencana()">{{ $g->kehadiran && ! in_array($g->kehadiran->value, ['hadir', 'terlambat'], true) ? $g->kehadiran->getLabel() : $g->status->getLabel() }}</x-nq.status></div>
                    @unless ($final)
                        <div class="tgs-aksi">
                            @if (in_array($g->status->value, ['menunggu', 'dipanggil'], true))
                                @if ($g->status->value === 'menunggu')<button type="button" wire:click="ubah({{ $g->id }}, 'panggil')">Panggil</button>@endif
                                <button type="button" wire:click="ubah({{ $g->id }}, 'masuk')">Masuk</button>
                                <button type="button" wire:click="ubah({{ $g->id }}, 'lewati')">Lewati</button>
                            @elseif ($g->status->value === 'dilewati')
                                <button type="button" wire:click="ubah({{ $g->id }}, 'antre_ulang')">Antre ulang</button>
                            @endif
                            @if (in_array($g->status->value, ['menunggu', 'dipanggil', 'dilewati'], true))
                                <button type="button" wire:click="ubah({{ $g->id }}, 'absen', 'izin')">Izin</button>
                                <button type="button" wire:click="ubah({{ $g->id }}, 'absen', 'sakit')">Sakit</button>
                            @endif
                            @if ($ketua && $g->status->value === 'selesai' && $g->nilai !== null)<button type="button" wire:click="bukaKoreksi({{ $g->id }})">Koreksi</button>@endif
                        </div>
                    @endunless
                </li>
            @endforeach
        </ol>
    </section>

    @if ($ketua && ! $final)
        <div class="tgs-aksi"><button type="button" class="cbt-tombol cbt-tombol-utama" wire:click="finalkan" wire:confirm="Finalkan majelis? Peserta yang belum tampil dicatat alpa dan nilai terkunci.">Finalkan majelis</button></div>
    @endif
    <p><a href="{{ route('tugas-ujian.daftar') }}" class="cbt-tombol">Kembali ke daftar tugas</a></p>
</main>
