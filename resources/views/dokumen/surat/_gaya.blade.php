{{-- Gaya isi surat, dipakai surat resmi (12G-2) dan surat layanan (izin, mutasi, panggilan, keluar, SKL). --}}
<style>
    .lembar + .lembar, .lampiran { page-break-before: always; }
    .isi-surat { font-size: 9.6pt; line-height: 1.4; }
    .isi-surat p { margin: 0 0 2mm; text-align: justify; }
    .nomor-surat { text-align: center; font-size: 9.6pt; margin: .6mm 0 3.5mm; }
    .judul-garis { text-align: center; font-size: 12.5pt; font-weight: bold; letter-spacing: .4pt; line-height: 1.25; }
    table.butir { width: 100%; border-collapse: collapse; }
    table.butir td { padding: 0 0 1.1mm; vertical-align: top; text-align: justify; line-height: 1.35; }
    table.butir tr { page-break-inside: avoid; }
    table.butir td.l { width: 33mm; text-align: left; font-weight: bold; }
    table.butir td.t { width: 4mm; }
    table.butir td.k { width: 6mm; }
    table.data { width: 100%; border-collapse: collapse; margin: 0 0 2.5mm; }
    table.data td { padding: .5mm 0; vertical-align: top; }
    table.data td.l { width: 45mm; color: #5A6863; }
    table.data td.t { width: 4mm; }
    .pasal { text-align: center; font-weight: bold; margin: 2.6mm 0 .8mm; line-height: 1.25; page-break-after: avoid; }
    .tembusan { font-size: 8.4pt; margin-top: 2mm; line-height: 1.35; }
    table.kanan { width: 100%; border-collapse: collapse; }
    table.kanan > tbody > tr > td.kiri { width: 45%; vertical-align: bottom; }
    table.nilai td.kiri-teks { line-height: 1.2; }
    table.nilai td.belum { color: #5A6863; font-style: italic; }
    .isi-surat table.ttd-rp td { font-size: 9.2pt; line-height: 1.2; }
    .isi-surat table.ttd-rp td.ruang { height: 15mm; }
</style>
