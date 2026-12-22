# Font PDF (dompdf)

Tata letak, warna, dan strip QR: lihat [Standar Desain PDF Resmi](STANDAR-PDF.md).

Dokumen PDF dibuat dengan `barryvdh/laravel-dompdf`. Huruf Arab dibentuk aplikasi (`App\Support\Dokumen\ArabPdf`) karena
dompdf tidak membentuk sendiri; teks Arab panjang wajib dipecah `ArabPdf::tampil($teks, $maks)`.

## Font Arab: Traditional Arabic + cadangan Amiri (Tahap 12D-1, D-165)

Contoh rapor Pondok TMI memakai **Traditional Arabic** (`trado.ttf`, `tradbd.ttf`). Font ini berlisensi Microsoft (bawaan
Windows) sehingga **tidak dibundel** di repo. `App\Support\Dokumen\FontArab::berkas()` mencarinya berurutan:

1. Folder di `NUQTH_FONT_ARAB_DIR` (`.env`), mis. `NUQTH_FONT_ARAB_DIR=/srv/fonts/arab`.
2. `C:/Windows/Fonts` (server Windows).
3. `storage/app/fonts` (tidak masuk git).

Nama berkas yang dikenali: `trado.ttf` (reguler) dan `tradbd.ttf` atau `tradbdo.ttf` (tebal; bila tidak ada dipakai reguler).
Bila tidak ditemukan, PDF memakai **Amiri** (`resources/fonts/Amiri-Arabic-*.ttf`, lisensi OFL) — tampilan tetap rapi.

Semua kelas `.ar` / `.ar-kecil` di `resources/views/dokumen/_gaya-akademik.blade.php` memakai keluarga `"Arab Dokumen"` yang
diisi dari helper ini (Traditional Arabic sedikit lebih besar: 15 pt, line-height 1,9). Setelah mengganti font, hapus cache
metrik dompdf di `storage/fonts/` agar dibuat ulang.

## Font lain

- Latin: DejaVu Sans (bawaan dompdf).
- Kode verifikasi & nomor: JetBrains Mono (`resources/fonts/JetBrainsMono-*.ttf`, OFL).

## Pas foto santri (D-173)

`App\Support\Dokumen\FotoSantriPdf::dataUri($santri)` menghasilkan data URI JPEG 300×400 (3:4) dari `santri.foto` di disk `local`,
atau `null` bila foto kosong/hilang/rusak. Pasang dengan `<x-pdf.pas-foto :src="$foto" />`: ukuran cetak 27×36 mm, dan bingkai
`Pas foto 3×4` tampil bila `null`. Hanya butuh ekstensi GD (JPG/PNG/WebP).
