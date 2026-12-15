<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>Kwitansi Donasi {{ $d->nomor }}</title>
@include('dokumen._gaya')
@php use App\Accounting\Rupiah; @endphp
<style>
    @page { margin: 8mm 11mm; }
    body { font-size: 9pt; line-height: 1.35; color: #0B2824; }
    .kepala { width: 100%; border-bottom: 2px solid #006D63; padding-bottom: 1.5mm; margin-bottom: 3mm; }
    .kepala td { vertical-align: top; }
    .nama-pondok { font-size: 13pt; font-weight: bold; color: #006D63; }
    .judul { font-size: 13pt; font-weight: bold; letter-spacing: 1.5pt; text-align: right; }
    .nomor { font-family: "DejaVu Sans Mono", monospace; text-align: right; }
    table.data td { padding: 0.6mm 1.5mm; }
    table.data td.l { width: 38mm; }
    .nominal { font-size: 14pt; font-weight: bold; border: 1.5px solid #006D63; padding: 1.5mm 3mm; display: inline-block; font-variant-numeric: tabular-nums; }
    .terbilang { border: 1px dashed #64748b; padding: 1.2mm 2mm; font-style: italic; margin: 2mm 0; }
    .batal { position: absolute; top: 45mm; left: 40mm; font-size: 48pt; color: #dc2626; opacity: .25; transform: rotate(-20deg); font-weight: bold; }
</style>
</head>
<body>
@if (($d->status?->value ?? $d->status) === 'batal')
    <div class="batal">DIBATALKAN</div>
@endif
<table class="kepala">
    <tr>
        <td>
            <div class="nama-pondok">{{ $pondok['nama'] }}</div>
            <div class="kecil">{{ $pondok['alamat'] }}@if ($pondok['telepon']) · {{ $pondok['telepon'] }}@endif</div>
        </td>
        <td>
            <div class="judul">KWITANSI DONASI</div>
            <div class="nomor">{{ $d->nomor }}</div>
        </td>
    </tr>
</table>
<table class="data">
    <tr><td class="l">Telah terima dari</td><td>: <strong>{{ $d->anonim ? 'Hamba Allah' : $d->nama_donatur }}</strong></td></tr>
    <tr><td class="l">Tanggal</td><td>: {{ $d->tanggal->translatedFormat('j F Y') }}{{ $d->akunKas ? ' · '.$d->akunKas->nama : '' }}</td></tr>
    <tr><td class="l">Peruntukan</td><td>: {{ $d->kampanye?->nama ?? 'Infak umum' }} ({{ $d->dana->getLabel() }})</td></tr>
    @if ($d->keterangan)<tr><td class="l">Keterangan</td><td>: {{ $d->keterangan }}</td></tr>@endif
</table>
<div class="terbilang">Terbilang: {{ $terbilang }}</div>
<table style="width:100%; margin-top:2mm">
    <tr>
        <td><span class="nominal">{{ Rupiah::format($d->jumlah) }}</span><br><span class="kecil">Jazakumullahu khairan. Semoga menjadi amal jariyah.</span></td>
        <td style="width:60mm; text-align:center">
            {{ $pondok['kota'] ? $pondok['kota'].', ' : '' }}{{ $d->tanggal->translatedFormat('j F Y') }}<br>Penerima,
            <div style="height:9mm"></div>
            <strong>Bendahara</strong>
        </td>
    </tr>
</table>
</body>
</html>
