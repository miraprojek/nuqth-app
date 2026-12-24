{{-- Surat izin santri, A5 potret (docs/STANDAR-PDF.md). QR = kode arsip untuk petugas, bukan QR verifikasi publik. --}}
@extends('dokumen._layout-dokumen')
@php
    use Illuminate\Support\HtmlString;
    $jam = fn ($t): string => $t->translatedFormat('l, j F Y H.i');
@endphp
@section('judul-berkas', 'Surat Izin '.$izin->nomor)
@section('gaya') @include('dokumen.surat._gaya') <style>.isi-surat { font-size: 8.8pt; line-height: 1.25; } table.data { margin-bottom: 0; } table.data td.l { width: 27mm; } .isi-surat table.ttd-rp td.ruang { height: 11mm; }</style> @endsection
@section('isi')
<div class="isi-surat">
    @include('dokumen._kop-resmi')
    <div class="judul-garis">SURAT {{ mb_strtoupper($izin->jenis->getLabel()) }}</div>
    <div class="nomor-surat">Nomor: {{ $izin->nomor }}</div>
    <p>Diberikan izin kepada:</p>
    @include('dokumen._data', ['baris' => [
        ['Nama', new HtmlString('<strong>'.e($santri->nama).'</strong>')],
        ['NIS / Kelas', $santri->nis.' / '.($santri->kelas->nama ?? '–')],
        ['Keperluan', $izin->keperluan],
        $izin->tujuan ? ['Tujuan', $izin->tujuan] : null,
        $izin->penjemput ? ['Penjemput', $izin->penjemput] : null,
    ]])
    <div class="utuh">
    @include('dokumen._data', ['baris' => [
        ['Berlaku', $jam($izin->mulai)],
        ['Wajib kembali', new HtmlString('<strong>'.e($jam($izin->rencana_kembali)).'</strong>')],
    ]])
        <p class="kecil" style="margin-top: 1.5mm">Surat ini wajib ditunjukkan kepada petugas saat keluar dan kembali. Keterlambatan lebih dari {{ (int) pengaturan('absensi.toleransi_kembali_menit', 15) }} menit dicatat sebagai pelanggaran.</p>
        <x-pdf.ttd :kolom="[['jabatan' => 'Petugas keamanan,'], ['atas' => ($kop['kota'] ? $kop['kota'].', ' : '').($izin->diputuskan_pada ?? now())->translatedFormat('j F Y'), 'jabatan' => 'Yang memberi izin,', 'nama' => $izin->pemutus?->name]]" />
        <table class="qr-verif"><tr><td class="qr-gambar"><img src="{{ $qr }}" alt="QR arsip surat izin"></td><td class="qr-teks">Kode arsip surat izin, dipindai petugas saat keluar dan kembali.</td></tr></table>
    </div>
</div>
@endsection
