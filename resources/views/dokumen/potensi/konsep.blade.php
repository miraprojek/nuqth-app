{{-- Sampul dan lampiran konsep KM (Tahap 12E-1); teks dari master `potensi_teks` dan `potensi_dimensi`. --}}
@extends('dokumen._layout-dokumen')
@section('judul-berkas', 'Lampiran Konsep Kecerdasan Majemuk')
@section('gaya')
<style>
    .baru { page-break-before: always; }
    .konsep { text-align: justify; line-height: 1.4; margin: 0 0 1.6mm; }
    h3.k { font-size: 9.5pt; color: #0B5D4B; margin: 2.4mm 0 .8mm; page-break-after: avoid; }
    table.nilai td.isi { line-height: 1.25; vertical-align: top; }
    ol.k { margin: 0 0 0 5mm; padding: 0; line-height: 1.45; }
</style>
@endsection
@php($paragraf = fn (string $t): array => array_values(array_filter(array_map(trim(...), preg_split('/\R+/', $t) ?: []))))
@section('isi')
<x-pdf.sampul :logo="$pondok['logo'] ?? null" :lembaga="$kop['unit']" :alamat="$kop['alamat']" :judul="'LAPORAN ANALISIS'.PHP_EOL.'KECERDASAN MAJEMUK'" :subjudul="$sesi->nama" :ket="[$kop['yayasan']]"
    :kartu="[['Kelas', $kelas->nama], ['Tahun Pelajaran', $sesi->tahunAjaran->nama], ['Semester', $sesi->semester->getLabel()], ['Wali Kelas', $kelas->waliKelas?->nama() ?? '–']]" />
<div class="baru">
    <div class="judul">{{ $konsep->first()->judul ?? 'Kecerdasan Majemuk' }}</div>
    <div class="subjudul">{{ $konsep->first()->isi ?? '' }}</div>
    @foreach ($konsep->slice(1)->reject(fn ($t) => $t->kunci === 'KONSEP-06') as $t)
        <h3 class="k">{{ $t->judul }}</h3>@foreach ($paragraf($t->isi) as $p)<p class="konsep">{{ $p }}</p>@endforeach
    @endforeach
    @if ($tokoh)<h3 class="k">{{ $tokoh->judul }}</h3><p class="konsep">{{ trim($tokoh->isi) }}</p>@endif
</div>
<div>
    <div class="bar">Delapan kecerdasan</div>
    <table class="nilai">
        <thead><tr><th style="width: 27mm">Kecerdasan</th><th style="width: 58mm">Kemampuan</th><th>Cara mengoptimalkan</th></tr></thead>
        @foreach ($dimensi as $i => $d)
            <tr @if ($i % 2) class="zebra" @endif><td class="isi"><strong>{{ $d->nama }}</strong></td><td class="isi">{{ $d->deskripsi['kemampuan'] ?? '' }}</td><td class="isi">{{ $d->deskripsi['saran'] ?? '' }}</td></tr>
        @endforeach
    </table>
    @if ($saran->isNotEmpty())
        <div class="utuh"><div class="bar">{{ $saran->first()->judul }}</div><ol class="k">@foreach ($saran as $t)<li>{{ $t->isi }}</li>@endforeach</ol></div>
    @endif
    @if ($karir->isNotEmpty())
        <div class="utuh">
            <div class="bar">Pertimbangan karier</div>
            @if ($karirIntro)<p class="konsep">{{ trim($karirIntro->isi) }}</p>@endif
            <table class="nilai"><thead><tr><th>Pernyataan A</th><th>Pernyataan B</th></tr></thead>@foreach ($karir as $i => $t)<tr @if ($loop->even) class="zebra" @endif><td class="isi">{{ $t->judul }}</td><td class="isi">{{ $t->isi }}</td></tr>@endforeach</table>
        </div>
    @endif
    @if ($pustaka = $konsep->firstWhere('kunci', 'KONSEP-06'))<div class="utuh"><h3 class="k">Daftar bacaan</h3>@foreach ($paragraf($pustaka->isi) as $p)<p class="konsep" style="text-align: left">{{ $p }}</p>@endforeach</div>@endif
</div>
@endsection
