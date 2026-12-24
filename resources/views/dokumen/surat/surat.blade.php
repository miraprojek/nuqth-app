{{-- Surat resmi Tahap 12G-2 (docs/STANDAR-PDF.md). Semua isi dari $d (beku saat disahkan); jangan mengambil data lain di sini. --}}
@extends('dokumen._layout-dokumen')
@section('judul-berkas', 'Surat Resmi')
@section('gaya') @include('dokumen.surat._gaya') @endsection
@section('isi')
@foreach ($lembar as $x)
@php(['d' => $d, 'qr' => $qr, 'tanda' => $tanda, 'logo' => $logo, 'logoKanan' => $logoKanan] = $x)
<div class="lembar isi-surat">
    @if ($tanda)<div class="draf">{{ $tanda }}</div>@endif
    <x-pdf.kop :logo="$logo" :logo-kanan="$logoKanan" :nama="$d['kop']['lembaga']" :atas="$d['kop']['yayasan']" :subjudul="$d['kop']['subjudul']" :identitas="$d['kop']['identitas_izin']" :alamat="$d['kop']['alamat']" :kontak="$d['kop']['kontak']" />
    @include('dokumen.surat._'.$d['jenis'], ['d' => $d, 'i' => $d['isi'], 'qr' => $qr, 'nomor' => $d['nomor'] ?? '(diberikan saat disahkan)'])
</div>
@endforeach
@endsection
