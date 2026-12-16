<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>{{ $data['judul'] }}</title>
@include('dokumen._gaya')
<style>
    @page { margin: 12mm; }
    table.grid td.angka, table.grid th.angka { text-align: right; font-variant-numeric: tabular-nums; }
    .rendah { color: #B91C1C; font-weight: bold; }
</style>
</head>
<body>
<h1>{{ mb_strtoupper($data['judul']) }}</h1>
<p class="tengah kecil">{{ $pondok['nama'] }} · {{ $data['periode'] }}</p>

<table class="grid">
    <thead>
        <tr>
            <th>No</th>
            @foreach ($kolom as [$kunci, $judul])
                <th @class(['angka' => ! in_array($kunci, ['nis', 'nama', 'unit', 'kelas'], true)])>{{ $judul }}</th>
            @endforeach
        </tr>
    </thead>
    <tbody>
        @forelse ($data['baris'] as $i => $b)
            <tr>
                <td>{{ $i + 1 }}</td>
                @foreach ($kolom as [$kunci, $judul])
                    @if ($kunci === 'persen')
                        <td class="angka {{ $b['persen'] !== null && $b['persen'] < 85 ? 'rendah' : '' }}">{{ $b['persen'] === null ? '—' : number_format($b['persen'], 1, ',', '.').'%' }}</td>
                    @else
                        <td @class(['angka' => ! in_array($kunci, ['nis', 'nama', 'unit', 'kelas'], true)])>{{ $b[$kunci] ?? '' }}</td>
                    @endif
                @endforeach
            </tr>
        @empty
            <tr><td colspan="{{ count($kolom) + 1 }}">Tidak ada data.</td></tr>
        @endforelse
    </tbody>
</table>

<p class="kecil">Hari efektif mengikuti hari sekolah & kalender akademik. Hari tanpa catatan dihitung "belum tercatat", bukan alpa.
% Hadir = (hadir + dispensasi) ÷ hari tercatat. Dicetak {{ now()->translatedFormat('j F Y H:i') }}.</p>
</body>
</html>
