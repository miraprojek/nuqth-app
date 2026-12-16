<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>Slip Gaji {{ $s->nomor }}</title>
@include('dokumen._gaya')
@php use App\Accounting\Rupiah; $label = \Illuminate\Support\Carbon::create($s->periode->tahun, $s->periode->bulan, 1)->translatedFormat('F Y'); @endphp
<style>
    @page { margin: 8mm 11mm; }
    body { font-size: 8.5pt; line-height: 1.3; color: #161A19; }
    .kepala { width: 100%; border-bottom: 2px solid #0B5D4B; padding-bottom: 1.5mm; margin-bottom: 2mm; }
    .kepala td { vertical-align: top; }
    .nama-pondok { font-size: 13pt; font-weight: bold; color: #0B5D4B; }
    .judul { font-size: 13pt; font-weight: bold; letter-spacing: 1.5pt; text-align: right; }
    .nomor { font-family: "DejaVu Sans Mono", monospace; text-align: right; }
    table.data td { padding: 0.4mm 1.5mm; }
    table.data td.l { width: 32mm; }
    table.grid { width: 100%; }
    table.grid th, table.grid td { padding: 0.7mm 1.5mm; }
    .n { text-align: right; white-space: nowrap; font-variant-numeric: tabular-nums; }
    .kolom { width: 49%; vertical-align: top; }
    .total td { font-weight: bold; border-top: 1px solid #161A19; }
    .neto { font-size: 13pt; font-weight: bold; border: 1.5px solid #0B5D4B; padding: 1.5mm 3mm; display: inline-block; }
    .terbilang { border: 1px dashed #5A6863; padding: 1.2mm 2mm; font-style: italic; margin: 1.5mm 0; }
</style>
</head>
<body>
<table class="kepala">
    <tr>
        <td>
            <div class="nama-pondok">{{ $pondok['nama'] }}</div>
            <div class="kecil">{{ $pondok['alamat'] }}@if ($pondok['telepon']) · {{ $pondok['telepon'] }}@endif</div>
        </td>
        <td>
            <div class="judul">SLIP GAJI</div>
            <div class="nomor">{{ $s->nomor }}</div>
        </td>
    </tr>
</table>

<table class="data">
    <tr><td class="l">Nama</td><td>: <strong>{{ $s->pegawai?->nama() }}</strong>{{ $s->pegawai?->niy ? ' (NIY '.$s->pegawai->niy.')' : '' }}</td></tr>
    <tr><td class="l">Periode</td><td>: {{ $label }}{{ $s->pegawai?->unit ? ' · '.$s->pegawai->unit->nama : '' }}</td></tr>
    <tr><td class="l">Jam mengajar / hadir</td><td>: {{ $s->jam_mengajar }} jam · {{ $s->hari_hadir }} hari</td></tr>
</table>

<table style="width:100%; margin-top:2mm">
    <tr>
        <td class="kolom">
            <table class="grid">
                <thead><tr><th>Pendapatan</th><th class="n">Jumlah</th></tr></thead>
                <tbody>
                    @foreach ($s->item->where('jenis', 'pendapatan')->sortBy('urutan') as $i)
                        <tr><td>{{ $i->nama }}@if ($i->qty > 1) <span class="kecil">({{ $i->qty }} × {{ Rupiah::format($i->tarif) }})</span>@endif</td><td class="n">{{ Rupiah::format($i->jumlah) }}</td></tr>
                    @endforeach
                    <tr class="total"><td>Total pendapatan</td><td class="n">{{ Rupiah::format($s->bruto) }}</td></tr>
                </tbody>
            </table>
        </td>
        <td style="width:2%"></td>
        <td class="kolom">
            <table class="grid">
                <thead><tr><th>Potongan</th><th class="n">Jumlah</th></tr></thead>
                <tbody>
                    @forelse ($s->item->where('jenis', 'potongan')->sortBy('urutan') as $i)
                        <tr><td>{{ $i->nama }}</td><td class="n">{{ Rupiah::format($i->jumlah) }}</td></tr>
                    @empty
                        <tr><td colspan="2" class="kecil">Tidak ada potongan.</td></tr>
                    @endforelse
                    <tr class="total"><td>Total potongan</td><td class="n">{{ Rupiah::format($s->potongan) }}</td></tr>
                </tbody>
            </table>
        </td>
    </tr>
</table>

<div class="terbilang">Terbilang: {{ $terbilang }}</div>
<table style="width:100%; page-break-inside: avoid">
    <tr>
        <td>Gaji bersih diterima<br><span class="neto">{{ Rupiah::format($s->neto) }}</span></td>
        <td style="width:60mm; text-align:center">
            {{ $pondok['kota'] ? $pondok['kota'].', ' : '' }}{{ now()->translatedFormat('j F Y') }}<br>Bendahara,
            <div style="height:9mm"></div>
            <strong>________________</strong>
        </td>
    </tr>
</table>
<p class="kecil">Slip dibuat oleh sistem NUQTH APP. Bersifat rahasia.</p>
</body>
</html>
