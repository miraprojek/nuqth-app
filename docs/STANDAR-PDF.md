# Standar Desain PDF Resmi

Berlaku untuk semua dokumen resmi (rapor, KHS, analitik, transkrip, Laporan Kepribadian) sejak Tahap 12D-2 (D-178). Ijazah Pondok memakai
ornamen lembaga sebagai pengganti bingkai; aturan font, angka, dan QR tetap sama.

## Kerangka

Dokumen baru memakai `@extends('dokumen._layout-dokumen')` lalu mengisi `@section('isi')`. Bagiannya:

| Berkas | Isi |
| --- | --- |
| `dokumen/_layout-dokumen` | HTML, font, gaya, bingkai, slot isi |
| `dokumen/_layout-gaya` | Seluruh gaya bersama (A4 potret, margin 12/13 mm) |
| `dokumen/_layout-bingkai` | Garis ganda Zamrud luar + Kuningan dalam, `position: fixed` di area margin sehingga tidak menggeser isi. Pasang sekali, tepat setelah `<body>` |
| `<x-pdf.kop>` | Logo bundar kiri (monogram bila kosong), yayasan tipis, lembaga tebal, alamat + kontak satu baris, garis ganda |
| `<x-pdf.kop>` untuk surat | Prop opsional `subjudul`, `identitas` (NSPP atau NPSN), dan `logoKanan`; isinya dari `ProfilSurat`, bukan `KopLembaga` |
| `<x-pdf.identitas>` | Identitas dua kolom |
| `<x-pdf.ttd>` | Tanggal, jabatan, nama, nomor pegawai, dan strip QR dalam satu blok yang tidak terpotong |
| `<x-pdf.qr-verifikasi>` | Strip QR |
| `<x-pdf.pas-foto>` | Pas foto 3×4 atau bingkai kosong |

## Aturan

- **Judul**: `.judul` di tengah, `.subjudul` dengan pemisah ` · `.
- **Bar seksi**: `.bar`, latar `#0B5D4B`, teks putih, sudut membulat. Pakai `.padat` pada halaman yang isinya banyak.
- **Kartu KPI**: `table.kpi`, garis tipis, tinggi sama, `tabular-nums`.
- **Tabel**: `table.nilai`; kepala `#0B5D4B` teks putih, zebra `#F8FAF9`, garis `#CBD5D1`, baris kelompok/rekap `#EBF3F0`.
- **Angka** lewat `AngkaId` (koma desimal), nomor pegawai `NomorPegawai`, telepon `Telepon`, Arab `ArabPdf::tampil($teks, $maks)` + `FontArab`.
- **Status** selalu ikon atau teks, tidak hanya warna.
- **Strip QR**: satu kali per dokumen, di bawah tanda tangan. QR 17 mm, kalimat "Pindai QR untuk verifikasi keaslian dokumen ini di situs resmi lembaga", kode JetBrains Mono satu baris, lencana `✓ TERVERIFIKASI DIGITAL`. URL tidak dicetak. Sampul dan halaman identitas tanpa QR.
- **Halaman**: tidak boleh ada halaman yang hanya berisi tanda tangan/QR, dan tidak ada halaman kosong. Pada tabel panjang, satukan tiga baris terakhir, total, dan tanda tangan dalam satu blok `.utuh` (contoh `dokumen/koperasi/po`).
- **Dokumen beku**: dokumen terbit yang menyimpan isi di kolom `data` (transkrip, ijazah, Laporan Kepribadian, dokumen koperasi) selalu dirender dari `data`. Pratinjau draf memakai tanda air `.draf` dan tanpa QR.
- **Warna** hanya dari palet cetak SPEC §15A.7. Warna baru wajib didaftarkan di SPEC dan `tests/Feature/Desain/SesiBTest.php`.

- **Surat resmi** (`dokumen/surat/surat`, 12G-2): SK dengan Lampiran, SPA dua halaman, Surat Tugas, dan Surat Keterangan satu halaman. Kepala tabel Lampiran berulang. Surat dicabut atau diganti bertanda air DICABUT atau DIGANTI.

## Daftar periksa sebelum merge

1. Jumlah halaman sesuai dan dijaga tes `halamanPdf()`.
2. Render ke PNG: bingkai utuh, kop alamat satu baris, tidak ada teks terpotong atau saling menindih.
3. Teks Arab tersambung dan rata kanan; angka berkoma dan sejajar.
4. QR terbaca dan membuka halaman verifikasi.
