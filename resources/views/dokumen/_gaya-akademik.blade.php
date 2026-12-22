{{-- Gaya cetak dokumen akademik (rapor, legger, SKL, kartu ujian) — palet NUQTH (SPEC §15A), aman untuk dompdf. --}}
<style>
    {{-- Font Arab dari FontArab::berkas(): Traditional Arabic bila tersedia, selain itu Amiri (D-165). Semua kelas .ar memakai keluarga "Arab Dokumen". --}}
    @php($arabTrad = $fontArab['tradisional'] ?? false)
    @font-face { font-family: "Arab Dokumen"; font-weight: normal; src: url("{{ $fontArab['regular'] }}") format("truetype"); }
    @font-face { font-family: "Arab Dokumen"; font-weight: bold; src: url("{{ $fontArab['bold'] }}") format("truetype"); }
    @font-face { font-family: "JetBrains Mono"; font-weight: normal; src: url("{{ str_replace('\\', '/', resource_path('fonts/JetBrainsMono-Regular.ttf')) }}") format("truetype"); }
    @font-face { font-family: "JetBrains Mono"; font-weight: bold; src: url("{{ str_replace('\\', '/', resource_path('fonts/JetBrainsMono-Bold.ttf')) }}") format("truetype"); }
    @page { margin: 14mm 15mm 14mm; }
    body { font-family: "DejaVu Sans", sans-serif; font-size: 9pt; color: #161A19; line-height: 1.4; }
    .kop { width: 100%; border-bottom: 2px solid #0B5D4B; padding-bottom: 2.5mm; margin-bottom: 4mm; }
    .kop-logo { width: 20mm; vertical-align: middle; }
    .kop-logo img { width: 17mm; height: 17mm; }
    .kop-teks { text-align: center; vertical-align: middle; }
    .kop-yayasan { font-size: 8.5pt; letter-spacing: .4pt; color: #5A6863; }
    .kop-nama { font-size: 14pt; font-weight: bold; color: #0B5D4B; }
    .kop-alamat { font-size: 7.5pt; color: #5A6863; }
    .garis-emas { height: 0; border-top: 1px solid #C9A227; margin: -3.4mm 0 4mm; }
    h1 { font-size: 12.5pt; text-align: center; margin: 0 0 1mm; letter-spacing: .6pt; color: #161A19; }
    .sub { text-align: center; font-size: 8.5pt; color: #5A6863; margin-bottom: 4mm; }
    h2 { font-size: 9.5pt; margin: 4mm 0 1.5mm; color: #0B5D4B; }
    table.data { width: 100%; border-collapse: collapse; }
    table.data td { padding: .6mm 1.2mm; vertical-align: top; }
    table.data td.l { width: 32mm; color: #5A6863; }
    table.grid { width: 100%; border-collapse: collapse; font-size: 8.5pt; }
    table.grid th, table.grid td { border: 1px solid #DDE5E1; padding: 1.2mm 1.5mm; vertical-align: middle; }
    table.grid th { background: #F3F5F4; color: #161A19; font-weight: bold; text-align: center; }
    table.grid tr.kelompok td { background: #F3F5F4; font-weight: bold; color: #0B5D4B; }
    .angka { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
    .tengah { text-align: center; }
    .kanan { text-align: right; }
    .kecil { font-size: 7.5pt; color: #5A6863; }
    .tuntas { color: #166534; font-weight: bold; }
    .belum { color: #B91C1C; font-weight: bold; }
    .ar { font-family: "Arab Dokumen", "DejaVu Sans"; font-size: {{ $arabTrad ? '15pt' : '14pt' }}; line-height: {{ $arabTrad ? '1.9' : '2' }}; }
    .ar-kecil { font-family: "Arab Dokumen", "DejaVu Sans"; font-size: {{ $arabTrad ? '13pt' : '12pt' }}; line-height: 1.8; }
    .ttd { width: 100%; margin-top: 8mm; }
    .ttd td { width: 50%; text-align: center; vertical-align: top; }
    .ttd .ruang { height: 18mm; }
    .draf { position: fixed; top: 95mm; left: 0; right: 0; text-align: center; font-size: 60pt; color: #B91C1C; opacity: .12; font-weight: bold; letter-spacing: 8pt; }
    /* QR verifikasi dokumen (Tahap 12D-1, D-164) */
    table.qr-verif { border-collapse: collapse; border: 1px solid #DDE5E1; }
    table.qr-verif td { padding: 1.5mm 2mm; vertical-align: middle; }
    table.qr-verif img { width: 17mm; height: 17mm; }
    .qr-kode { font-family: "JetBrains Mono", "DejaVu Sans Mono", monospace; font-size: 7.5pt; font-weight: bold; color: #161A19; }
    .qr-teks { font-size: 7pt; color: #5A6863; line-height: 1.35; }
    .qr-lencana { background: #0B5D4B; color: #FFFFFF; font-size: 6.8pt; font-weight: bold; padding: 1mm 2.4mm; border-radius: 1.2mm; white-space: nowrap; }
    .halaman { page-break-after: always; }
    .halaman:last-child { page-break-after: auto; }
</style>
