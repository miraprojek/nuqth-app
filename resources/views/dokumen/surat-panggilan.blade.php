{{-- Surat panggilan wali (docs/STANDAR-PDF.md). QR = kode arsip untuk petugas, bukan QR verifikasi publik. --}}
@extends('dokumen._layout-dokumen')
@php use Illuminate\Support\HtmlString; @endphp
@section('judul-berkas', 'Surat Panggilan '.($surat->nomor ?? 'Draf'))
@section('gaya') @include('dokumen.surat._gaya') <style>.kotak-alasan { border: .6pt solid #CBD5D1; background: #F3F5F4; padding: 2mm 3mm; margin: 0 0 2.5mm; }</style> @endsection
@section('isi')
@if ($surat->status->value === 'draf')<div class="draf">DRAF</div>@endif
<div class="isi-surat">
    @include('dokumen._kop-resmi')
    @include('dokumen._data', ['baris' => [
        ['Nomor', $surat->nomor ?? '(belum terbit)'],
        ['Lampiran', '–'],
        ['Perihal', new HtmlString('<strong>'.e($surat->perihal).'</strong>')],
    ]])
    <p style="text-align: left">Kepada Yth.<br>Bapak/Ibu {{ $wali?->nama ?? istilah('wali') }}<br>{{ istilah('wali') }} dari {{ $santri->nama }}<br>di tempat</p>
    <p><em>Assalamu'alaikum warahmatullahi wabarakatuh.</em></p>
    <p>Dengan hormat, sehubungan dengan pembinaan kedisiplinan {{ mb_strtolower(istilah('santri')) }} berikut:</p>
    @include('dokumen._data', ['baris' => [
        ['Nama', $santri->nama],
        ['NIS / Kelas', $santri->nis.' / '.($santri->kelas->nama ?? '–')],
        $surat->poin !== null ? ['Poin pelanggaran', $surat->poin.' poin (bersih, tahun ajaran berjalan)'] : null,
    ]])
    <div class="kotak-alasan">{{ $surat->alasan }}</div>
    <p>kami mengharap kehadiran Bapak/Ibu untuk bermusyawarah bersama pihak pondok pada:</p>
    @include('dokumen._data', ['baris' => [
        ['Hari, tanggal', $surat->jadwal_panggil->translatedFormat('l, j F Y')],
        ['Pukul', $surat->jadwal_panggil->format('H.i').' WIB'],
        ['Tempat', $surat->tempat],
    ]])
    <p>Mengingat pentingnya pertemuan ini, kami mohon Bapak/Ibu dapat hadir tepat waktu. Bila berhalangan, mohon menghubungi bagian Bimbingan Konseling pondok untuk menjadwalkan ulang.</p>
    <div class="utuh">
        <p>Atas perhatian dan kerja samanya kami ucapkan jazakumullahu khairan.</p>
        <p><em>Wassalamu'alaikum warahmatullahi wabarakatuh.</em></p>
        <x-pdf.ttd :kolom="[['atas' => 'Mengetahui,', 'jabatan' => istilah('mudir').','], ['atas' => ($kop['kota'] ? $kop['kota'].', ' : '').($surat->diterbitkan_pada ?? now())->translatedFormat('j F Y'), 'jabatan' => 'Bimbingan Konseling,', 'nama' => $surat->penerbit?->name]]" />
        <table class="qr-verif"><tr><td class="qr-gambar"><img src="{{ $qr }}" alt="QR arsip surat panggilan"></td><td class="qr-teks">Kode arsip surat panggilan untuk petugas pondok.@if ($surat->otomatis) Surat ini diterbitkan otomatis oleh sistem karena poin pelanggaran melewati ambang yang ditetapkan pondok.@endif</td></tr></table>
    </div>
</div>
@endsection
