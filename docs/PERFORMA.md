# Performa pada 3.000 santri (Fase 13C)

Angka di dokumen ini diukur 2026-12-25 di laptop pengembangan. Angka itu membandingkan sebelum dan sesudah optimasi, **bukan** janji untuk server. Uji 50 pengguna serentak wajib dijalankan di VPS (lihat bagian akhir).

## Mesin dan data

| Hal | Nilai |
| --- | --- |
| CPU dan RAM | AMD Ryzen 5 7530U (12 utas), 16 GB, Windows 11 |
| PHP | 8.4.28 CLI, **tanpa OPcache** |
| MySQL | 8.4.13, `innodb_buffer_pool_size` 128 MB |

Volume `nuqth_bench`: 3.004 santri, 300 pegawai, 425.858 absensi harian, 622.380 absensi sesi, 168.712 nilai, 36.363 tagihan, 31.568 pembayaran, 53.481 jurnal (145.890 baris), dan 19.396 penjualan koperasi. Semua pemeriksaan integritas dan subledger Papan Kendali hijau pada data ini.

## Cara mengulang

`SkalaSeeder` dan `skala:ukur` menolak jalan di production dan di basis data selain `nuqth_bench` (D-245). Pakai variabel lingkungan proses, jangan mengubah `.env`. `LARAVEL_STORAGE_PATH` memisahkan PDF uji dari berkas asli; foldernya harus sudah berisi `framework/{cache,sessions,views}`, `logs`, dan `app`.

```bash
export DB_DATABASE=nuqth_bench LARAVEL_STORAGE_PATH=/folder/sementara
mysql -e "CREATE DATABASE nuqth_bench"
php artisan migrate --seed --seeder=DemoSeeder
php artisan db:seed --class=SkalaSeeder
php artisan skala:ukur --json=hasil.json
mysql -e "DROP DATABASE nuqth_bench"
```

Jalankan pengukuran tanpa proses berat lain. Pilihan: `--ulang=20`, `--hanya=<kunci>`. Perintah keluar dengan kode 1 bila ada target yang terlewati.

## Hasil

Waktu dalam milidetik, p50 / p95. Halaman diminta lewat kernel HTTP dalam satu proses, jadi waktu mulai PHP dan jaringan tidak termasuk. "10/50" adalah jumlah kueri saat tabel menampilkan 10 dan 50 baris.

| Halaman | Target p95 | Sebelum | Kueri | Sesudah | Kueri | Status |
| --- | ---: | ---: | ---: | ---: | ---: | --- |
| Dasbor, dari cache | 1.000 | 158 / 167 | 74 | 142 / 152 | 25 | lolos |
| Dasbor, tanpa cache | 1.500 | 856 / 876 | 169 | 602 / 615 | 90 | lolos |
| Daftar santri (10/50) | 1.500 | 174 / 184 | 54/94 | 165 / 195 | 17/17 | lolos |
| Cari santri | 1.500 | 162 / 173 | 49 | 156 / 193 | 17 | lolos |
| Daftar tagihan (10/50) | 1.500 | 138 / 162 | 43/43 | 143 / 176 | 18/18 | lolos |
| Cari tagihan | 1.500 | 282 / 301 | 43 | 279 / 291 | 18 | lolos |
| Daftar pembayaran (10/50) | 1.500 | 113 / 131 | 40/40 | 106 / 128 | 16/16 | lolos |
| Daftar penjualan koperasi (10/50) | 1.500 | 114 / 133 | 42/72 | 106 / 128 | 17/17 | lolos |
| Kasir koperasi | 1.500 | 95 / 116 | 54 | 87 / 109 | 30 | lolos |
| Absen satu kelas | 1.500 | 130 / 149 | 52 | 120 / 130 | 27 | lolos |
| Portal wali, beranda | 1.500 | 41 / 44 | 60 | 30 / 35 | 25 | lolos |
| Portal wali, tagihan | 1.500 | 40 / 44 | 43 | 35 / 38 | 25 | lolos |
| Laporan keuangan | 1.500 | 399 / 418 | 31 | 393 / 418 | 14 | lolos |
| Papan Kendali, tanpa cache | 1.500 | 2.332 / 2.393 | 115 | 1.028 / 1.041 | 89 | lolos |
| Analitik hasil belajar, tanpa cache | 1.500 | 17.387 / 17.530 | 20.469 | 5.192 / 5.270 | 3.150 | **terlewati** |
| Analitik hasil belajar, dari cache | 1.500 | tidak ada cache | | 619 / 634 | 21 | lolos |
| Rapor PDF 30 santri, lewat antrean | 60.000 | 4.218 | 159 | 4.047 | 47 | lolos |

**Yang belum tercapai.** Pembukaan pertama Analitik Hasil Belajar untuk satu jalur masih sekitar 5 detik, dan terulang setiap kali nilai, remedial, rapor, atau absensi berubah. Pembukaan berikutnya memakai cache. Daftar tagihan tidak lebih cepat walau kuerinya berkurang; selisihnya masih dalam rentang goyangan pengukuran.

### Lewat server HTTP

Sepuluh permintaan berurutan ke `php artisan serve` pada data yang sama, tanpa OPcache:

| Halaman | Median | Terlama |
| --- | ---: | ---: |
| Dasbor, dari cache | 977 | 986 |
| Daftar santri | 1.034 | 1.264 |

Selisih sekitar 850 ms terhadap tabel di atas adalah waktu memuat kerangka PHP pada setiap permintaan. Di server, OPcache wajib aktif supaya biaya itu turun.

## Perubahan

| Perubahan | Sebabnya |
| --- | --- |
| `Settings` dan `FeatureFlags` membaca cache satu kali per permintaan | Setiap baris tabel membaca cache basis data lagi; inilah N+1 di daftar santri dan penjualan |
| `LembarNilai::bekal()` memuat nilai satu rombel sekaligus | Rapor dan analitik memuat ulang per mapel. Rekap semua rombel turun dari 48,7 menjadi 13,0 detik |
| `UmurPiutang` memakai baris mentah | Membuat model untuk puluhan ribu tagihan. Turun dari 889 menjadi 97 ms |
| Tiga pemeriksaan jurnal di Papan Kendali digabung | Masing-masing memindai seluruh jurnal: 234 + 92 + 135 ms menjadi 222 ms |
| `whereDate('tanggal', …)` menjadi `where('tanggal', …)` | Fungsi pada kolom membuat indeks tidak terpakai |
| Cache analitik dengan sidik data | Kuncinya memuat jumlah, waktu ubah terakhir, dan total data sumber, jadi koreksi nilai langsung terlihat. Perubahan nama atau KKM tampil paling lambat 15 menit |

Hasil 420 perhitungan (rekap, laporan, dasbor) direkam dengan kode lama dan baru. 418 identik. Dua dasbor berbeda hanya pada teks waktu relatif dan urutan dua bukti transfer yang waktunya sama; tidak ada angka yang berbeda.

## Indeks

Dipasang: `absensi_harian (tanggal, status, deleted_at)`.

| Kueri | Tanpa indeks | Dengan indeks |
| --- | ---: | ---: |
| Rekap absensi hari ini | 68,7 | 1 |
| Grafik 14 hari | 167 | 18 |
| Rekap 30 hari | 163 | 44 |

`EXPLAIN ANALYZE` rekap satu tanggal:

```text
Tanpa  -> Table scan on absensi_harian (actual rows=425858)
Dengan -> Covering index lookup using absensi_harian_tanggal_status_index (actual rows=2999)
```

Ditolak:

| Calon | Alasan |
| --- | --- |
| `jurnal_baris (akun_id, debit, kredit)` | Laporan keuangan hanya 250 menjadi 245 ms |
| `jurnal_baris (jurnal_id, akun_id, debit, kredit)` | Menggantikan indeks kunci asing, dan manfaatnya tidak sepadan |

Kueri terlambat yang tersisa sudah memakai indeks dan lambat karena memang menjumlahkan semua baris: ketuntasan nilai di dasbor (168.712 nilai, sekitar 260 ms, hasilnya di-cache) dan saldo per akun di laporan keuangan (145.890 baris jurnal, sekitar 420 ms, tidak di-cache supaya saldo selalu terbaru).

## Penjaga di CI

`tests/Feature/Performa/AnggaranKueriTest.php` merender delapan halaman dengan 3 lalu 12 santri. Jumlah kueri harus sama dan tidak melewati plafon (D-247). Waktu tidak diuji di CI karena bergantung pada mesin.

## 50 pengguna serentak — wajib di server

Belum dijalankan. Pakai [k6](https://k6.io) dari komputer lain, terhadap VPS yang berisi data latihan:

```bash
k6 run -e BASE_URL=https://alamat-pondok -e SESI="<nama>=<nilai cookie sesi>" tests/Beban/pengguna50.js
```

Lolos bila p95 di bawah 1,5 detik dan tidak ada galat. Cookie sesi setara kata sandi: pakai akun uji, lalu keluar dari akun itu setelah selesai.
