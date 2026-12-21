@php $n = \App\Support\Cbt\SkorCbt::tampil(...); @endphp
<html>
<head>
    <meta charset="utf-8">
    <title>Rekap Nilai CBT</title>
    @include('dokumen._gaya-akademik')
</head>
<body>
@foreach ($rekap['rombel'] as $r)
    <div class="halaman">
        @include('dokumen._kop-akademik', ['unitNama' => $ujian->unit?->nama])
        <h1>REKAP NILAI CBT</h1>
        <div class="sub">{{ $ujian->judul }} · {{ $ujian->mapel->nama }} · Kelas {{ $r['kelas'] }}@if ($ujian->event) · {{ $ujian->event->nama }}@endif · KKM {{ $rekap['kkm'] }}</div>
        <table class="grid">
            <thead><tr>
                <th style="width:7mm">No</th><th style="width:28mm">{{ $ujian->event ? 'No. peserta' : 'NIS' }}</th><th>Nama</th><th style="width:10mm">Sesi</th>
                <th style="width:17mm">Objektif</th><th style="width:17mm">Uraian</th><th style="width:15mm">Nilai</th><th style="width:30mm">Keterangan</th>
            </tr></thead>
            <tbody>
            @foreach ($r['baris'] as $i => $b)
                <tr>
                    <td class="tengah">{{ $i + 1 }}</td>
                    <td style="white-space:nowrap">{{ $ujian->event ? $b['nomor'] : $b['nis'] }}</td>
                    <td>{{ $b['nama'] }}</td>
                    <td class="tengah">{{ $b['sesi'] }}</td>
                    <td class="angka">{{ $n($b['objektif']) }}</td>
                    <td class="angka">{{ $n($b['esai']) }}</td>
                    <td class="angka"><strong>{{ $n($b['nilai']) }}</strong></td>
                    <td class="{{ $b['nilai'] === null ? 'kecil' : ($b['nilai'] >= $rekap['kkm'] ? 'tuntas' : 'belum') }}">{{ $b['menunggu'] ? 'Menunggu koreksi' : ($b['nilai'] === null ? $b['status'] : ($b['nilai'] >= $rekap['kkm'] ? 'Tuntas' : 'Belum tuntas')) }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
        <p class="kecil">Dinilai {{ $r['dinilai'] }} dari {{ count($r['baris']) }} peserta · Rata-rata {{ $n($r['rata']) }} · Tertinggi {{ $n($r['tertinggi']) }} · Terendah {{ $n($r['terendah']) }} · Tuntas {{ $r['tuntas'] }}</p>
        <p class="kecil">Dicetak {{ now()->translatedFormat('d F Y H.i') }}</p>
    </div>
@endforeach
</body>
</html>
