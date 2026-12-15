<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>Kwitansi {{ $p->nomor }}</title>
@include('dokumen._gaya')
@php use App\Accounting\Rupiah; @endphp
<style>
    @page { margin: 8mm 11mm; }
    body { font-size: 8.5pt; line-height: 1.3; }
    table.data td { padding: 0.4mm 1.5mm; }
    table.data td.l { width: 38mm; }
    table.grid th, table.grid td { padding: 0.8mm 1.5mm; }
    table.grid th.n, table.grid td.n { text-align: right; }
    .kepala { width: 100%; border-bottom: 2px solid #065f46; padding-bottom: 1.5mm; margin-bottom: 2mm; }
    .kepala td { vertical-align: top; }
    .nama-pondok { font-size: 13pt; font-weight: bold; color: #065f46; }
    .judul { font-size: 14pt; font-weight: bold; letter-spacing: 2pt; text-align: right; }
    .nomor { font-family: "DejaVu Sans Mono", monospace; text-align: right; }
    .terbilang { border: 1px dashed #64748b; padding: 1.2mm 2mm; font-style: italic; margin: 1.5mm 0; }
    .nominal { font-size: 14pt; font-weight: bold; border: 1.5px solid #0f172a; padding: 1.5mm 3mm; display: inline-block; }
    .n { text-align: right; white-space: nowrap; }
    .batal { position: absolute; top: 45mm; left: 40mm; font-size: 48pt; color: #dc2626; opacity: .25; transform: rotate(-20deg); font-weight: bold; }
</style>
</head>
<body>
@if ($p->status === \App\Models\Pembayaran::BATAL)
    <div class="batal">DIBATALKAN</div>
@endif
<table class="kepala">
    <tr>
        <td>
            <div class="nama-pondok">{{ $pondok['nama'] }}</div>
            <div class="kecil">{{ $pondok['alamat'] }}@if ($pondok['telepon']) · {{ $pondok['telepon'] }}@endif</div>
        </td>
        <td>
            <div class="judul">KWITANSI</div>
            <div class="nomor">{{ $p->nomor }}</div>
        </td>
    </tr>
</table>

<table class="data">
    <tr><td class="l">Telah terima dari</td><td>: {{ $p->penyetor ?: istilah('wali').' '.$p->santri?->nama }}</td></tr>
    <tr><td class="l">Untuk {{ mb_strtolower(istilah('santri')) }}</td><td>: <strong>{{ $p->santri?->nama }}</strong> (NIS {{ $p->santri?->nis }}{{ $p->santri?->kelas ? ' · '.$p->santri->kelas->nama : '' }})</td></tr>
    <tr><td class="l">Tanggal</td><td>: {{ $p->tanggal->translatedFormat('j F Y') }} · {{ $p->metode->getLabel() }}{{ $p->akunKas ? ' ke '.$p->akunKas->nama : '' }}</td></tr>
</table>

<div class="terbilang">Terbilang: {{ $terbilang }}</div>

<table class="grid">
    <thead><tr><th>Pembayaran untuk</th><th class="n">Jumlah</th></tr></thead>
    <tbody>
        @foreach ($p->alokasi as $a)
            <tr><td>{{ $a->tagihan?->judul() }} <span class="kecil">({{ $a->tagihan?->nomor }})</span></td><td class="n">{{ Rupiah::format($a->jumlah) }}</td></tr>
        @endforeach
        @if ($p->titipan > 0)
            <tr><td>Kelebihan bayar — disimpan sebagai saldo titipan</td><td class="n">{{ Rupiah::format($p->titipan) }}</td></tr>
        @endif
        @if ($p->kode_unik > 0)
            <tr><td>Kode unik transfer</td><td class="n">{{ Rupiah::format($p->kode_unik) }}</td></tr>
        @endif
    </tbody>
</table>

<table style="width:100%; margin-top:2.5mm; page-break-inside: avoid">
    <tr>
        <td><span class="nominal">{{ Rupiah::format($p->jumlah_diterima) }}</span></td>
        <td style="width:60mm; text-align:center">
            {{ $pondok['kota'] ? $pondok['kota'].', ' : '' }}{{ $p->tanggal->translatedFormat('j F Y') }}<br>Penerima,
            <div style="height:9mm"></div>
            <strong>{{ $p->penerima?->name ?? 'Bendahara' }}</strong>
        </td>
    </tr>
</table>
<p class="kecil">Kwitansi dibuat oleh sistem; sah tanpa tanda tangan basah bila nomor tercatat di NUQTH APP.</p>
</body>
</html>
