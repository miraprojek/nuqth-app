# Backup dan pemulihan

## Yang wajib diingat

**Simpan `APP_KEY` di luar server dan terpisah dari arsip backup**, misalnya di pengelola sandi milik pimpinan dan bendahara. Arsip `.nqc` dikunci dengan kunci turunan `APP_KEY`. Tanpa `APP_KEY`, arsip tidak bisa dibuka oleh siapa pun, termasuk pengembang. Menyimpan keduanya di tempat yang sama membuat enkripsinya tidak berguna.

Bila `APP_KEY` diganti, pindahkan kunci lama ke `APP_PREVIOUS_KEYS`. Arsip lama dan kolom terenkripsi tetap terbaca lewat kunci itu.

## Isi arsip

`php artisan cadangan:buat` menghasilkan `nuqth-harian-YYYYmmdd-HHiiss.nqc` dan berkas `.sha256` di `storage/app/cadangan` (atau `CADANGAN_FOLDER`). Isinya:

- seluruh basis data;
- berkas privat dan publik, kecuali folder `tmp`, `livewire-tmp`, `cadangan-dev`, `cadangan`, dan folder backup sendiri;
- manifes berisi SHA-256 tiap berkas dan jumlah baris tiap tabel.

`.env` **tidak** ikut. Simpan salinannya terpisah, bersama `APP_KEY`.

| Pengaturan `.env` | Arti | Bawaan |
|---|---|---|
| `CADANGAN_FOLDER` | Tempat arsip | `storage/app/cadangan` |
| `CADANGAN_FOLDER_LUAR` | Folder di disk lain (NAS atau mount rclone) | kosong, tidak disalin |
| `CADANGAN_FOLDER_BINER` | Folder berisi `mysqldump` dan `mysql` | memakai `PATH` |
| `CADANGAN_RETENSI_HARIAN` | Jumlah arsip harian yang disimpan | 7 |
| `CADANGAN_RETENSI_MINGGUAN` | Jumlah arsip mingguan yang disimpan | 5 |

Jadwal di production: harian pukul 01.00 dan mingguan hari Ahad pukul 02.00. Retensi hanya menghapus berkas dengan pola nama di atas. Sediakan ruang kosong sekitar tiga kali ukuran arsip.

Bila folder luar tidak terpasang, perintah berakhir dengan galat, tetapi arsip di server tetap ada. `php artisan pondok:periksa` memberi peringatan bila arsip terakhir lebih tua dari 26 jam.

## Memulihkan

Perintah pemulihan tidak pernah menimpa data. Basis data dan folder tujuan harus kosong; bila tidak, perintah berhenti sebelum menulis apa pun. Segel enkripsi, manifes, dan SHA-256 juga diperiksa lebih dulu.

### 1. Siapkan server

Server baru dipasang sampai langkah 4 di [INSTALASI.md](INSTALASI.md). **Jangan** jalankan `key:generate` atau `pondok:install`. Isi `.env` dengan `APP_KEY` lama.

Di server yang masih berjalan, hentikan dulu aplikasinya:

```bash
sudo -u www-data php artisan down
sudo supervisorctl stop nuqth-antrean:*
```

### 2. Buat basis data kosong

```bash
sudo mysql -e "CREATE DATABASE nuqth_pulih CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci; GRANT ALL ON nuqth_pulih.* TO 'nuqth'@'localhost';"
```

### 3. Pulihkan

Letakkan arsip beserta berkas `.sha256` di sebelahnya.

```bash
sudo -u www-data php artisan cadangan:pulihkan /jalur/nuqth-harian-20261225-010000.nqc --basis-data=nuqth_pulih --folder=/var/www/nuqth/storage/pulih
```

Lanjutkan hanya bila keluarannya "Jumlah baris dan SHA-256 cocok". Bila perintah gagal di tengah jalan, hapus basis data dan folder tujuan itu, lalu ulangi.

### 4. Pakai hasilnya

Data lama dipindah, bukan dihapus.

```bash
cd /var/www/nuqth/storage
sudo mv app/private app/private-lama
sudo mv app/public app/public-lama
sudo mv pulih/privat app/private
sudo mv pulih/publik app/public
sudo chown -R www-data:www-data app
```

Ubah `DB_DATABASE=nuqth_pulih` di `.env`, lalu:

```bash
cd /var/www/nuqth
sudo -u www-data php artisan migrate --force
sudo -u www-data php artisan config:cache
sudo supervisorctl start nuqth-antrean:*
sudo -u www-data php artisan up
sudo -u www-data php artisan pondok:periksa
```

### 5. Periksa

- Masuk sebagai Super Admin dan sebagai satu santri.
- Buka satu data santri ber-NIK, satu foto, dan satu PDF rapor.
- Cocokkan Neraca dengan laporan terakhir yang dicetak.

Hapus `app/private-lama`, `app/public-lama`, dan basis data lama setelah pondok memastikan semuanya benar.

## Uji pulih bulanan (wajib di server)

Backup yang belum pernah dipulihkan belum bisa diandalkan. Tiap bulan, ambil arsip dari **folder luar**, pulihkan ke basis data dan folder uji (langkah 2 dan 3), periksa, lalu hapus keduanya. Catat di tabel ini.

| Tanggal | Tempat | Arsip | Buat | Pulihkan | Hasil |
|---|---|---|---|---|---|
| 25-12-2026 | Laptop Windows, MySQL 8.4 | 1,5 GB: 328 tabel, 107.849 baris, 22.735 berkas | 41,6 detik | 101,4 detik | Cocok |

Pemeriksaan uji 25-12-2026, dengan skrip terpisah dari perintah pemulihan:

- `CHECKSUM TABLE` sama di 327 dari 328 tabel. Yang berbeda `audit_logs`, satu baris, yaitu catatan backup itu sendiri yang ditulis setelah dump.
- SHA-256 semua 22.735 berkas sama dengan aslinya.
- Tidak ada jurnal timpang (694 baris jurnal).
- NIK santri dan catatan konseling terbaca. Rekening pegawai belum terbukti karena data ujinya kosong.
- Login akun santri berhasil dan Portal terbuka; sandi yang salah ditolak.
- Pemulihan kedua ke target yang sama, dan pemulihan ke basis data yang sedang dipakai, sama-sama ditolak.

Durasi di VPS akan berbeda, terutama bila disknya lebih lambat.
