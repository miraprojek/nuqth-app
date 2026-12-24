{{-- Surat keluar umum (Fase 8) di atas kerangka resmi. Surat resmi 12G-2 memakai dokumen/surat/surat. --}}
@extends('dokumen._layout-dokumen')
@php
    use Illuminate\Support\HtmlString;
    $alinea = preg_split('/\R\s*\R/u', trim((string) $surat->isi)) ?: [''];
    // Alinea penutup menempel pada tanda tangan supaya tidak ada halaman yang hanya berisi tanda tangan; alinea panjang dibiarkan mengalir.
    $penutup = mb_strlen((string) end($alinea)) <= 700 ? array_pop($alinea) : null;
    $tanda = ['draf' => 'DRAF', 'dibatalkan' => 'DIBATALKAN'][$surat->status->value] ?? null;
@endphp
@section('judul-berkas', 'Surat '.($surat->nomor ?? 'Draf'))
@section('gaya') @include('dokumen.surat._gaya') <style>table.data td.l { width: 24mm; }</style> @endsection
@section('isi')
@if ($tanda)<div class="draf"@if ($tanda === 'DIBATALKAN') style="font-size: 44pt"@endif>{{ $tanda }}</div>@endif
<div class="isi-surat">
    @include('dokumen._kop-resmi')
    @include('dokumen._data', ['baris' => [
        ['Nomor', $surat->nomor ?? '(belum terbit)'],
        ['Tanggal', $surat->tanggal->translatedFormat('j F Y')],
        ['Perihal', new HtmlString('<strong>'.e($surat->perihal).'</strong>')],
        ['Kepada', $surat->tujuan],
    ]])
    @foreach ($alinea as $a)<p>{!! nl2br(e($a)) !!}</p>@endforeach
    <div class="utuh">
        @if ($penutup)<p>{!! nl2br(e($penutup)) !!}</p>@endif
        <x-pdf.ttd :kolom="[null, ['atas' => ($kop['kota'] ? $kop['kota'].', ' : '').$surat->tanggal->translatedFormat('j F Y'), 'jabatan' => ($surat->penandatangan_jabatan ?: istilah('mudir')).',', 'nama' => $surat->penandatangan_nama]]" :qr="$qr" />
    </div>
</div>
@endsection
