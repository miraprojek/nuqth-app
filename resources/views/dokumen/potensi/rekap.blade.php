{{-- Rekap kelas KM, A4 lanskap (Tahap 12E-1): agregat dimensi, sebaran band, heatmap santri, dan strategi mengajar. Tanpa QR karena bukan dokumen perorangan. --}}
@extends('dokumen._layout-dokumen')
@php
    use App\Support\Dokumen\NomorPegawai;
    use App\Support\Format\AngkaId;
    $D = $r['dimensi'];
@endphp
@section('judul-berkas', 'Rekap Kecerdasan Majemuk')
@section('kelas-body', 'padat')
@section('gaya')
<style>
    .bingkai { width: 282mm; height: 195mm; }
    .bingkai-dalam { width: 280.1mm; height: 193.1mm; }
    table.nilai td.h4 { background: #0B5D4B; color: #FFFFFF; font-weight: bold; }
    table.nilai td.h3 { background: #EBF3F0; color: #0B5D4B; font-weight: bold; }
    table.nilai td.h2 { background: #F8FAF9; }
    table.nilai td.strategi { line-height: 1.25; }
    table.nilai thead { display: table-header-group; }
</style>
@endsection
@section('isi')
<x-pdf.kop :logo="$pondok['logo'] ?? null" :nama="$kop['unit']" :atas="$kop['yayasan']" :npsn="$kop['npsn']" :alamat="$kop['alamat']" :kontak="$kop['kontak']" />
<div class="judul">REKAP KECERDASAN MAJEMUK KELAS {{ mb_strtoupper($kelas->pluck('nama')->implode(', ')) }}</div>
<div class="subjudul">{{ $sesi->nama }} · Tahun Pelajaran {{ $sesi->tahunAjaran->nama }} · Semester {{ $sesi->semester->getLabel() }} · {{ $r['selesai'] }} dari {{ $r['peserta'] }} {{ mb_strtolower(istilah('santri')) }} selesai</div>

<div class="bar">Ringkasan per kecerdasan</div>
<table class="nilai">
    <thead><tr><th>Kecerdasan</th><th>Rata-rata</th><th>Simpangan baku</th><th>Jumlah dominan</th>@foreach (\App\Queries\Potensi\RekapPotensi::BAND as $b)<th>{{ $b }}</th>@endforeach</tr></thead>
    @foreach ($D as $i => $d)
        <tr @if ($i % 2) class="zebra" @endif><td>{{ $d['nama'] }}</td><td class="n">{{ $d['rata'] === null ? '–' : AngkaId::persen($d['rata']) }}</td><td class="n">{{ AngkaId::nilai($d['sb'], 1) }}</td><td class="n">{{ $d['dominan'] }}</td>@foreach ($d['band'] as $n)<td class="n">{{ $n }}</td>@endforeach</tr>
    @endforeach
</table>

<div class="utuh">
    <div class="bar">Tiga kecerdasan teratas dan strategi mengajar</div>
    <table class="nilai">
        @forelse ($r['teratas'] as $i => $d)
            <tr @if ($i % 2) class="zebra" @endif><td class="n" style="width: 7mm">{{ $i + 1 }}</td><td style="width: 38mm"><strong>{{ $d['nama'] }}</strong><br>{{ AngkaId::persen($d['rata']) }}</td><td class="strategi">{{ $d['strategi'] }}</td></tr>
        @empty
            <tr><td>Belum ada {{ mb_strtolower(istilah('santri')) }} yang selesai.</td></tr>
        @endforelse
    </table>
</div>

<div class="bar">Peta skor {{ mb_strtolower(istilah('santri')) }} (persen)</div>
<table class="nilai">
    <thead><tr><th style="width: 7mm">No</th><th style="width: 17mm">NIS</th><th style="width: 38mm">Nama</th>@foreach ($D as $d)<th style="width: 16.5mm; font-size: 6.4pt">{{ $d['nama'] }}</th>@endforeach<th style="width: 33mm">Profil</th></tr></thead>
    @foreach ($r['siswa'] as $i => $h)
        <tr><td class="n">{{ $i + 1 }}</td><td class="n">{{ $h->santri->nis }}</td><td>{{ $h->santri->nama }}{{ $h->flag_kualitas === [] ? '' : ' !' }}</td>
            @foreach ($D as $d)@php($v = (float) ($h->persen[$d['kode']] ?? 0))<td class="n {{ $v > 80 ? 'h4' : ($v > 60 ? 'h3' : ($v > 30 ? 'h2' : '')) }}">{{ AngkaId::nilai($v, 0) }}</td>@endforeach
            <td>{{ $h->label_profil }}</td></tr>
    @endforeach
</table>
<div class="utuh">
    <div class="kecil">Tanda ! berarti ada catatan pada pola jawaban, jadi hasil perlu dikonfirmasi. {{ $sesi->instrumen->disclaimer }}</div>
    <x-pdf.ttd :kolom="[
        ['jabatan' => 'Wali Kelas', 'nama' => $kelas->count() === 1 ? $kelas->first()->waliKelas?->nama() : null, 'nomor' => $kelas->count() === 1 ? NomorPegawai::label($kelas->first()->waliKelas?->niy) : null],
        ['atas' => $tanggal, 'jabatan' => $kop['jabatan'], 'nama' => $kop['kepala'], 'nomor' => NomorPegawai::label($kop['nomor'])],
    ]" />
</div>
@endsection
