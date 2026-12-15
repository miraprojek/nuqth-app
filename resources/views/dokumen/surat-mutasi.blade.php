<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>Surat Mutasi — {{ $mutasi->nomor_surat }}</title>
@include('dokumen._gaya')
</head>
<body>
@include('dokumen._kop')

<h1>SURAT KETERANGAN {{ mb_strtoupper($mutasi->jenis->getLabel()) }}</h1>
<p class="tengah">Nomor: {{ $mutasi->nomor_surat }}</p>

<p>Yang bertanda tangan di bawah ini menerangkan bahwa:</p>

<table class="data">
    <tr><td class="l">Nama</td><td>{{ $santri->nama }}</td></tr>
    <tr><td class="l">NIS / NISN</td><td>{{ $santri->nis }} / {{ $santri->nisn ?? '—' }}</td></tr>
    <tr><td class="l">Tempat, tanggal lahir</td><td>{{ $santri->tempat_lahir ?? '—' }}, {{ $santri->tanggal_lahir?->translatedFormat('j F Y') ?? '—' }}</td></tr>
    <tr><td class="l">Jenis kelamin</td><td>{{ $santri->jk->getLabel() }}</td></tr>
</table>

<p>
@switch($mutasi->jenis->value)
    @case('masuk')
        telah diterima sebagai {{ mb_strtolower(istilah('santri')) }} {{ $mutasi->unitTujuan?->nama ?? $pondok['nama'] }}
        terhitung sejak {{ $mutasi->tanggal->translatedFormat('j F Y') }}@if ($mutasi->sekolah_asal), pindahan dari {{ $mutasi->sekolah_asal }}@endif.
        @break
    @case('keluar')
        telah keluar dari {{ $mutasi->unitAsal?->nama ?? $pondok['nama'] }}
        terhitung sejak {{ $mutasi->tanggal->translatedFormat('j F Y') }}@if ($mutasi->sekolah_tujuan) dan pindah ke {{ $mutasi->sekolah_tujuan }}@endif.
        @break
    @default
        telah pindah dari {{ $mutasi->unitAsal?->nama ?? '—' }} ke {{ $mutasi->unitTujuan?->nama ?? '—' }}
        di lingkungan {{ $pondok['nama'] }} terhitung sejak {{ $mutasi->tanggal->translatedFormat('j F Y') }}.
@endswitch
</p>

<p>Alasan: {{ $mutasi->alasan }}</p>

<p>Demikian surat keterangan ini dibuat untuk dipergunakan sebagaimana mestinya.</p>

<div class="ttd">
    {{ $pondok['kota'] !== '' ? $pondok['kota'].', ' : '' }}{{ $mutasi->tanggal->translatedFormat('j F Y') }}<br>
    {{ $penandatangan ? 'Kepala Unit' : istilah('mudir') }}
    <div class="ruang"></div>
    {{ $penandatangan ?? '( ................................ )' }}
</div>
</body>
</html>
