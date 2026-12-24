# Checklist rilis NUQTH APP

Sumber butir: `docs/SPEC.md` §13.13, §14, §15, §17 (Fase 13), §19, dan §20.

**Aturan centang**
- `[x]` hanya bila sudah dijalankan pada Fase 13 dan buktinya tertulis (tes, perintah, atau angka) beserta tanggalnya.
- Butir yang fiturnya sudah ada tetapi belum diuji ulang pada Fase 13 tetap `[ ]`.
- **Wajib di server** berarti butir itu tidak bisa dibuktikan di laptop. Centang setelah dijalankan di VPS pondok.

## A. MCP & AI Agent (13A)

- [ ] Setiap tool punya tes skop, risiko, `dry_run`, dan `idempotency_key`.
- [ ] `tools/list` memuat semua tool sesuai skop token dalam satu halaman.
- [ ] Tidak ada kebocoran NIK, IQ, penalaran, konseling, kunci soal, isi surat rahasia, atau PIN lewat tool.
- [ ] MCP Inspector menampilkan dan menjalankan tool terhadap server lokal.
- [ ] Uji beban: 5 agent × 60 panggilan per menit tanpa galat.
- [ ] 15+ skenario `tests/AgentEvals` dijalankan dengan Claude Code.
- [ ] Hermes tersambung dan menjalankan alur baca, R1, dan R2.
- [ ] **Wajib di server**: `/mcp` hanya lewat HTTPS dengan batas laju sendiri.

## B. Keamanan & privasi (13B)

- [ ] Matriks OWASP ASVS L1 di `docs/KEAMANAN.md`.
- [ ] Header CSP, HSTS, `X-Frame-Options`, dan `nosniff`. Audit 13A: belum ada secara global.
- [ ] Cookie `secure`, `httponly`, dan `samesite=lax`. Audit 13A: `SESSION_SECURE_COOKIE` belum ada di `.env.example`.
- [ ] `trustProxies` diatur untuk server di belakang Nginx. Audit 13A: belum ada.
- [ ] 2FA wajib untuk Super Admin, Bendahara, dan Mudir.
- [ ] Batas laju masuk (5 per menit) dan API.
- [ ] Kolom sensitif terenkripsi (NIK, rekening, konseling, kesehatan, IQ).
- [ ] Unggahan sensitif di disk privat dan berkasnya menolak pengguna unit lain.
- [ ] Semua rute non-publik menolak tamu.
- [ ] Audit log tidak bisa diubah dan disimpan minimal 2 tahun.
- [ ] UU PDP: Kebijakan Privasi, permintaan akses dan hapus data, persetujuan GPS dan foto wajah, catatan pihak ketiga.
- [ ] Foto santri tidak tampil di halaman publik tanpa izin; direktori alumni bersifat opt-in.
- [ ] Rahasia (kunci API gateway dan AI) tidak pernah ditampilkan utuh.
- [ ] `composer audit` dan `npm audit` tanpa temuan. Audit 13A: `npm audit` belum ada di CI.

## C. Backup & pemulihan (13B)

- [ ] Perintah backup terenkripsi, harian dan mingguan, dengan retensi. Audit 13A: belum ada.
- [ ] Uji pulih ke basis data kosong: jumlah baris, checksum berkas, jurnal seimbang, kolom terenkripsi terbaca.
- [ ] `docs/RESTORE.md` lengkap. Audit 13A: baru berisi judul.
- [ ] **Wajib di server**: salinan backup ke luar server dan uji pulih tiap bulan.

## D. Instalasi & deployment (13B)

- [ ] `php artisan pondok:install`. Audit 13A: belum ada.
- [ ] `docs/INSTALASI.md` dan `.env.example` berkomentar lengkap untuk produksi.
- [ ] **Wajib di server**: HTTPS wildcard, Nginx, PHP-FPM, Supervisor, dan cron berjalan.
- [ ] **Wajib di server**: gateway WA dan pembayaran diuji dengan kredensial pondok.

## E. Performa & skala (13C)

- [ ] Seed 3.000 santri dan 300 pegawai.
- [ ] Halaman umum p95 < 1,5 detik dan dasbor dari cache < 1 detik.
- [ ] Rapor PDF satu kelas < 60 detik di antrean.
- [ ] **Wajib di server**: 50 pengguna serentak di VPS 2 vCPU/4 GB.

## F. Pengalaman pengguna & dokumentasi (13C)

- [ ] Panduan & Contoh untuk setiap halaman menu. Audit 13A: sekitar 90 dari 197 halaman belum punya.
- [ ] Kontras, sasaran sentuh ≥ 44 px, dan RTL di rapor dan soal.
- [ ] Zona waktu, format tanggal, format rupiah, dan nomor HP E.164.
- [ ] PWA: manifest, ikon, halaman luring, dan pemasangan.

## G. Pengujian (setiap sesi)

- [ ] Suite penuh, Pint, Larastan, `npm run build`, dan `composer audit` lolos.
- [ ] CI GitHub hijau di `main`.
- [ ] Cakupan ≥ 70% baris untuk `app/Actions`, `app/Accounting`, `app/Agent`, dan `app/Mcp`. Audit 13A: belum pernah diukur.
- [ ] Tes browser untuk tujuh alur utama (SPEC §19). Audit 13A: folder `tests/Browser` belum ada.
