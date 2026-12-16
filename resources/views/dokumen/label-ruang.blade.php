<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>Label QR Lapor Kerusakan</title>
@include('dokumen._gaya')
<style>
    @page { margin: 10mm; }
    body { color: #161A19; }
    table.grid { width: 100%; border-collapse: separate; border-spacing: 4mm; }
    td.label { width: 50%; border: 1.5px solid #0B5D4B; border-radius: 3mm; padding: 4mm; text-align: center; vertical-align: top; }
    .judul { font-size: 11pt; font-weight: bold; color: #0B5D4B; }
    .ruang { font-size: 15pt; font-weight: bold; margin: 1.5mm 0; }
    .kecil { font-size: 7.5pt; color: #5A6863; word-break: break-all; }
</style>
</head>
<body>
<table class="grid">
    @foreach (array_chunk($ruang, 2) as $baris)
        <tr>
            @foreach ($baris as $r)
                <td class="label">
                    <div class="judul">Ada yang rusak? Laporkan di sini</div>
                    <div class="ruang">{{ $r['nama'] }}</div>
                    <div class="kecil">{{ $r['kode'] }}@if ($r['gedung']) · {{ $r['gedung'] }}@endif</div>
                    <img src="{{ $r['qr'] }}" alt="" style="width: 42mm; height: 42mm; margin: 2mm 0">
                    <div class="kecil">Pindai dengan kamera HP — boleh tanpa nama.<br>{{ $r['url'] }}</div>
                    <div class="kecil" style="margin-top: 1mm">{{ $pondok['nama'] }}</div>
                </td>
            @endforeach
            @if (count($baris) === 1)<td></td>@endif
        </tr>
    @endforeach
</table>
</body>
</html>
