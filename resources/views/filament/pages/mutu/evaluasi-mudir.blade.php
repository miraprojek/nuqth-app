<x-filament-panels::page>
    <div class="nq nq-dasbor">
        {{-- Kepatuhan ustadz --}}
        <section class="nq-kpi" aria-label="Kepatuhan {{ mb_strtolower(istilah('ustadz')) }}" data-testid="evaluasi-kepatuhan">
            <div class="nq-kpi-kartu">
                <span class="nq-kpi-label">Rata-rata skor kinerja</span>
                <strong class="nq-kpi-angka nq-angka">{{ $e['rata'] ?? '—' }}</strong>
                <span class="nq-kpi-ket"><span class="nq-angka">{{ $e['ustadz'] }}</span> {{ mb_strtolower(istilah('ustadz')) }} aktif</span>
            </div>
            @foreach ($label as $kunci => $l)
                <div class="nq-kpi-kartu">
                    <span class="nq-kpi-label">{{ $l }}</span>
                    <strong class="nq-kpi-angka nq-angka">{{ $e['komponen'][$kunci] === null ? '—' : number_format($e['komponen'][$kunci], 1, ',', '.') }}</strong>
                    <span class="nq-kpi-ket">rata-rata komponen</span>
                </div>
            @endforeach
            <div class="nq-kpi-kartu">
                <span class="nq-kpi-label">Checklist administrasi</span>
                <strong class="nq-kpi-angka nq-angka">{{ $e['administrasi'] === null ? '—' : number_format($e['administrasi'], 1, ',', '.').'%' }}</strong>
                <span class="nq-kpi-ket">butir terverifikasi semester ini</span>
            </div>
        </section>

        <div class="nq-dasbor-dua">
            <x-filament::section :heading="'Perlu pembinaan (skor < '.\App\Enums\KategoriMutu::AMBANG_PENGUATAN.')'">
                @if ($e['perlu_pembinaan'] === [])
                    <x-nq.empty-state judul="Tidak ada yang perlu pembinaan" ikon="centang">Semua {{ mb_strtolower(istilah('ustadz')) }} berskor minimal {{ \App\Enums\KategoriMutu::AMBANG_PENGUATAN }}.</x-nq.empty-state>
                @else
                    <ul class="nq-antrean">
                        @foreach ($e['perlu_pembinaan'] as $p)
                            <li><a href="{{ $urlKinerja }}" wire:navigate><span class="nq-antrean-judul">{{ $p['nama'] }}</span>
                                <small><x-nq.status jenis="danger">Skor {{ $p['skor'] }}</x-nq.status></small></a></li>
                        @endforeach
                    </ul>
                @endif
            </x-filament::section>

            <x-filament::section heading="Antrean pekerjaan lembaga">
                @php $ada = array_filter($e['antrean'], fn ($h) => $h->adaPekerjaan()); @endphp
                @if ($ada === [])
                    <x-nq.empty-state judul="Semua antrean kosong" ikon="centang">Tidak ada pekerjaan tertunda pada antrean yang Anda pantau.</x-nq.empty-state>
                @else
                    <ul class="nq-kerja-daftar">
                        @foreach ($ada as $h)
                            <li @class(['nq-kerja-item', 'nq-kerja-'.$h->lampu->value])>
                                <x-nq.status :jenis="$h->lampu->jenis()">{{ $h->lampu->getLabel() }}</x-nq.status>
                                <span class="nq-kerja-judul">{{ $h->title }}</span>
                                <strong class="nq-kerja-jumlah nq-angka">{{ $h->jumlah }}</strong>
                                @if ($h->url)<x-filament::link :href="$h->url" size="sm">Buka</x-filament::link>@else<span></span>@endif
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-filament::section>
        </div>

        <x-filament::section heading="Tren skor Rapor Pondok" description="Snapshot harian 30 hari terakhir.">
            @if (count($e['tren']) < 2)
                <x-nq.empty-state judul="Tren belum tersedia" ikon="kalender">Tren tampil setelah ada minimal dua snapshot Rapor Pondok.</x-nq.empty-state>
            @else
                <ol class="nq-grafik" aria-label="Tren skor Rapor Pondok" data-testid="evaluasi-tren">
                    @foreach ($e['tren'] as $t)
                        @php $k = $t['skor'] === null ? null : \App\Enums\KategoriMutu::dariSkor($t['skor']); @endphp
                        <li class="nq-grafik-hari {{ $k ? 'nq-grafik-'.$k->lampu()->value : 'nq-grafik-kosong' }}">
                            <span class="nq-grafik-nilai nq-angka">{{ $t['skor'] === null ? '–' : $k->simbol().' '.$t['skor'] }}</span>
                            <span class="nq-grafik-batang" style="height: {{ round(($t['skor'] ?? 0) * 0.08, 2) }}rem"></span>
                            <span class="nq-grafik-tanggal">{{ \Carbon\Carbon::parse($t['tanggal'])->format('j/n') }}</span>
                        </li>
                    @endforeach
                </ol>
            @endif
        </x-filament::section>
    </div>
</x-filament-panels::page>
