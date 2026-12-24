# Standar Desain PDF Resmi

Berlaku untuk semua dokumen resmi (rapor, KHS, analitik, transkrip, Laporan Kepribadian) sejak Tahap 12D-2 (D-178). Ijazah Pondok memakai
ornamen lembaga sebagai pengganti bingkai; aturan font, angka, dan QR tetap sama.

## Kerangka

Dokumen baru memakai `@extends('dokumen._layout-dokumen')` lalu mengisi `@section('isi')`. Bagiannya:

| Berkas | Isi |
| --- | --- |
| `dokumen/_layout-dokumen` | HTML, font, gaya, bingkai, slot isi |
| `dokumen/_layout-gaya` | Seluruh gaya bersama (A4 potret, margin 12/13 mm). Kirim `lanskap => true` untuk bingkai A4 lanskap, atau `ukuranKertas => [lebar, tinggi]` dalam mm untuk kertas lain (A5, setengah A4) |
| `dokumen/_layout-bingkai` | Garis ganda Zamrud luar + Kuningan dalam, `position: fixed` di area margin sehingga tidak menggeser isi. Pasang sekali, tepat setelah `<body>` |
| `<x-pdf.kop>` | Logo bundar kiri (monogram bila kosong), yayasan tipis, lembaga tebal, alamat + kontak satu baris, garis ganda |
| `<x-pdf.kop>` untuk surat | Prop opsional `subjudul`, `identitas` (NSPP atau NPSN), dan `logoKanan`; isinya dari `ProfilSurat`, bukan `KopLembaga` |
| `dokumen/_kop-resmi` | Memasang `<x-pdf.kop>` dari `$kop` hasil `DokumenAkademik::kop($unitId)` |
| `<x-pdf.identitas>` | Identitas dua kolom |
| `dokumen/_data` | Daftar label dan nilai satu kolom dari `$baris`; baris `null` dilewati |
| `dokumen/surat/_gaya` | Gaya isi surat (alinea, judul bergaris, nomor) |
| `<x-pdf.ttd>` | Tanggal, jabatan, nama, nomor pegawai, dan strip QR dalam satu blok yang tidak terpotong |
| `<x-pdf.tabel>` | Tabel panjang: kepala berulang, zebra, baris kelompok, total, dan tiga baris terakhir menempel dengan isi slot (tanda tangan). `penuh` = lebar tabel dalam mm (potret 184, lanskap 271) |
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

## Kartu Santri: CR80 portrait (D-231)

- Ukuran 54 × 85,6 mm, dua halaman (depan, belakang) untuk printer PVC. Lembar A4 lewat `?lembar=a4`: 3 × 3 kartu, jarak 4 mm, garis potong di luar kartu.
- **Zona lanyard**: 9 mm teratas di kedua sisi hanya berisi warna latar. Lubang 16 × 5 mm di tengah atas tidak boleh mengenai logo, teks, atau kode.
- Semua teks minimal 3 mm dari tepi karena printer PVC dapat memangkas ±1 mm.
- Cetak A4 bolak-balik dengan pilihan **balik di sisi panjang** dan skala 100%. Kolom sisi belakang sudah dicerminkan (`DataKartuSantri::slot()`).
- QR berisi `NUQTH:S:<uuid>`; barcode Code128 berisi NIS. DILARANG menampilkan NIK, NISN, tanggal lahir, PIN, atau saldo.
- Janji santri tampil bila paling banyak 180 huruf. Bila lebih panjang, yang tampil adalah poin ketentuan.

## Dokumen ujian (D-232)

- Kerangka bersama di `dokumen/ujian/_awal`, `_kepala`, dan `_akhir`; kop dari `DokumenAkademik::kop($unitId)` (isi `ProfilSurat`).
- Kartu dan label potong memakai `dokumen/ujian/_lembar` dengan satu view `_sel-*` per jenis. Isi kartu diberi posisi absolut dari kiri atas supaya jumlah halaman pasti.

| Lembar | Ukuran | Per A4 |
| --- | --- | --- |
| Kartu peserta (event dan CBT lama) | 99 × 70 mm | 8 |
| Label amplop, nomor meja | 99 × 56 mm | 10 |
| Kartu giliran lisan | 198 × 140, 99 × 140, atau 99 × 70 mm | 2, 4, atau 8 |

- DomPDF hanya menghormati lebar kolom **persen** pada `table-layout: fixed`; lebar dalam mm diabaikan. `<x-pdf.tabel>` sudah mengubahnya.
- Batas: bila tiga baris terakhir pindah ke halaman baru bersama tanda tangan, potongan itu tidak mengulang kepala tabel.

## Dokumen lama yang sudah pindah (D-234)

| Kelompok | Templat |
| --- | --- |
| Keuangan | `kwitansi`, `kwitansi-donasi`, `slip-gaji` (setengah A4 lanskap), `laporan-keuangan` |
| Surat dan administrasi | `surat-izin` (A5), `surat-keluar`, `surat-mutasi`, `surat-panggilan`, `buku-induk`, `bukti-spmb`, `skl` |
| Akademik | `legger` (lanskap), `rapor-diniyah`, `rapor-nasional`, `raport-tahfidz`, `rpp`, `idad`, `laporan-kehadiran` |
| CBT | `bukti-cbt`, `rekap-cbt`, `leger-cbt` (lanskap) |
| Lembar potong | `label-ruang` (99 × 93 mm, 6 per A4), `kartu-pemilih` (66 × 56 mm, 15 per A4), `potensi/kartu` (99 × 70 mm, 8 per A4) |

- PDF hanya dibuat lewat `DokumenAkademik::pdf()`. Jangan memanggil `Pdf::loadView` sendiri untuk dokumen berkerangka.
- Kop memakai unit bila dokumennya milik unit (rapor, legger, SKL, CBT, RPP, I'dad, raport tahfidz, surat panggilan, surat mutasi, kartu angket). Selain itu kop Pondok, `DokumenAkademik::kop(null)`.
- Strip `TERVERIFIKASI DIGITAL` hanya di SKL dan surat keluar. QR surat izin dan panggilan adalah kode arsip, dan QR bukti SPMB menuju Cek Status; ketiganya tidak memakai strip.
- KKM pada legger dan leger CBT ditulis di kepala kolom supaya ikut berulang di setiap halaman.
- Rapor muat satu halaman per santri sampai 20 mapel dengan catatan pendek. Bila lebih, sikap sampai tanda tangan pindah bersama ke halaman kedua.

Pengecualian tetap: `koperasi/struk` (thermal 80 mm) dan `koperasi/label`, keduanya cetak HTML.

## Daftar periksa sebelum merge

1. Jumlah halaman sesuai dan dijaga tes `halamanPdf()`.
2. Render ke PNG: bingkai utuh, kop alamat satu baris, tidak ada teks terpotong atau saling menindih.
3. Teks Arab tersambung dan rata kanan; angka berkoma dan sejajar.
4. QR terbaca dan membuka halaman verifikasi.
