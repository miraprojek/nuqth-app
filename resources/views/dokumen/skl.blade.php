{{-- Surat Keterangan Lulus. Isi dari $d (skl.data, beku saat terbit); jangan mengambil data lain di sini. --}}
@extends('dokumen._layout-dokumen')
@php
    use App\Support\Format\AngkaId;
    use Illuminate\Support\HtmlString;
    $unit = $d['unit'] ?? [];
    $jabatan = $unit['jabatan_kepala'] ?? 'Kepala';
    $mapel = $d['mapel'] ?? [];
    $baris = array_map(fn (array $m, int $i): array => [$i + 1, $m['nama'], AngkaId::nilai($m['nilai'] === null ? null : (float) $m['nilai'])], $mapel, array_keys($mapel));
    $ttd = [null, ['atas' => ($kop['kota'] ? $kop['kota'].', ' : '').$skl->tanggal_lulus?->translatedFormat('j F Y'), 'jabatan' => $jabatan.',', 'nama' => $unit['kepala'] ?? null]];
@endphp
@section('judul-berkas', 'Surat Keterangan Lulus')
@section('kelas-body', count($mapel) > 16 ? 'padat' : '')
@section('gaya')
    @include('dokumen.surat._gaya')
    <style>
        .isi-surat { font-size: 9.2pt; line-height: 1.3; }
        .lulus { text-align: center; margin: 1mm 0 3.5mm; }
        .lulus span { border: 1.4pt solid #0B5D4B; color: #0B5D4B; font-size: 14pt; font-weight: bold; letter-spacing: 5pt; padding: .6mm 7mm; }
    </style>
@endsection
@section('isi')
@if ($skl->status === \App\Enums\StatusSkl::Dicabut)<div class="draf">DICABUT</div>@endif
<div class="isi-surat">
    @include('dokumen._kop-resmi')
    <div class="judul-garis">SURAT KETERANGAN LULUS</div>
    <div class="nomor-surat">Nomor: {{ $skl->nomor }}</div>
    <p>Yang bertanda tangan di bawah ini, {{ $jabatan }} {{ $unit['nama'] ?? '' }}{{ ! empty($unit['npsn']) ? ' (NPSN '.$unit['npsn'].')' : '' }}, menerangkan bahwa:</p>
    @include('dokumen._data', ['baris' => [
        ['Nama', new HtmlString('<strong>'.e($d['santri']['nama'] ?? '').'</strong>')],
        ['Tempat, tanggal lahir', $d['santri']['ttl'] ?? '–'],
        ['NIS / NISN', ($d['santri']['nis'] ?? '').' / '.($d['santri']['nisn'] ?? '–')],
        ['Tahun ajaran', $d['tahun_ajaran'] ?? ''],
    ]])
    <p>berdasarkan hasil rapat dewan guru dan kriteria kelulusan satuan pendidikan, dinyatakan:</p>
    <div class="lulus"><span>LULUS</span></div>
    @if ($mapel !== [])
        <x-pdf.tabel :kolom="[['No', 10, 'n'], ['Mata Pelajaran', null], ['Nilai', 26, 'u']]" :baris="$baris" :total="['Rata-rata', AngkaId::nilai((float) $skl->rata_rata)]"><x-pdf.ttd :kolom="$ttd" :qr="$qr" /></x-pdf.tabel>
    @else
        <x-pdf.ttd :kolom="$ttd" :qr="$qr" />
    @endif
</div>
@endsection
