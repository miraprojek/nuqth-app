{{-- Bukti pendaftaran SPMB (docs/STANDAR-PDF.md). QR membuka halaman cek status, bukan verifikasi dokumen. --}}
@extends('dokumen._layout-dokumen')
@php
    $baris = array_filter([
        ['Nama calon '.mb_strtolower(istilah('santri')), $p->nama],
        ['Tempat, tanggal lahir', ($p->tempat_lahir ? $p->tempat_lahir.', ' : '').$p->tanggal_lahir->translatedFormat('j F Y')],
        ['Jenjang / gelombang', $p->gelombang->unit->nama.' · '.$p->gelombang->nama],
        ['Jalur', $p->jalur->nama],
        ['Tipe asrama', \App\Models\SpmbPendaftar::TIPE_ASRAMA[$p->tipe_asrama] ?? $p->tipe_asrama],
        [istilah('wali'), $p->wali_nama.' ('.\App\Support\Masker::phone($p->wali_phone).')'],
        ['Tanggal daftar', $p->created_at?->translatedFormat('j F Y H.i')],
        $p->gelombang->pengumuman_pada ? ['Pengumuman hasil', $p->gelombang->pengumuman_pada->translatedFormat('l, j F Y')] : null,
    ]);
@endphp
@section('judul-berkas', 'Bukti Pendaftaran '.$p->nomor)
@section('gaya')
<style>
    table.pendaftaran { width: 100%; border-collapse: collapse; background: #EBF3F0; margin-top: 2mm; }
    table.pendaftaran td { padding: 3mm 5mm; vertical-align: middle; }
    .nomor-daftar { font-family: "JetBrains Mono", monospace; font-size: 22pt; font-weight: bold; line-height: 1.1; color: #0B5D4B; }
</style>
@endsection
@section('isi')
    @include('dokumen._kop-resmi')
    <div class="judul">BUKTI PENDAFTARAN SPMB</div>
    <table class="pendaftaran"><tr>
        <td><div class="kecil">Nomor pendaftaran</div><div class="nomor-daftar">{{ $p->nomor }}</div></td>
        <td style="width: 34mm; text-align: center"><img src="{{ $qr }}" alt="QR cek status" style="width: 30mm; height: 30mm"><div class="kecil">Cek status</div></td>
    </tr></table>
    <table class="daftar">
        @foreach ($baris as [$label, $nilai])<tr><td class="l">{{ $label }}</td><td class="t">:</td><td>@if ($loop->first)<strong>{{ $nilai }}</strong>@else{{ $nilai }}@endif</td></tr>@endforeach
    </table>
    <p class="kecil">Cek status di {{ $url }} dengan nomor pendaftaran dan tanggal lahir. Simpan bukti ini sampai daftar ulang.</p>
@endsection
