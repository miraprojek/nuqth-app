<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>{{ $judul }}</title>
@include('dokumen._gaya')
<style>
    @page { margin: 14mm 14mm 14mm; }
    .nq-lap-tabel { width: 100%; border-collapse: collapse; font-size: 8.5pt; }
    .nq-lap-tabel th { text-align: left; background: #ecfdf5; padding: 1.2mm 1.5mm; border-bottom: 1px solid #a7f3d0; }
    .nq-lap-tabel td { padding: 0.9mm 1.5mm; border-bottom: 0.5px solid #e2e8f0; vertical-align: top; }
    .nq-lap-n { text-align: right; white-space: nowrap; }
    .nq-lap-kelompok td { font-weight: bold; background: #f1f5f9; }
    .nq-lap-total td { font-weight: bold; border-top: 1.2px solid #0f172a; }
    .nq-lap-indent { padding-left: 5mm !important; }
    .nq-lap-kode { color: #475569; font-size: 7.5pt; }
    .nq-lap-cek { margin-top: 4mm; font-size: 8pt; }
    .nq-lencana { font-weight: bold; }
    .nq-l-hijau { color: #166534; } .nq-l-merah { color: #991b1b; } .nq-l-biru { color: #075985; }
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
