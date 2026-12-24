<x-filament-panels::page>
    <div class="nq-akd nq-uj">
        <section class="nq-akd-lembar" aria-label="Rincian cetak" data-nq-tur="ujian-cetak-rincian">
            <div class="nq-akd-bilah"><strong>Rincian</strong><span class="nq-ringkas-ket">dipakai dokumen yang membutuhkannya; kosong = semua</span></div>
            <div class="nq-uj-saring">
                @if ($tulis)
                    <label>Rombel (leger)
                        <select wire:model.live="kelas"><option value="">—</option>@foreach ($daftarKelas as $id => $nama)<option value="{{ $id }}">{{ $nama }}</option>@endforeach</select></label>
                    <label>Hari (daftar hadir peserta dan pengawas, berita acara)
                        <select wire:model.live="tanggal"><option value="">Semua</option>@foreach ($daftarHari as $d => $l)<option value="{{ $d }}">{{ $l }}</option>@endforeach</select></label>
                @endif
                @if ($lisan)
                    <label>Majelis lisan
                        <select wire:model.live="majelis"><option value="">Semua</option>@foreach ($daftarMajelis as $id => $l)<option value="{{ $id }}">{{ $l }}</option>@endforeach</select></label>
                    <label>Kartu per halaman
                        <select wire:model.live="perHalaman">@foreach ([2, 4, 8] as $n)<option value="{{ $n }}">{{ $n }}</option>@endforeach</select></label>
                @endif
            </div>
        </section>

        @foreach ($grup as $nama => $dokumen)
            <section class="nq-akd-lembar" aria-label="{{ $nama }}" data-nq-tur="ujian-cetak">
                <div class="nq-akd-bilah"><strong>{{ $nama }}</strong></div>
                <ul class="nq-uj-temuan">
                    @foreach ($dokumen as $d)
                        <li wire:key="dok-{{ $d['jenis'] }}"><span>{{ $d['judul'] }}@if (str_contains($d['judul'], 'draf')) <x-nq.status jenis="warn">Belum bernomor</x-nq.status>@endif</span>
                            <span>@foreach ($d['format'] as $f)<a href="{{ ($d['url'])($f) }}" target="_blank" rel="noopener" class="nq-uj-taut">{{ strtoupper($f) }}</a> @endforeach</span></li>
                    @endforeach
                </ul>
            </section>
        @endforeach
    </div>
</x-filament-panels::page>
