<html>
<head>
    <meta charset="utf-8">
    <title>Surat Keterangan Lulus</title>
    @include('dokumen._gaya-akademik')
    <style>
        .nomor { text-align: center; font-size: 9pt; margin-bottom: 5mm; }
        .lulus { text-align: center; margin: 4mm 0; }
        .lulus span { display: inline-block; border: 2px solid #006D63; color: #006D63; font-size: 16pt; font-weight: bold; letter-spacing: 6pt; padding: 1.5mm 8mm; }
        .qr { width: 30mm; text-align: center; vertical-align: top; }
        .qr img { width: 28mm; height: 28mm; }
        .dicabut { position: fixed; top: 110mm; left: 0; right: 0; text-align: center; font-size: 48pt; color: #DC2626; opacity: .18; font-weight: bold; }
    </style>
</head>
<body>
@php($d = $skl->data ?? [])
@if ($skl->status === \App\Enums\StatusSkl::Dicabut)
    <div class="dicabut">DICABUT</div>
@endif
@include('dokumen._kop-akademik', ['unitNama' => $d['unit']['nama'] ?? null])
<h1>SURAT KETERANGAN LULUS</h1>
<div class="nomor">Nomor: {{ $skl->nomor }}</div>

<p>Yang bertanda tangan di bawah ini, {{ $d['unit']['jabatan_kepala'] ?? 'Kepala' }} {{ $d['unit']['nama'] ?? '' }}{{ ! empty($d['unit']['npsn']) ? ' (NPSN '.$d['unit']['npsn'].')' : '' }}, menerangkan bahwa:</p>
<table class="data" style="margin: 2mm 0 2mm 8mm; width: auto">
    <tr><td class="l">Nama</td><td>: <strong>{{ $d['santri']['nama'] ?? '' }}</strong></td></tr>
    <tr><td class="l">Tempat, tanggal lahir</td><td>: {{ $d['santri']['ttl'] ?? '—' }}</td></tr>
    <tr><td class="l">NIS / NISN</td><td>: {{ $d['santri']['nis'] ?? '' }} / {{ $d['santri']['nisn'] ?? '—' }}</td></tr>
    <tr><td class="l">Tahun ajaran</td><td>: {{ $d['tahun_ajaran'] ?? '' }}</td></tr>
</table>
<p>berdasarkan hasil rapat dewan guru dan kriteria kelulusan satuan pendidikan, dinyatakan:</p>
<div class="lulus"><span>LULUS</span></div>

@if (! empty($d['mapel']))
    <table class="grid" style="margin-top: 2mm">
        <thead><tr><th style="width:8mm">No</th><th>Mata Pelajaran</th><th style="width:22mm">Nilai</th></tr></thead>
        <tbody>
        @foreach ($d['mapel'] as $i => $m)
            <tr><td class="tengah">{{ $i + 1 }}</td><td>{{ $m['nama'] }}</td><td class="angka">{{ $m['nilai'] === null ? '—' : number_format((float) $m['nilai'], 2, ',', '.') }}</td></tr>
        @endforeach
        <tr><td colspan="2" class="kanan"><strong>Rata-rata</strong></td><td class="angka"><strong>{{ number_format((float) $skl->rata_rata, 2, ',', '.') }}</strong></td></tr>
        </tbody>
    </table>
@endif

<table style="width:100%; margin-top:8mm">
    <tr>
        <td class="qr">
            <img src="{{ $qr }}" alt="QR verifikasi">
            <div class="kecil">Pindai untuk verifikasi<br><strong>{{ $skl->kode_verifikasi }}</strong></div>
        </td>
        <td style="text-align:center; vertical-align:top">
            {{ $pondok['kota'] ? $pondok['kota'].', ' : '' }}{{ $skl->tanggal_lulus?->translatedFormat('d F Y') }}<br>
            {{ $d['unit']['jabatan_kepala'] ?? 'Kepala' }}
            <div style="height:20mm"></div>
            <strong>{{ $d['unit']['kepala'] ?? '................................' }}</strong>
        </td>
    </tr>
</table>
<p class="kecil" style="margin-top:6mm">Keaslian dokumen ini dapat diperiksa di {{ $skl->urlVerifikasi() }}</p>
</body>
</html>
