{{-- Gaya cetak dokumen akademik (rapor, legger, SKL, kartu ujian) — palet NUQTH (SPEC §15A), aman untuk dompdf. --}}
<style>
    @font-face { font-family: "Amiri"; font-weight: normal; src: url("{{ $fontArab['regular'] }}") format("truetype"); }
    @font-face { font-family: "Amiri"; font-weight: bold; src: url("{{ $fontArab['bold'] }}") format("truetype"); }
    @page { margin: 14mm 15mm 14mm; }
    body { font-family: "DejaVu Sans", sans-serif; font-size: 9pt; color: #0B2824; line-height: 1.4; }
    .kop { width: 100%; border-bottom: 2px solid #006D63; padding-bottom: 2.5mm; margin-bottom: 4mm; }
    .kop-logo { width: 20mm; vertical-align: middle; }
    .kop-logo img { width: 17mm; height: 17mm; }
    .kop-teks { text-align: center; vertical-align: middle; }
    .kop-yayasan { font-size: 8.5pt; letter-spacing: .4pt; color: #3D5A56; }
    .kop-nama { font-size: 14pt; font-weight: bold; color: #006D63; }
    .kop-alamat { font-size: 7.5pt; color: #3D5A56; }
    .garis-emas { height: 0; border-top: 1px solid #D4AF37; margin: -3.4mm 0 4mm; }
    h1 { font-size: 12.5pt; text-align: center; margin: 0 0 1mm; letter-spacing: .6pt; color: #0B2824; }
    .sub { text-align: center; font-size: 8.5pt; color: #3D5A56; margin-bottom: 4mm; }
    h2 { font-size: 9.5pt; margin: 4mm 0 1.5mm; color: #006D63; }
    table.data { width: 100%; border-collapse: collapse; }
    table.data td { padding: .6mm 1.2mm; vertical-align: top; }
    table.data td.l { width: 32mm; color: #3D5A56; }
    table.grid { width: 100%; border-collapse: collapse; font-size: 8.5pt; }
    table.grid th, table.grid td { border: 1px solid #D9EAE7; padding: 1.2mm 1.5mm; vertical-align: middle; }
    table.grid th { background: #E5F6F4; color: #0B2824; font-weight: bold; text-align: center; }
    table.grid tr.kelompok td { background: #F9FBFB; font-weight: bold; color: #006D63; }
    .angka { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
    .tengah { text-align: center; }
    .kanan { text-align: right; }
    .kecil { font-size: 7.5pt; color: #3D5A56; }
    .tuntas { color: #15803D; font-weight: bold; }
    .belum { color: #DC2626; font-weight: bold; }
    .ar { font-family: "Amiri", "DejaVu Sans"; font-size: 14pt; line-height: 2; }
    .ar-kecil { font-family: "Amiri", "DejaVu Sans"; font-size: 12pt; line-height: 1.8; }
    .ttd { width: 100%; margin-top: 8mm; }
    .ttd td { width: 50%; text-align: center; vertical-align: top; }
    .ttd .ruang { height: 18mm; }
    .draf { position: fixed; top: 95mm; left: 0; right: 0; text-align: center; font-size: 60pt; color: #DC2626; opacity: .12; font-weight: bold; letter-spacing: 8pt; }
    .halaman { page-break-after: always; }
    .halaman:last-child { page-break-after: auto; }
</style>
