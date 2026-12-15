<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>Kartu Pemilih — {{ $e->judul }}</title>
@include('dokumen._gaya')
<style>
    @page { margin: 8mm; }
    body { color: #0B2824; font-size: 8.5pt; }
    table.grid { width: 100%; border-collapse: separate; border-spacing: 3mm; }
    td.kartu { width: 33%; border: 1px dashed #006D63; padding: 3mm; vertical-align: top; }
    .judul { font-weight: bold; color: #006D63; font-size: 8pt; }
    .nama { font-size: 10pt; font-weight: bold; margin-top: 1mm; }
    .kode { font-family: "DejaVu Sans Mono", monospace; font-size: 15pt; letter-spacing: 2pt; font-weight: bold; margin: 1.5mm 0; }
    .kecil { font-size: 7pt; color: #475569; }
</style>
</head>
<body>
<table class="grid">
    @forelse (array_chunk($kartu, 3) as $baris)
        <tr>
            @foreach ($baris as $k)
                <td class="kartu">
                    <div class="judul">{{ $e->judul }}</div>
                    <div class="nama">{{ $k['nama'] }}</div>
                    @if ($k['kelas'])<div class="kecil">{{ $k['kelas'] }}</div>@endif
                    <div class="kode">{{ $k['kode'] }}</div>
                    <div class="kecil">Buka {{ $url }} lalu masukkan kode ini. Kode hanya berlaku satu kali dan pilihan Anda rahasia.</div>
                </td>
            @endforeach
            @for ($i = count($baris); $i < 3; $i++)<td></td>@endfor
        </tr>
    @empty
        <tr><td>Tidak ada kartu pemilih yang perlu dicetak.</td></tr>
    @endforelse
</table>
</body>
</html>
