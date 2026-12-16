<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>{{ $judul }}</title>
@include('dokumen._gaya')
<style>
    @page { margin: 14mm 14mm 14mm; }
    .nq-lap-tabel { width: 100%; border-collapse: collapse; font-size: 8.5pt; }
    .nq-lap-tabel th { text-align: left; background: #F3F5F4; padding: 1.2mm 1.5mm; border-bottom: 1px solid #DDE5E1; }
    .nq-lap-tabel td { padding: 0.9mm 1.5mm; border-bottom: 0.5px solid #DDE5E1; vertical-align: top; }
    .nq-lap-n { text-align: right; white-space: nowrap; }
    .nq-lap-kelompok td { font-weight: bold; background: #F3F5F4; }
    .nq-lap-total td { font-weight: bold; border-top: 1.2px solid #161A19; }
    .nq-lap-indent { padding-left: 5mm !important; }
    .nq-lap-kode { color: #5A6863; font-size: 7.5pt; }
    .nq-lap-cek { margin-top: 4mm; font-size: 8pt; }
    .nq-lencana { font-weight: bold; }
    .nq-l-hijau { color: #166534; } .nq-l-merah { color: #B91C1C; } .nq-l-biru { color: #1E40AF; }
</style>
</head>
<body>
<h1>{{ mb_strtoupper($judul) }}</h1>
<p class="tengah kecil">{{ $pondok['nama'] }} · {{ $filter->label() }}</p>
<p class="tengah kecil">Dalam rupiah · disusun mengikuti ISAK 35 (entitas berorientasi nonlaba)</p>

@include('keuangan.laporan', ['jenis' => $jenis, 'd' => $d, 'filter' => $filter])

<p class="kecil" style="margin-top:6mm">Dicetak {{ now()->translatedFormat('j F Y H:i') }} dari NUQTH APP. Angka dihitung langsung dari jurnal terposting.</p>
</body>
</html>
