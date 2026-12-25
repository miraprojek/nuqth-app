# Checklist rilis NUQTH APP

**Status Fase 13 (2026-12-25): selesai secara lokal, menunggu verifikasi server.** Butir yang masih kosong ada dua jenis: "Wajib di server" (dengan perintah pemeriksaannya) dan "Terbuka" (diputuskan tidak dikerjakan di Fase 13, D-249).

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
- [ ] **Terbuka**: 15+ skenario `tests/AgentEvals` dijalankan dengan Claude Code.
  - Alasan: `claude` meminta login pemilik akun. Dua puluh skenario sudah lolos secara luring lewat `AgentEvalsTest`.
  - Dampak: perilaku model nyata (memilih tool, menolak perintah titipan) belum terbukti.
  - Cara menutup: login, lalu ikuti `docs/AGENT.md` §4.
- [x] Hermes tersambung dan menjalankan alur baca, R1, dan R2. Bukti: Hermes 1.0.7 lewat stdio: baca, `dry_run` lalu simpan draf, dan pengajuan R2. Pengajuan disetujui lewat Action `PutuskanAksiAgent`, bukan klik di panel (2026-12-25). Sambungan HTTP dari Hermes belum dicoba.
- [ ] **Wajib di server**: `/mcp` hanya lewat HTTPS dengan batas laju sendiri.
  - `curl -sI http://ALAMAT/mcp` harus menjawab 301 ke `https://`.
  - `curl -s -o /dev/null -w '%{http_code}\n' -X POST https://ALAMAT/mcp` harus menjawab 401.

## B. Keamanan & privasi (13B)

- [x] Matriks OWASP ASVS L1 di `docs/KEAMANAN.md`, termasuk risiko sisa. Audit internal, bukan uji penetrasi (2026-12-25).
- [x] Header CSP, HSTS, `X-Frame-Options`, dan `nosniff`. Bukti: `HeaderKeamananTest` dan pemeriksaan browser di panel, portal, kiosk, dan halaman publik (2026-12-25). CSP panel masih memuat `unsafe-inline` dan `unsafe-eval` (R4). HSTS hanya diuji dengan permintaan HTTPS tiruan.
- [ ] **Wajib di server**: cookie `secure`, `httponly`, dan `samesite=lax`. `.env.example` sudah memuatnya dan `pondok:periksa` gagal bila `secure` mati (2026-12-25).
  - `curl -sI https://ALAMAT/admin/login | grep -i set-cookie` harus memuat ketiganya pada cookie sesi.
- [x] `trustProxies` diatur lewat `TRUSTED_PROXIES`. Bukti: `PondokPeriksaTest` (header proxy hanya dipercaya dari alamat terdaftar) (2026-12-25).
- [x] 2FA wajib untuk Super Admin, Bendahara, dan Mudir. Bukti: `KeamananAkunTest` (2026-12-25).
- [x] Batas laju masuk (5 per menit) dan API. Bukti: `KeamananAkunTest`, `FondasiApiTest`, `SapuanRuteTest` (2026-12-25).
- [x] Kolom sensitif terenkripsi (NIK, rekening, konseling, kesehatan, IQ). Bukti: `SantriTest`, `PegawaiTest`, `DisiplinKonselingTest`, `AsramaUksKesiswaanTest`, `IqEksternalTest` (2026-12-25).
- [x] Unggahan sensitif di disk privat dan berkasnya menolak pengguna unit lain. Bukti: `SapuanUnggahanTest`, `IsolasiUnduhanTest`; lima celah lintas unit ditemukan dan ditutup (2026-12-25).
- [x] Semua rute non-publik menolak tamu. Bukti: `SapuanRuteTest` (2026-12-25).
- [x] Audit log tidak bisa diubah lewat aplikasi dan tidak pernah dihapus berkala. Bukti: `AuditLogTest`; tidak ada kode yang menghapus `audit_logs` (2026-12-25). Akses langsung ke basis data tetap bisa mengubahnya (R3).
- [ ] **Terbuka**: UU PDP. Hapus data, persetujuan GPS dan wajah, serta daftar pihak ketiga sudah ada. Permintaan **salinan data** baru ada untuk data potensi.
  - Alasan: butuh alur dan format baru, di luar lingkup 13C.
  - Dampak: permintaan salinan data lain harus dilayani petugas secara manual.
  - Cara menutup: Action ekspor satu santri beserta alur permintaannya; sementara itu petugas memakai cetakan biodata, rapor, dan riwayat tagihan.
- [ ] **Terbuka**: foto santri tidak tampil di halaman publik tanpa izin. Halaman publik tidak memakai foto data santri dan direktori alumni bersifat opt-in, tetapi foto galeri belum punya penanda izin.
  - Alasan: butuh kolom dan alur persetujuan baru.
  - Dampak: kepatuhan bergantung pada petugas yang mengunggah.
  - Cara menutup: penanda izin wajib saat mengunggah galeri; sementara itu, unggah hanya foto yang izinnya sudah dipegang pondok.
- [x] Rahasia tidak pernah ditampilkan utuh. Bukti: `KesiapanRilisTest`; kunci WA dan webhook terenkripsi di basis data dan tidak muncul di JSON maupun halamannya, kunci AI dan pembayaran hanya di `.env` (2026-12-25).
- [x] `composer audit` dan `npm audit` tanpa temuan; keduanya ada di CI (2026-12-25).

## C. Backup & pemulihan (13B)

- [x] Perintah backup terenkripsi, harian dan mingguan, dengan retensi. Bukti: `cadangan:buat`, `CadanganTest` (2026-12-25).
- [x] Uji pulih ke basis data kosong. Bukti: 328 tabel dan 22.735 berkas cocok, jurnal seimbang, NIK dan konseling terbaca, login berhasil; dibuat 41,6 detik dan dipulihkan 101,4 detik (2026-12-25, laptop Windows).
- [x] `docs/RESTORE.md` lengkap (2026-12-25).
- [ ] **Wajib di server**: salinan backup ke luar server dan uji pulih tiap bulan.
  - `php artisan cadangan:buat` harus melaporkan salinan luar, lalu berkasnya diperiksa di tujuan.
  - Uji pulih ke basis data kosong mengikuti `docs/RESTORE.md`.

## D. Instalasi & deployment (13B)

- [x] `php artisan pondok:install`, idempoten. Bukti: `PondokInstallTest` (2026-12-25).
- [x] `docs/INSTALASI.md` dan `.env.example` berkomentar lengkap untuk produksi (2026-12-25). Panduannya belum dijalankan di VPS.
- [ ] **Wajib di server**: HTTPS wildcard, HSTS, Nginx, PHP-FPM, Supervisor, cron, dan OPcache berjalan (uji beban 13A: tanpa OPcache satu panggilan sekitar 0,85 detik).
  - `php artisan pondok:periksa` keluar dengan kode 0; perintah ini juga memeriksa detak penjadwal dan antrean.
  - `curl -sI https://ALAMAT | grep -i strict-transport-security` harus berisi.
  - `sudo nginx -t`, `sudo supervisorctl status`, dan `cat /etc/cron.d/nuqth` tanpa galat dan memuat `schedule:run`.
  - `php-fpm8.4 -i | grep opcache.enable` harus `On`.
- [ ] **Wajib di server**: gateway WA dan pembayaran diuji dengan kredensial pondok.
  - WA: tekan Periksa di menu Perangkat WhatsApp, kirim pengumuman ke satu nomor uji, lalu periksa statusnya di Log Notifikasi.
  - Pembayaran: buat satu invoice mode sandbox, bayar di simulator penyedia, lalu pastikan invoice lunas dan jurnalnya terbentuk.

## E. Performa & skala (13C)

- [x] Seed 3.000 santri dan 300 pegawai. Bukti: `SkalaSeeder` di `nuqth_bench`; seluruh pemeriksaan integritas dan subledger Papan Kendali hijau; `PenjagaSkalaTest` (2026-12-25).
- [x] Halaman umum p95 < 1,5 detik dan dasbor dari cache < 1 detik. Bukti: `skala:ukur`, sepuluh halaman umum p95 35–291 ms dan dasbor 152 ms dalam proses; lewat server HTTP tanpa OPcache dasbor paling lama 986 ms dan daftar santri 1.264 ms (2026-12-25, laptop Windows). Rincian dan indeks di `docs/PERFORMA.md`; jumlah kueri dijaga `AnggaranKueriTest`.
- [ ] Analitik Hasil Belajar < 1,5 detik tanpa cache. Belum: 5,3 detik (semula 17,5 detik). Dari cache 0,63 detik.
  - Dampak: pembukaan pertama setelah nilai atau absensi berubah terasa lambat pada 3.000 santri.
  - Cara menutup: hitung di antrean setelah nilai difinalkan, lalu tampilkan hasil terakhir.
- [x] Rapor PDF satu kelas < 60 detik di antrean. Bukti: 30 santri dalam 4 detik (2026-12-25, laptop Windows).
- [ ] **Wajib di server**: 50 pengguna serentak di VPS 2 vCPU/4 GB.
  - `k6 run -e BASE_URL=https://ALAMAT -e SESI="nama_cookie=nilai" tests/Beban/pengguna50.js` harus lolos semua ambang (p95 < 1,5 detik, galat < 1%).

## F. Pengalaman pengguna & dokumentasi (13C)

- [x] Panduan & Contoh untuk setiap halaman menu, tur utama untuk setiap peran, dan peta Pemandu AI yang sesuai menu. Bukti: `PanduanLengkapTest`, `TurDanPemanduTest`, serta cek browser 1440 dan 375 (2026-12-25).
- [x] Kontras, sasaran sentuh ≥ 44 px, dan RTL. Bukti: `KesiapanRilisTest` (26 pasangan warna ≥ 4,5:1, teks Arab selalu bertanda) dan pengukuran browser 375 px di dasbor, daftar santri, dan tiga halaman portal; tombol bawaan Filament yang semula 20–40 px sudah diperluas (2026-12-25). Pengecualian: tombol × pada lencana filter 20 px, dengan "Hapus semua filter" sebagai pengganti. Halaman lain tidak diukur satu per satu.
- [x] Zona waktu, format tanggal, format rupiah, dan nomor HP E.164 (disimpan tanpa tanda +). Bukti: `KesiapanRilisTest`, `TeleponTest` (2026-12-25).
- [x] PWA: manifest, ikon, halaman luring, dan service worker. Bukti: `KesiapanRilisTest` (2026-12-25).
- [ ] **Wajib di server**: pasang PWA di satu HP Android dan satu iPhone lewat HTTPS, matikan internet, lalu buka; halaman luring harus tampil.

## G. Pengujian (setiap sesi)

- [x] Suite penuh, Pint, Larastan, `npm run build`, `composer audit`, dan `npm audit` lolos. Bukti: 1.715 tes (18.057 asersi) dalam satu putaran paralel 4 proses: 1.713 lulus dan 2 gagal. Keduanya kesalahan tes (harapan lama soal panduan Suara Bel, dan pencarian "Rp" yang kadang cocok dengan nonce CSP acak); diperbaiki dan berkasnya lulus saat dijalankan ulang. Suite penuh tidak diulang setelahnya (2026-12-25).
- [ ] CI GitHub hijau di `main`. Merge terakhir (13B) hijau; cabang 13C belum di-push. Periksa dengan `gh run list --branch main --limit 1` setelah digabung.
- [ ] **Terbuka**: cakupan ≥ 70% baris untuk `app/Actions`, `app/Accounting`, `app/Agent`, dan `app/Mcp`.
  - Alasan: PCOV dan Xdebug tidak terpasang, jadi belum pernah diukur.
  - Dampak: bagian kode yang tidak tersentuh tes tidak diketahui.
  - Cara menutup: pasang PCOV, lalu `php artisan test --parallel --processes=4 --coverage --min=70`.
- [ ] **Terbuka**: tes browser untuk tujuh alur utama (SPEC §19).
  - Alasan: butuh dependensi baru (Playwright atau Dusk) dan folder `tests/Browser` belum ada.
  - Dampak: galat JavaScript atau tata letak hanya ketahuan lewat pemeriksaan manual.
  - Cara menutup: setujui dependensinya di `docs/DECISIONS.md`, lalu tulis ketujuh alur.
