{{-- Gaya Kartu Santri portrait CR80 54 × 85,6 mm (D-231). 9 mm teratas kedua sisi = zona lubang lanyard, hanya latar. Semua posisi pakai top: dompdf meluberkan elemen ber-bottom ke halaman baru. --}}
<style>
    @font-face { font-family: "JetBrains Mono"; font-weight: bold; src: url("{{ str_replace('\\', '/', resource_path('fonts/JetBrainsMono-Bold.ttf')) }}") format("truetype"); }
    @page { margin: 0; }
    * { box-sizing: border-box; }
    body { margin: 0; font-family: "DejaVu Sans", sans-serif; color: #161A19; font-size: 5.6pt; line-height: 1.15; }
    .kartu { width: 54mm; height: 85.58mm; }
    .kartu div, .kartu img, .kartu table { position: absolute; }
    .kartu table { border-collapse: collapse; }
    .kartu td { padding: 0; vertical-align: top; }

    .k-logo { left: 4mm; top: 10mm; width: 9mm; height: 9mm; }
    .k-kop { left: 14.5mm; top: 10mm; width: 36mm; height: 9mm; }
    .k-kop td { width: 36mm; height: 9mm; vertical-align: middle; color: #FFFFFF; }
    .k-lembaga { font-size: 6.8pt; font-weight: bold; line-height: 1.1; }
    .k-yayasan { font-size: 4.6pt; color: #E3F1EC; }
    .k-label { left: 0; top: 20.6mm; width: 54mm; text-align: center; color: #C9A227; font-size: 5pt; font-weight: bold; letter-spacing: 1pt; }
    .k-bingkai { left: 15.7mm; top: 24.4mm; width: 22.6mm; height: 29.6mm; background: #C9A227; border-radius: 1.6mm; }
    .k-foto { left: 16mm; top: 24.7mm; width: 22mm; height: 29mm; background: #FFFFFF; border-radius: 1.4mm; }
    .k-foto-isi { left: 16.5mm; top: 25.2mm; width: 21mm; height: 28mm; }
    .k-monogram { left: 16.5mm; top: 25.2mm; width: 21mm; height: 28mm; background: #E3F1EC; }
    .k-inisial { left: 16.5mm; top: 34mm; width: 21mm; text-align: center; color: #0B5D4B; font-size: 21pt; font-weight: bold; line-height: 1; }
    .k-nama { left: 3.5mm; top: 55mm; width: 47mm; height: 7.6mm; }
    .k-nama td { width: 47mm; height: 7.6mm; text-align: center; vertical-align: middle; font-weight: bold; line-height: 1.05; }
    .k-nis { left: 12mm; top: 63.4mm; width: 30mm; height: 4.4mm; background: #0B5D4B; border-radius: 2.2mm; }
    .k-nis-teks { left: 12mm; top: 63.6mm; width: 30mm; text-align: center; color: #FFFFFF; font-family: "JetBrains Mono", monospace; font-weight: bold; font-size: 7.4pt; line-height: 1; font-variant-numeric: tabular-nums; }
    .k-data { left: 5mm; top: 69.4mm; width: 44mm; }
    .k-data td { font-size: 5.6pt; line-height: 1.05; padding-bottom: .7mm; font-weight: bold; }
    .k-data td.l { width: 12mm; color: #5A6863; font-weight: normal; }
    .k-kaki-teks { left: 0; top: 81.6mm; width: 54mm; text-align: center; color: #FFFFFF; font-size: 5.4pt; font-weight: bold; letter-spacing: .5pt; line-height: 1; }

    .b-judul { left: 0; top: 10mm; width: 54mm; text-align: center; color: #0B5D4B; font-size: 6.4pt; font-weight: bold; letter-spacing: .6pt; }
    .b-aksen { left: 22mm; top: 13.4mm; width: 10mm; height: .4mm; background: #C9A227; }
    .b-isi { left: 4mm; top: 15mm; width: 46mm; }
    .b-isi td { font-size: 5.2pt; line-height: 1.15; padding-bottom: 1.4mm; }
    .b-isi td.no { width: 3mm; color: #0B5D4B; font-weight: bold; }
    .b-isi td.janji { text-align: center; font-size: 5.8pt; font-style: italic; line-height: 1.25; }
    .b-qr-alas { left: 4mm; top: 33.6mm; width: 18mm; height: 18mm; background: #FFFFFF; border: .2mm solid #CBD5D1; }
    .b-qr { left: 4.5mm; top: 34.1mm; width: 17mm; height: 17mm; }
    .b-sah { left: 23.5mm; top: 33.8mm; width: 27mm; text-align: center; font-size: 5pt; color: #5A6863; }
    .b-sah-nama { left: 23.5mm; top: 45.6mm; width: 27mm; text-align: center; font-size: 5.4pt; font-weight: bold; line-height: 1.05; }
    .b-kode-alas { left: 3mm; top: 53.6mm; width: 48mm; height: 14mm; background: #FFFFFF; border: .2mm solid #CBD5D1; }
    .b-kode { left: 4mm; top: 54.6mm; width: 46mm; height: 9mm; }
    .b-kode-teks { left: 3mm; top: 64.2mm; width: 48mm; text-align: center; font-family: "JetBrains Mono", monospace; font-weight: bold; font-size: 6.6pt; line-height: 1; letter-spacing: 1pt; }
    .b-sponsor { left: 3mm; top: 68.4mm; width: 48mm; }
    .b-sponsor td { text-align: center; vertical-align: middle; height: 4.4mm; }
    .kartu .b-sponsor img { position: static; height: 4.2mm; max-width: 11mm; }
    .b-alamat { left: 3.5mm; width: 47mm; text-align: center; font-size: 4.8pt; color: #5A6863; line-height: 1.15; }
    .b-alamat strong { color: #161A19; }
</style>
