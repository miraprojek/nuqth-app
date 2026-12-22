{{-- Gaya tambahan Buku Rapor Pondok TMI (Tahap 12D-1) di atas _gaya-akademik. Warna dari token D-110 (Zamrud/Kuningan). --}}
<style>
    @page { margin: 12mm 14mm 12mm; }
    body { font-family: "DejaVu Serif", "DejaVu Sans", serif; font-size: 9.5pt; }
    .kop-rp { text-align: center; border-bottom: 3px double #0B5D4B; padding-bottom: 2mm; margin-bottom: 4mm; }
    .kop-rp .nama { font-size: 14pt; font-weight: bold; color: #161A19; }
    .kop-rp .ket { font-size: 7.5pt; color: #5A6863; line-height: 1.35; }
    .judul { text-align: center; font-size: 12.5pt; font-weight: bold; margin: 0; }
    .subjudul { text-align: center; font-size: 9pt; color: #5A6863; margin-bottom: 3mm; }
    table.identitas { width: 100%; border-collapse: collapse; margin-bottom: 2.5mm; }
    table.identitas td { padding: .5mm 1mm; vertical-align: top; }
    table.identitas td.l { width: 30mm; }
    table.identitas td.t { width: 3mm; }
    table.nilai { width: 100%; border-collapse: collapse; font-size: 8.5pt; }
    table.nilai th, table.nilai td { border: 1px solid #161A19; padding: 1mm 1.4mm; vertical-align: middle; }
    table.nilai th { background: #E3F1EC; text-align: center; }
    table.nilai tr.grup td { background: #F3F5F4; font-weight: bold; }
    table.nilai tr.rekap td { background: #F3F5F4; font-weight: bold; }
    table.nilai td.n { text-align: center; font-variant-numeric: tabular-nums; }
    .merah { color: #B91C1C; font-weight: bold; }
    .miring { font-style: italic; font-size: 8pt; }
    table.daftar { width: 100%; border-collapse: collapse; }
    table.daftar td { padding: 2mm 1.5mm; border-bottom: 1px dashed #5A6863; vertical-align: top; }
    table.daftar td.no { width: 9mm; }
    table.daftar td.l { width: 62mm; }
    table.daftar td.t { width: 4mm; }
    table.kotak { border-collapse: collapse; font-size: 8.5pt; }
    table.kotak th, table.kotak td { border: 1px solid #161A19; padding: 1mm 1.6mm; }
    table.kotak th { background: #E3F1EC; text-align: left; }
    table.dua { width: 100%; border-collapse: collapse; margin-top: 2.5mm; }
    table.dua > tbody > tr > td { width: 50%; vertical-align: top; padding: 0 1mm; }
    .catatan { border: 1px solid #161A19; margin-top: 2.5mm; }
    .catatan .h { background: #E3F1EC; font-weight: bold; padding: 1mm 1.6mm; border-bottom: 1px solid #161A19; }
    .catatan .isi { padding: 1.6mm; min-height: 12mm; }
    .rumus { border: 1px solid #0B5D4B; margin-top: 2.5mm; }
    .rumus .h { background: #0B5D4B; color: #FFFFFF; font-weight: bold; padding: 1.4mm 2mm; }
    .rumus .besar { text-align: center; font-size: 11.5pt; font-weight: bold; padding: 2mm 0; border-bottom: 1px dashed #5A6863; margin: 0 2mm; }
    .rumus .contoh { background: #F3F5F4; margin: 1.5mm 2mm; padding: 1.2mm 2mm; }
    .rumus .ket { padding: 0 2mm 1.6mm; font-size: 7.5pt; color: #5A6863; }
    table.ttd-rp { width: 100%; margin-top: 4mm; }
    table.ttd-rp td { width: 50%; text-align: center; vertical-align: top; }
    table.ttd-rp .ruang { height: 16mm; }
    .tebal-garis { font-weight: bold; text-decoration: underline; }
    .sampul { border: 3px double #0B5D4B; outline: 1px solid #C9A227; height: 255mm; text-align: center; padding: 0 12mm; }
    .sampul .bismillah { margin-top: 30mm; }
    .sampul .judul-besar { font-size: 20pt; font-weight: bold; color: #0B5D4B; letter-spacing: .6pt; margin-top: 22mm; line-height: 1.25; }
    .sampul table.isian { width: 110mm; margin: 0 auto; border-collapse: collapse; }
    .sampul table.isian td { border: 1px solid #0B5D4B; padding: 2mm; text-align: center; }
    .foto { width: 30mm; height: 40mm; border: 1px solid #161A19; text-align: center; vertical-align: middle; color: #5A6863; font-size: 8pt; }
    .foto img { width: 30mm; height: 40mm; }
    .qr-bawah { margin-top: 3mm; }
    [dir=rtl] td, td.rtl { text-align: right; }
    .ar-kecil .ar { font-size: inherit; line-height: inherit; }
    table.nilai .ar-kecil, table.kotak .ar-kecil, table.identitas .ar-kecil, table.dua .ar-kecil { line-height: 1.3; }
    table.nilai th.nw { white-space: nowrap; }
    table.khs { font-size: 7.2pt; }
    table.khs th, table.khs td { padding: .8mm .9mm; }
    table.qr-ttd td { vertical-align: bottom; }
</style>
