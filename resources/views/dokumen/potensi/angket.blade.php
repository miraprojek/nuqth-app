{{-- Angket kertas KM (Tahap 12E-1) untuk diisi tangan lalu dimasukkan lewat Input Manual. Dimensi butir sengaja tidak dicetak. --}}
@extends('dokumen._layout-dokumen')
@section('judul-berkas', 'Angket')
@section('kelas-body', 'padat')
@section('gaya')
<style>
    table.tulis { width: 100%; border-collapse: collapse; margin: 1mm 0 1.5mm; }
    table.tulis td { padding: 1.1mm .6mm; border-bottom: .6pt solid #CBD5D1; }
    table.tulis td.l { width: 22mm; color: #5A6863; border: 0; }
    table.angket { width: 100%; border-collapse: collapse; }
    table.angket td.kol { width: 50%; vertical-align: top; padding: 0 1mm; }
    table.nilai td.t { line-height: 1.15; font-size: 7.4pt; padding-top: .7mm; padding-bottom: .7mm; }
    .kotak-pilih { font-size: 10pt; line-height: .8; padding: .4mm 0; }
</style>
@endsection
@section('isi')
<x-pdf.kop :logo="$pondok['logo'] ?? null" :nama="$kop['unit']" :atas="$kop['yayasan']" :npsn="$kop['npsn']" :alamat="$kop['alamat']" :kontak="$kop['kontak']" />
<div class="judul">{{ mb_strtoupper($instrumen->nama) }}</div>
<div class="subjudul">{{ $sesi->nama }} · Tahun Pelajaran {{ $sesi->tahunAjaran->nama }}</div>
<table class="tulis"><tr><td class="l">Nama</td><td></td><td class="l">Kelas</td><td></td></tr><tr><td class="l">NIS</td><td></td><td class="l">Tanggal</td><td></td></tr></table>
<p style="margin: 0 0 1.5mm; line-height: 1.3">{!! nl2br(e(trim((string) $instrumen->petunjuk))) !!}<br>{{ match (true) { $pilihan === [] => 'Lingkari satu huruf jawaban pada setiap soal.', count($pilihan) > 2 => 'Beri tanda ✓ pada satu angka: 1 = Sangat Tidak Sesuai, sampai '.count($pilihan).' = Sangat Sesuai.', default => 'Beri tanda ✓ pada kotak Ya atau Tidak.' } }}</p>
{{-- Lembar pertama lebih pendek karena memuat kop dan petunjuk; nomor selalu menurun per kolom. --}}
@php($bagian = [array_slice($butir, 0, 32, true), ...array_chunk(array_slice($butir, 32, null, true), 48, true)])
@foreach ($bagian as $lembar)
    <table class="angket" @if (! $loop->first) style="page-break-before: always" @endif><tr>
        @foreach (array_chunk($lembar, max(1, (int) ceil(count($lembar) / 2)), true) as $kolom)
            <td class="kol"><table class="nilai">
                <thead><tr><th style="width: 7mm">No</th><th>Pernyataan</th>@foreach ($pilihan as $k)<th style="width: {{ count($pilihan) > 2 ? 5.5 : 9 }}mm">{{ $k }}</th>@endforeach</tr></thead>
                @foreach ($kolom as $i => $t)<tr @if ($loop->even) class="zebra" @endif><td class="n">{{ $i + 1 }}</td><td class="t">{{ $t['teks'] }}@foreach ($t['opsi'] as $o)<br>{{ $o['id'] }}. {{ $o['teks'] }}@endforeach</td>@foreach ($pilihan as $k)<td class="n kotak-pilih">☐</td>@endforeach</tr>@endforeach
            </table></td>
        @endforeach
    </tr></table>
@endforeach
<div class="kecil" style="margin-top: 1.5mm">{{ $instrumen->disclaimer }}</div>
@endsection
