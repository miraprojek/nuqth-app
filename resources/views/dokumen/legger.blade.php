@php
    use App\Enums\Semester;
@endphp
<html>
<head>
    <meta charset="utf-8">
    <title>Legger</title>
    @include('dokumen._gaya-akademik')
    <style>
        @page { margin: 10mm 10mm 10mm; }
        table.grid { font-size: 7.5pt; }
        table.grid th, table.grid td { padding: .8mm 1mm; }
        table.grid th.mapel { width: 10mm; }
    </style>
</head>
<body>
@include('dokumen._kop-akademik', ['unitNama' => $kelas->unit?->nama])
<h1>LEGGER NILAI</h1>
<div class="sub">Kelas {{ $kelas->nama }} · Tahun Ajaran {{ $rekap['tahun_ajaran']->nama }} · Semester {{ $rekap['semester']->getLabel() }}
    @unless ($rekap['semua_final']) · <span class="belum">DRAF — sebagian nilai belum final</span> @endunless
</div>

<table class="grid">
    <thead>
    <tr>
        <th rowspan="2" style="width:6mm">No</th>
        <th rowspan="2" style="width:16mm">NIS</th>
        <th rowspan="2">Nama</th>
        @foreach ($rekap['mapel'] as $m)
            <th class="mapel">{{ $m['kode'] }}</th>
        @endforeach
        <th rowspan="2" style="width:12mm">Jumlah</th>
        <th rowspan="2" style="width:11mm">Rata</th>
        <th rowspan="2" style="width:8mm">Rank</th>
        <th rowspan="2" style="width:10mm">Belum tuntas</th>
        <th colspan="3">Absen</th>
    </tr>
    <tr>
        @foreach ($rekap['mapel'] as $m)
            <th class="mapel kecil">{{ $m['kkm'] }}</th>
        @endforeach
        <th style="width:6mm">S</th><th style="width:6mm">I</th><th style="width:6mm">A</th>
    </tr>
    </thead>
    <tbody>
    @foreach ($rekap['santri'] as $i => $s)
        @php($belum = count(array_filter($s['nilai'], fn ($n) => $n['tuntas'] === false)))
        <tr>
            <td class="tengah">{{ $i + 1 }}</td>
            <td>{{ $s['nis'] }}</td>
            <td>{{ $s['nama'] }}</td>
            @foreach ($rekap['mapel'] as $m)
                @php($n = $s['nilai'][$m['mapel_kelas_id']] ?? null)
                <td class="angka {{ ($n['tuntas'] ?? null) === false ? 'belum' : '' }}">
                    {{ ($n['nilai'] ?? null) === null ? '—' : number_format((float) $n['nilai'], 0) }}{{ ($n['tuntas'] ?? null) === false ? '✗' : '' }}
                </td>
            @endforeach
            <td class="angka">{{ number_format((float) $s['jumlah'], 0) }}</td>
            <td class="angka">{{ $s['rata'] === null ? '—' : number_format((float) $s['rata'], 2, ',', '.') }}</td>
            <td class="angka">{{ $s['peringkat'] ?? '—' }}</td>
            <td class="angka {{ $belum > 0 ? 'belum' : 'tuntas' }}">{{ $belum }}</td>
            <td class="angka">{{ $s['kehadiran']['sakit'] }}</td>
            <td class="angka">{{ $s['kehadiran']['izin'] }}</td>
            <td class="angka">{{ $s['kehadiran']['alpa'] }}</td>
        </tr>
    @endforeach
    </tbody>
</table>

<p class="kecil">
    Keterangan mapel:
    @foreach ($rekap['mapel'] as $m)
        <strong>{{ $m['kode'] }}</strong> = {{ $m['nama'] }}@if (! $loop->last); @endif
    @endforeach
    · Baris kedua header = KKM · ✗ = belum tuntas KKM.
</p>
<p class="kecil">Dicetak {{ now()->translatedFormat('d F Y H:i') }}</p>
</body>
</html>
