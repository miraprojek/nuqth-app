<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>Surat Izin — {{ $izin->nomor }}</title>
@include('dokumen._gaya')
<style>
    @page { margin: 12mm 12mm 10mm; }
    .qr { float: right; width: 24mm; height: 24mm; margin-left: 3mm; }
    .kolom-ttd { width: 100%; margin-top: 8mm; }
    .kolom-ttd td { width: 50%; text-align: center; vertical-align: top; font-size: 8.5pt; }
    .kolom-ttd .ruang { height: 15mm; }
</style>
</head>
<body>
@include('dokumen._kop')

<img class="qr" src="{{ $qr }}" alt="">
<h1>SURAT IZIN {{ mb_strtoupper($izin->jenis->getLabel()) }}</h1>
<p class="tengah">Nomor: {{ $izin->nomor }}</p>

<p>Diberikan izin kepada:</p>
<table class="data">
    <tr><td class="l">Nama</td><td>{{ $santri->nama }}</td></tr>
    <tr><td class="l">NIS / Kelas</td><td>{{ $santri->nis }} / {{ $santri->kelas?->nama ?? '—' }}</td></tr>
    <tr><td class="l">Keperluan</td><td>{{ $izin->keperluan }}</td></tr>
    @if ($izin->tujuan)<tr><td class="l">Tujuan</td><td>{{ $izin->tujuan }}</td></tr>@endif
    @if ($izin->penjemput)<tr><td class="l">Penjemput</td><td>{{ $izin->penjemput }}</td></tr>@endif
    <tr><td class="l">Berlaku</td><td>{{ $izin->mulai->translatedFormat('l, j F Y H:i') }}</td></tr>
    <tr><td class="l">Wajib kembali</td><td><strong>{{ $izin->rencana_kembali->translatedFormat('l, j F Y H:i') }}</strong></td></tr>
</table>

<p class="kecil">Surat ini wajib ditunjukkan kepada petugas saat keluar dan kembali. Keterlambatan lebih dari
{{ (int) pengaturan('absensi.toleransi_kembali_menit', 15) }} menit dicatat sebagai pelanggaran.</p>

<table class="kolom-ttd">
    <tr>
        <td>Petugas keamanan<div class="ruang"></div>( ........................ )</td>
        <td>
            {{ $pondok['kota'] !== '' ? $pondok['kota'].', ' : '' }}{{ ($izin->diputuskan_pada ?? now())->translatedFormat('j F Y') }}<br>
            Yang memberi izin
            <div class="ruang"></div>
            {{ $izin->pemutus?->name ?? '( ........................ )' }}
        </td>
    </tr>
</table>
</body>
</html>
