<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>Surat Panggilan — {{ $surat->nomor ?? 'Draf' }}</title>
@include('dokumen._gaya-akademik')
<style>
    .qr { float: right; width: 22mm; height: 22mm; margin-left: 3mm; }
    .isi p { margin: 0 0 2.5mm; text-align: justify; }
    .kotak { border: 1px solid #D9EAE7; background: #F9FBFB; padding: 2.5mm 3mm; margin: 3mm 0; }
</style>
</head>
<body>
@include('dokumen._kop-akademik')

@if ($surat->status->value === 'draf')
    <div class="draf">DRAF</div>
@endif

<img class="qr" src="{{ $qr }}" alt="">
<table class="data" style="width: 70%">
    <tr><td class="l">Nomor</td><td>: {{ $surat->nomor ?? '(belum terbit)' }}</td></tr>
    <tr><td class="l">Lampiran</td><td>: —</td></tr>
    <tr><td class="l">Perihal</td><td>: <strong>{{ $surat->perihal }}</strong></td></tr>
</table>

<div class="isi" style="margin-top: 5mm">
    <p>Kepada Yth.<br>
        Bapak/Ibu {{ $wali?->nama ?? istilah('wali') }}<br>
        {{ istilah('wali') }} dari {{ $santri->nama }}<br>
        di tempat</p>

    <p><em>Assalamu'alaikum warahmatullahi wabarakatuh.</em></p>

    <p>Dengan hormat, sehubungan dengan pembinaan kedisiplinan {{ mb_strtolower(istilah('santri')) }} berikut:</p>

    <table class="data">
        <tr><td class="l">Nama</td><td>: {{ $santri->nama }}</td></tr>
        <tr><td class="l">NIS / Kelas</td><td>: {{ $santri->nis }} / {{ $santri->kelas?->nama ?? '—' }}</td></tr>
        @if ($surat->poin !== null)
            <tr><td class="l">Poin pelanggaran</td><td>: <span class="angka">{{ $surat->poin }}</span> poin (bersih, tahun ajaran berjalan)</td></tr>
        @endif
    </table>

    <div class="kotak">{{ $surat->alasan }}</div>

    <p>kami mengharap kehadiran Bapak/Ibu untuk bermusyawarah bersama pihak pondok pada:</p>

    <table class="data">
        <tr><td class="l">Hari, tanggal</td><td>: {{ $surat->jadwal_panggil->translatedFormat('l, j F Y') }}</td></tr>
        <tr><td class="l">Pukul</td><td>: {{ $surat->jadwal_panggil->format('H.i') }} WIB</td></tr>
        <tr><td class="l">Tempat</td><td>: {{ $surat->tempat }}</td></tr>
    </table>

    <p style="margin-top: 3mm">Mengingat pentingnya pertemuan ini, kami mohon Bapak/Ibu dapat hadir tepat waktu. Bila berhalangan,
        mohon menghubungi bagian Bimbingan Konseling pondok untuk menjadwalkan ulang.</p>

    <p>Atas perhatian dan kerja samanya kami ucapkan jazakumullahu khairan.</p>
    <p><em>Wassalamu'alaikum warahmatullahi wabarakatuh.</em></p>
</div>

<table class="ttd">
    <tr>
        <td>Mengetahui,<br>{{ istilah('mudir') }}<div class="ruang"></div>( ........................ )</td>
        <td>
            {{ $pondok['kota'] !== '' ? $pondok['kota'].', ' : '' }}{{ ($surat->diterbitkan_pada ?? now())->translatedFormat('j F Y') }}<br>
            Bimbingan Konseling
            <div class="ruang"></div>
            {{ $surat->penerbit?->name ?? '( ........................ )' }}
        </td>
    </tr>
</table>

<p class="kecil" style="margin-top: 6mm">
    @if ($surat->otomatis) Surat ini diterbitkan otomatis oleh sistem karena poin pelanggaran melewati ambang yang ditetapkan pondok. @endif
    Keaslian surat dapat diperiksa melalui kode QR.
</p>
</body>
</html>
