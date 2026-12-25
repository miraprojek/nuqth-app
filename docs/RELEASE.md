# Checklist rilis NUQTH APP

Sumber butir: `docs/SPEC.md` §13.13, §14, §15, §17 (Fase 13), §19, dan §20.

**Aturan centang**
- `[x]` hanya bila sudah dijalankan pada Fase 13 dan buktinya tertulis (tes, perintah, atau angka) beserta tanggalnya.
- Butir yang fiturnya sudah ada tetapi belum diuji ulang pada Fase 13 tetap `[ ]`.
- **Wajib di server** berarti butir itu tidak bisa dibuktikan di laptop. Centang setelah dijalankan di VPS pondok.

## A. MCP & AI Agent (13A)

- [x] Setiap tool punya tes skop, risiko, `dry_run`, dan `idempotency_key`. Bukti: `KatalogMcpTest`, `TataKelolaRisikoTest`, `TulisKatalogTest` (2026-12-25).
- [x] `tools/list` memuat semua tool sesuai skop token dalam satu halaman. Bukti: `OtentikasiMcpTest`; Inspector menerima 89 tool untuk skop penuh dan 23 untuk token tipikal, tanpa `nextCursor` (2026-12-25).
- [x] Tidak ada kebocoran NIK, IQ, penalaran, konseling, kunci soal, isi surat rahasia, atau PIN lewat tool. Bukti: `BocorKatalogTest`, `IsolasiKatalogTest` (2026-12-25).
- [x] MCP Inspector menampilkan dan menjalankan tool terhadap server lokal. Bukti: `tools/list` dan 10 tool dari domain berbeda berstatus `ok` pada data demo (2026-12-25).
- [x] Uji beban: 5 agent × 60 panggilan per menit tanpa galat. Bukti: 300 panggilan dalam 60 detik, 0 galat, p95 488 ms, dengan OPcache aktif dan satu proses PHP per agent. Tanpa OPcache tetap 0 galat, tetapi selesai dalam 88 detik dan p95 27 detik (2026-12-25, laptop Windows).
- [ ] 15+ skenario `tests/AgentEvals` dijalankan dengan Claude Code. Belum: `claude` meminta login. Dua puluh skenario lolos secara luring lewat `AgentEvalsTest`; langkah uji ada di `docs/AGENT.md` §4.
- [x] Hermes tersambung dan menjalankan alur baca, R1, dan R2. Bukti: Hermes 1.0.7 lewat stdio: baca, `dry_run` lalu simpan draf, dan pengajuan R2. Pengajuan disetujui lewat Action `PutuskanAksiAgent`, bukan klik di panel (2026-12-25). Sambungan HTTP dari Hermes belum dicoba.
- [ ] **Wajib di server**: `/mcp` hanya lewat HTTPS dengan batas laju sendiri.

## B. Keamanan & privasi (13B)

- [x] Matriks OWASP ASVS L1 di `docs/KEAMANAN.md`, termasuk risiko sisa. Audit internal, bukan uji penetrasi (2026-12-25).
- [x] Header CSP, HSTS, `X-Frame-Options`, dan `nosniff`. Bukti: `HeaderKeamananTest` dan pemeriksaan browser di panel, portal, kiosk, dan halaman publik (2026-12-25). CSP panel masih memuat `unsafe-inline` dan `unsafe-eval` (R4). HSTS hanya diuji dengan permintaan HTTPS tiruan.
- [ ] Cookie `secure`, `httponly`, dan `samesite=lax`. `.env.example` sudah memuatnya dan `pondok:periksa` gagal bila `secure` mati (2026-12-25). **Wajib di server**: periksa cookie nyata lewat HTTPS.
- [x] `trustProxies` diatur lewat `TRUSTED_PROXIES`. Bukti: `PondokPeriksaTest` (header proxy hanya dipercaya dari alamat terdaftar) (2026-12-25).
- [x] 2FA wajib untuk Super Admin, Bendahara, dan Mudir. Bukti: `KeamananAkunTest` (2026-12-25).
- [x] Batas laju masuk (5 per menit) dan API. Bukti: `KeamananAkunTest`, `FondasiApiTest`, `SapuanRuteTest` (2026-12-25).
- [x] Kolom sensitif terenkripsi (NIK, rekening, konseling, kesehatan, IQ). Bukti: `SantriTest`, `PegawaiTest`, `DisiplinKonselingTest`, `AsramaUksKesiswaanTest`, `IqEksternalTest` (2026-12-25).
- [x] Unggahan sensitif di disk privat dan berkasnya menolak pengguna unit lain. Bukti: `SapuanUnggahanTest`, `IsolasiUnduhanTest`; lima celah lintas unit ditemukan dan ditutup (2026-12-25).
- [x] Semua rute non-publik menolak tamu. Bukti: `SapuanRuteTest` (2026-12-25).
- [x] Audit log tidak bisa diubah lewat aplikasi dan tidak pernah dihapus berkala. Bukti: `AuditLogTest`; tidak ada kode yang menghapus `audit_logs` (2026-12-25). Akses langsung ke basis data tetap bisa mengubahnya (R3).
- [ ] UU PDP: Kebijakan Privasi, permintaan akses dan hapus data, persetujuan GPS dan foto wajah, catatan pihak ketiga. Audit 13B: hapus data, persetujuan, dan daftar pihak ketiga sudah ada. Permintaan **salinan data** baru ada untuk data potensi; alur umumnya belum ada.
- [ ] Foto santri tidak tampil di halaman publik tanpa izin; direktori alumni bersifat opt-in. Audit 13B: halaman publik tidak memakai foto data santri dan direktori menyaring persetujuan, tetapi galeri bergantung pada petugas dan belum punya penanda izin.
- [ ] Rahasia (kunci API gateway dan AI) tidak pernah ditampilkan utuh. Audit 13B: kunci WA terenkripsi dan tersembunyi dari model, kunci AI dan pembayaran hanya di `.env`. Belum ada tes khusus.
- [x] `composer audit` dan `npm audit` tanpa temuan; keduanya ada di CI (2026-12-25).

## C. Backup & pemulihan (13B)

- [x] Perintah backup terenkripsi, harian dan mingguan, dengan retensi. Bukti: `cadangan:buat`, `CadanganTest` (2026-12-25).
- [x] Uji pulih ke basis data kosong. Bukti: 328 tabel dan 22.735 berkas cocok, jurnal seimbang, NIK dan konseling terbaca, login berhasil; dibuat 41,6 detik dan dipulihkan 101,4 detik (2026-12-25, laptop Windows).
- [x] `docs/RESTORE.md` lengkap (2026-12-25).
- [ ] **Wajib di server**: salinan backup ke luar server dan uji pulih tiap bulan.

## D. Instalasi & deployment (13B)

- [x] `php artisan pondok:install`, idempoten. Bukti: `PondokInstallTest` (2026-12-25).
- [x] `docs/INSTALASI.md` dan `.env.example` berkomentar lengkap untuk produksi (2026-12-25). Panduannya belum dijalankan di VPS.
- [ ] **Wajib di server**: HTTPS wildcard, Nginx, PHP-FPM, Supervisor, cron, dan OPcache berjalan (uji beban 13A: tanpa OPcache satu panggilan sekitar 0,85 detik).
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
