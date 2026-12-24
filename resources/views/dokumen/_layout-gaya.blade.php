{{-- Ukuran kertas selain A4 potret: kirim $lanskap (A4) atau $ukuranKertas [lebar, tinggi] dalam mm. --}}
@php([$lebarKertas, $tinggiKertas] = $ukuranKertas ?? (($lanskap ?? false) ? [297, 210] : [210, 297]))
{{-- Gaya Standar PDF Resmi (docs/STANDAR-PDF.md) di atas _gaya-akademik: rapor, analitik, transkrip. Token D-110: Zamrud, Kuningan (aksen saja). --}}
<style>
    @page { margin: 12mm 13mm 12mm; }
    body { font-family: "DejaVu Sans", sans-serif; font-size: 8.5pt; line-height: 1.3; color: #161A19; }
    .utuh { page-break-inside: avoid; }
    /* Bingkai: 7 mm dari tepi kertas (margin halaman 12/13 mm) */
    .bingkai { position: fixed; top: -5mm; left: -6mm; width: {{ $lebarKertas - 15 }}mm; height: {{ $tinggiKertas - 15 }}mm; border: 1.4pt solid #0B5D4B; }
    .bingkai-dalam { position: absolute; top: .8mm; left: .8mm; width: {{ $lebarKertas - 16.9 }}mm; height: {{ $tinggiKertas - 16.9 }}mm; border: .6pt solid #C9A227; }

    /* Bar seksi */
    .bar { background: #0B5D4B; color: #FFFFFF; font-weight: bold; font-size: 8.5pt; line-height: 1.1; padding: .8mm 2.4mm; border-radius: 1.2mm; margin: 2mm 0 1mm; }
    .padat .bar { padding: .35mm 2.4mm; margin: 1.2mm 0 .6mm; font-size: 8pt; }
    .latin { font-family: "DejaVu Sans", sans-serif; }

    /* Kop */
    .kop-basmalah { font-size: 14pt; line-height: .75; margin-bottom: 1mm; }
    table.kop-an { width: 100%; border-collapse: collapse; }
    table.kop-an td { vertical-align: middle; padding: 0; }
    .kop-an-logo { width: 19mm; text-align: center; }
    .kop-an-teks { text-align: center; }
    .kop-an-atas { font-size: 8pt; color: #5A6863; letter-spacing: .4pt; text-transform: uppercase; }
    .kop-an-arab { font-family: "Arab Dokumen", "DejaVu Sans"; font-size: 14pt; line-height: .75; color: #0B5D4B; }
    .kop-an-nama { font-size: 13pt; font-weight: bold; color: #0B5D4B; line-height: 1.2; }
    .kop-an-ket { font-family: Helvetica, sans-serif; font-size: 7.6pt; color: #5A6863; line-height: 1.35; }
    .kop-an-garis { border-top: 1.6pt solid #0B5D4B; border-bottom: .8pt solid #C9A227; height: .7mm; margin: 1.6mm 0 2.6mm; }

    .judul { text-align: center; font-size: 11.5pt; font-weight: bold; letter-spacing: .3pt; margin: 0; }
    .subjudul { text-align: center; font-size: 8.5pt; color: #5A6863; margin-bottom: 1.5mm; }
    .kecil { font-size: 7.4pt; color: #5A6863; }
    .merah { color: #B91C1C; font-weight: bold; }
    table.nilai td.miring { font-style: italic; font-size: 7.2pt; white-space: nowrap; }

    table.identitas { width: 100%; border-collapse: collapse; margin: 1mm 0 2mm; }
    table.identitas td { padding: .4mm .6mm; vertical-align: top; line-height: 1.1; }
    table.identitas td.l { width: 32mm; color: #5A6863; white-space: nowrap; }
    table.identitas td.t { width: 3mm; }
    table.identitas td.v { width: 60mm; font-weight: bold; }
    table.identitas td.v2 { width: 45mm; }

    table.data { margin-bottom: 2mm; }
    table.data td.t { width: 3mm; }
    .terbilang { border: .6pt dashed #5A6863; padding: 1.2mm 2.4mm; margin-top: 2mm; font-style: italic; line-height: 1.2; }

    /* Tabel nilai: kepala Zamrud teks putih, zebra, garis tipis */
    table.nilai { width: 100%; border-collapse: collapse; font-size: 8.5pt; }
    table.nilai th, table.nilai td { border: .6pt solid #CBD5D1; padding: 3px 5px; vertical-align: middle; line-height: 1; }
    table.nilai th { background: #0B5D4B; color: #FFFFFF; text-align: center; }
    table.nilai tr.zebra td { background: #F8FAF9; }
    table.nilai tr.grup td { background: #EBF3F0; color: #0B5D4B; font-weight: bold; white-space: nowrap; }
    table.nilai tr.rekap td { background: #EBF3F0; font-weight: bold; }
    table.nilai tr { page-break-inside: avoid; }
    table.nilai td.n, table.kotak td.n { text-align: center; font-variant-numeric: tabular-nums; white-space: nowrap; }
    /* Komponen pdf/tabel: kolom dikunci supaya bagian yang dipecah tetap sejajar */
    table.tetap { table-layout: fixed; }
    .utuh > table.lanjut { margin-top: -.6pt; }
    table.nilai tr.ukur td { height: 0; padding-top: 0; padding-bottom: 0; border: none; line-height: 0; font-size: 1pt; }
    table.nilai td.u { text-align: right; white-space: nowrap; font-variant-numeric: tabular-nums; }
    table.nilai td.kode { font-family: "JetBrains Mono", monospace; white-space: nowrap; }
    table.nilai th.nw { white-space: nowrap; }
    /* .padat: banyak mapel, dirapatkan agar sampai 20 mapel + mapel umum tetap satu halaman */
    .padat table.nilai { font-size: 8pt; }
    .padat table.nilai th, .padat table.nilai td { padding: 1.3px 5px; }
    .padat table.kotak td.tulis { height: 9mm; }
    .padat table.kotak th, .padat table.kotak td { padding: 1.3px 5px; }
    .padat table.dua { margin-top: 1.4mm; }
    .padat table.ttd-rp { margin-top: 1.4mm; }
    .padat table.ttd-rp td.ruang { height: 10mm; }
    .padat table.qr-verif { margin-top: 1mm; }
    .padat .kop-an-garis { margin: 1mm 0 1.6mm; }

    table.daftar { width: 100%; border-collapse: collapse; margin-top: 2mm; }
    table.daftar td { padding: 2.1mm 1.5mm; border-bottom: .6pt solid #CBD5D1; vertical-align: top; font-size: 9.2pt; }
    table.daftar td.no { width: 8mm; color: #5A6863; }
    table.daftar td.l { width: 56mm; color: #5A6863; }
    table.daftar td.t { width: 4mm; }

    table.kotak { width: 100%; border-collapse: collapse; font-size: 8pt; }
    table.kotak th, table.kotak td { border: .6pt solid #CBD5D1; padding: 2px 5px; line-height: 1; }
    table.kotak th { background: #EBF3F0; color: #0B5D4B; text-align: left; }
    table.dua { width: 100%; border-collapse: collapse; margin-top: 2mm; page-break-inside: avoid; }
    table.dua > tbody > tr > td, table.dua > tr > td { width: 50%; vertical-align: top; padding: 0 1mm; }
    table.dua > tbody > tr > td:first-child { padding-left: 0; }
    table.dua > tbody > tr > td:last-child { padding-right: 0; }
    table.kotak td.tulis { height: 11mm; vertical-align: top; }

    /* Tanda tangan */
    table.ttd-rp { width: 100%; border-collapse: collapse; margin-top: 2.5mm; }
    table.ttd-rp td { text-align: center; vertical-align: top; padding: 0 1mm; font-size: 8.5pt; line-height: 1.05; }
    .ket-ttd { text-align: left; line-height: 1.3; padding-right: 8mm; }
    table.ttd-rp td.bawah { vertical-align: bottom; }
    table.ttd-rp td.tanggal { font-size: 7.6pt; white-space: nowrap; }
    table.ttd-rp td.ruang { height: 12mm; }
    table.ttd-rp td.nomor { font-size: 7.6pt; color: #5A6863; }
    table.ttd-rp .tebal-garis { font-weight: bold; text-decoration: underline; }

    /* Strip QR */
    table.qr-verif { width: 100%; border: none; border-top: .8pt solid #C9A227; border-collapse: collapse; margin-top: 2mm; }
    table.qr-verif td { padding: 1mm 3mm 0 0; vertical-align: middle; }
    table.qr-verif td.qr-gambar { width: 17mm; }
    table.qr-verif td.qr-lencana-sel { width: 48mm; padding-right: 0; text-align: right; }
    .qr-kode { font-size: 8pt; white-space: nowrap; }
    .qr-teks { font-family: "DejaVu Sans", sans-serif; font-size: 7pt; font-weight: normal; color: #5A6863; }
    .ar-strip { font-family: "Arab Dokumen", "DejaVu Sans"; font-size: 10.5pt; line-height: .75; color: #5A6863; }

    /* Pas foto 3×4 */
    table.foto { width: 27mm; border-collapse: collapse; margin: 0 auto; }
    table.foto td { width: 27mm; height: 36mm; border: .8pt solid #5A6863; padding: 0; text-align: center; vertical-align: middle; font-size: 7.5pt; color: #5A6863; }
    table.foto img { width: 27mm; height: 36mm; display: block; }

    /* KHS */
    table.khs, .padat table.khs { font-size: 8pt; }
    table.khs th, .padat table.khs th { padding: 2.5px 2px; font-size: 7.2pt; }
    table.khs td { padding: 2.5px 4px; }
    .padat table.khs td { padding: 2px 4px; }
    .rumus { border: .8pt solid #0B5D4B; margin-top: 2mm; font-size: 8pt; }
    .rumus .h { background: #0B5D4B; color: #FFFFFF; font-weight: bold; padding: .5mm 2mm; line-height: 1.1; }
    .rumus .besar { text-align: center; font-size: 9pt; font-weight: bold; padding: .8mm 0 .6mm; }
    .rumus .ket { padding: 0 2mm .8mm; font-size: 6.9pt; color: #5A6863; line-height: 1.05; }
    .rumus .contoh { background: #F8FAF9; margin: 0 2mm .8mm; padding: .5mm 2mm; line-height: 1.1; }

    /* Arab: tinggi baris dompdf = line-height × tinggi font (Amiri ±1,9×), jadi nilai < 1 disengaja agar serapat versi Latin */
    [dir=rtl] td, td.rtl { text-align: right; }
    span.ar { font-size: inherit; line-height: inherit; }
    table.nilai .ar-kecil, table.kotak .ar-kecil, table.identitas .ar-kecil, table.ttd-rp .ar-kecil, table.daftar .ar-kecil { font-size: 11pt; line-height: .68; }
    .arab table.nilai td, .arab table.nilai th { padding: 1.2px 5px; }
    .arab table.kotak td, .arab table.kotak th { padding: .5px 5px; }
    .arab table.identitas td { padding: .2mm .6mm; vertical-align: middle; }
    .arab table.identitas td.l { width: 24mm; }
    .padat table.nilai .ar-kecil, .padat table.kotak .ar-kecil { font-size: 10pt; line-height: .64; }
    .padat.arab table.nilai td, .padat.arab table.nilai th { padding: .6px 5px; }
    .judul-arab { font-family: "Arab Dokumen", "DejaVu Sans"; font-size: 15pt; font-weight: bold; line-height: .75; text-align: center; }

    /* Sampul */
    .sampul { height: 268mm; } /* garisnya memakai bingkai resmi */
    .sampul-dalam { height: 266mm; position: relative; text-align: center; padding: .2mm 10mm 0; } /* padding atas mencegah margin logo menambah tinggi halaman */
    .sampul-basmalah { font-size: 17pt; line-height: 1.2; padding-top: 9mm; }
    .sampul-logo { margin-top: 14mm; text-align: center; }
    .sampul-arab { font-family: "Arab Dokumen", "DejaVu Sans"; font-size: 20pt; line-height: .8; color: #161A19; margin-top: 3mm; }
    .sampul-lembaga { font-size: 14pt; font-weight: bold; margin-top: 3mm; }
    .sampul-aksen { width: 44mm; border-top: 2pt solid #C9A227; margin: 9mm auto 8mm; }
    .sampul-judul { font-size: 21pt; font-weight: bold; color: #0B5D4B; line-height: 1.25; letter-spacing: .5pt; }
    .sampul-sub { font-size: 10pt; font-style: italic; color: #5A6863; margin-top: 2mm; }
    .sampul-ket { font-size: 10pt; margin-top: 2mm; }
    .sampul-bawah { position: absolute; bottom: 12mm; left: 10mm; right: 10mm; }
    table.sampul-kartu { width: 128mm; margin: 0 auto; border-collapse: collapse; background: #F8FAF9; }
    table.sampul-kartu td { border: .6pt solid #CBD5D1; padding: 2.4mm 3.5mm; text-align: left; font-size: 10pt; font-weight: bold; }
    table.sampul-kartu td.l { width: 42mm; font-size: 8.5pt; font-weight: normal; color: #5A6863; }
    .sampul-alamat { font-size: 8pt; color: #5A6863; margin-top: 7mm; }
</style>
