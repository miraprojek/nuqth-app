@php $n = \App\Support\Cbt\SkorCbt::tampil(...); @endphp
<html>
<head>
    <meta charset="utf-8">
    <title>Leger CBT</title>
    @include('dokumen._gaya-akademik')
    <style>@page { margin: 10mm; } table.grid { font-size: 7.5pt; } table.grid th, table.grid td { padding: .8mm 1mm; }</style>
</head>
<body>
@include('dokumen._kop-akademik', ['unitNama' => $leger['kelas']->unit?->nama])
<h1>LEGER NILAI CBT</h1>
<div class="sub">Kelas {{ $leger['kelas']->nama }} · {{ $leger['konteks'] }}</div>
<table class="grid">
    <thead>
    <tr><th rowspan="2" style="width:6mm">No</th><th rowspan="2" style="width:20mm">NIS</th><th rowspan="2">Nama</th>@foreach ($leger['kolom'] as $k)<th>{{ $k['kode'] }}</th>@endforeach<th rowspan="2" style="width:14mm">Jumlah</th><th rowspan="2" style="width:12mm">Rata</th></tr>
    <tr>@foreach ($leger['kolom'] as $k)<th class="kecil">{{ $k['kkm'] }}</th>@endforeach</tr>
    </thead>
    <tbody>
    @foreach ($leger['baris'] as $i => $b)
        <tr>
            <td class="tengah">{{ $i + 1 }}</td><td>{{ $b['nis'] }}</td><td>{{ $b['nama'] }}</td>
            @foreach ($leger['kolom'] as $k)
                @php $v = $b['nilai'][$k['id']]; $belum = $v !== null && $v < $k['kkm']; @endphp
                <td class="angka {{ $belum ? 'belum' : '' }}">{{ $n($v) }}{{ $belum ? '✗' : '' }}</td>
            @endforeach
            <td class="angka">{{ $n($b['jumlah']) }}</td><td class="angka"><strong>{{ $n($b['rata']) }}</strong></td>
        </tr>
    @endforeach
    </tbody>
</table>
<p class="kecil">Keterangan: @foreach ($leger['kolom'] as $k)<strong>{{ $k['kode'] }}</strong> = {{ $k['judul'] }}@if (! $loop->last); @endif @endforeach · Baris kedua header = KKM · ✗ = belum tuntas · — = belum ada nilai.</p>
<p class="kecil">Dicetak {{ now()->translatedFormat('d F Y H.i') }}</p>
</body>
</html>
