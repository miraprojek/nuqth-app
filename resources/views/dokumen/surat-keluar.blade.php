<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>Surat {{ $surat->nomor ?? 'Draf' }}</title>
@include('dokumen._gaya-akademik')
<style>
    .qr { float: right; width: 24mm; height: 24mm; margin-left: 3mm; text-align: center; }
    .isi { white-space: pre-line; text-align: justify; margin-top: 5mm; line-height: 1.55; }
    .batal { position: absolute; top: 90mm; left: 25mm; font-size: 46pt; color: #B91C1C; opacity: .22; transform: rotate(-20deg); font-weight: bold; }
</style>
</head>
<body>
@include('dokumen._kop-akademik', ['unitNama' => null])

@if ($surat->status->value === 'draf')
    <div class="draf">DRAF</div>
@elseif ($surat->status->value === 'dibatalkan')
    <div class="batal">DIBATALKAN</div>
@endif

@if ($qr)
    <div class="qr"><img src="{{ $qr }}" alt="" style="width: 22mm; height: 22mm"><div class="kecil">{{ $surat->kode_verifikasi }}</div></div>
@endif
<table class="data" style="width: 70%">
    <tr><td class="l">Nomor</td><td>: {{ $surat->nomor ?? '(belum terbit)' }}</td></tr>
    <tr><td class="l">Tanggal</td><td>: {{ $surat->tanggal->translatedFormat('j F Y') }}</td></tr>
    <tr><td class="l">Perihal</td><td>: <strong>{{ $surat->perihal }}</strong></td></tr>
    <tr><td class="l">Kepada</td><td>: {{ $surat->tujuan }}</td></tr>
</table>

<div class="isi">{{ $surat->isi }}</div>

<table class="ttd">
    <tr>
        <td></td>
        <td>
            {{ $pondok['kota'] !== '' ? $pondok['kota'].', ' : '' }}{{ $surat->tanggal->translatedFormat('j F Y') }}<br>
            {{ $surat->penandatangan_jabatan ?: istilah('mudir') }}
            <div class="ruang"></div>
            {{ $surat->penandatangan_nama ?: '( ........................ )' }}
        </td>
    </tr>
</table>

@if ($qr)
    <p class="kecil" style="margin-top: 6mm">Keaslian surat ini dapat diperiksa dengan memindai kode QR atau membuka halaman verifikasi dan memasukkan kode {{ $surat->kode_verifikasi }}.</p>
@endif
</body>
</html>
