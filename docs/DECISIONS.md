# DECISIONS — Catatan keputusan teknis

Format: tanggal · keputusan · alasan · dampak/kapan ditinjau ulang.

## Fase 0 — Fondasi (2026-12-13)

### D-001 · Versi paket
Dikunci di `composer.lock` / `package-lock.json`. Saat Fase 0: PHP 8.4.28 (lokal) · Laravel 13.46 · Filament 5.12.6 · Livewire 4.4 · Pest 5.4 · Larastan 3.16 · Tailwind CSS 4 (Vite 7).
Filament minimal 5.12.6: versi < 5.12.1 punya advisori keamanan (bypass otorisasi action, XSS RichEditor, dll.). `composer audit` harus bersih.

### D-002 · Audit log memakai tabel sendiri `audit_logs`
Bukan `spatie/laravel-activitylog`. Alasan: butuh kolom wajib `channel` (`web|api|mcp|system`), `agent_token_id`, `risk`, dan audit dicatat per **Action** (bukan per model). Model `AuditLog` tidak bisa diubah/dihapus dari aplikasi (melempar exception).

### D-003 · Feature flags memakai tabel sendiri `feature_flags`
Bukan Laravel Pennant. Alasan: SPEC §7.1 meminta kolom `unit_id` (override per unit) dan daftar modul yang tetap (registri di `config/nuqth.php`). Urutan: baris unit → baris global → default config.

### D-004 · Settings key/value JSON + cache
Tabel `settings` (key unik, value JSON). Default di `config/nuqth.php`. Istilah (Santri/Ustadz/Mudir/Wali Santri) disimpan sebagai `istilah.*` dan dibaca lewat helper `istilah()`.

### D-005 · Test memakai MySQL (`nuqth_test`), bukan SQLite
Agar perilaku sama dengan produksi (MySQL 8). `--parallel` membuat `nuqth_test_test_N`, sehingga user DB butuh hak pada pola `nuqth\_%`.

### D-006 · Queue/cache/session = `database` dulu
Redis + Horizon (SPEC §3) ditunda sampai ada job berat (Fase 4/8). `database` adalah fallback resmi SPEC untuk hosting kecil.

### D-007 · Docker/Sail dilewati
Opsional di SPEC §17. Pengembangan lokal memakai PHP + MySQL native di Windows.

### D-008 · Gerbang panel admin sementara = `users.status = aktif` — DIGANTI di Fase 1 (D-016)
Peran & izin (spatie/laravel-permission) baru di Fase 1. Sampai saat itu semua user aktif boleh masuk panel; hanya akun demo yang ada.

### D-009 · Antrean persetujuan & idempotency ditunda
`ActionRunner` sudah memutuskan risiko (Execute / RequireApproval / Reject). `RequireApproval` diteruskan ke kontrak `ApprovalQueue`; implementasi Fase 0 = `NullApprovalQueue` (menolak dengan pesan). Tabel `agent_actions` + antrean nyata di Fase 12; `Idempotency-Key` di Fase 11/12.

### D-010 · dry_run generik = jalankan lalu rollback
`ActionRunner` menjalankan `handle()` di dalam transaksi lalu `rollBack()`, tanpa audit. Konsekuensi: efek samping di luar DB (notifikasi, file) dalam Action WAJIB memakai `afterCommit`/`DB::afterCommit` supaya tidak terjadi saat dry_run.

### D-011 · Kesalahan otorisasi & validasi = exception standar Laravel
`AuthorizationException` dan `ValidationException` dilempar apa adanya (ditangani Filament/HTTP). Penolakan karena risiko atau modul mati dikembalikan sebagai `ActionResult` berstatus `rejected` (format SPEC §13.8).

### D-013 · Action tanpa perubahan tidak ditulis ke audit
Bila `ActionResult` tidak punya subjek dan `before`/`after` kosong (`changedNothing()`), ActionRunner melewati audit agar Riwayat Aktivitas tidak penuh baris kosong. Pengaturan teks menyamakan `null` (isian form kosong) dengan `''`.

### D-014 · Lingkungan lokal Windows
PHP 8.4.28 resmi (windows.php.net, ada ekstensi `intl` yang diwajibkan Filament) di `~/.config/herd-lite/php84`; build php.new tidak punya `intl`. MySQL 8.4 lokal memakai user `root` (pilihan pemilik produk); di CI/produksi pakai user khusus berhak `nuqth\_%`.

### D-012 · Terjemahan pesan validasi Indonesia penuh ditunda ke Fase 1 — SELESAI di Fase 1
`APP_LOCALE=id`; Filament sudah punya terjemahan `id`. File `lang/id/validation.php` ditambahkan di Fase 1 bersama form akun.

## Fase 1 — Organisasi & akun (2026-12-13)

### D-015 · Cakupan unit = pivot `unit_user` + peran global
Bukan fitur *teams* spatie: satu akun bisa mengajar di beberapa unit dengan peran yang sama, dan teams memaksa peran per tim. Unit yang boleh diakses diambil dari pivot; izin `unit.akses_semua` (Super Admin, Mudir, Bendahara) melewatinya. Trait `TerikatUnit` memasang global scope `unit` hanya bila ada aktor web/agent yang terbatas (`AksesUnit`); sistem/console tidak dibatasi. Action yang menulis data berunit tetap memeriksa `unit_id` (scope bukan pengganti otorisasi). Data tanpa unit (agenda "semua unit") hanya boleh ditulis aktor dengan akses semua unit.

### D-016 · Registri izin di `config/nuqth_izin.php`, seeder tidak menimpa
Izin berpola `modul.aksi`; peran bawaan memakai pola (`*`, `kalender.*`, `*.view`). `PeranSeeder` membuat izin/peran yang belum ada dan memberi izin bawaan **hanya** untuk peran baru atau izin baru, sehingga kustomisasi pondok lewat halaman Peran & Izin aman saat deploy. Slug peran stabil; label = `pengaturan('peran.<slug>')` bila diisi, kalau tidak dari istilah (`ustadz`, `mudir`, `wali`, `santri`). Panel `/admin` hanya untuk peran dengan `panel: true` (santri, wali santri, alumni ke portal Fase 10). Menggantikan D-008.

### D-017 · 2FA = MFA bawaan Filament 5 + middleware per peran
`AppAuthentication` (TOTP) dengan kode pemulihan, tanpa Fortify. Panel diset `isRequired: true` agar rute setup terdaftar, lalu middleware `WajibkanDuaLangkah` hanya meneruskan pemeriksaan wajib-2FA untuk peran di `nuqth_izin.wajib_2fa` (super_admin, mudir, bendahara — SPEC §14). Peran lain mengaktifkan sendiri di Profil. Saat "masuk sebagai", kewajiban 2FA dan ganti sandi pengguna target dilewati.

### D-018 · Satu tahun ajaran aktif per unit dijamin di DB
Kolom generated `aktif_unit_id = CASE WHEN is_aktif = 1 AND deleted_at IS NULL THEN unit_id END` + unique index, selain pemeriksaan di Action. Tahun ajaran dibuat nonaktif; diaktifkan lewat `AktifkanTahunAjaran` (R3) yang menonaktifkan yang lama dalam satu transaksi. Tahun ajaran yang ditutup tidak bisa diubah.

### D-019 · Pemisahan tugas akun (sementara sampai Fase 6)
Tidak bisa mengubah peran/status akun sendiri; Super Admin aktif maksimal 2 (`nuqth_izin.maks_super_admin`); Super Admin aktif terakhir tidak bisa dicabut/dinonaktifkan; peran istimewa (Super Admin, Admin Unit, Mudir, para Wakil, Bendahara, dan peran kustom) hanya bisa diberikan pemegang `peran.assign` — Super Admin hanya oleh Super Admin; admin unit hanya mengelola akun di unitnya dan perubahan unitnya tidak menyentuh unit di luar cakupannya. Persetujuan dua orang untuk perubahan peran menunggu tabel `persetujuan` (Fase 6).

### D-020 · Unggahan identitas di disk `public` folder `pondok/`
Logo, foto hero, dan logo sponsor disimpan sebagai path di settings. `spatie/laravel-medialibrary` baru dipakai untuk foto santri & dokumen (Fase 2). Butuh `php artisan storage:link` di setiap lingkungan.

### D-021 · Kait `prepare()` dan `rules($input)` di Action; `ActorContext`
`Action::prepare()` menormalkan input sebelum otorisasi/validasi (mis. HP `0812…` → `62812…`; input tidak valid dibiarkan agar validasi menolaknya). `rules()` kini menerima input (untuk unique per unit, abaikan id sendiri). `ActionRunner` memasang aktor aktif di `ActorContext` agar global scope unit dan `created_by/updated_by` (trait `HasPembuat`) tahu siapa pelakunya, termasuk untuk agent.

### D-022 · Sandi & sesi
`Password::defaults()` = min. 8 + huruf + angka + tidak bocor (produksi), min. 8 (lokal/test). Profil mengirim sandi yang sudah di-hash Filament ke `UbahProfilSendiri`; sandi tidak pernah muncul di `ActionResult` atau audit. Reset sandi/nonaktifkan akun menghapus baris `sessions` milik akun itu. Akun yang dibuat/direset admin wajib ganti sandi (`PastikanKeamananAkun`).
## Fase 2 — Master data & impor (2026-12-13)

### D-023 · NIK & rekening dienkripsi; duplikat NIK lewat `nik_hash`
`santri.nik`, `wali.nik`, `pegawai.nik` memakai cast `encrypted`, `pegawai.rekening` `encrypted:array`, `santri.catatan_kesehatan_terbatas` `encrypted`. Karena nilai terenkripsi tidak bisa di-unique/dicari, setiap NIK punya `nik_hash` = HMAC-SHA256 (kunci turunan `APP_KEY`, `App\Support\Nik`) dengan unique index. Ganti `APP_KEY` wajib memakai `APP_PREVIOUS_KEYS` dan menghitung ulang hash. NIK utuh hanya terlihat di form ubah untuk pemegang `santri.lihat_nik` / `pegawai.lihat_rekening`; tabel, detail, audit, dan `ActionResult` selalu termasking (`Masker`).

### D-024 · openspout + dompdf, bukan maatwebsite/browsershot
Baca/tulis .xlsx/.csv dengan `openspout/openspout` (streaming, tanpa PhpSpreadsheet); PDF kartu, buku induk, surat mutasi dengan `barryvdh/laravel-dompdf` (tanpa Chromium di server). QR = SVG `bacon/bacon-qr-code` sebagai data URI, isinya `NUQTH:S:<uuid>` (bukan data pribadi). Kartu hanya PDF (CR80 depan-belakang); ekspor JPG dan rapor berbahasa Arab RTL diputuskan di Fase 4. Di dompdf semua elemen kartu diposisikan dengan `top` (elemen ber-`bottom` meluber ke halaman baru).

### D-025 · Akun dari impor pegawai memakai satu hash acak per batch
bcrypt per baris membuat 500 baris jauh di atas 30 detik. `ImporPegawai` membuat satu `Hash::make(Str::password(40))` per batch (rahasia tidak diketahui siapa pun) dan semua akun `wajib_ganti_sandi`; admin memberi akses lewat "Reset sandi" (OTP WhatsApp di Fase 8). Email yang sudah terdaftar dilewati, bukan galat.

### D-026 · Santri & wali dari impor belum dibuatkan akun
Akun portal santri/wali dibuat di Fase 10. Wali dicocokkan lewat nomor HP (E.164) sehingga kakak-adik berbagi baris wali, termasuk lintas berkas.

### D-027 · `ruang` minimal, `kamar_id`/`halaqah_id` tanpa FK
Tabel `ruang` hanya kode/nama/kapasitas/unit; diperluas Sarpras (Fase 8). Kolom `santri.kamar_id`/`halaqah_id` nullable tanpa FK sampai tabelnya dibuat di Fase 5. Foto santri/pegawai = path di disk privat `local` (kolom `foto`); `spatie/laravel-medialibrary` tidak dipasang karena butuh ekstensi `exif` yang belum ada di PHP lokal — ditinjau lagi saat dokumen santri (Fase 5/8).

### D-028 · Bentrok jadwal = irisan waktu, bukan id jam
`App\Queries\BentrokJadwal` membandingkan jam mulai–selesai pada hari yang sama di tahun ajaran aktif (dicocokkan per nama tahun ajaran karena tiap unit punya baris TA sendiri). Ustadz yang mengajar lintas unit dengan profil jam berbeda tetap terdeteksi. Tiga jenis: ustadz, ruang, slot kelas. Dipakai Action (`BuatJadwal`, `UbahJadwal`, `AturPengampu` saat ganti pengampu) dan form (peringatan sebelum simpan).

### D-029 · Impor = satu Action per berkas, satu audit per batch
`ImporSantri`/`ImporWali`/`ImporPegawai` (R2) memvalidasi semua baris (maks. 500), lalu menyimpan dalam satu transaksi + baris `impor_batch` + satu entri audit berisi ringkasan & id yang dibuat. "Periksa dulu" = Action yang sama lewat dry-run (rollback, tanpa audit). Bila ada galat, tidak ada yang disimpan kecuali "Simpan sebagian" dicentang. Membaca berkas (`BerkasImpor`) di luar Action; Action menerima larik baris sehingga API/agent memakai jalur yang sama.

### D-030 · Cakupan santri per kelas untuk ustadz & wali kelas
Izin `santri.view_kelas` (ustadz, wali kelas) membatasi global scope `kelas` di `Santri` ke kelas yang diampu/diperwalikan (`AksesKelas`); `santri.view` penuh tetap dibatasi unit. Akses cetak dicatat lewat `CatatCetakDokumen` (R1) karena dokumen memuat data pribadi; rute cetak berada di dalam panel (`authenticatedRoutes`).

### D-031 · Ubah sebagian di Action `Ubah*`
`UbahSantri`, `UbahWali`, `UbahPegawai` melengkapi kolom wajib dari data lama di `prepare()` sehingga form, API, dan agent boleh mengirim hanya kolom yang berubah; NIK/rekening yang tidak dikirim tidak ikut terhapus.

## Fase 3A — Kehadiran (2026-12-14)

### D-032 · Fase 3 dibagi 3A dan 3B
3A (sekarang): absensi harian & per sesi (manual + QR kartu), rekap bolos, laporan kehadiran, izin keluar/masuk, jurnal mengajar + verifikasi, kelas kosong & pengganti, jadwal piket, keamanan kelas, absensi pegawai manual. 3B: RFID, pengenalan wajah, geofence & deteksi fake GPS, mode kiosk, absensi pegawai non-manual. Kolom `metode` (`manual|qr|rfid|wajah`) dan `lat/lng` izin sudah disiapkan.

### D-033 · Hari efektif = hari sekolah ∩ bukan libur kalender
`App\Queries\HariEfektif`: tanggal efektif bila hari-nya ada di pengaturan `absensi.hari_sekolah` (bawaan Sabtu–Kamis) dan tidak tertutup agenda `libur` (global atau unit). Agenda `efektif_khusus` mengalahkan keduanya. Mencatat absen di hari tidak efektif ditolak dengan alasan yang jelas; rekap & pola bolos hanya menghitung hari efektif, jadi libur tidak pernah menjadi alpa. Hari sekolah masih global (belum per unit).

### D-034 · Absen normal hanya hari ini; tanggal lampau lewat Koreksi Absensi
`CatatAbsensiHarian`/`CatatAbsensiSesi` (R1) menolak tanggal lampau kecuali aktor sistem (seeder/impor). Mengubah hari lampau = `KoreksiAbsensi` (R2, izin `absensi.koreksi`, alasan wajib, tercatat di audit). Penyimpanan per kelas sekaligus (bulk insert/update, satu entri audit berisi ringkasan + perubahan per santri); kirim ulang tanpa perubahan tidak menulis audit.

### D-035 · Izin berjalan mengisi status otomatis
Layar absen mengisi Izin/Sakit dari surat izin yang disetujui/sedang berjalan (`IzinBerjalan`) dan menautkan `izin_santri_id`. Izin keluar hanya memengaruhi sesi yang jamnya beririsan; izin pulang & sakit juga absen harian. Status tetap bisa diubah ustadz. Terlambat kembali = melewati rencana + `absensi.toleransi_kembali_menit`.

### D-036 · "Belum tercatat" ≠ alpa; persentase dari hari tercatat
Hari efektif tanpa catatan dilaporkan "belum tercatat". % hadir = (hadir + dispensasi) ÷ hari tercatat. Pola bolos 30 hari: alpa ≥ ambang, alpa beruntun (hari efektif berturut-turut, melompati libur) ≥ ambang, atau hadir harian tetapi alpa di ≥ ambang jam pelajaran. Ambang di pengaturan `absensi.*`.

### D-037 · Layar absen mobile-first tanpa round-trip per ketukan
`AbsenKelas` menyimpan status di Alpine dan mengirim semuanya sekali saat Simpan (bersama jurnal mengajar). Bawaan Hadir; mode pindai QR menjadikan yang belum terpindai Alpa. Kamera memakai `BarcodeDetector` dengan cadangan `jsQR` (berkas statis `public/js/nuqth/jsQR.js`, Apache-2.0, dimuat hanya bila perlu), pemindai USB lewat input teks. Gaya inline ber-scope `.nq` (tanpa tema Filament khusus/`@vite`, agar test tidak butuh manifest build).

### D-038 · Ustadz pengganti & akses sementara
`TugaskanPengganti` (R2, hari ini/ke depan) menolak pengampu sendiri dan ustadz yang mengajar atau menggantikan di jam beririsan. Pengganti mendapat akses kelas itu hanya pada tanggal penugasan (`AksesKelas`) dan jurnalnya tertaut ke penugasan. Kelas kosong = sesi yang jam mulainya lewat tanpa absen sesi maupun jurnal. Pelapor keamanan kelas untuk sementara staf; pelaporan oleh santri (ketua kelas) menunggu portal Fase 10.

## Sinkronisasi Sistem Desain & Animasi (2026-12-14, SPEC v1.2 §15A, §15A.8, Lampiran A)

> D-039…D-046 (Fase 3B) dirujuk di kode tetapi belum ditulis; nomor itu sengaja dibiarkan untuk catatan 3B.

### D-047 · Tema panel Filament kustom lewat Vite; token tunggal di `tokens.css`
Repo memakai Filament 5.12 + Livewire 4.4 + Tailwind 4 (SPEC menulis Livewire 3). Tema `resources/css/filament/admin/theme.css` (`->viteTheme()`) mengimpor tema vendor + `resources/css/tokens.css`; `app.css` dan `kiosk.css` mengimpor token yang sama. Gaya inline `.nq` dari D-037 dipindah ke `resources/css/filament/admin/kehadiran.css`, jadi test kini butuh manifest build (CI sudah `npm run build` sebelum test). Warna primer memakai palet eksplisit `App\Filament\Support\Palet` (600 = `#006D63`, 700 = hover `#00574F`) karena `Color::hex()` hanya mengambil hue dan menghasilkan shade 600 yang terlalu terang (tombol berubah toska muda berteks gelap). Dark mode dimatikan (`darkMode(false)`), sidebar Deep Toska bisa diciutkan di desktop, pencarian global Ctrl/Cmd+K pada resource yang sudah punya `recordTitleAttribute` (tidak membuka resource baru, menjaga cakupan D-030).

### D-048 · Animasi dua zona: CSS dulu, Motion hanya di Kiosk
Zona Operasional (tabel, form, Absen Kelas): CSS murni + Alpine `x-transition`, durasi token `--nq-dur-1/2/3` (150/200/250 ms), tekan `scale(.97)`, shimmer `#E5F6F4`. Tidak butuh `wire:ignore` karena tidak bergantung pada node JS yang di-morph Livewire. `.fi-page` hanya pudar (opacity), tanpa transform, agar modal/overlay `position:fixed` di dalamnya tidak rusak. Zona Showcase: Login & hero Ringkasan = stagger CSS (`animation-fill-mode: backwards`, tanpa FOUC, 0 KB JS); Kiosk = `motion/mini` (±3,7 KB gzip, Web Animations API) untuk pegas panel hasil, centang tergambar, cincin, goyang. `motion/mini` tidak punya `stagger`, jadi jeda diberikan manual. Tidak dipakai: React/Framer Motion, GSAP, Three.js, AutoAnimate, View Transitions. `prefers-reduced-motion` dihormati global di `tokens.css` dan dijaga lagi di `kiosk.js`. Count-up angka KPI ditunda ke Fase 9 (belum ada metrik).

### D-049 · Font self-host lewat Fontsource
Plus Jakarta Sans Variable (UI), Amiri 400/700 subset Arab (teks Arab, `unicode-range` sehingga hanya diunduh bila ada huruf Arab), JetBrains Mono Variable (kode/nomor surat) dipasang dari npm dan didaftarkan dengan `LocalFontProvider`. Tidak memakai CDN Bunny/Google: privasi (§14) dan tablet gerbang yang sering luring. Teks Arab memakai `<x-nq.arab>` / `:lang(ar)` (`dir="rtl"`, line-height 2, min 1.25rem).

### D-050 · Lima grup navigasi sebagai enum
`App\Filament\Support\GrupNavigasi` (Akademik & Pengajaran, Pembinaan {istilah santri}, Keuangan & Koperasi, SDM Sarpras & Layanan, AI Agent & Sistem) + Ringkasan tanpa grup = 6 kelompok §15A. Label berupa closure sehingga istilah dibaca dari pengaturan tanpa query saat boot. Grup kosong (Keuangan) otomatis tersembunyi sampai Fase 6. Hanya grup halaman aktif yang terbuka (diatur di `admin.js` lewat `$store.sidebar`); grup lain tetap bisa dibuka manual. URL dan izin tidak berubah.

### D-051 · Kontras & status ramah buta warna
Putih di atas Amber `#D97706` hanya 3,2:1, sehingga Amber, seperti Emas, memakai tinta `#0B2824` (`--on-warn`). Huruf tombol status H/S/I/A/D diperbesar ke 1.2rem tebal (kategori teks besar WCAG) agar putih di atas biru info `#0284C7` (4,1:1) tetap lolos. Badge status selalu berikon: enum `StatusKehadiran`, `StatusPersetujuanAbsen`, `StatusIzinSantri`, `StatusPersetujuanData` kini `HasIcon` (nilai & label tidak berubah), dan lencana `.nq-l-*` memakai ikon mask CSS. Angka memakai `tabular-nums`.

### D-052 · Banner luring jujur; antrean luring tetap Fase 10
Banner tipis Amber muncul saat `navigator.onLine` false: "Mode luring — data belum terkirim. Tetap di halaman ini dan tekan Simpan setelah tersambung." SPEC menulis "akan dikirim saat tersambung", tetapi antrean luring/service worker baru dibuat di Fase 10, jadi janji itu belum benar. Selama luring, Simpan di Absen Kelas dinonaktifkan ("Menunggu sinyal…"); isian tetap di state Alpine.

### D-053 · Navigasi bawah, Panduan, dan Empty State
Navigasi bawah (≤ 5 item, 64 px + safe-area, hanya < 1024 px) tampil untuk pengguna yang boleh membuka Absen Saya: Ringkasan · Absensi · Jurnal · Wajah · Lainnya (membuka sidebar). Item tanpa izin disembunyikan. Tidak tampil di layar fokus Absen Kelas, Absen Wajah Saya, dan Daftar Wajah agar tombol Simpan yang menempel tidak tertutup. Tahfidz ditambah di Fase 5. Tombol "?" Panduan & Contoh (slide-over) hanya muncul bila ada konten di `resources/views/panduan` dan terdaftar di `Panduan::PETA` (8 halaman Fase 2–3); halaman lain menyusul di Fase 13. Empty State: default global lewat `Table::configureUsing()` plus kalimat dan aksi khusus di 8 resource utama (Santri → "Impor Data Santri"), dan `<x-nq.empty-state>` di layar kehadiran.

## Fase 4 — Akademik & rapor (2026-12-14)

### D-054 · Cakupan nilai: staf kurikulum = pemegang `nilai.view`
SPEC tidak punya peran "staf kurikulum". Siapa pun yang memegang `nilai.view` (Wakil Kurikulum, Admin Unit, Mudir, Super Admin) melihat semua mapel-kelas di unit yang boleh ia akses. Ustadz tanpa izin itu hanya melihat/mengisi mapel-kelas yang ia ampu (`mapel_kelas.pegawai_id`), wali kelas hanya rapor kelas perwaliannya (`kelas.wali_kelas_id`). Satu tempat: `App\Support\Akademik\AksesNilai`, dipakai Action, Query, halaman, dan unduhan.

### D-055 · Nilai akhir berbobot, komponen berlaku per kelompok mapel, snapshot saat final
Komponen nilai per unit (bawaan: Harian 20, Tugas 15, PTS 25, PAS 30, Praktik 10 untuk umum/kejuruan/mulok, Hafalan 10 untuk diniyah) dengan `berlaku_untuk` opsional. Nilai akhir = Σ(angka × bobot) ÷ Σ bobot komponen berlaku **yang terisi**, dihitung dalam perseratus (bebas galat pecahan biner) dan dibulatkan 2 desimal setengah ke atas. Kosong tidak dihitung nol; `lengkap` hanya bila semua komponen berlaku terisi, dan finalisasi menolak santri yang belum lengkap. Saat final, bobot & KKM disalin ke `nilai_akhir` (snapshot) sehingga mengubah bobot komponen (R2) tidak mengubah rapor yang sudah final. Buka kunci = R2 + alasan ≥ 10 karakter.

### D-056 · Remedial: `max(awal, min(remedial, KKM))`
Nilai setelah remedial tidak pernah melebihi KKM dan tidak pernah menurunkan nilai awal. Remedial dicatat terpisah (riwayat) dan boleh setelah nilai mapel final; ditolak hanya bila rapor santri sudah final.

### D-057 · Teks Arab di PDF dompdf: pembentuk huruf sendiri + Amiri
dompdf tidak punya shaping maupun bidi, jadi `App\Support\Dokumen\ArabPdf` memilih bentuk sambung (Presentation Forms-B, termasuk lam-alif), menyusun urutan visual, dan memecah baris sebelum dibalik. Font Amiri TTF (subset Arab) disimpan di `resources/fonts` dan dimuat lewat `@font-face` di `dokumen/_gaya-akademik`. Bila nanti memakai Browsershot, set `nuqth.pdf.bentuk_arab = false` agar teks dikirim mentah dengan `dir="rtl" lang="ar"`. Angka Arab-Hindi opsional per unit (`angka_arab`).

### D-058 · Aturan skor CBT otomatis
PG: benar penuh/nol. PG kompleks: `max(0, (benar dipilih − salah dipilih) ÷ jumlah kunci) × bobot`, "benar" hanya bila tepat sama. Isian: cocok dengan salah satu kunci setelah dinormalkan (huruf kecil, spasi, harakat & tatwil Arab dibuang, variasi alif أ/إ/آ/ٱ disamakan, tanda baca di akhir diabaikan). Menjodohkan: proporsional pasangan tepat. Esai: menunggu koreksi ustadz; nilai ujian baru dikirim ke komponen nilai setelah semua esai dikoreksi.

### D-059 · Rumus: subset LaTeX → MathML bawaan peramban
Tanpa MathJax/KaTeX (aturan pustaka berat). `$…$` (inline) dan `$$…$$` (blok) diubah server-side oleh `App\Support\Akademik\Rumus` (pecahan, akar, pangkat/indeks, huruf Yunani, simbol umum); semua keluaran di-escape, perintah tak dikenal tampil sebagai teks. Chrome/Edge ≥ 109, Firefox, Safari merender MathML native.

### D-060 · Masuk CBT tanpa akun santri
Portal santri baru Fase 10, jadi `/cbt` memakai NIS + kode akses pribadi (dibuat saat ujian diterbitkan, dicetak di kartu ujian) + token ujian dari pengawas. Satu peserta terkunci ke satu `sesi_id` peramban; pindah perangkat hanya lewat "Reset sesi" pengawas (R1, teraudit). Sesi Laravel diregenerasi setelah masuk; percobaan masuk dibatasi 10/menit per IP. Aktor = `Actor::pesertaUjian()` (tanpa user), jawaban tidak diaudit per ketukan (hanya masuk, selesai, kejadian pindah tab, tindakan pengawas). Ujian kedaluwarsa dikumpulkan otomatis lewat `cbt:kumpulkan-kedaluwarsa` (scheduler tiap menit).

### D-061 · Kelas pembantu akademik di `app/Support/Akademik`
Arch test mewajibkan setiap kelas di `App\Actions` turunan `Action`. Penghitung murni (HitungNilai, SkorJawaban, AnalisisButir, Rumus, TeksSoal) dan penulis bersama (PenulisNilai, PenilaiPeserta, AksesNilai) diletakkan di `App\Support\Akademik`; logika bisnis yang menulis tetap hanya lewat Action.

### D-062 · CBT & verifikasi SKL: CSS saja, `motion/mini` tetap khusus Kiosk
Layar CBT (Zona Operasional bebas distraksi) dan halaman publik `/verifikasi/{kode}` (Zona Showcase ringan) memakai CSS + Alpine: lencana verifikasi dengan cincin & centang/silang yang "tergambar" (`stroke-dashoffset`, 250–600 ms, statis bila `prefers-reduced-motion`), aksen Emas hanya pada lencana sah. Tidak ada pustaka JS baru; JS CBT (Alpine `cbtUjian`) ±2,5 KB gzip, digabung ke `app.js`.

### D-063 · Unduhan dokumen akademik selalu lewat Action teraudit
Pratinjau/unduh rapor, legger (PDF/Excel), SKL, dan kartu ujian memakai rute panel `filament.admin.akademik.*` yang memanggil `CatatUnduhAkademik` (R1) lebih dulu: izin dicek per jenis (rapor → `rapor.cetak` + cakupan D-054; SKL → `skl.view`; kartu → pengawas ujian), lalu unduhan dicatat di audit. Berkas Excel sementara dihapus setelah dikirim. Halaman verifikasi publik tidak menampilkan tanggal lahir/NIK dan menyamarkan NIS.

### D-064 · Mushaf standar sebagai berkas referensi + capaian dari rentang ziyadah yang lulus
Data 114 surah / 6.236 ayat / 30 juz (mushaf Madinah) disimpan di `database/data/quran_ayat.json` dan dibaca `App\Support\Tahfidz\Mushaf` (indeks global ayat 1–6.236); `MushafSeeder` menyalinnya ke tabel `quran_surah`/`quran_ayat` untuk kueri. Setiap setoran divalidasi terhadap mushaf (ayat harus ada, akhir ≥ awal). Capaian 30 juz (`tahfidz_capaian`) disusun ulang dari gabungan rentang setoran **ziyadah yang lulus** (nilai lulus di pengaturan `tahfidz.nilai_lulus`, bawaan 70); murajaah & tasmi' tidak menambah capaian. Pembatalan setoran = soft delete + hitung ulang.

### D-065 · Izin pulang asrama memakai alur izin santri yang sudah ada
Tidak ada tabel izin asrama terpisah: izin pulang/keluar tetap lewat `izin_santri` (Fase 3A). Presensi asrama otomatis mengubah "alpa" menjadi izin/sakit/pulang bila santri sedang punya izin berjalan, dan menolak santri yang bukan penghuni kamar pada tanggal itu.

### D-066 · Cakupan tambahan pembinaan: pembimbing halaqah, musyrif kamar, pembina ekskul
`App\Support\Pembinaan\AksesPembinaan` menambah cakupan di atas unit/kelas: ustadz pembimbing hanya mencatat setoran anggota halaqahnya; musyrif hanya presensi/kejadian kamar yang dibinanya dan boleh mengakses santri penghuninya; pembina ekskul hanya ekskulnya. Peran pengelola (`*.kelola`) tidak dibatasi. Sebutan "Musyrif" diambil dari setting `istilah.musyrif`.

### D-067 · Poin disiplin, ambang, dan Surat Panggilan Wali otomatis
Poin bersih = Σ poin pelanggaran − Σ poin prestasi (yang tidak dibatalkan) pada tahun ajaran aktif. Ambang per unit menimpa ambang global (bawaan 25 teguran lisan, 50 teguran tertulis, 75 panggilan wali, 100 skorsing). Setiap ambang memicu tindakan **sekali per santri per tahun ajaran**; ambang `surat_panggilan`/`skorsing` langsung menerbitkan surat bernomor (`nnn/<kode surat>/BK-<unit>/<bulan romawi>/<tahun>`) dengan jadwal hari kerja berikutnya pada jam `bk.jam_panggilan` (bawaan 09.00), PDF dibuat setelah commit dan disimpan di disk `local`. Membatalkan catatan poin tidak mencabut surat yang sudah terbit (pencabutan lewat aksi Batalkan surat, R2).

### D-068 · Catatan konseling rahasia
Isi catatan & tindak lanjut dienkripsi (cast `encrypted`), Action R3, hanya peran konselor & mudir (dan aktor sistem untuk seeder) yang boleh mencatat/membuka; AI agent selalu ditolak. Audit hanya mencatat metadata (santri, topik, waktu) — tidak pernah isi. UI hanya menampilkan isi setelah tombol "Buka catatan" (Action `BukaCatatanKonseling`, teraudit) dan isi tidak ikut ke state tabel.

### D-069 · Data UKS sensitif
Keluhan, tindakan medis, obat, dan catatan medis dienkripsi dan disamarkan di log audit (`Masker`). Kondisi pulang "dijemput wali" dan "dirujuk RS" otomatis menandai kunjungan **prioritas** (garis merah + ikon + teks di tabel). Notifikasi WhatsApp ke wali menyusul di Fase 8.

### D-070 · BSAN: halaman publik anonim tanpa jejak identitas
`/lapor-aman` (lapor anonim/rahasia/dengan identitas + cek tanggapan via kode lacak `AMN-XXXXXXXX`) dan `/survei-aman/{kode}` memakai `Actor::publik()` tanpa IP/user agent, tidak menyimpan nama untuk mode anonim, `noindex` + `no-store` + `no-referrer`, dan dibatasi throttle (kirim laporan 5/10 menit, isi survei 10/10 menit). Isi laporan terenkripsi; tindak lanjut (R2, izin `bsan.kelola`) boleh membuka kasus BK.

### D-071 · Policy berbasis peta izin & UI Pembinaan
Model Pembinaan memakai policy turunan `App\Policies\BerbasisPeta` (view/create/update → izin; delete selalu false karena hapus = Action soft delete). Panel memakai `ManageRecords` + aksi modal yang memanggil Action lewat `Aksi::modal()` (modal tetap terbuka bila gagal). Menu dikelompokkan di grup Pembinaan dengan induk Tahfidz, Asrama, BK & Disiplin, UKS, Kesiswaan, Aman & Nyaman. Kueri lintas unit di kode Pembinaan memakai `withoutGlobalScopes(['unit', 'kelas'])` — **bukan** `withoutGlobalScopes()` — agar scope soft delete tetap berlaku.

### D-072 · Double-entry: posting rule murni → `JurnalPoster`, keseimbangan total & per dana
Setiap kejadian keuangan dibentuk oleh `app/Accounting/PostingRules/*` menjadi `DraftJurnal` murni (tanpa DB, diuji unit), lalu disimpan hanya oleh `JurnalPoster::posting()` yang menolak draf bila: kurang dari dua baris, satu baris berisi debit dan kredit, debit ≠ kredit, **atau debit ≠ kredit per dana** (`tanpa_pembatasan`/`dengan_pembatasan`), atau tanggalnya jatuh di periode yang `ditutup`. Satu jurnal = satu unit (atau tingkat yayasan). Uang `BIGINT` rupiah; DB menambah CHECK satu sisi per baris. Model `Jurnal`/`JurnalBaris` melempar `LogicException` bila diubah/dihapus — satu-satunya perubahan yang diizinkan adalah menandai `void` + tautan pembalik.

### D-073 · Izin jurnal akuntansi di modul `keuangan`
Nama `jurnal.*` sudah dipakai Jurnal Mengajar (Fase 4), sehingga jurnal akuntansi memakai `keuangan.jurnal`, `keuangan.akun`, `keuangan.laporan`, dst. Izin operasional terpisah: `tagihan.*`, `pembayaran.*`, `kas.*`, `pembatalan.ajukan`/`pembatalan.setujui`, `keuangan.persetujuan`, `keuangan.tutup_buku`/`keuangan.tutup_buku_setujui`.

### D-074 · Antrean persetujuan & pemisahan tugas
Transaksi kas dan jurnal umum **≥** `keuangan.ambang_transaksi_besar` (bawaan Rp5.000.000, di Pengaturan Pondok › Keuangan) disimpan berstatus `menunggu_persetujuan` (jurnal umum sebagai `jurnal_draf`) dan baru diposting setelah disetujui. Pembatalan (void) dan tutup buku selalu lewat persetujuan. `PutuskanPersetujuan` menolak pemutus yang sama dengan pengaju (berlaku juga untuk Super Admin) dan memeriksa izin per jenis; UI menampilkan tombol nonaktif "Menunggu pejabat lain". Satu pengajuan menunggu per subjek (kolom unik terhitung). Agen AI tidak dapat memutus (R3).

### D-075 · Void = jurnal pembalik, subledger dihitung ulang
Pembatalan pembayaran, tagihan (hanya bila belum dibayar; potongannya ikut batal), potongan, transaksi kas, dan jurnal manual/saldo awal/opname/rekonsiliasi membuat jurnal pembalik bertanggal asal bila periodenya masih terbuka, atau hari ini bila sudah ditutup. Ringkasan dampak (`Pembatalan::periksa`) ditampilkan di modal sebelum diajukan dan disimpan di `persetujuan.dampak`. Setelah void, `Subledger::hitungUlang` menyusun ulang `terbayar`/`diskon`/status tagihan dari alokasi & potongan yang masih aktif.

### D-076 · Pembayaran: FIFO, lebih bayar ditolak, kode unik 2 digit
Tanpa alokasi manual, pembayaran dialokasikan ke tagihan/cicilan dengan jatuh tempo paling awal; jumlah melebihi total sisa ditolak (titipan/deposit menyusul Fase 7). Transfer manual memakai `santri.kode_unik_bayar` (2 digit) yang ditambahkan ke nominal; selisih kode unik dibukukan ke Pendapatan Lain-lain. Verifikasi bukti transfer menandai "Kode unik cocok" bila dua digit terakhir nominal sama dengan kode santri. Kwitansi `KW-YYYYMM-NNNNN` (PDF A5, terbilang), tagihan `INV-YYYYMM-NNNNN`, jurnal `{AWALAN}-YYYYMM-NNNN`, kas `BKM/BKK/MTS-…`.

### D-077 · Tutup buku berurutan; Desember membuat jurnal penutupan
Periode hanya dapat ditutup setelah berakhir, berurutan (periode terbuka sebelumnya harus ditutup dulu), tanpa jurnal tak seimbang, dan tanpa transaksi besar yang masih menunggu. Opname/rekonsiliasi yang belum lengkap dan bukti transfer tertunda menjadi **peringatan**, bukan penghalang. Menutup Desember membuat jurnal penutupan per unit × dana yang menolkan pendapatan/beban ke Aset Neto. Laporan mengecualikan jurnal penutupan agar surplus tahun berjalan tetap tampil; jurnal saldo awal dihitung sebagai saldo pembukaan.

### D-078 · Laporan ISAK 35 dihitung langsung dari `jurnal_baris`
Posisi Keuangan, Penghasilan Komprehensif, Perubahan Aset Neto, Arus Kas (metode langsung, kelompok dari `akun.kelompok_arus_kas`), CALK ringkas, Neraca Saldo, Piutang & Umur Piutang (per jatuh tempo cicilan), dan Riwayat Pembatalan dihitung dari baris jurnal terposting (void + pembaliknya saling meniadakan), disaring per unit dan per dana. Setiap laporan menampilkan pemeriksaan keseimbangan (✓/✕ + teks). Ekspor PDF (dompdf) & Excel (OpenSpout) lewat rute panel yang memanggil `CatatUnduhKeuangan` (R1) — unduhan tercatat di audit, `Cache-Control: private, no-store`.

### D-079 · Papan Kendali Keuangan: 28 pemeriksaan, cache 60 detik
`App\Checkers\Keuangan\PapanKendali` menjalankan 28 pemeriksaan (integritas jurnal, kas & bank, piutang & pembayaran, persetujuan & tutup buku), masing-masing satu metode yang mengembalikan lampu `Merah`/`Kuning`/`Hijau` + pesan. Hasil di-cache 60 detik; tombol "Periksa ulang" menghapus cache. Lampu selalu tampil dengan simbol (✕ / ! / ✓) dan teks ("Bermasalah", "Perlu perhatian", "Aman") serta tautan tindak lanjut. Ambang batas kas tunai dan hari verifikasi bukti transfer diambil dari pengaturan.

### D-080 · Modal ringkasan dampak untuk aksi keuangan berisiko
Terbit tagihan massal memakai modal dua langkah (Sasaran → Ringkasan dampak) yang menjalankan Action secara **dry-run** (jumlah santri, total piutang, contoh nama, jurnal); pengajuan void memakai `AksiKeuangan::ajukanVoid` dengan dampak dari `Pembatalan::periksa`; tutup buku menampilkan hasil `TutupBuku::pemeriksaan` (penghalang, peringatan, ringkasan pendapatan/beban). Tombol eksekusi baru tersedia setelah ringkasan tampil.

### D-081 · Closure Filament harus memakai nama parameter yang dikenali
Filament menyuntikkan argumen closure berdasarkan **nama** (`$query`, `$record`, `$data`, …). Closure `modifyQueryUsing(fn (Builder $q) => …)` menerima Builder kosong dari container (tanpa model) dan memecah tabel. Resource keuangan memakai `fn (Builder $query) => …`; pola yang sama wajib untuk resource baru.

## Fase 7 — Keuangan lanjutan (2026-12-15)

### D-082 · Titipan lebih bayar sebagai liabilitas, bukan pendapatan
Menggantikan aturan "lebih bayar ditolak" di D-076: kelebihan pembayaran hanya diterima bila kasir mencentang `lebih_jadi_titipan`, lalu dicatat ke 2104 Titipan Santri dan subledger `titipan_mutasi` (+ masuk, − pakai/kembali). `PakaiTitipan` melunasi tagihan terbuka tertua (FIFO yang sama dengan pembayaran); `KembalikanTitipan` membayar tunai/transfer dengan keterangan wajib dan dapat dibatalkan lewat persetujuan. Papan Kendali membandingkan saldo 2104 dengan Σ mutasi aktif.

### D-083 · Payment gateway: driver tertancap, webhook bertanda tangan, idempoten
`App\Integrations\Payment` memilih driver Midtrans/Xendit (sandbox) dari pengaturan `keuangan.gateway`; kunci & secret **hanya** di `.env` → `config/services.php`, tidak pernah di tabel pengaturan, layar, API, atau MCP. Webhook memverifikasi tanda tangan per driver; setiap event disimpan di `payment_gateway_events` dengan kunci unik (gateway, event_id) sehingga kiriman ulang tidak dobel. Event bertanda tangan tidak sah disimpan dengan kunci acak `tolak:{uuid}` berstatus `ditolak_signature` (jejak audit tanpa membuka celah pemblokiran event asli). Pembayaran lunas otomatis memakai alur `TerimaPembayaran` yang sama (akun 1113 Kas Gateway), kwitansi PDF dibuat oleh job antrean setelah commit dan petugas berizin `pembayaran.terima` di unit itu menerima notifikasi panel (notifikasi WhatsApp ke wali menyusul Fase 8).

### D-084 · Penggajian, honor per jam, dan cuti
Komponen gaji: pendapatan/potongan × hitung `tetap`/`per_hadir`/`persen` (basis poin). Honor = sesi jurnal mengajar bulan itu × tarif dengan prioritas pegawai → status kepegawaian → unit → umum, berdasarkan `berlaku_mulai`. Cicilan pinjaman aktif dipotong otomatis. Periode gaji: draf (boleh dihitung ulang, slip lama diganti) → posting (jurnal beban/utang gaji/utang pajak/piutang pegawai, bukti potong PPh 21; ≥ ambang menunggu persetujuan) → bayar. Slip PDF hanya setelah posting dan unduhannya teraudit. Cuti: jenis + kuota tahunan, pengajuan dihitung hari kerja, diputuskan pejabat lain, persetujuan menulis absensi pegawai berstatus cuti. Komponen & jenis cuti bawaan dipasang `KepegawaianBawaanSeeder`.

### D-085 · Utang usaha, PPh 23, dan pinjaman pegawai
Utang dicatat ke 2101 dengan akun beban/aset lawan; tanda `kena_pph23` memotong 2% saat pembayaran (bukti potong PPh 23, 2105 Utang Pajak). Pinjaman pegawai dicairkan dari kas ke 1203, dicicil lewat potongan gaji atau angsuran tunai; status `aktif` → `lunas`. Utang/pinjaman yang sudah dibayar sebagian tidak dapat dibatalkan sebelum pembayarannya dibatalkan.

### D-086 · Aset tetap & penyusutan otomatis
Garis lurus (harga − residu) ÷ umur bulan; tanah tidak disusutkan. Penyusutan mulai **bulan setelah** perolehan, dijurnal satu jurnal per unit per bulan oleh `keuangan:susutkan` (terjadwal tanggal 1) atau tombol "Susutkan bulan lalu"; tabel `penyusutan` unik per aset-bulan sehingga idempoten. Bulan yang belum berakhir ditolak. Aset yang sudah disusutkan tidak dapat dibatalkan; aset yang dibeli secara utang ikut membatalkan utangnya (dan ditolak bila utang itu sudah dibayar). Catatan "penyusutan manual" Fase 6 dihapus.

### D-087 · Persetujuan & pembatalan untuk subjek Fase 7
`PersetujuanLanjutan` dan `PembatalanLanjutan` memperluas antrean D-074/D-075 ke penggajian, pinjaman, utang, aset, realisasi BOS, tabungan, donasi, titipan, top-up, dan penjualan koperasi, dengan ringkasan dampak yang sama sebelum diajukan. Pembatalan mengembalikan subledger (saldo tabungan/koperasi, stok, terbayar utang/pinjaman, bukti potong) di transaksi DB yang sama dengan jurnal pembaliknya.

### D-088 · Anggaran RAPBS/RKAS & Dana BOS
Anggaran disusun (`anggaran.kelola`) dan disahkan oleh pejabat berbeda (`anggaran.sahkan`, pengesah ≠ penyusun/pengubah); setelah disahkan terkunci. RKAS dan realisasi BOS hanya tersedia bila flag `bos` aktif. Belanja honor BOS dibatasi `bos.batas_honor_persen_negeri` (20%) atau `bos.batas_honor_persen_swasta` (40%) dari pagu sesuai `pondok.status`; realisasi tidak boleh melebihi sisa baris RKAS dan dicatat sebagai dana dengan pembatasan. Realisasi anggaran & Buku Kas Umum dibaca langsung dari jurnal (`App\Queries\Keuangan\BukuKas`).

### D-089 · Pusat Pajak
Bukti potong PPh 21 (dari posting gaji) dan PPh 23 (dari pembayaran utang jasa) tercatat per masa berstatus `terutang`. `SetorPajak` menjumlah bukti potong terutang satu jenis & masa, memposting jurnal Utang Pajak → Kas, dan menandainya `disetor` (dengan NTPN). Setoran ganda untuk masa yang sama ditolak.

### D-090 · Tabungan santri & donasi menurut ISAK 35
Tabungan adalah liabilitas 2106 (bukan pendapatan); rekening dibuka otomatis pada setoran pertama, penarikan melebihi saldo ditolak. Donasi: kampanye menentukan dana; zakat & wakaf selalu dengan pembatasan (4202), infak tanpa kampanye tanpa pembatasan (4201) kecuali dipilih lain. Donatur anonim tampil "Hamba Allah" di layar & kwitansi; kwitansi donasi PDF diunduh lewat rute teraudit.

### D-091 · Koperasi & laundry, kasir POS, saldo santri
Flag `koperasi`. Outlet bertipe barang (berstok, HPP rata-rata tertimbang, opname menjurnal selisih ke 5209) atau jasa (tanpa stok). Kasir mencari santri berurutan: QR kartu (`NUQTH:S:…`) → UID RFID aktif (format UID dinormalkan) → NIS; kartu hilang ditolak; respons tidak pernah memuat NIK. Pembayaran saldo ditolak bila saldo kurang atau melampaui batas belanja harian (pengaturan bawaan, dapat ditimpa per santri; 0 = tanpa batas). Saldo santri = Σ `saldo_santri_mutasi` = 2107. Top-up diajukan wali (hanya untuk santri tertautnya, maks. 3 menunggu) atau loket, diverifikasi bendahara. Layar kasir: target sentuh ≥ 44 px, saldo & sisa batas selalu tampil, status selalu dengan simbol + teks.

### D-092 · Papan Kendali: 35 pemeriksaan
Kategori baru "Modul lanjutan": titipan, tabungan, dan saldo koperasi buku besar = subledger (merah bila beda); persediaan buku besar = Σ stok × HPP (kuning — selisih pembulatan HPP rata-rata dibereskan lewat opname); penyusutan bulan lalu sudah dijurnal (kuning); penggajian terposting/dibayar tanpa jurnal (merah); webhook gagal/bertanda tangan palsu dalam 7 hari (kuning).

## Fase 8 — Komunikasi & Layanan

### D-093 · Mesin notifikasi berbasis outbox
Semua pesan keluar masuk `notifications_outbox` (satu baris per penerima per kanal) di dalam transaksi Action pemicunya, lalu dikirim job `ProsesOutbox` setelah commit; penjadwal tiap menit menjadi jaring pengaman. Kunci unik per peristiwa mencegah kirim ganda. Gagal → coba ulang eksponensial sampai `notifikasi.maks_percobaan`; batas per menit dijaga per perangkat. Jam tenang (`notifikasi.jam_tenang_mulai/selesai`, bawaan 21.00–05.00) ditegakkan saat kirim: baris prioritas normal non-in-app dijadwal ulang ke jam selesai dan ditandai `ditunda_jam_tenang`; hanya prioritas tinggi (UKS dirujuk RS/dijemput) yang menembus. Nomor tujuan dimasking di log & audit.

### D-094 · Perangkat WhatsApp: driver pasang-ganti, jalur terpisah, cadangan
`WhatsAppDriver` punya tiga implementasi: `log` (lokal/test, tidak mengirim), `gateway` (self-hosted) dan `fonnte`. Perangkat berperan `otp` atau `broadcast`; urutan 1 = utama, 2+ = cadangan yang dipakai bila utama gagal/terbatas. API key disimpan terenkripsi dan tidak pernah ditampilkan ulang. Tanpa perangkat terdaftar: driver log di luar production, gagal di production. **Mode Uji WA** mengalihkan semua WhatsApp ke `notifikasi.wa_nomor_uji`, menandai isi `[UJI]`, menyimpan tujuan asli termasking, dan membatasi `notifikasi.wa_contoh_per_hari` (bawaan 3) contoh per jenis per hari.

### D-095 · Web Push "tickle" tanpa pustaka
VAPID (RFC 8292) ditandatangani sendiri dengan OpenSSL; pesan dikirim **tanpa payload** sehingga tidak perlu enkripsi aes128gcm. Service worker `sw-nuqth.js` yang terbangun mengambil notifikasi in-app terbaru dari server (sesi pengguna) lalu menampilkannya. Kunci privat hanya di `.env`; dibuat dengan `php artisan notifikasi:vapid`.

### D-096 · 18 jenis notifikasi bawaan & bundel
Daftar tetap di `JenisBawaan` (templat, kanal, prioritas, contoh data); `NotifikasiBawaanSeeder` (bagian ProductionSeeder) memasangnya secara idempoten tanpa menimpa ubahan pondok. `Peristiwa` menyambungkan Action fase sebelumnya (UKS, BK, izin, absensi, nilai, pembayaran, bukti transfer, persetujuan) ke jenisnya. Jenis yang dapat banyak (absensi per mapel, nilai baru) dibundel per penerima dalam jendela `bundel_menit`. `psb_diterima`, `agent_menunggu`, dan `jadwal_harian` belum punya pemicu (modulnya belum ada) tetapi dapat diuji lewat "Kirim contoh".

### D-097 · Penomoran & verifikasi surat keluar
Nomor `001/KODE/BULAN_ROMAWI/TAHUN` diberikan saat **terbit** (draf belum bernomor), urut per (kode, tahun) dengan kunci baris agar tidak ganda, dan reset tiap tahun. Saat terbit dibuat kode verifikasi acak; PDF memuat QR ke `/verifikasi/{kode}` yang menampilkan data minimum (nomor, tanggal, perihal, penanda tangan) dan status "Surat sah" / "Surat dibatalkan". Surat terbit tidak diedit; pembatalan wajib alasan.

### D-098 · E-voting rahasia
Satu pemilih satu suara: daftar pemilih tetap dibuat saat dibuka (santri/kelas/peran), masing-masing dengan kode kartu (disimpan beserta hash-nya agar kartu dapat dicetak; pencocokan memakai hash). Kotak suara `evoting_suara` berisi UUID v4 acak + kandidat + `pemilih_hash` (HMAC dengan kunci rahasia per pemilihan, mencegah suara ganda) — **tanpa timestamp dan tanpa id pemilih**. Audit mencatat "memberi suara" saja: `evoting_kandidat_id` dan `kode_pemilih` termasuk kunci yang selalu disembunyikan `Masker`. Saat ditutup: hasil agregat disimpan, kunci HMAC dan kode/hash kode dimusnahkan sehingga keterkaitan tidak dapat direkonstruksi.

### D-099 · Pusat Bantuan dengan jawaban AI awal
Tiket bernomor per kategori. `AiGateway` mencari artikel KB paling cocok; bila penyedia AI terpasang (`services.ai`), pertanyaan dikirim setelah disaring PII oleh `FilterPii` (NIK, nomor HP, email, NIS/NISN, nama orang yang diketahui → alias yang dikembalikan pada jawaban) bersama artikel acuan saja. Balasan ditandai **yakin** (berdasar artikel) atau **tidak yakin** (diteruskan ke petugas). Tanpa kunci AI: jawaban = ringkasan artikel KB atau "diteruskan ke petugas". Tiket tetap terbuka sampai pengaju/petugas menutupnya.

### D-100 · Sasaran pengumuman
Target = gabungan {peran, unit, kelas, wali santri kelas}; dihitung saat terbit (bukan saat ditulis) sehingga pengumuman terjadwal mengikuti data terbaru. Pengumuman berjadwal diterbitkan penjadwal tiap menit. Kanal mengikuti jenis notifikasi `pengumuman`, jadi jam tenang & Mode Uji berlaku.

### D-101 · Perpustakaan: sirkulasi & denda
Pinjam/kembali via barcode eksemplar (`B{id buku 5 digit}-{urut 3 digit}`, huruf besar dinormalkan). Jatuh tempo = tanggal pinjam + `perpustakaan.lama_pinjam_hari`; denda = hari kalender terlambat × `perpustakaan.denda_per_hari` (aturan sederhana: hari libur tidak dikecualikan). Pembayaran denda dijurnal langsung D Kas / K Pendapatan lain-lain (seimbang); pembebasan denda wajib alasan dan tercatat di audit. Buku digital (PDF) disimpan di disk privat dan dibaca lewat rute teraudit.

### D-102 · Tracer study bertoken
Tautan `/tracer/{token}`: token acak 40 karakter dikirim lewat notifikasi `tracer_alumni`; yang disimpan hanya hash SHA-256 + kedaluwarsa (`tracer.masa_berlaku_hari`). Token sekali pakai (dikosongkan setelah diisi), kirim ulang memutar token, dan token tidak pernah masuk audit/log. Halaman publik bertanda `noindex` dan dibatasi laju.

### D-103 · Status layanan bersama, sarpras QR, dan bel digital
Modul Fase 8 memakai satu enum `StatusLayanan`; setiap Action membatasi transisi yang sah bagi modulnya, dan tampilannya selalu ikon + teks. Ruang mendapat `kode_lapor` acak (diisi ulang untuk ruang lama); `/lapor/{kode}` menerima laporan biasa/rahasia/anonim berfoto tanpa login (anonim tidak menyimpan identitas apa pun). Bel: satu profil aktif per unit, jadwal per hari, suara rekaman atau TTS; hari libur kalender tidak berbunyi. `ProsesBelTerjadwal` mencatat `bel_log` unik per jadwal per tanggal (idempoten) dari penjadwal **dan** dari polling Layar Bel (cadangan bila cron mati). Layar menarik status tiap 15 detik: tarikan pertama tanpa `sejak` hanya menampilkan riwayat; tarikan berikutnya memutar bel dengan id > `sejak` yang berbunyi ≤ 2 menit lalu.

### D-104 · Mesin penanda kerja "lampu lalu lintas"
Setiap antrean adalah satu `WorkChecker` (kunci, judul, izin, tautan, `pemicu()`) yang mengembalikan `HasilKerja` (jumlah + lampu Merah/Kuning/Hijau). `PenandaKerja` (scoped singleton) menyimpan hasil per pengguna di cache 5 menit dengan kunci `kerja:{uid}:{kunci}:{versi}`; invalidasi tidak menghapus kunci per pengguna satu per satu, melainkan menaikkan **versi global** per checker sehingga semua pengguna langsung menghitung ulang. `ActionRunner` memancarkan `ActionBerhasil` **setelah commit**; listener `LupakanPenandaKerja` mencocokkan awalan nama Action dengan `pemicu()` checker. Notifikasi database (dibaca/dihapus) melupakan checker `pemberitahuan`. Badge sidebar memakai trait `PenandaMenu` dan disembunyikan bila 0. Checker SPMB disembunyikan sampai tabelnya ada (Fase 10); aksi AI agent menunggu dihitung dari `persetujuan` dengan kanal mcp/api.

### D-105 · Rapor Pondok: rumus, ambang, dan cache
8 bidang = 8 kelas `Indicator`, masing-masing dengan syarat data minimum dan `tautan()` ke menu sumber datanya. Nilai dibulatkan **sebelum** dikategorikan (79,6 → 80 → Baik) agar angka yang tampil konsisten dengan kategorinya; Baik ≥ 80, Perlu penguatan 60–79, Perlu perbaikan < 60. Skor total = rata-rata bidang yang memenuhi syarat, hanya bila ≥ 3 bidang. Hasil disimpan di cache 6 jam per cakupan unit per tanggal; tombol "Perbarui" (Action R1 `PerbaruiRaporPondok`) menghitung ulang dan menulis snapshot, dan penjadwal menjalankan `mutu:rapor-pondok` pukul 05.00 untuk tren.

### D-106 · Halaman Ringkasan per peran
`App\Filament\Pages\Ringkasan` menggantikan Dashboard bawaan Filament. Datanya dari `RingkasanDasbor::untuk(User)` yang di-cache 5 menit per pengguna per tanggal (`dasbor:{uid}:{Y-m-d}`), sedangkan "Yang Perlu Anda Kerjakan" dibaca dari `PenandaKerja` (cache sendiri, langsung ter-invalidasi). Bagian yang tampil ditentukan izin, bukan nama peran: Admin/Mudir (skor kesehatan, kartu angka, grafik kehadiran 14 hari yang tampil setelah ≥ 3 hari data), Ustadz, Wali Kelas, Musyrif, Bendahara. Query untuk portal Santri & Wali (`RingkasanSantri`) disiapkan untuk Fase 10.

### D-107 · Rapor Kinerja Ustadz & skor supervisi
Bobot: kehadiran 30, jurnal 30, ketepatan nilai 20, supervisi 20; komponen tanpa data dilewati dan bobot sisanya dinormalkan ulang. Jurnal dibandingkan dengan sesi terjadwal pada hari efektif 30 hari terakhir; ketepatan nilai hanya dihitung setelah `nilai.tenggat_input` lewat. Skor supervisi/PKG = Σ(skor/4 × bobot)/Σbobot × 100. Predikat PKG: Amat Baik ≥ 91, Baik ≥ 76, Cukup ≥ 61, Sedang ≥ 51, Kurang. PKG/PKKS di balik feature flag `pkg`, Akreditasi di balik `akreditasi` (keduanya default mati).

### D-108 · Count-up Zona Showcase tanpa library baru
Angka skor kesehatan memakai komponen Alpine `nqHitung` (requestAnimationFrame, 700 ms, ease-out kubik) — memenuhi D-048 tanpa menambah dependensi. Teks dari server adalah nilai akhir sehingga tanpa JS atau dengan `prefers-reduced-motion` angka langsung tampil apa adanya; aman terhadap morphing Livewire.

### D-109 · Pencarian teks penuh Dokumen Resmi
Indeks FULLTEXT MySQL pada judul, isi_teks, kata_kunci; `DokumenResmi::scopeCari` memakai mode boolean dengan awalan (`+kata*` untuk kata ≥ 3 huruf) ditambah LIKE pada nomor/judul. Driver lain (SQLite tes) jatuh ke LIKE. `isi_teks` tidak ikut diff audit agar log tidak membengkak. Dokumen bertanda rahasia hanya terlihat oleh pemegang `mutu.dokumen`.

## Perombakan UI v2 — Sesi A (2026-12-16, SPEC v1.3 §15A)

Palet dan sistem visual resmi untuk Fase 10–13. Tidak ada perubahan pada `app/Actions/**`, `app/Accounting/**`, `app/Mutu/Indikator/**`, `app/Queries/**`, migrasi, atau route; tidak ada properti/event Livewire yang dihapus.

### D-110 · Palet resmi "Light Fintech Zamrud, Obsidian & Kuningan"
Menggantikan Toska–Emas (v1.2). Area kerja: kanvas `#F3F5F4`, kartu putih `#FFFFFF`, sub-permukaan `#F6F8F7`, garis rambut `#E2E8E5` (tegas `#CBD5D0`), teks Obsidian `#161A19` (17,6:1 di putih), teks redup `#5A6863` (5,3:1 di kanvas). Obsidian juga dipakai sebagai latar pil tab aktif, lingkaran ikon rel aktif, dan batang grafik gelap (token baru `--nq-obsidian`). Zamrud `#0B5D4B` (hover `#084839`, terang `#1F8F75` khusus non-teks, lembut `#E3F1EC`) untuk CTA & tautan. Zamrud cerah `#22C55E` (token `--nq-zamrud-cerah`, tinta wajib `--on-cerah: #0E1A16`) untuk batang "hijau", cincin skor, dan kapsul sorotan. Gradien `--nq-sorot` hanya untuk satu KPI unggulan per halaman. Kuningan `#C9A227` (hangat `#E3C36A`, lembut `#FAF4DF`, tinta `#7A5F0E`) hanya untuk AI/MCP, Mutu, pil peran, bintang-8, dan prestasi. Nama token `--nuqth-*`/`--status-*` sengaja dipertahankan supaya ±2.200 baris CSS modul ikut berganti tanpa diubah satu per satu. Skala Filament ada di `App\Filament\Support\Palet::zamrud()` (shade 500 `#0F7058` agar putih ≥ 4,5:1) dan `netral()` (abu kehijauan, 500 `#617069` = 4,8:1 di kanvas, 600 `#5A6863`, 950 `#161A19`). Semua pasangan dihitung dengan rumus WCAG 2.x (tabel §15A.2). Alternatif yang ditolak: palet "Zamrud Malam" dengan kanvas `#F6F8F7`/teks `#0E1A16` dan sidebar gelap (draf pertama Sesi A, disimpan di branch lokal `ui/agency-redesign-v2-draf-sidebar-gelap`). PDF dompdf, grafik `ProgresTahfidz`, dan halaman jadwal/kenaikan/pusat impor masih memuat HEX lama → Sesi B.

### D-111 · Zona gelap `--nq-sc-*` dibatasi & ≠ dark mode
Token `--nq-sc-*` (`#07120F`, `#0D1D19`, `#132A24`, `#1F3A33`, teks `#E8F1EE`/`#9DB3AB`, zamrud neon `#3CC6A0`, status gelap `#4ADE80`/`#FBBF24`/`#F87171`/`#60A5FA`) dan gradien `--nq-header-hp` hanya untuk: header beranda HP (< 768 px), kapsul navigasi bawah, kartu sorotan mini HP, login/2FA, kiosk/layar bel/buku tamu, dan hero Beranda Publik. Desktop admin sepenuhnya terang. Teks redup di header HP memakai `--nq-header-hp-redup: #CFE0DA` (5,7:1 di `#0B5D4B`), karena `--nq-sc-muted` hanya 3,5:1 di ujung gradien. Dark mode v1 tetap mati (`->darkMode(false)`, tanpa toggle). Kiosk memetakan ulang token terang ke token gelap di tingkat `body` (bukan `:root`) supaya `--on-gold`/`--on-warn` di `:root` tidak ikut berubah.

### D-112 · Animasi Showcase: Motion vanilla + Canvas 2D (memperbarui D-048, D-062, D-108)
Tanpa dependensi baru. `resources/js/showcase/latar.js`: Canvas 2D buatan sendiri (titik melayang ≤ 90, garis sirkuit bersiku, tiga bintang-8 Kuningan). Warna dibaca dari token CSS, DPR ≤ 2, memakai `ResizeObserver` + `IntersectionObserver`, berhenti saat tab tersembunyi, kanvas dilepas, atau kanvas `display:none` (di Ringkasan kanvas hanya tampil di header HP), dan menggambar satu bingkai statis bila `prefers-reduced-motion`. `resources/js/showcase/muncul.js`: `animate` dari `motion/mini` (WAAPI, ±2 kB; versi hybrid `motion` 79 kB ditolak) + `inView`, untuk `[data-nq-tampak]`, `[data-nq-cincin]` (cincin skor kini di kartu putih), dan `[data-nq-grafik]` (batang kapsul `scaleY`). Keduanya di-*import* dinamis oleh `admin.js` (muat awal, `livewire:navigated`, hook `morphed`), `kiosk.js`, `layanan-kiosk.js`, dan `app.js` hanya bila penandanya ada. Elemen yang sudah dianimasikan dilacak dengan `WeakSet` (bukan atribut, karena *morph* Livewire menghapus atribut non-server). Nilai akhir selalu dari server dan dipulihkan setelah animasi.

### D-113 · Shell Light Fintech: tab pil grup + rel ikon + flyout (desktop), header melengkung + kapsul nav bawah (HP)
**Desktop ≥ 1024 px.** `GrupNavigasi::untukPanel()` memberi tiap grup ikon. Dengan `sidebarCollapsibleOnDesktop()`, Filament 5.12 merender grup ber-ikon sebagai tombol ikon + dropdown flyout berisi semua item grup (ikon, badge `PenandaMenu`, `aria-current`), sehingga ±143 rute tetap tercapai tanpa daftar menu kedua. Sidebar selalu ringkas sebagai rel putih melayang (`->collapsedSidebarWidth('5.5rem')`). Lebar, label, dan daftar item grup dikunci/disembunyikan langsung di CSS `@media (min-width:1024px)` (anti-kedip saat reload atau localStorage "terbuka"); `admin.js` memanggil `Alpine.store('sidebar').close()` sebagai pelengkap saat muat, `livewire:navigated`, dan resize. Topbar: tab pil grup (`App\Filament\Support\TabGrup` lewat `PanelsRenderHook::TOPBAR_LOGO_AFTER`, membaca `filament()->getNavigation()` yang sudah tersaring izin, di-*memo* `once()`; klik = menu pertama grup; tampil ≥ 1280 px). Pil "Panduan & Contoh" lewat `GLOBAL_SEARCH_AFTER` hanya mengirim event `nq-buka-panduan` dan tampil via `body:has([data-nq-panduan])`. Menu pengguna kembali ke topbar. **HP < 768 px.** Markup sapaan Ringkasan (`[data-nq-beranda]`) diubah CSS menjadi header gelap melengkung (topbar ikut gelap hanya di halaman ini), dengan Akses Cepat 4×2 (`RingkasanHero::daftarPintasan()`, maks. 8, berbasis izin) dan kartu sorotan mini. **Kapsul navigasi bawah** kini untuk semua pengguna < 1024 px. Pengguna tanpa Absen Saya mendapat cadangan Ringkasan · Cari · pintasan peran pertama · Notifikasi · Menu (tombol memanggil `nqBukaCari()` / event `open-modal` `database-notifications` / `$store.sidebar.open()`, sehingga berfungsi di halaman mana pun, termasuk setelah `wire:navigate`). Layar fokus tetap tanpa kapsul. Aksi "Perbarui skor" di Ringkasan memanggil Action yang sama dengan tombol Perbarui di Rapor Pondok (`PerbaruiRaporPondok` lewat `Aksi::jalankanAtauBeritahu`), dengan visibilitas `RaporPondokPage::canAccess()`. **Alternatif yang ditolak:** sidebar arsitektural gelap lebar + hero dasbor gelap (draf pertama Sesi A); dinilai terlalu berat di desktop dan tidak selaras dengan referensi fintech terang yang dipilih pemilik produk. Kelas `.fi-*` milik Filament 5.12 harus dicek ulang di browser bila Filament naik versi (D-047).

### D-114 · Kontras status, zamrud cerah & kartu sorot
`--status-warn` `#D97706` → `#B45309` dengan **teks putih** (5,0:1; tinta gelap gagal 3,5:1), sehingga `--on-warn: #FFFFFF`. Merah `#DC2626` → `#B91C1C` (putih 6,5:1), biru `#0284C7` → `#1D4ED8` (putih 6,7:1), hijau tetap `#15803D`. Pil status memakai token `-ink` (`#166534`/`#92400E`/`#991B1B`/`#1E40AF`, ≥ 4,5:1 di latar `-bg`). **Teks putih dilarang** di Kuningan (`#C9A227`/`#E3C36A`, 2,4:1) dan zamrud cerah (`#22C55E`, 2,3:1); gunakan `#0E1A16` (7,4:1 / 7,8:1). Pada kartu `--nq-sorot`, teks putih hanya di area ≤ `#0E6B50` (6,5:1); label, keterangan, tautan, dan pil tren diberi alas kaca `--nq-sorot-kaca` `rgba(7,18,15,.28)` (≥ 6,8:1 bahkan di atas `#138A4C`). `#16A34A`/`#22C55E` hanya untuk cahaya sudut tanpa teks. Batang grafik "hijau" (zamrud cerah) vs lainnya (Obsidian) selalu disertai label nilai + simbol berwarna tinta status.

## Perombakan UI v2 — Sesi B (2026-12-16, SPEC v1.3 §15A.6–§15A.7)

Penyelarasan modul operasional, PDF, CBT, dan Portal. Tetap tanpa perubahan pada `app/Actions/**`, `app/Accounting/**`, `app/Mutu/Indikator/**`, `app/Queries/**`, migrasi, route, atau Policy; `data-testid`, `wire:key`, `wire:model`, dan properti/event Livewire dipertahankan. Catatan D-110: sisa yang ditunda Sesi A (HEX Toska–Emas di PDF, tiga halaman kustom ber-style inline, grafik Progres Tahfidz) kini tuntas.

### D-115 · Palet cetak PDF & lencana satu simbol
**PDF.** dompdf tidak menjamin `var()`, jadi template dokumen memakai HEX literal dari palet cetak tetap (SPEC §15A.7): `#161A19`, `#5A6863`, `#0B5D4B`, `#C9A227` (hanya garis aksen tipis di bawah kop, tanpa teks), `#DDE5E1`, `#F3F5F4`, `#E3F1EC`, `#22C55E`+`#0E1A16` (juz hafal penuh + ✓, menggantikan kotak emas), `#166534`/`#B91C1C`/`#1E40AF`, `#FFFFFF`. Warna bawaan Tailwind (emerald/slate) dan Toska–Emas lama dipetakan ke palet ini; tes memastikan tidak ada HEX lain. **Lencana.** Catatan PR #5: lencana menampilkan dua simbol (ikon SVG `::before` + simbol teks di slot). Kini `<x-nq.status>` memiliki simbol: slot hanya teks (simbol di depan dibuang sebagai jaring pengaman), komponen menyisipkan satu `<span class="nq-lencana-simbol" aria-hidden>` per jenis yang disembunyikan CSS panel, sehingga di panel tampil ikon SVG dan di konteks tanpa CSS mask tampil simbol teks. `ProgresTahfidz::labelStatus()` / `RekapDisiplin::labelLampu()` kini tanpa simbol; chip saring mendapat simbol terpisah (`simbolStatus()`/`simbolLampu()`). Ikut diperbaiki: `--on-warn` (putih sejak D-114) yang masih dipakai sebagai teks di latar pucat/putih (CBT, Input Nilai, Awasi Ujian, Rapor Kelas) diganti `--status-warn-ink`.

### D-116 · Kerangka Portal & kapsul portal
`layouts/portal` memakai header gelap melengkung `--nq-header-hp` (`.nq-portal-kepala`, zona gelap yang sudah diizinkan D-111 untuk header beranda HP), area konten sub-halaman di kanvas dengan kartu bento, `viewport-fit=cover` + safe-area, dan slot `@section('navbawah')`. Komponen baru `<x-nq.portal-navbawah :item>` meniru kapsul admin (D-113: kaca zamrud `#3CC6A0` untuk item aktif, `aria-current`, ≤ 5 item, ikon `IkonGaris`) dan tidak merender apa pun bila item kosong. Tidak ada route/menu portal baru; Fase 10 tinggal mengisi item dan halaman. **Alternatif ditolak:** hanya ganti warna header lama (terlalu jauh dari pola HP Sesi A) dan membuat menu portal sekarang (mendahului Fase 10).

### D-117 · Portal Publik sinematik: Galeri Pondok, varian WebP GD, cache berversi, CAPTCHA pluggable
Foto publik (hero, kartu unggulan, foto pendukung) dikelola admin lewat **Galeri Pondok** (`galeri_pondok`, `galeri_foto`, slot `hero|unggulan|umum`, keunggulan 3×2, tautan jalur SPMB). Admin mengunggah satu foto asli; `OlahVarianFoto`/job `OlahVarianGaleri` (dipicu `DB::afterCommit`, tidak berjalan saat dry_run) membuat varian WebP **dengan GD murni** — besar ≤ 2400 w, detail 1600 w, kartu 406×536 & 2× (rasio 203:268), mini 240², plus warna dominan untuk placeholder — dengan nama ber-hash (cache-busting). Data beranda dibaca `BerandaPublik` dari cache berkunci versi `publik:versi`; listener `BersihkanCachePublik` menaikkan versi setiap Action `cms.*`/`spmb.simpan_*` dan setiap varian selesai, sehingga ganti foto langsung tampil. Tanpa URL gambar eksternal: cadangan selalu dari `public/images/publik/demo` (dibuat `php artisan publik:aset-demo`, ilustrasi GD sementara + awan kabut berlapis yang lembut; tekstur `awan*.png|webp` di `resources/aset-publik/sumber/` dipakai bila ada). Koreografi (misty wipe, Ken Burns, awan parallax, kartu "terbang" WAAPI 900 ms dengan `popstate`/scroll lock aman) memakai CSS + vanilla JS di `resources/js/publik/`; `prefers-reduced-motion` mematikan semuanya. Font editorial `@fontsource/gilda-display` (berkas font saja). CAPTCHA `App\Support\Publik\Captcha` pluggable: `soal` hitung bertanda sesi (bawaan lokal/tes) atau `turnstile` (kunci `.env`), ditambah honeypot + throttle. **Alternatif ditolak:** Intervention/Imagick (dependensi baru, GD cukup), React/Framer Motion (dilarang tanpa keputusan), cache tanpa versi (harus menebak kunci yang dihapus), reCAPTCHA wajib (butuh layanan eksternal di lokal).

### D-118 · Portal Santri & Wali: login email/HP + sandi, isolasi KonteksPortal, Blade + PWA cangkang
Peran `santri`/`wali_santri` (panel: false) masuk di `/portal/masuk` dengan **satu kolom email atau nomor HP** (dinormalkan `Telepon`) + sandi, guard `web` yang sama, throttle 5×/5 menit per identitas+IP, dan pesan galat seragam (akun tak ada, sandi salah, nonaktif, staf). Sandi awal diatur lewat tautan sekali pakai dari daftar ulang SPMB/reset admin (notifikasi `akun_portal`). Middleware `AksesPortal` mengikat `KonteksPortal` yang menentukan **satu santri aktif**: santri = dirinya (`santri.user_id`), wali = anak terpilih (`?anak=` → sesi `portal.anak_id`, divalidasi terhadap `santri_wali`, 403 bila bukan anaknya). Semua Action portal (`AjukanIzinPulangWali`, `KonfirmasiTransferWali`, `PerbaruiProfilPortal`) memeriksa kepemilikan lagi lewat trait `KepemilikanPortal`, dan controller selalu mengambil `santri_id` dari konteks, bukan dari formulir. Konfirmasi transfer bertujuan **tagihan** (bawaan; kolom `bukti_transfer.tujuan` default `tagihan` sehingga alur Fase 6/7 tak berubah), **tabungan** (saat diverifikasi menjadi setoran `MutasiTabunganSantri`, `tabungan_mutasi_id`, bukan kwitansi), atau **saldo koperasi** (`TopupRequest`); berkas di disk privat `bukti-transfer/`, dihapus bila Action gagal. Navigasi kapsul: wali Beranda·Kehadiran·Hafalan & Nilai·Tagihan·Pesan + pemilih anak di header bila > 1 anak; santri Beranda·Jadwal·**AI Tutor (tengah, `--nq-sorot` Kuningan bertinta `--on-gold`)**·Hafalan·Profil. Halaman dirender Blade + controller (bukan Livewire) karena hampir seluruhnya baca-saja dan harus ringan di HP; formulir memakai POST biasa + flash. PWA: `public/sw-portal.js` (cakupan `/portal`) hanya menyimpan cangkang (`/portal/luring`, aset `/build/`, ikon) — HTML navigasi network-first dengan halaman luring sebagai cadangan, **data pribadi tidak pernah di-cache**; `sw-nuqth.js` (push Fase 8) tidak diubah. **Alternatif ditolak:** OTP WhatsApp (biaya & ketergantungan gateway untuk setiap login), panel Filament kedua (berat di HP, pola UI berbeda), parameter `santri_id` di URL tanpa konteks (rawan IDOR), service worker yang meng-cache halaman data (bocor di perangkat bersama).

### D-119 · SPMB: konversi pendaftar → santri dalam satu Action, berkas privat, nilai berbobot & kuota
Alur `baru → perbaikan → terverifikasi → (nilai) → diterima/cadangan/ditolak → menjadi_santri` (atau `batal`) seluruhnya di `app/Actions/Spmb/**`. Pendaftaran publik memakai `Actor::publik()` dan CAPTCHA (D-117); NIK disimpan terenkripsi + 4 digit akhir, berkas di disk privat `spmb/` dan hanya dibuka panitia lewat URL bertanda tangan sementara; bukti pendaftaran & kartu PDF lewat URL bertanda tangan, cek status dengan nomor + tanggal lahir (throttle). Nilai akhir = rerata berbobot komponen tes dengan nilai minimal per komponen; `TetapkanKelulusanSpmb` mengurutkan peringkat dan mengisi kuota per jalur lalu gelombang, sisanya cadangan/ditolak. `DaftarUlangSpmb` (R2) mengonversi dalam **satu transaksi dan satu audit** (pola `ImporSantri`, tanpa ActionRunner bersarang): santri aktif + kelas/kamar awal, wali (dipakai ulang bila HP sama), akun santri & wali, tagihan daftar ulang ber-jurnal, dan tautan atur sandi sekali pakai (token hanya di-hash, tidak pernah dikembalikan atau diaudit). Checker `PendaftarSpmbBelumDiverifikasi` + badge menu menandai antrean verifikasi. **Alternatif ditolak:** membuat santri sejak mendaftar (data calon yang batal mengotori master), mengirim sandi awal lewat WA (sandi tersimpan di riwayat chat).

## Fase 11 — REST API & webhook (2026-12-17)

### D-120 · Token API = token pribadi Sanctum milik akun staf; izin efektif = izin pemilik ∩ skop
`/api/v1` memakai `laravel/sanctum` (token pribadi, **hanya Bearer**: `sanctum.guard = []`, tanpa sesi cookie SPA; awalan `nqt_` agar mudah dikenali pemindai rahasia). Abilities token = skop SPEC §13.4 yang dipetakan ke izin di `config/nuqth_skop.php`. Middleware `api.token` membangun `Actor::api()` (kanal `api`, `apiTokenId` ikut audit) dengan izin **pemilik ∩ izin yang dibuka skop** — skop tidak pernah memberi wildcard atau hak di luar pemilik; `unit.akses_semua` diteruskan hanya bila pemilik memilikinya, sehingga cakupan unit (global scope) mengikuti pemilik. Token: maks 90 hari, opsional daftar IP/CIDR, hanya untuk akun staf aktif (peran panel), dibuat/diperpanjang/dicabut lewat Action R3 (tidak tersedia untuk AI agent) di *Sistem › Token API*; nilai token tampil sekali, tersimpan hash; ada tombol darurat *Cabut semua*. Skop sensitif (`wali:read_contact`, `bk:read`, `uks:read`) — juga bila dipakai secara opsional — dicatat `api.akses_sensitif` (R0) per permintaan. Kesalahan memakai RFC 9457 Problem Details (`application/problem+json`, kolom `kode` + jangkar `/docs/api#masalah-{kode}`), batas laju per token (`throttle:api-v1`, 120/menit). Respons tidak pernah memuat sandi/OTP/token/NIK lengkap (`nik_akhir` 4 digit; kontak wali dimasking tanpa `wali:read_contact`). Endpoint tulis memanggil Action yang sama dengan panel (Policy → validasi → transaksi → audit) dan mendukung `?dry_run=1`; yang dibuka hanya tingkat draf/R1 sesuai skop — menerbitkan tagihan (`tagihan:draft`) hanya pratinjau *dry run*, pengumuman/surat/berita hanya draf, bukti transfer masuk antrean verifikasi (sumber `petugas`, tanpa berkas). **Alternatif ditolak:** Passport/OAuth (berat untuk integrasi server-ke-server satu pondok), token tanpa pemilik (izin tak terikat manusia & audit kabur).

### D-121 · Idempotensi per token, 24 jam
Middleware `idempoten:wajib|opsional` pada POST/PATCH. `Idempotency-Key` **wajib** untuk POST yang membuat transaksi, perpindahan uang, atau notifikasi (absensi harian, bukti transfer, pesan) — tanpa kunci → 428. Tabel `api_idempotensi` (unik per token + kunci) menyimpan hash permintaan (metode, jalur, badan, query) dan respons: ulang identik → respons tersimpan + `Idempotency-Replayed: true`; kunci sama badan beda → 422 `kunci_dipakai_ulang`; masih diproses → 409. Respons 5xx/eksepsi tidak disimpan (boleh dicoba ulang). `api:bersihkan` (harian) membuang kunci kedaluwarsa.

### D-122 · Polling notifikasi untuk n8n lewat kanal `api` dengan sewa
Kanal notifikasi baru `api` ("Integrasi API (n8n)"): baris outbox kanal ini **tidak** dikirim `PengirimOutbox`, melainkan diambil integrasi. `POST /notifikasi/ambil` menyewa baris yang jatuh waktu (`diambil_pada`, `diambil_token_id`, klaim atomik dengan UPDATE bersyarat) selama 10 menit; `POST /notifikasi/{id}/hasil` hanya oleh token penyewa: `terkirim` menutup baris, `gagal` dijadwal ulang 2^(n−1) menit sampai `notifikasi.maks_percobaan` lalu gagal permanen; sewa yang tidak dilaporkan kembali ke antrean. `GET /notifikasi/log` menyamarkan tujuan. Aksi polling hanya untuk aktor REST API (izin `api.poll`). **Alternatif ditolak:** webhook untuk setiap pesan (n8n harus selalu daring & tidak bisa mengatur laju kirim WA sendiri).

### D-123 · Webhook keluar: outbox + HMAC + coba ulang bertingkat + penjaga SSRF
Langganan (`webhook_langganan`, rahasia `whsec_…` terenkripsi, tampil sekali) memilih event: `tiket.created`, `pengumuman.published`, `pembayaran.lunas`, `spmb.diterima`, `minat_bakat.selesai`, `agent_action.pending` (`config/nuqth_webhook.php`). Peristiwa menulis baris `webhook_kiriman` lalu men-dispatch `KirimWebhook` **setelah commit** (rollback/dry run membatalkan keduanya): event Action lewat listener `PancarkanWebhook` atas `ActionBerhasil` (kini membawa `ActionResult`), `pembayaran.lunas` di `Subledger::hitungUlang` saat peralihan ke lunas, `agent_action.pending` di `ActionRunner` saat antrean persetujuan benar-benar menahan tindakan (antrean nyata hadir di Fase 12). Kiriman: `POST` JSON `{id, event, terjadi_pada, data}` (data ringkas tanpa NIK/HP), header `X-Nuqth-Event`, `X-Nuqth-Delivery` (uuid), `X-Nuqth-Signature: t=<unix>,v1=hex(HMAC-SHA256(rahasia, "t.badan"))`, tanpa mengikuti redirect, batas waktu 10 detik. Gagal → jeda 1, 5, 30, 120, 360 menit lewat `webhook:proses` (job tidak men-dispatch dirinya sendiri, aman untuk antrean sync), lalu gagal permanen; 20 gagal permanen beruntun menonaktifkan langganan. URL wajib https, port 443/8443, tanpa kredensial, dan semua alamat hasil resolusi harus publik — diperiksa saat disimpan **dan** sebelum setiap kiriman (anti DNS rebinding); `NUQTH_WEBHOOK_IZINKAN_LOKAL` hanya untuk pengembangan. Admin: *Webhook Keluar* (uji kirim, ganti rahasia) dan *Log Webhook* (kirim ulang).

### D-124 · Satu Katalog → rute, OpenAPI 3.1, dan tes kontrak
`App\Api\Katalog` mendeklarasikan setiap endpoint (metode, jalur, skop, skema respons, Action, parameter, idempotensi, dry run). Dari situ dibuat rute `/api/v1`, dokumen OpenAPI 3.1 (`SpesifikasiOpenApi`: skema respons dari `App\Api\Skema` notasi ringkas, badan permintaan diturunkan dari `rules()` Action oleh `AturanKeSkema`, Problem Details per kode), dan tes kontrak (rute = Katalog; setiap respons GET atas data demo divalidasi terhadap skema, `additionalProperties: false`). Dokumentasi disajikan di `/docs/api` (Blade tanpa CDN, token desain) dan `/docs/api/openapi.json`, hanya untuk pemegang `api.view`. **Alternatif ditolak:** paket generator (scramble/l5-swagger) — menebak dari kode controller, tidak tahu skop/idempotensi/masking, dan menambah dependensi; menulis YAML OpenAPI manual (pasti tertinggal dari kode).

## Fase 12 — MCP, AI Agent, AI Tutor, Tur & Pemandu (2026-12-17)

### D-125 · `laravel/mcp` + token agent `nqa_` terpisah dari token API
Server MCP memakai paket resmi `laravel/mcp` (^1.4): `PondokServer` di `POST /mcp` (HTTP streamable, middleware `OtentikasiAgent` + `throttle:240,1` per IP; batas per token di `AgentTool`) dan stdio (`php artisan mcp:start nuqth`, token dari `NUQTH_AGENT_TOKEN`). Token agent (`agent_token`, awalan `nqa_`, hash SHA-256, tampil sekali) **bukan** token Sanctum: wajib punya penanggung jawab staf aktif, skop dari `config/nuqth_skop.php`, cakupan unit opsional (dipersempit di `AksesUnit`), `risiko_maks` R0/R1, kuota panggilan & tulis harian, daftar IP, masa ≤ 90 hari; tombol darurat *Hentikan semua agent* mencabut seluruh token dan membatalkan pengajuan yang menunggu. Izin efektif = izin penanggung jawab ∩ skop (`Skop::izinEfektif`, sama dengan D-120). Buat/perpanjang/cabut/hentikan semua = Action **R3** (hanya manusia di panel). **Alternatif ditolak:** memakai token API Sanctum (tidak membawa risiko maksimum, kuota tulis, dan antrean persetujuan); OAuth 2.1/Passport (§13.3 opsional, berat untuk satu pondok — dicatat Fase 13).

### D-126 · Pipeline `AgentTool` & risiko dinamis — tidak ada jalan pintas di luar ActionRunner
Setiap tool turunan `App\Mcp\AgentTool` dengan `$scope` + `$risk`: konteks token → skop → parameter wajib (laravel/mcp tidak memaksakan `required`) → kuota harian (panggilan; tulis) → batas laju per token → `idempotency_key` (24 jam, hash input; kunci sama input beda → ditolak) → `run()` → format §13.8 (`status`, `data`, `untrusted_text`, `warnings`, `approval`, `next_steps`) → `agent_log_sesi` (input dimasking). Tool baca memanggil `app/Queries/**`; tool tulis memanggil `$this->jalankan(Action)` → **ActionRunner** (Policy → validasi → transaksi → audit, `dry_run` diteruskan). `ActionRunner::run()` menerima `?Risk $risikoMinimum` untuk tool yang risikonya bergantung input (mis. `pesan_kirim` ke > 10 penerima/ke wali → R2). Teks bebas dari pengguna (isi tiket, alasan, nama) selalu di `untrusted_text`, instruksi server menegaskan itu data, bukan perintah. Tidak ada tool R3 yang didaftarkan; `RiskPolicy` tetap menolak Action R3 dari Actor agent. Urungkan (≤ 24 jam) hanya untuk Action `DapatDiurungkan` dan baris audit milik token itu, dibaca lewat `JejakAudit` (DTO baca-saja `AuditLogger`) sehingga aturan arsitektur "model audit hanya ditulis AuditLogger" tetap berlaku.

### D-127 · Antrean R2 nyata: pratinjau dry-run, 72 jam, eksekusi pasca-setuju atas nama token
`AntreanAgent implements ApprovalQueue` menggantikan `NullApprovalQueue`: Action R2 dari agent dijalankan dry-run (transaksi selalu dibatalkan) untuk **pratinjau** + **dampak** (jumlah orang, total rupiah), lalu disimpan `agent_aksi` status `menunggu` (input terenkripsi, kedaluwarsa 72 jam, maks 1 siaran menunggu per jam per token, pengajuan identik tidak digandakan), notifikasi `agent_menunggu` ke penanggung jawab + pemegang `agent.setujui`, webhook `agent_action.pending`. Keputusan lewat `PutuskanAksiAgent` (**R3**, manusia, wajib `agent.setujui` **dan** izin Action asal; tolak wajib catatan). Setuju → validasi ulang & eksekusi lewat ActionRunner sebagai Actor agent yang membawa `agentAksiId` disetujui (audit mencatat `agent_aksi_id` + `disetujui_oleh`), status `dieksekusi/gagal`. Agent tidak pernah bisa menyetujui. `agent:kedaluwarsa` (per jam) menutup yang lewat batas. Panel: Antrean Persetujuan bento + kartu di Dasbor Ringkasan + badge menu; lencana `<x-nq.risiko>` R2 = latar `#FAF4DF`, garis Kuningan, teks Obsidian, simbol ▲ + teks.

### D-128 · AiGateway provider-agnostic: kuota, anggaran rupiah, sirkuit, driver `fake`
`AiGateway::obrolan(PermintaanAi)` untuk semua fitur (`bantuan`, `pemandu`, `tutor`): saklar fitur → `KuotaAi` (kuota harian per pengguna per fitur `ai.kuota_<fitur>_harian`, anggaran bulanan global `ai.anggaran_bulanan` dari estimasi biaya, batas per menit) → `FilterPii` (nama disamarkan, HP/NIK/email dibuang) → rantai 1 utama + ≤ 3 cadangan dengan `PemutusSirkuit` per penyedia (429 → 3 menit, kunci/kuota → 1 jam) → `PencatatPemakaian` (`ai_pemakaian`: token masuk/keluar, biaya **integer rupiah** dari tarif per 1 jt token di `config/nuqth_ai.php`). Kunci API hanya di `.env`; UI menampilkan "terpasang/tidak". Driver `fake` (`PenyediaPalsu`) deterministik, bisa diprogram di tes, menghasilkan contoh Arab untuk Tutor; suite `Mcp`, `Feature/Ai`, `AgentEvals` memasang `Http::preventStrayRequests()` sehingga seluruh tes luring.

### D-129 · Tur Panduan Interaktif: mesin vanilla tunggal + registri skenario di server
`resources/js/tur/mesin.js` (tanpa paket baru) = singleton `window.__nqTur` dengan **satu** overlay yang dipakai ulang; `livewire:navigated` hanya menyambung ulang (skenario lintas halaman lewat `sessionStorage`) sehingga overlay tidak pernah ganda. Sorotan = kotak `box-shadow` berlubang dengan cincin Kuningan, kartu popover (Langkah X/Y, Kembali, Lanjut, Lewati, Selesai) berposisi otomatis dengan flip; `role="dialog"`, fokus terkunci (Tab berputar), Esc menutup, fokus kembali ke pemicu, `prefers-reduced-motion` → tanpa transisi. Target ditandai `data-nq-tur="<kunci>"` (desktop `target`, HP `target_hp`, atau selektor `pilih`); langkah tanpa target terlihat dilewati. `App\Support\Tur\RegistriTur` mendefinisikan skenario `admin_mudir`, `ustadz`, `bendahara`, `wali`, `santri`, memfilter per peran, dan menyisipkan JSON `#nq-tur-data` hanya berisi skenario milik pengguna. Progres lewat `CatatProgresTur` (R1, diri sendiri, skenario harus tersedia bagi pengguna; agent ditolak) → `tur_progres`. Tawaran pertama: kartu [Mulai tur] [Nanti (sesi)] [Jangan tampilkan lagi]; pemicu ulang di slide-over Panduan (tab Tur), lembar Bantuan portal, dan Profil portal.

### D-130 · Pemandu AI baca-saja, whitelist aksi, slide-over Panduan bertab di semua halaman
Tanpa widget melayang: slide-over Panduan kini **dirender di setiap halaman panel** (hook `BODY_END`) dengan tab *Panduan* (hanya bila halaman punya konten `Panduan::PETA`) · *Tanya Pemandu AI* · *Tur*, sehingga tombol "?" & pil topbar selalu ada — mengganti aturan lama "tombol hanya bila konten ada" (`SistemDesainTest` disesuaikan). Portal: tombol **Bantuan** di kepala → lembar bawah bertab *Tanya Pemandu · Tur · Tiket*. `TanyaPemandu` (R0, tidak menulis data bisnis): konteks = `PetaFitur` (hanya Resource/Page yang `canAccess()` bagi pengguna, atau menu portal sesuai wali/santri) + ringkasan Panduan; halaman aktif dikirim sebagai token `Crypt` buatan server (token palsu diabaikan). Model hanya boleh menandai `[AKSI:buka|tur:<kunci>]`; server mengubah **hanya kunci yang ada di peta pengguna** menjadi tombol *Buka …* / *Tunjukkan di Layar* dengan URL dari server, membuang URL mentah dan kunci asing. Permintaan operasional tidak pernah dieksekusi: R1 → arahkan + tur, R2 → jelaskan perlu persetujuan, R3 → ditolak sopan. Gateway nonaktif/kuota/luring → cadangan lokal "Mungkin ini yang Anda cari" dengan tombol yang sama.

### D-131 · AI Tutor: koridor belajar, isolasi per santri, pengawasan penuh yang diaudit
`TanyaTutor` (R1, diri sendiri): santri selalu dari `KonteksPortal`, Actor wajib pemilik akun santri itu (`santri.user_id`), sesi lanjutan wajib milik santri yang sama — selain itu 403 (wali, staf, agent tidak bisa memakai). Kuota harian per santri dari gateway (pil "Sisa n/m hari ini", `tabular-nums`); nonaktif saat santri sedang mengerjakan CBT. Penyaring koridor (frasa terlarang: kecurangan ujian, judi, pornografi, dll.) menolak dengan santun **tanpa memanggil AI** dan menandai sesi (`ditandai` + alasan); prompt sistem menegaskan adab, materi pesantren, membimbing alih-alih memberi jawaban tugas, dan teks Arab berharakat di baris sendiri. Nama santri disamarkan. Jawaban dirender server/klien dengan segmen Arab → `<x-nq.arab>` (`dir="rtl" lang="ar"`, Amiri, `line-height: 2`) lewat `TeksArab::segmen()`. **Pengawasan penuh** (keputusan pemilik produk): `AksesTutor` — pimpinan (super admin, mudir, admin unit) seluruh unit; wali kelas = santri di kelas **perwaliannya**; musyrif = penghuni aktif kamar binaannya. Halaman *Akademik › Riwayat AI Tutor* (badge sesi ditandai 7 hari) membuka isi hanya lewat `BukaRiwayatTutor` (R0) yang mencatat `ai_tutor.lihat_riwayat` ke audit setiap kali. **Alternatif ditolak:** riwayat privat penuh (tidak sesuai amanah pengasuhan pondok), menyaring koridor hanya lewat prompt (tidak dapat diaudit dan tetap memakai kuota).

**Catatan pelaksanaan Fase 12 (tanpa keputusan baru):** eval agent (`tests/AgentEvals/*.md`) memakai `harap.tidak_terdaftar` untuk tool di luar skop — tool itu memang tidak muncul di `tools/list` (`AgentTool::shouldRegister`), jadi panggilannya galat protokol "tool not found", bukan hasil `rejected/skop`; penjaga `skop` di `proses()` tetap diuji di `tests/Mcp`. Shell admin (D-113) disesuaikan karena admin unit/mudir kini melihat grup ke-6 *AI & Sistem*: di 1280–1535 px nama pondok dibatasi 2 baris, pil & pencarian dirapatkan agar 6 tab muat, dan strip tab bisa digulir sebagai jaring pengaman (tidak lagi menimpa pencarian).

## Tahap 12A — Login terpadu & perbaikan unggah (2026-12-21)

### D-132 · Satu halaman masuk untuk semua peran: `/admin/login` (`MasukTerpadu`)
`App\Filament\Pages\Auth\MasukTerpadu` menurunkan `Filament\Auth\Pages\Login` dan **tidak** menimpa `authenticate()` (rate limit 5/menit, Timebox, tantangan MFA, `attemptWhen`); yang diganti hanya titik kait: identitas tunggal *Email / NISN / NIP / No. HP* diselesaikan `PenentuIdentitas` (`@` → email; 10 digit → `santri.nisn`; `pegawai.niy` lalu `pegawai.nuptk` (NIP = NIY/NUPTK, tanpa migrasi); selain itu `Telepon::normalisasi` → `users.phone` lalu `wali.phone`). Identitas tak dikenal diganti email acak `@akun.invalid` sehingga pesan gagal (*"Identitas atau kata sandi tidak cocok."*) dan waktunya identik dengan sandi salah. Akses: `GerbangMasuk::boleh` = aktif **dan** (`canAccessPanel(admin)` atau `portal.akses`). Tujuan: `LoginResponse` kustom → staf ke `intended`/`/admin`, santri & wali ke `intended` hanya bila di bawah `/portal`, selain itu `/portal`. GET `/portal/masuk` dialihkan 302 ke halaman ini; POST `/portal/masuk` dipertahankan untuk PWA/klien lama tetapi memakai penentu & gerbang yang sama (akun ber-TOTP dialihkan ke tantangan, tidak pernah login langsung). Audit: listener `Login` → `akun.masuk` (dengan `via`), `Failed` → `akun.masuk_gagal` (tanpa sandi/identitas mentah). Tampilan: `filament.auth.masuk-terpadu` + `masuk.css` (token §15A; HP = hero foto Galeri slot hero + kartu putih radius 26 px; desktop ≥ 1024 px = dua kolom, hero lengket). **Alternatif ditolak:** dua halaman masuk terpisah (staf vs portal) — membingungkan wali yang juga pegawai, dan menggandakan aturan keamanan.

### D-133 · Kode email, Google, sidik jari/wajah — semua lewat `GerbangMasuk`, staf ber-2FA **selalu** TOTP
Setiap jalur tanpa sandi berakhir di `GerbangMasuk::lanjutkan($user, $via)`: bila `hasAppAuthentication()` → sesi `nq_masuk_tertunda` (id, via, 5 menit, sidik hash sandi) dan halaman masuk menampilkan tantangan TOTP/kode pemulihan (`verifikasiDuaLangkah`, 5 percobaan/menit, `AppAuthentication::verifyCode(..., shouldPreventCodeReuse: true)`); tanpa 2FA → `selesaikan()` (login + regenerasi sesi). Tidak ada jalur yang memanggil `Auth::login` untuk akun ber-TOTP sebelum kode aplikasi benar.
- **Kode email** (`KirimKodeMasuk`, `VerifikasiKodeMasuk`, R1): 6 digit `random_int`, disimpan `Hash::make` di `kode_masuk`, 10 menit, sekali pakai, kode lama dibatalkan, maks 5 salah lalu hangus, kirim dibatasi 3 per 10 menit per identitas+IP, jawaban selalu generik. Lupa sandi (`MintaSetelUlangSandi`, R1) memakai `TautanSandi` 60 menit (pola SPMB) dengan pesan generik & batas 3 per 15 menit. Email dikirim langsung (`notifyNow` setelah commit), **bukan** lewat outbox Fase 8, agar kode/tautan tidak pernah tersimpan di tabel notifikasi; `Masker` menyembunyikan kunci `otp`.
- **Google** (`laravel/socialite`): hanya akun yang **sudah ditautkan** di *Keamanan Akun* (`users.google_id` unik); email Google yang sama tidak cukup, tidak ada pendaftaran otomatis. `TautkanGoogle`/`LepasGoogle` R2 (diri sendiri, diaudit). `GOOGLE_CLIENT_ID` kosong → tombol tetap tampil tetapi menjelaskan "belum diaktifkan oleh admin pondok" (tanpa 500).
- **Sidik jari/wajah** (`spatie/laravel-passkeys` + `@simplewebauthn/browser` dimuat dinamis): controller bawaan paket **tidak dipakai** karena langsung `Auth::login` (melewati TOTP); yang dipakai Action paket lewat subkelas (`PabrikSeremoni`, `OpsiMasuk`, `OpsiDaftar`) dengan `userVerification: required`. RP ID = `PASSKEY_RP_ID` atau host permintaan; alamat IP / HTTP non-localhost ditolak dengan pesan jujur. Batas klien 75 detik membatalkan seremoni yang tak pernah dijawab peramban. `DaftarkanPasskey` (maks 10 perangkat) & `HapusPasskey` R2; hapus perangkat **permanen** karena kunci publik yang dicabut tidak boleh bisa dipulihkan (bukan data santri/nilai/keuangan).
- `composer audit` & `npm audit` 0 advisori setelah ketiga paket dipasang. **Alternatif ditolak:** Google/Passkey sebagai pengganti 2FA (melemahkan peran wajib 2FA), OTP lewat WhatsApp (biaya & jejak di gateway), pendaftaran akun otomatis dari Google.

### D-134 · URL disk `public` root-relatif (`/storage`)
FilePond Filament mem-`fetch()` URL berkas lama untuk pratinjau tanpa menangani galat; dengan URL absolut dari `APP_URL`, membuka panel dari origin lain (HP lewat IP LAN, `localhost` vs `127.0.0.1`, port lain) membuat fetch gagal dan item tertahan *"Menunggu ukuran berkas"*. Disk `public` kini `'url' => PUBLIC_STORAGE_URL ?: '/storage'` (sama-origin di host mana pun; isi `PUBLIC_STORAGE_URL` hanya untuk CDN). PDF tidak terdampak (data-URI). Logo pondok/yayasan menerima JPG/PNG/WebP/SVG; Galeri tetap JPG/PNG/WebP (varian WebP GD).

## Tahap 12B — Dua rombel murni & modul kurikulum (2026-12-21)

### D-135 · Satu santri, dua rombel: `kelas_santri` + `tipe_rombel`, `santri.kelas_id` tetap ada
`kelas` mendapat `tipe_rombel` (`pondok_tmi`/`formal`) dan `program` (`biasa`/`intensif`). `kelas_santri` yang sudah ada dipakai ulang; unique lama `aktif_santri_id` menjadi `(aktif_santri_id, tipe_rombel)`, jadi satu santri paling banyak satu rombel aktif **per tipe**. `santri.kelas_id` tidak dihapus: artinya *rombel utama* (rombel di unit asal, atau rombel aktif yang tersisa), sehingga keuangan, tahfidz, asrama, dan pembinaan tidak berubah. Semua daftar peserta membaca `Santri::anggotaRombel()` / `AnggotaRombel`.
- Label `1 Int`, `3 Int`, `6 Int` dihitung dari program + tingkat; tidak ada kolom label.
- TMI, SMP, dan SMK punya baris `tahun_ajaran` sendiri. Rombel dua jalur dicocokkan lewat **nama** tahun ajaran + semester (`App\Support\Akademik\Periode`), tidak pernah lewat id.
- Absensi harian tetap sekali sehari di rombel utama; absensi mapel mengikuti rombel slotnya. `down()` migrasi menolak bila sudah ada santri dengan dua rombel aktif.
- **Alternatif ditolak:** kolom `kelas_formal_id` di `santri` (dua sumber kebenaran), menghapus `kelas_id` (menyentuh puluhan pembaca di luar cakupan).

### D-136 · Kemurnian rombel, konteks kelas, dan anti-bentrok santri
Mapel `kepesantrenan_tmi` hanya di rombel `pondok_tmi`; `umum_terintegrasi`, `kejuruan_formal`, dan P5 hanya di rombel `formal`. Satu aturan (`KonteksRombel::pastikanMurni`) dipanggil Action pengampu dan jadwal, dan perubahan rumpun mapel dijaga `AturanMapel`; form hanya menyaring pilihan. Filter jalur bawaan guru mengikuti rumpun yang diampu, tetapi batas aksesnya tetap `AksesKelas`. `BentrokJadwal` memeriksa ruang, guru, **dan santri** lintas rombel dan unit menurut jam nyata; pemeriksaan yang sama berjalan saat santri ditempatkan atau dinaikkan. Kisi dan form jadwal memuat semua profil jam yang dipakai rombel, jadi pelajaran malam tidak tersembunyi.

### D-137 · Kenaikan kelas dua jalur (`KenaikanDuaJalur`, R3)
Membungkus `KenaikanKelasMassal` untuk kedua jalur dalam satu transaksi, atau satu jalur saja. Saran tujuan intensif: `1 Int → 3 Int → 6 Int`. Lulus dari satu jalur hanya menutup jalur itu; status santri menjadi Lulus bila tidak ada rombel aktif lain.

### D-138 · Jadwal gabungan
`JadwalGabungan` menghasilkan jadwal santri atau rombel dengan filter `gabungan`/`pondok`/`formal`, dipakai admin, Portal Santri, dan Portal Wali. Urutannya hari + jam mulai, bukan nomor jam, karena "Jam 1" tiap unit berbeda.

### D-139 · Nilai umum sumber tunggal
Mapel umum hanya dinilai di rombel formal. Rapor Pondok menampilkannya di bagian terpisah, baca-saja, bertanda rombel sumber dan "Belum final" bila belum difinalkan; rata-rata dan peringkat pondok dihitung dari mapel pondok saja. `mapel_integrasi` mengatur dua kasus: `terintegrasi` (tanpa jadwal sendiri, mis. Dictation) dan `nilai_rujukan` (mapel tumpang tindih). Tata letak dua versi rapor menjadi pekerjaan 12D.

### D-140 · Silabus dari dokumen asli + pemetaan kelas intensif
Dokumen kurikulum disimpan di `database/data/kurikulum-tmi.md` dan diurai langsung (`DokumenKurikulum`) agar teks Arab tidak berubah; seeder gagal keras bila bukan 8 bidang studi dan 29 mapel. Kelas intensif tidak menyalin silabus, tetapi membaca `silabus_pemetaan` yang dapat diedit:
- `1 Int` ← materi I–II, `3 Int` ← materi III–IV; `6 Int` Semester 1 ← **seluruh** materi Kelas V, Semester 2 ← seluruh materi Kelas VI. Mapel tanpa baris Kelas VI tetap mendapat isi, tidak pernah kosong.
- `Al-Faroidh 3 Int` tuntas di Semester 1. `Al-Tauhid 3 Int` **dipadatkan di Semester 2** (dikonfirmasi pengguna 2026-12-21); dapat diubah lewat "Atur pemetaan".
- Dokumen hanya memuat SKS per *bidang studi*. SKS per mapel dibiarkan kosong ("Belum diisi"), kecuali Dictation = 0; tidak ada angka karangan.

### D-141 · RPP & I'dad Tadris dengan persetujuan
Satu tabel `rencana_ajar`; jenis mengikuti rumpun mapel (I'dad untuk pondok, RPP untuk formal), isi disimpan sebagai JSON per jenis. Alur draf → diajukan → disetujui/dikembalikan. Penyetuju: Wakil Kurikulum, Mudir, Admin Unit, dan tidak pernah miliknya sendiri (R2). PDF memakai DomPDF + `ArabPdf`. Kalimat Arab dipecah maksimal 60 huruf per baris **sebelum** dibalik ke urutan visual, karena baris yang dibungkus DomPDF sendiri terbaca terbalik.

### D-142 · Jurnal terkunci konteks + foto berstempel server
Rombel, guru, peserta, dan isi stempel ditentukan server dari slot jadwal; kiriman klien untuk kolom itu diabaikan. `StempelFoto` (GD murni) mencetak tanggal, jam, koordinat, guru, dan rombel. Jam pada stempel adalah **waktu server menerima foto**, bukan jam kamera. GPS ditolak → jurnal tetap tersimpan, distempel "GPS tidak tersedia", dan ditandai untuk verifikator. Koordinat pondok belum diatur → jarak kosong, tanpa galat. Foto di disk privat, dibuka lewat URL bertanda tangan, dan tidak ikut terhapus oleh `absensi:hapus-foto-bukti`. Koordinat berasal dari peramban, jadi stempel adalah bukti pendukung, bukan pembuktian anti-palsu.

### D-143 · Dasbor Capaian Kurikulum
Satuan hitung = satu mapel di satu rombel. Butir terhitung dari jurnal ber-ketercapaian "Tuntas"; target pertemuan = hishoh jadwal × pekan efektif (bawaan 11 per semester, setting `kurikulum.pekan_efektif`), kecuali silabus menetapkan target sendiri. Target atau silabus kosong menampilkan "belum diatur", tidak pernah membagi dengan nol.

## Tahap 12C-1 — Fondasi event ujian, kartu QR & upgrade CBT (2026-12-21)

### D-144 · `ujian_event` sebagai induk; peserta event di `ujian_event_peserta`
Satu event (PTS, PAS, Syafahi, Tahriri, …) menaungi rombel, ruang, peserta, dan jadwal ujian semua moda. Siklus DRAFT → PERSIAPAN → BERLANGSUNG → KOREKSI → SELESAI → ARSIP bergerak satu langkah maju/mundur; ARSIP final.
- `ujian_peserta` sudah dipakai sejak Fase 4 sebagai **sesi pengerjaan CBT**, jadi peserta event memakai tabel `ujian_event_peserta`. Sesi CBT menunjuk ke sana lewat `ujian_event_peserta_id`.
- Rombel lintas unit dicocokkan lewat nama tahun ajaran (`Periode`), sama seperti 12B. Kolom JSON `pengaturan` disiapkan untuk naskah, berita acara, dan penilaian lisan (12C-2).
- **Alternatif ditolak:** mengganti nama `ujian_peserta` (merusak data dan tes Fase 4), satu tabel peserta per moda (tiga kartu untuk satu santri).

### D-145 · Kartu QR hanya identitas; kehadiran ujian terpisah
QR berisi `acak.tandatangan` (HMAC) tanpa nama atau NIS, dan bisa diperbarui sehingga kartu lama gugur. `/verifikasi/ujian/{token}` menampilkan event, nomor peserta, nama tersamar, dan "berlaku"/"hubungi panitia"; alasan penangguhan tidak pernah tampil. QR **bukan** kredensial masuk: `/cbt` tetap meminta kode akses, dan token pengawas berlaku di kedua pintu.
- Kehadiran dicatat di sesi ujian (`hadir_status`, metode `ujian`/`qr`/`manual`), tidak ditulis ke `absensi_harian`.
- Peserta DITANGGUHKAN tidak dapat memulai; DISPENSASI dapat. Keduanya wajib beralasan (R2, diaudit).

### D-146 · Mesin CBT baru berjalan berdampingan dengan ujian lama
Mesin baru aktif hanya untuk `ujian` yang punya `bank_soal_id`; ujian lama tetap memakai Action lama dan tes `UjianCbtTest` tidak berubah. Soal bank memakai HTML tersanitasi (`symfony/html-sanitizer`), gambar di disk privat dengan URL bertanda tangan.
- **Kunci tidak pernah ke browser.** Peserta menerima kode posisi per sesi; server menerjemahkannya (`UrutanBeku::keBrowser/dariBrowser`). Celah serupa pada soal menjodohkan lama ikut ditutup.
- Token HMAC dihitung per interval dan tidak disimpan. `resume_key` disimpan sebagai hash, cookie HttpOnly.
- Bank terkunci saat peserta pertama mulai. `bank_soal.updated_at` presisi mikrodetik menjadi versi cache paket soal.
- Toleransi server 120 detik dan cron 5 menit berlaku untuk mesin baru saja.

### D-147 · Anti-curang dan tindakan pengawas
`TAB`, `BLUR`, dan `FULLSCREEN` dalam satu detik dihitung satu pelanggaran. Hitungan = `max(browser, server)`; melewati batas → dikumpulkan paksa (`DIKICK`) dan tetap dinilai. `pel_reset` adalah nomor generasi, sehingga peringatan yang sudah dihapus tidak kembali dari browser. Deteksi ini pencegah, bukan bukti kecurangan: perangkat kedua di luar layar tidak terdeteksi.
- Pengawas hanya bertindak di ruang/jadwal tugasnya. `HAPUS_SESI` (R2, `cbt.hapus_sesi`, hanya Super Admin & Admin Unit) menyalin percobaan ke `ujian_sesi_arsip` lebih dulu; nilai tidak pernah dihapus permanen.

### D-148 · Skor esai selalu saran sampai guru menyetujui
Saran kata kunci dihitung saat kumpul (normalisasi Arab: harakat, tatweel, alif, ta marbuthah, alif maqshurah). Saran AI lewat `AiGateway` fitur `esai`: **mati bawaan**, kuota per guru, satu job per jawaban, tanpa identitas santri, dan teks jawaban diperlakukan sebagai data, bukan perintah. `nilai` tetap kosong selama ada esai yang belum dinilai.
- Analisis butir hanya memakai sesi selesai/dikeluarkan; Cronbach dihitung bila semua peserta mendapat set soal yang sama.
- Ekspor Excel menetralkan sel berawalan `= + - @`; setiap unduhan rekap dan leger diaudit.

## Tahap 12C-2 — Ujian tulis (tahriri) & lisan (syafahi) (2026-12-22)
Mengadaptasi SIAGA Ujian ([`referensi/siaga-ujian-blueprint.md`](referensi/siaga-ujian-blueprint.md)) di atas `ujian_event` 12C-1, tanpa menduplikasi master data, RBAC, audit, kop, outbox, tur, atau akuntansi. Konfigurasi per event tinggal di kolom JSON `ujian_event.pengaturan` (kunci `tulis`, `lisan`, `gabung`, `honor`), divalidasi per kunci di Action.

### D-149 · Satuan hari-H adalah ruang-sesi
`ujian_ruang_sesi` = event × tanggal × sesi × ruang. Presensi, pengawas, berita acara, amplop, dan insiden menempel ke situ, karena Smart Seating mencampur tingkat dalam satu ruang. Roster ruang dibaca lewat `RosterRuang`.
- **Alternatif ditolak:** menempelkan semuanya ke jadwal mapel (satu ruang berisi beberapa jadwal sekaligus).

### D-150 · Jadwal tulis, Conflict Radar, skor kesiapan, penjaga tahap
`PenyusunJadwalTulis` (deterministik) menyebar mapel berat ke hari berbeda dan ke sesi pagi, menghormati batas sesi harian per santri (kedua rombelnya), melewati Minggu kecuali diizinkan, dan melaporkan sisa yang tidak muat alih-alih memaksakan. `RadarUjian` menjadi satu sumber untuk layar, `KesiapanEvent`, dan `UbahStatusEvent`: merah (`SISWA_DOBEL`, `MAPEL_NON_TULIS`, `RUANG_BENTROK`, `PENGAWAS_DOBEL`, `PENGUJI_DOBEL`) memblokir tahap *berlangsung*; kuning hanya peringatan. Radar ikut memeriksa CBT dan event lain.
- Event tulis butuh jadwal + radar tanpa merah; event lisan butuh rotasi + ketua penguji lengkap; event CBT/campuran tanpa jadwal tulis tetap seperti 12C-1.

### D-151 · Smart Seating pisah L/P; Mode Pengawas di luar panel
`PenataKursi` mencoba semua titik potong putra/putri di ruang bebas, menghormati ruang yang dikunci manual, lalu menata pola absen/acak (benih disimpan)/silang tingkat/silang kelas. Tukar kursi lintas L/P ditolak.
- Mode Pengawas & Mode Penguji di `/tugas-ujian/...` (Livewire, layout HP) memakai sesi masuk terpadu; aksesnya dari **penugasan**, bukan izin panel, sehingga santri senior dapat menguji. `PastikanKeamananAkun` tetap berlaku.

### D-152 · Fair-Load pengawas
`PembagiPengawas` mengisi sesi dengan calon tersedikit lebih dulu; penyaring keras: tidak bentrok (CBT, event lain, penguji lisan lewat `PetugasUjian::sibuk`), bukan pengampu mapel yang diuji di ruang itu, di bawah batas sesi harian. Pilih beban total lalu beban harian terkecil; cadangan dihitung setengah beban. Ganti pengawas hari-H = R2.

### D-153 · Naskah di disk privat + URL bertanda tangan
Naskah PDF/DOCX disimpan di disk privat beserta sha256 dan versi; diunduh hanya lewat URL bertanda tangan berumur pendek dan dicek `AksesNaskah` + audit. Kunci PG disimpan terenkripsi. Telaah (R2) oleh orang selain penyusun.

### D-154 · Rantai serah-terima amplop
Satu amplop ber-QR per jadwal × ruang; log `ujian_amplop_log` hanya-tambah (segel, ambil, buka, kembali, terima) dengan jumlah dan selisih, idempoten lewat `klien_uuid`.

### D-155 · Presensi hari-H tahan sinyal putus
Mode Pengawas menyimpan presensi/amplop di `localStorage` ber-UUID dan mengirim berkelompok; server memeriksa HMAC QR, penugasan, ruang, jendela waktu, dan kelayakan (peserta ditangguhkan ditolak); kiriman ulang tidak menggandakan. Berita acara bertanda tangan canvas (PNG privat, ukuran & isi diperiksa); finalisasi R2 dan tidak bisa diubah. Insiden dan susulan per ruang-sesi. Halaman harus sudah terbuka sebelum sinyal hilang (belum ada service worker).

### D-156 · Nilai tulis
Grid nilai per jadwal (hak `ujian.koreksi` + `AksesNilai`), impor XLSX, kunci (R2, menolak bila peserta hadir belum bernilai), remedial/pengayaan diteruskan ke `CatatRemedial`, statistik & histogram, analisis butir memakai `AnalisisCbt` (alfa Cronbach = KR-20 untuk PG benar/salah), leger. LJK hanya dicetak; tidak ada OMR.

### D-157 · Persiapan lisan: pos, kelompok, rotasi Latin square
Template (bahasa ar/en/id, skala min–maks, aspek ber-nama Arab, predikat) disalin ke pos saat dipakai. Pos = mapel × L/P (kode `A-01`), 1–3 penguji. `PembagiKelompok` membagi bergiliran per kelas (selisih ≤ 1). `RotasiLisan`: N = max(P, K) putaran, kelompok g di pos (g + t) mod N; indeks ≥ P = istirahat. Baris majelis (pos × tanggal × sesi × kelompok) langsung menjadi rotasi, dijaga indeks unik. Penguji otomatis: pengampu dulu, sesama jenis kelamin diutamakan, satu ketua wajib.

### D-158 · Pelaksanaan lisan: Mode Penguji, finalisasi, layar publik, portal
Nilai lisan = rata-rata tiap aspek antar penguji → rata-rata aspek (1 desimal) → ×10. Hanya penguji yang ditugasi pos & tanggal itu yang menilai; santri tidak menilai dirinya sendiri. Koreksi ketua (R2, beralasan) menggantikan hasil hitung; impor rekap kertas disimpan sebagai koreksi. Finalisasi (R2) menolak peserta hadir tanpa nilai dan menandai sisanya alpa; buka kembali (R2) ditolak setelah nilai dikirim ke lembar nilai.
- `/layar/lisan/{token}`: token acak 40 karakter (diputar/dimatikan R2), hanya pos, mata uji, kelompok, dan nomor giliran (tanpa nama/NIS/kelas), `no-store`, `noindex`, throttle, 404 di luar status berlangsung.
- Portal santri menampilkan jadwal tulis (ruang & kursi) dan giliran lisan (pos, mata uji, nomor, jam).

### D-159 · Pembagian tugas merata
`PembagiTugas` per tanggal mengisi tugas dengan calon tersedikit dulu, melewati yang hari itu menguji/mengawas kecuali tugas boleh dirangkap, memilih hari-tugas terkecil. Isian manual dipertahankan; petugas bisa pegawai, santri (bukan peserta event), atau nama lain.

### D-160 · Honor = estimasi bruto, bukan transaksi
`EstimasiHonor` menghitung rupiah integer per orang dari tarif × volume (pengawas, cadangan, penguji, penyusun, penelaah, korektor per lembar, panitia, petugas) plus draf RAB. Tidak ada jurnal, kuitansi, atau hitungan pajak; PPh dan pembayaran di modul Keuangan (ISAK 35). Nominatif tanpa NIK dan rekening. Izin `ujian_event.honor`.

### D-161 · Nilai gabungan & sinkron ke lembar nilai (R2)
Rata-rata berbobot dari moda yang **diujikan** untuk mapel itu (bobot moda lain dinormalkan); peserta tanpa nilai pada moda yang diujikan = belum lengkap, tidak dikirim. Sasaran = `mapel_kelas` rombel yang memuat mapel tersebut, ditulis lewat `PenulisNilai` (lembar final ditolak sebagai peringatan). Izin baru `nilai.sinkron_ujian`. Hasil disimpan di `ujian_nilai_gabungan` untuk Rapor 2 Versi (12D).

### D-162 · Pusat cetak
`DokumenUjian` = satu katalog 20 dokumen per moda (tabel, kartu & label, surat, blangko) di atas `DokumenAkademik` (kop & gaya akademik, `ArabPdf`, JetBrains Mono TTF untuk kode). XLSX lewat `SelAman`. Rute `ujian.cetak` mencatat setiap unduhan lewat `CatatCetakUjian` dengan izin tambahan per jenis (honor/nominatif/RAB → `ujian_event.honor`, leger → `nilai.view`, rekap & blangko lisan → `ujian_lisan.view`). SK panitia dan surat tugas selalu **draf tanpa nomor** sampai modul persuratan (12G).

### D-163 · Notifikasi tugas ujian lewat outbox
Jenis bawaan baru `tugas_ujian` (in-app, push, WA). `KirimPenugasanUjian` (R1) mengirim satu pesan per akun berisi seluruh tugasnya; kunci idempotensi memuat isi sehingga kirim ulang hanya menjangkau yang berubah. `IngatkanTenggatNaskah` (penjadwal harian 07.00, `ujian:pengingat-naskah`) mengingatkan penyusun H-3, H-1, dan setiap hari sesudah lewat tenggat (≤ 7 hari), sekali per naskah per hari, hanya untuk event persiapan/berlangsung.

## Tahap 12D-1 — Mesin QR dokumen, rapor 2 versi, KHS & analitik (2026-12-22)

### D-164 · Mesin QR verifikasi dokumen terpadu
Satu tabel `dokumen_verifikasi` untuk semua dokumen akademik (R./ASTS./KHS./ANL./PRF., siap T./IJZ. untuk 12D-2). Kode `{PREFIX}.{tahun}-{sem}.{12 hex acak}.{segel 6 hex HMAC}` **tanpa NISN** agar URL tidak memuat data pribadi; segel menolak kode palsu tanpa query DB, tanda tangan HMAC per baris menolak baris yang diubah langsung di DB. Payload kanonik → SHA-256; terbit ulang dengan payload sama = kode lama (idempoten), payload beda = baris baru dan yang lama DIGANTI. Metadata publik whitelist (`lembaga`, `pemilik` tersamar "Ahmad F. R.", `cakupan`, `kelas`) — nilai, NIK, alamat, HP, tunggakan tidak mungkin tersimpan. Halaman `/verifikasi/dokumen/{kode}` tanpa login, throttle 30/menit, `noindex`, `no-store`. Cabut = R2 beralasan (izin `verifikasi_dokumen.cabut`), alasan tidak tampil publik. QR dibuat di server (bacon/bacon-qr-code), tanpa layanan luar.

### D-165 · Font Arab dokumen: Traditional Arabic lewat path, fallback Amiri
Traditional Arabic (trado.ttf/tradbd.ttf) berlisensi Microsoft sehingga tidak dibundel. `FontArab::berkas()` mencari di `NUQTH_FONT_ARAB_DIR`, `C:/Windows/Fonts`, lalu `storage/app/fonts`; bila tidak ada memakai Amiri bawaan repo. Lihat `docs/FONT-PDF.md`.

### D-166 · KHS berbobot = angka rapor rombel Pondok TMI
Untuk rombel `pondok_tmi`, `LembarNilai` menghitung Nilai Akhir = PH×b1 + NK×b2 + ASTS×b3 + ASAS×b4 (bawaan 20/10/30/40, total wajib 100, dua desimal) lewat `HitungKhs`; angka itu yang dipakai grid, finalisasi, legger, dan rapor (satu angka). Rombel formal tetap rumus `komponen_nilai` lama. Kolom diisi dari komponen yang dipetakan di Pengaturan Rapor (`khs_pemetaan`, kode komponen aktif apa pun termasuk `praktik`/`hafalan`, satu komponen satu kolom); kolom berisi beberapa komponen = rata-rata yang terisi. Komponen bernilai tetapi tak terpetakan ditampilkan sebagai peringatan (`lembar.khs.tak_terpetakan`), tidak dihitung diam-diam. Kolom PH/ASTS/ASAS kosong = 0; lembar dianggap lengkap bila tiap kolom berbobot (selain NK) terisi. **NK** = komponen `kehadiran` bila diisi, selain itu otomatis (hari tercatat − alpa) / hari tercatat × 100 dari `absensi_harian` semester itu (sakit/izin tidak mengurangi); tanpa catatan sama sekali NK tidak dinilai dan bobotnya dibagi ulang proporsional (tidak memberi 100 gratis). Saat final, bobot & pemetaan dibekukan ke `penilaian.khs`; nilai final lama tanpa snapshot tetap memakai rumus lama agar angka historis tidak bergeser. Skala nilai 0–100 ditegakkan juga di `PenulisNilai` (jalur impor & sinkron ujian). Atur lewat `AturPengaturanKhs` (R2, `komponen_nilai.kelola`).

### D-167 · Gerbang audit nilai Syafahi → KHS
Audit 12C-2: `GabunganNilai` sudah benar untuk mapel Syafahi murni (bobot moda dinormalkan sehingga gabungan = nilai lisan). Celah yang ditutup: (1) sinkron tidak punya komponen tujuan bawaan — kini `GabunganNilai::komponenTujuan()` memakai pilihan tersimpan, selain itu jenis event (PTS/STS → `pts` = ASTS; PAS/SAS/Tahriri/Syafahi → `pas` = ASAS) dan `komponen_nilai_id` di `SinkronNilaiGabungan` menjadi opsional; (2) `JenisUjian::Lisan->komponenBawaan()` sebelumnya `praktik`, yang tidak berlaku untuk mapel diniyah sehingga nilai Syafahi pondok ditolak — kini `pas`; (3) `PenulisNilai::tulis` belum memvalidasi 0–100. Tes ujung-ke-ujung di `tests/Feature/Rapor/KhsTest.php`.

### D-168 · Analitik hasil belajar: indeks semester, sumber data & EWS
Indeks semester per jalur (`IndeksSemester`): Formal SMP/MTs kelas 7–9 dan SMA/MA/SMK 10–12 → Sem 1–6; Pondok TMI Biasa kelas 1–6 → Sem 1–12, Intensif → Sem 1–6 (`kelas.program`). Riwayat lintas tahun ajaran dibaca dari baris `rapor` per santri (kelas & semester asal), bukan dari nama kelas. `RekapSemester` memakai isi rapor beku (final/terbit) apa adanya dan menghitung sisanya lewat `DataRapor` (bila ada yang belum beku, laporan ditandai **Data sementara**). EWS (`HitungEws`, ambang per unit di `pengaturan_rapor.ews_aturan`, bawaan turun ≥ 5 poin, ≥ 2 mapel < KKM, alpa ≥ 5 hari): **Merah** = rata-rata turun melewati ambang + minimal satu alasan lain; **Kuning** = minimal satu alasan; **Hijau** = tanpa alasan. Status selalu ikon + teks. Cakupan seluruh unit hanya untuk pengguna tanpa batas rombel; wali kelas hanya rombel perwaliannya. Laporan (`ANL.`, subjek kelas/unit) dan profil (`PRF.` per santri, massal ≤ 200) ber-QR; metadata publik hanya lembaga & cakupan / nama tersamar.

### D-169 · Grafik analitik = SVG murni PHP
`GrafikSvg` (garis, batang, radar, distribusi) menghasilkan SVG statis yang sama untuk dasbor (inline) dan PDF (data URI, DejaVu), tanpa library grafik baru (D-047). Warna token D-110/D-115; batang di bawah KKM merah + ▼; radar butuh ≥ 3 rumpun (selain itu pesan teks). Rumpun: Pondok = bidang studi, Formal = kelompok mapel Kurikulum Merdeka.

### D-170 · Rapor Umum Kurikulum Merdeka (SMP/SMA/SMK)
`DataRaporFormal` menyusun buku (sampul, identitas sekolah 12 butir dari `units.identitas`, identitas peserta tanpa NIK, hasil belajar) dari angka `DataRapor` yang sama dengan rapor lama. Kelompok mapel per jenjang (Umum, Kejuruan, Keagamaan, Muatan Lokal). Capaian kompetensi: isian wali kelas (`rapor.capaian`) → deskripsi nilai → kalimat otomatis. Kokurikuler (P5) & PKL disimpan JSON di `rapor` lewat `SimpanCatatanRapor` (kunci yang tidak dikirim tidak diubah); PKL, Program & Konsentrasi Keahlian hanya untuk SMK. Versi buku dipilih dari `kelas.tipe_rombel`; bagian pondok pada rombel formal (dan sebaliknya) ditolak 422.

### D-171 · Unduhan dokumen ber-QR di Portal
`GET /portal/dokumen/{jenis}/{id}` (`rapor`, `asts`, `khs`, `profil`; throttle 20/menit, `private, no-store`). Rapor diambil tanpa global scope unit (akun portal bukan staf unit) lalu kepemilikan dicek terhadap `KonteksPortal`: milik santri lain **403**, periode belum terbit **404** (ASTS cukup `asts_diterbitkan_pada` dari `TerbitkanAsts`), KHS/ASTS hanya rombel pondok. Dokumen dibuat lewat Action yang sama dengan admin atas nama sistem — izin cetak staf tidak diberikan ke akun portal — sehingga kode verifikasi dan audit tetap tercatat.

## Perbaikan cetak 12D-1 (2026-12-22, audit visual 6 PDF sampel)

### D-172 · Kerangka cetak: satu QR per dokumen, kop bersama, format angka
Palet cetak D-115 ditambah tiga warna tabel: kepala `#EBF3F0`, zebra `#F8FAF9`, garis `#CBD5D1`. QR verifikasi hanya ada di kaki halaman yang diverifikasi (PAS ID/AR/EN, ASTS, KHS, Hasil Belajar, Analitik, Profil); sampul dan halaman identitas tanpa QR. `<x-pdf.ttd>` membungkus tanda tangan + strip QR dalam satu blok yang tidak terpotong. Alamat situs hanya dicetak bila bukan localhost. Kop berasal dari `KopLembaga` (alamat dilengkapi dari `units.identitas`); tanpa logo dipakai monogram PNG `MonogramPdf`. Angka cetak selalu lewat `AngkaId` (koma, desimal tetap, juga pada rapor berbahasa Inggris); nomor pegawai lewat `NomorPegawai` agar awalan NIY/NIP tidak ganda. Payload verifikasi tetap memakai angka mentah sehingga perubahan format tidak menggugurkan kode. Sampai 20 mapel = satu halaman per bagian; 21–29 mapel dibagi dua oleh `DataRaporPondok::halaman()` sehingga tidak ada halaman yang hanya berisi tanda tangan/QR.

### D-173 · Pas foto santri di PDF
`FotoSantriPdf::dataUri(Santri)` membaca `santri.foto` dari disk privat `local`, menolak path absolut, `..`, dan URL, memutar menurut orientasi EXIF (dibaca langsung dari segmen APP1 karena ekstensi `exif` tidak selalu ada), memotong tengah 3:4 menjadi JPEG 300×400 dengan GD. Kosong, hilang, atau rusak → `null` dan templat menampilkan bingkai `Pas foto 3×4`. Dipakai ulang untuk transkrip & ijazah di 12D-2.

### D-174 · Bidang mapel pondok
`BidangPondok` mengelompokkan mapel menurut bidang studi, dengan cadangan dari nama mapel bila bidang belum diisi, supaya judul grup rapor/KHS dan sumbu radar memakai pembagian yang sama.

### D-175 · Capaian kompetensi dari silabus
Urutan sumber: isian wali kelas → deskripsi nilai → materi silabus (`PetaSilabus`; materi pertama sebagai yang dikuasai, terakhir sebagai yang perlu dikuatkan) → kalimat umum menurut mutu nilai. Ambang mutu memakai nilai yang dibulatkan seperti yang tercetak. Pilihan materi hanya pendekatan karena nilai belum dicatat per materi; wali kelas tetap bisa menimpanya.

### D-176 · Populasi analitik
Yang dianalisis hanya santri yang sudah punya nilai pada semester itu. KPI, histogram, EWS, dan tabel mapel memakai populasi yang sama; sisanya ditulis sebagai catatan "belum punya nilai" (sebelumnya mereka dihitung Hijau). Ketuntasan = nilai mapel ≥ KKM dibagi nilai mapel yang ada. "Seluruh rombel formal" tetap satu unit dan judulnya menyebut nama unit. Daftar EWS di PDF dibatasi 22 santri terberat; daftar lengkap ada di halaman web.

### D-177 · Pelengkap data demo
`Demo12d1Seeder::lengkapi()` idempoten dan hanya mengisi kolom kosong, sehingga aman dijalankan pada basis data demo yang sudah ada (`php artisan db:seed --class=Demo12d1Seeder`). Alamat demo lama diganti hanya bila isinya masih persis data bawaan seeder. Riwayat semester ditambahkan untuk 8A (Sem 1–2) dan 9A (Sem 1–4); rombel tingkat pertama tetap satu titik tren karena memang belum punya semester sebelumnya.

## Tahap 12D-2 (2026-12-22): standar PDF, transkrip, ijazah + clearance, alumni

### D-178 · Standar Desain PDF Resmi
Semua dokumen resmi memakai kerangka `dokumen/_layout-*` dan komponen `<x-pdf.*>`; aturan lengkap di `docs/STANDAR-PDF.md`. Kepala tabel menjadi `#0B5D4B` teks putih (sebelumnya `#EBF3F0`, D-172), bingkai garis ganda menggantikan bingkai sampul, dan strip QR berlencana `TERVERIFIKASI DIGITAL` tanpa URL tercetak (menggantikan aturan alamat situs di D-172).

### D-179 · Indeks semester program Intensif
Rombel Intensif bertingkat 1, 3, dan 6. `IndeksSemester` kini memakai urutan tahun dari `ProgramTmi::tingkat()`, bukan angka tingkat: 1 Int = Sem 1–2, 3 Int = Sem 3–4, 6 Int = Sem 5–6. Sebelumnya 3 Int terbaca Sem 5–6 dan 6 Int hilang dari analitik.

### D-180 · Label periode memisahkan jalur dan unit di mesin QR
`VerifikasiDokumenService::terbitkan()` mencari versi lama menurut subjek, jenis, dan `periode_label`. Transkrip dan ijazah memakai label yang memuat jalur dan unit, supaya dokumen Pondok dan Formal milik satu santri sama-sama SAH dan hanya terbitan ulang dokumen yang sama menjadi DIGANTI.

### D-181 · Transkrip dari rapor final, dibekukan saat terbit
Isi hanya dari rapor final/terbit; semester kosong tampil "–" dan tidak ikut rata-rata. Transkrip Formal memakai bobot rapor/Ujian Sekolah (bawaan 60/40). Mapel tanpa nilai US tertulis `tidak diujikan` dan Nilai Akhirnya sama dengan rata-rata rapor. Nilai US diisi TU; tarikan dari event ujian hanya mengisi yang kosong dan tidak menimpa isian manual. Nomor `0001/TR/…` memakai kolom `urut` + unique index.

### D-182 · Ornamen contoh tidak pernah menjadi ijazah resmi
Ornamen bawaan repo hanya untuk pratinjau bertanda CONTOH. Penerbitan ditolak sampai lembaga mengunggah ornamennya sendiri lewat Pengaturan Ijazah. Unggahan dikecilkan ke A4 ±200 dpi dan disimpan privat.

### D-183 · Clearance dihitung ulang, dispensasi berbatas nominal
Syarat dibaca langsung dari sumbernya (tagihan semua unit, rapor, peminjaman, kamar, saldo) dan dihitung ulang saat penerbitan. Tunggakan, akademik, dan data diri selalu wajib; syarat lain dipilih lembaga. Dispensasi (R2) berlaku per syarat, beralasan minimal 10 karakter, dan gugur bila tunggakan melebihi nominal saat diberikan. Tagihan tidak berubah dan tidak ada jurnal. Kelulusan akademik tidak bisa didispensasi. Pengaju tidak boleh memberi dispensasi atau menyetujui pengajuannya sendiri.

### D-184 · Persetujuan langsung menerbitkan
Tidak ada status antara "disetujui" dan "terbit". Satu transaksi mengunci `Serial No`, membekukan `data`, membuat QR `IJZ.`, dan membuka unduhan. Scan ijazah umum memakai kode `IJZ.` yang sama setelah diverifikasi TU. Metadata publik tetap tanpa nilai, NIK, alamat, HP, dan status tunggakan.

### D-185 · Alumni historis, tracer, dan Portal Alumni
- Alumni boleh tanpa `santri_id`. `alumni.angkatan` tetap berarti tahun lulus karena dipakai indikator Penyerapan Lulusan; nomor angkatan ada di `angkatan_ke`.
- `tracer_respon` tetap satu jawaban per tahun untuk indikator mutu. `tracer_study` menyimpan riwayat yang boleh lebih dari satu.
- `KonversiAlumni` berjalan otomatis dari kenaikan kelas dan penerbitan ijazah, hanya bila tidak ada rombel aktif lagi. Peran `alumni` ditambahkan tanpa mencabut peran lain.
- Urutan tampilan Portal: wali, alumni, santri. Lulusan satu jalur yang masih mondok tetap memakai tampilan santri. Halaman santri aktif dialihkan ke beranda alumni.
- `AktifkanAkunAlumni` tidak menautkan email/HP yang sudah dipakai akun lain; hasilnya dilaporkan untuk diperiksa manusia.
- Berkas alumni diperiksa per kepemilikan (`403`). Scan yang menjadi Arsip Ijazah Umum baru bisa diunduh setelah diverifikasi.
- Relasi `unit()` pada transkrip, ijazah, pengajuan, dan alumni melewati cakupan unit, karena wali dan alumni tidak bertugas di unit mana pun. Pembatasan akses tetap di Action, Policy, dan `KonteksPortal`.

## Lanjutan 12D-2 (2026-12-23): Ujian Niha'i & Ujian Praktik

### D-186 · Ujian Niha'i di Transkrip Pondok
`nilai_ujian_sekolah.jalur` membedakan Ujian Sekolah (`formal`) dan Niha'i (`pondok_tmi`); nilainya diturunkan dari tipe rombel, bukan dari input. Niha'i hanya untuk rombel pondok tingkat 6 (Biasa dan Int). Mode bawaan `kolom`: nilai akhir mapel = bobot rapor + Niha'i (bawaan 60/40, bobot 0 = 100% Niha'i); mapel tanpa Niha'i memakai rerata rapor. Mode `semester_akhir`: Niha'i menggantikan nilai semester terakhir, juga bila rapor semester itu belum final. Mapel yang tidak pernah ada di rapor final tidak muncul, sama seperti Ujian Sekolah. Kunci baru pada isi transkrip hanya ditulis bila datanya ada, supaya QR transkrip lama tidak berubah.

### D-187 · Ujian Praktik kelas akhir
Komponen per unit diubah lewat `id` dan tidak pernah dihapus, cukup dinonaktifkan. Satu komponen `masuk_kumulatif` berbobot setara satu mapel pada rata-rata kumulatif, IPK, dan `مجموعة النتائج` ijazah. Tarikan dari event membaca `GabunganNilai` (majelis final/lembar terkunci) dan tidak menimpa isian manual. Clearance memeriksa Niha'i dan praktik hanya bila `wajib_nihai`/`wajib_praktik` dinyalakan (bawaan mati). Niha'i dinilai tuntas bila semua mapel yang diujikan di rombel akhir bernilai dan mencapai KKM.

## Tahap 12E-1 (2026-12-23): Mesin Potensi & Kecerdasan Majemuk

### D-188 · Mesin instrumen generik `potensi_*`
Sembilan tabel dari §B4 ditambah `potensi_cetak` (status antrean cetak massal, pola `rapor_cetak`). `periode_id` pada spesifikasi diganti `tahun_ajaran_id` + `semester` karena NUQTH tidak punya tabel periode. Empat metode skor ada di satu fungsi murni `HitungPotensi`. Kolom `slot` (unik, boleh kosong) mencegah lembar ganda; reset mengosongkannya dan menyimpan lembar lama. Instrumen dan teks bawaan (`unit_id` kosong) hanya bisa diubah pemegang akses semua unit; unit lain bekerja di salinannya. Kode dimensi KM-001…080 terkunci. Hanya KM yang aktif di awal; VAK, KM_ORTU, dan KM_GURU dinyalakan pondok. Tabel norma, persetujuan, IQ, dan profil masuk 12E-2; persetujuan wali tidak diwajibkan untuk KM (§B2). Tool MCP (§B9) masuk Fase 13.

### D-189 · QR `KM.` dan kode lama `KM-XXXX-XXXX`
Laporan KM memakai mesin `dokumen_verifikasi`. Halaman publik menampilkan nama dan NIS tersamar, kelas, sesi, dan tanggal. Kecerdasan dominan **tidak** ditampilkan walau §A10 menyebutnya, karena itu profil psikologis anak. `METADATA_PUBLIK` bertambah kunci `nis` yang ditolak bila belum disamarkan. Kode lama tidak memuat HMAC, jadi hanya sah bila barisnya ada, berjenis `potensi_km`, dan tanda tangan barisnya cocok.

### D-190 · Peserta sesi unik per santri
Sesi boleh memilih rombel pondok dan formal sekaligus. Santri yang ada di keduanya dihitung sekali dan hanya punya satu lembar; kelas yang dibekukan di lembar adalah rombel pertama yang cocok.

### D-191 · Ambang narasi dan pembagi kelompok
Sumber `Narasi.gs` dan `Grouping.gs` tidak tersedia; acuannya §A6, §A8, dan template JSON. Skor terbukti sama (24/24 sampel), kesamaan kata per kata narasi dengan aplikasi lama tidak bisa dibuktikan. Konstanta yang tidak tertulis di spesifikasi: `SELISIH_POSISI=10` poin, `MAKS_POSISI=3`, `MIN_RATA_KELAS=5` hasil, `SELISIH_GAYA=10` poin, `PERCOBAAN=1500` susunan, `BOBOT_JK=0,5`, `BOBOT_RAGAM=0,3`. Pembagian heterogen deterministik menurut seed (`mulberry32`).

### D-192 · Cakupan data dan pengisi
`potensi.view` hanya membuka menu. Isi hasil butuh `hasil_semua` (di unitnya) atau `hasil_kelas` (hanya kelas perwalian). Guru mengisi KM_GURU lewat penugasan di `/angket-guru`, tanpa izin panel. Kode dimensi dan kunci tidak pernah dikirim ke peramban pengisi. Autosave tidak diaudit (pola D-060); mulai, selesai, cetak, dan unduh diaudit.

### D-193 · Analitik dan cetak
Dasbor memakai hasil terbaru per santri pada tahun ajaran aktif. Triangulasi mengambil pengamat terbaru pada tahun ajaran bernama sama; beberapa guru dirata-ratakan dan sebuah kecerdasan dianggap dominan bila minimal separuhnya sepakat. Cetak sekelas sampai 10 santri langsung, lebih dari itu lewat antrean. Rekap kelas tanpa QR karena bukan dokumen perorangan. Warna dimensi dari JSON disimpan tetapi tidak dipakai, agar tampilan mengikuti palet §15A. Kartu Akses Tes memuat NIS, identitas masuk, dan QR ke `/portal/potensi`, tanpa kata sandi atau token.

## Tahap 12E-2 (2026-12-23): EQ, SQ, IQ & Profil Potensi Terpadu

### D-194 · Satu gerbang persetujuan wali
`App\Support\Potensi\PersetujuanPotensi` adalah satu-satunya pemeriksa izin untuk EQ (termasuk EQ_WALI), SQ, PENALARAN, dan IQ. KM dan VAK tidak memerlukannya (§B2, D-188). Satu santri punya paling banyak satu baris aktif: persetujuan baru menggabungkan dan menutup yang lama, pencabutan sebagian menulis baris baru berisi sisa cakupan. Pencabutan **menyembunyikan** hasil di semua halaman, mengembalikan profil ke `DRAF`, dan mencabut QR; data tidak dihapus dan muncul lagi bila wali menyetujui kembali. Bukti formulir kertas disimpan di disk `local`.

### D-195 · Hapus data per santri = soft delete
Mengikuti aturan "jangan hapus permanen data santri". `HapusDataPotensiSantri` menghapus lunak hasil, lembar, IQ, dan profil, mengosongkan `slot`, serta mencabut QR. **Konsekuensi:** isi masih bisa dipulihkan dari basis data, jadi permintaan pemusnahan menurut UU PDP belum terpenuhi sepenuhnya. Modal konfirmasi menyebutkan ini. Tinjau ulang bila lembaga menetapkan masa simpan.

### D-196 · Angka IQ dibatasi peran, bukan izin saja
`admin_unit` memegang `potensi.*` dan Super Admin lolos `Gate::before`, jadi izin saja tidak cukup. `AksesPotensi::bolehIq()` memeriksa peran `konselor`/`mudir`/`psikolog`, izin `potensi_bk.iq_lihat`, dan unit, serta menolak agent dan token API (pola D-068). Skor, klasifikasi, aspek, rekomendasi, dan PDF psikolog dienkripsi. Angka hanya dibaca lewat Action yang mencatat audit `potensi.iq.view` (kolom `action` pada `audit_logs`), dan tidak pernah masuk ke `ringkasan` profil, properti publik Livewire, payload QR, maupun isi audit. Wali kelas hanya menerima `ringkasan_untuk_wali_kelas`, yang ditolak bila memuat bilangan 2–3 digit ≥ 40 atau kata IQ/skor/nilai yang diikuti angka. Wali santri mengikuti setelan `potensi.iq_tampil_wali` (bawaan mati). Musyrif membaca KM/EQ/SQ santri kamar binaannya, tanpa IQ dan tanpa penalaran.

### D-197 · BAKU adalah versi baru
Validasi menyalin instrumen ke `versi + 1` berstatus `BAKU` dan menonaktifkan versi lama; hasil lama tetap menunjuk versi `UJI_COBA`. Bila n < 100 atau ada alpha < 0,70, validasi tetap boleh dengan alasan wajib yang masuk audit.

### D-198 · Bahasa hasil EQ dan SQ
Band terendah SQ tampil "Sedang Tumbuh" di Portal dan PDF; staf melihat label asli. EQ dan SQ tidak memakai persentil atau perbandingan kelas (§B2). Wali santri membaca EQ/SQ hanya lewat profil yang sudah disetujui BK.

### D-199 · Skor Penalaran dan sumber profil
Kelompok norma = kode unit + tingkat; di bawah 30 hasil statusnya `NORMA_BELUM_ADA`. Label layar dan PDF selalu "Skor Penalaran (bukan IQ)". Profil memakai hasil terbaru yang masih berizin pada tahun ajaran bernama sama. Menyusun ulang profil yang sudah disetujui mengembalikannya ke `DRAF` dan mencabut QR. `DRAF` tidak bisa dicetak resmi dan tidak terlihat oleh wali kelas maupun wali santri. Aturan silang disimpan di `potensi_teks`, sehingga bisa diubah tanpa deploy.

### D-200 · OpenSpout 5 lewat alias Composer
Advisori GHSA-84qc-g7hh-cwgg (berkas XLSX/ODS buatan bisa menghabiskan memori) hanya diperbaiki di OpenSpout 5.16.1; seri 4 tidak ditambal. Filament (sampai 5.12.7) masih meminta `^4.23`, jadi `composer.json` memakai `5.16.1 as 4.33.0`. **Batas:** ekspor XLSX bawaan Filament (`ExportAction`/`Exporter`) ditulis untuk OpenSpout 4 dan belum diuji dengan versi 5. Aplikasi ini tidak memakainya; jangan dipakai selama alias ini ada. Karena versinya terkunci, pembaruan OpenSpout harus dilakukan manual. **Tinjau ulang** begitu Filament mendukung OpenSpout 5: ganti alias menjadi `^5.16.1`.

## Tahap 12E-3 (2026-12-23): Laporan Kepribadian & Rekaman Setoran

### D-201 · Rekaman setoran di tabel `setoran_audio`
Rekaman disimpan di tabel relasi, bukan kolom di `setoran_hafalan`. Mengganti atau menghapus rekaman = soft delete baris lama; berkasnya tetap ada di disk `local`. Satu rekaman aktif per setoran dijaga dengan kunci baris setoran. Izin `tahfidz.rekam` dipegang ustadz, wali kelas, musyrif, dan admin unit, dengan cakupan penguji setoran itu, halaqah binaan, atau kamar binaan di unitnya. Akun santri, wali, alumni, dan agent AI selalu ditolak. Musyrif merekam dari Progres Tahfidz tanpa mendapat `tahfidz.setoran`. `finfo` membaca rekaman peramban sebagai `video/webm` atau `video/mp4`; keduanya diterima hanya bila tidak ada trek video. Perekam berhenti sendiri pada batas terkecil antara durasi maksimum, batas ukuran aplikasi, dan batas unggah PHP. **Konsekuensi:** berkas rekaman yang dihapus masih memakai ruang disk dan belum ada pembersihan berkala. Tinjau ulang saat lembaga menetapkan masa simpan.

### D-202 · Cakupan Laporan Kepribadian
Izin `kepribadian.semua` berlaku untuk seluruh unit. Tanpa izin itu, wali kelas hanya menjangkau rombel perwaliannya dan musyrif hanya santri kamar binaannya. Musyrif hanya mengisi catatan musyrif. Catatan wali kelas wajib ada sebelum terbit. Panjang catatan dibatasi (musyrif dan wali kelas 600, talenta 400, amanah 300 karakter) supaya PDF tetap 2 halaman. Belum ada modul organisasi santri, jadi amanah diketik pembina dan dilengkapi data `ekskul_anggota`.

### D-203 · Isi dibekukan saat terbit
`TerbitkanLaporanKepribadian` menyimpan seluruh isi ke kolom `data`. PDF laporan terbit di Panel, Portal, dan Brankas selalu dirender dari `data`, tidak dari kueri ulang, sehingga cocok dengan sidik QR `KPR.`. Memperbaiki isi berarti menarik laporan (alasan wajib, QR dicabut) lalu menerbitkan lagi. Isi laporan tidak pernah mengambil data konseling, kasus BK, perundungan, UKS, IQ, Skor Penalaran, atau uraian pelanggaran (D-068, D-196); pelanggaran hanya jumlah dan poin, dan jumlah nol ditulis sebagai kalimat positif.

### D-204 · Persetujuan EQ/SQ yang dicabut menarik laporan
Bagian talenta hanya memakai `PotensiProfil` berstatus `DISETUJUI_BK`, dan EQ/SQ hanya bila persetujuan wali masih aktif. Bila persetujuan dicabut atau data potensi santri dihapus, laporan terbit yang memuatnya kembali `draf`, `data` dikosongkan, QR dicabut, dan PDF massal yang memuatnya dihapus. Pembina menerbitkan ulang. Rekomendasi gabungan profil hanya dipakai bila semua sumbernya diizinkan; selain itu hanya rekomendasi KM. **Konsekuensi:** PDF yang sudah diunduh wali tidak bisa ditarik, tetapi QR-nya terbaca tidak berlaku.

## Tahap 12F-1 (2026-12-23): Koperasi Profesional, Operasional

### D-205 · Nilai persediaan persis sama dengan akun 1301
`produk.nilai_stok` adalah sumber kebenaran; `harga_pokok` hanya hasil baginya. Semua perubahan stok lewat `App\Support\Koperasi\Persediaan`. Bila stok habis, seluruh sisa nilai ikut keluar sebagai HPP, sehingga pembulatan tidak pernah hilang. Produk dikunci urut `id`. Outlet, produk, dan penjualan kini diperiksa unitnya di setiap Action. `BeliStok` hanya boleh dibayar dari kas atau bank; belanja tempo wajib lewat penerimaan barang supaya baris utangnya ada. **Konsekuensi:** `nilai_stok` lama diisi dari `stok × harga_pokok`. Bila data lama sudah berbeda dari akun 1301, selisihnya dijurnal manual sekali.

### D-206 · Shift kasir
Satu shift terbuka per outlet, dan selama terbuka hanya kasir itu yang boleh menjual. Kas seharusnya = modal awal + penjualan tunai − pengembalian tunai. Penjualan tunai yang dibatalkan setelah shiftnya tutup dibebankan ke shift yang sedang terbuka; bila tidak ada, pembatalan ditolak. Verifikasi dilakukan orang lain dan memposting satu jurnal: selisih ke 5206, setoran ke kas tujuan. Pemegang `koperasi.shift_verifikasi` boleh menutup shift kasir yang berhalangan, tetapi tidak boleh memverifikasi shift yang ia tutup. Selama shift terbuka, belanja stok dan penerimaan barang tidak boleh memakai kas outlet, karena hitungan laci akan salah. `koperasi.wajib_shift` bawaan mati.

### D-207 · Pesanan dan penerimaan barang
Pesanan tidak dijurnal. Total mulai `keuangan.ambang_transaksi_besar` menunggu persetujuan orang yang bukan pembuat atau pengaju. Satu penerimaan = satu jurnal, dibayar kas/bank atau menjadi utang lewat `UtangUsaha`, sehingga pelunasan tetap `BayarUtang`. Harga mengikuti pesanan; bila faktur berbeda, sisa pesanan ditutup dan dibuat pesanan baru. Pembatalan penerimaan memakai antrean persetujuan yang sama, dan ditolak bila barangnya sudah keluar atau utangnya sudah dibayar. Utang yang berasal dari penerimaan tidak bisa dibatalkan sendiri.

### D-208 · Stock opname per sesi
Stok buku difoto saat tiap barang dihitung. Bila stok berubah sebelum disahkan, pengesahan ditolak dan barang itu ditandai hitung ulang. Pengesah tidak boleh ikut memulai, menghitung, atau mengajukan. Barang yang tidak dihitung tidak berubah. Satu sesi = satu jurnal ke 5209. `OpnameStok` satu produk tetap ada untuk koreksi kecil.

### D-209 · PIN belanja
PIN 6 angka hanya untuk pembayaran saldo dan disimpan sebagai hash. Salah 5 kali berturut-turut mengunci 15 menit. PIN salah dikembalikan sebagai penolakan, bukan exception, karena exception membatalkan transaksi dan hitungan gagalnya ikut hilang. Wali memasang PIN dari Portal (`AturPinBelanja`, R1); bendahara dan admin unit meresetnya (`ResetPinBelanja`, R2). Kasir tidak bisa melihat, mengatur, atau mereset PIN. Kunci `pin`, `pin_belanja`, dan `pin_baru` masuk `Masker`. `koperasi.wajib_pin` bawaan mati.

### D-210 · Batas belanja dari wali
Yang berlaku adalah angka terkecil dari batas pondok dan batas wali, jadi wali hanya bisa menurunkan. Nilai 0 di sisi pondok tetap berarti tanpa batas; wali mengisi minimal Rp1.000 atau mengosongkannya. Batas berlaku untuk pembayaran saldo, tidak untuk tunai. Saldo tetap satu (`saldo_santri_mutasi`), tanpa dompet kedua.

### D-211 · Dokumen koperasi
Laporan Shift (`SHF.`), Purchase Order (`PO.`), dan Berita Acara Stock Opname (`SO.`) dirender dari `data` beku. Subjek verifikasinya unit, dan `periode_label` memuat kode unit serta nomor dokumen (D-180). Halaman publik hanya menampilkan lembaga, outlet, dan nomor; tanpa nominal dan tanpa vendor. Pesanan yang dibatalkan mencabut QR-nya. Struk 80 mm dan label barcode adalah halaman cetak biasa tanpa QR. Code128 dibuat sendiri tanpa pustaka baru.

### D-212 · Batas memori tes 2 GB
`ArchTest` ("tidak ada fungsi debug yang tertinggal") mengurai seluruh kode, dan Pest Arch menyimpan hasilnya di cache statis sampai proses selesai: ±740 MB, terus bertambah bersama kode. Worker yang mendapat berkas itu melewati batas 1 GB beberapa ratus tes kemudian, di tes yang tidak bersalah. `phpunit.xml` kini menetapkan `memory_limit` 2 GB. Hanya satu worker yang memakainya; tiga lainnya di bawah ±250 MB. Batas memori aplikasi tidak berubah.

## Tahap 12F-2 (2026-12-23): SHU, Laporan Koperasi & Saldo Pegawai

### D-213 · SHU dihitung dari buku besar setelah tahun ditutup
SHU per unit per tahun = pendapatan koperasi (4303) − HPP (5208) − selisih persediaan (5209) − selisih kas shift (5206, hanya jurnal shift) − beban operasional koperasi (5210), dibaca dari `jurnal_baris` tanpa jurnal penutupan. SHU hanya bisa disusun setelah Desember ditutup dan tidak ada periode terbuka di tahun itu. Penyusun (bendahara, R2) bukan pengesah (mudir, R3); saat disahkan angkanya dihitung ulang dan ditolak bila berubah. Laundry ikut karena akun pendapatannya sama. **Konsekuensi:** biaya koperasi yang dicatat di akun lain (listrik 5202, gaji 5201) tidak mengurangi SHU; mulai sekarang gunakan 5210. Pendapatan outlet tanpa unit tidak masuk SHU unit mana pun dan ditampilkan sebagai peringatan.

### D-214 · Pembagian SHU = pemindahan antarpos aset neto
Bawaan: cadangan usaha 40%, pengembangan pondok 30%, insentif asatidz dan pegawai 20%, dana sosial santri 10%. Persentase bisa diubah per SHU dan disimpan dalam basis poin dengan jumlah tepat 10.000. Tiap pos dibulatkan ke bawah; sisa rupiah dicatat di `sisa_pembulatan` dan masuk Cadangan Usaha sebagai baris tersendiri. Surplus tahun lalu sudah berada di 3101 setelah tutup buku, jadi pengesahan mendebit 3101 dan mengkredit 3102–3105 pada tanggal pengesahan. Total aset neto tidak berubah. SHU yang sah dibekukan di `data`, ber-QR `SHU.`, dan hanya bisa dibatalkan lewat antrean persetujuan.

### D-215 · Laporan koperasi tanpa QR
Isi laporan masih bisa berubah selama periode terbuka, jadi PDF-nya berkop tanpa QR dan menyebut dirinya laporan berjalan. Layar, PDF, dan Excel memakai satu sumber (`LaporanKoperasi::untuk`). Rentang paling lama satu tahun. Izinnya `keuangan.laporan`, bukan `koperasi.view`, karena kasir memegang izin itu. Gabungan semua unit hanya untuk pengguna dengan akses semua unit. Setiap unduhan diaudit.

### D-216 · Reward dan saldo pegawai
Reward yang disetujui mendebit 5107 dan mengkredit utang saldo pegawai 2108. Bila sumbernya insentif SHU, pos 3104 juga dilepas kembali ke 3101, dan jumlahnya tidak boleh melebihi sisa pos termasuk pengajuan yang masih menunggu. Pemutus bukan pengaju dan bukan penerima. Penerima harus pegawai aktif di unit itu atau pegawai yayasan tanpa unit. Reward dicatat bruto tanpa potongan PPh 21; rekap Excel per pegawai per tahun disediakan untuk perhitungan pajak di luar aplikasi. Pembatalan ditolak bila saldo salah satu penerima sudah kurang dari rewardnya, dan SHU tidak bisa dibatalkan selama insentifnya dipakai. **Batas:** saldo tidak dapat diuangkan; saldo pegawai yang nonaktif tetap tercatat sebagai utang.

### D-217 · Bayar dengan Saldo Pegawai
Kasir mengenali pegawai dari kartu RFID aktif atau NIY. PIN 6 digit selalu wajib, tidak bergantung pada `koperasi.wajib_pin`, karena NIY bukan rahasia dan kasir tidak melihat foto pegawai. Aturan hash, 5 kali salah, dan kunci 15 menit dipakai bersama dengan PIN santri (`PinBelanja`). Tidak ada batas belanja harian. Pembayaran ini mendebit 2108, tidak masuk kas shift, dan tampil sebagai baris tersendiri di Laporan Shift. Pembatalan penjualan mengembalikan saldo dan stok.

### D-218 · Halaman Saldo Saya
Setiap akun yang terhubung ke data pegawai aktif melihat saldo, riwayat reward, dan riwayat belanjanya sendiri tanpa izin khusus; identitas selalu diambil dari akun yang masuk. PIN hanya dipasang pemilik akun. Bendahara membuka kunci atau menghapus PIN, tidak pernah menetapkannya.

### D-219 · Divisi dan jabatan sebagai master
`struktur_organisasi` menjadi master jabatan: divisi, atasan, cakupan (umum, ikhwan, akhwat), formasi, dan tupoksi. Orangnya pindah ke `penugasan_pengurus`. Tingkat pondok tetap `unit_id` kosong, sehingga staf unit otomatis tidak bisa mengubahnya. Unit sebuah jabatan tidak bisa diganti setelah dibuat. Atasan harus dari unit yang sama atau tingkat pondok dan tidak boleh melingkar. Kolom pejabat lama dibiarkan tetapi tidak dibaca lagi; isinya dipindahkan migrasi ke masa khidmat "Data awal", hanya untuk pejabat yang punya data pegawai aktif.

### D-220 · Masa khidmat dan penugasan
Hanya satu masa khidmat aktif untuk pondok dan satu untuk tiap unit; mengaktifkan yang baru menutup yang lama. Satu orang boleh memegang beberapa jabatan lintas divisi, tetapi tepat satu yang utama. Jabatan pertama menjadi utama; bila dicabut, rangkap tertua menggantikannya. Batas orang per jabatan mengikuti formasi. Ganti, cabut, dan pengaktifan masa khidmat berisiko R2 dan pergantian wajib beralasan. Keunikan dijaga kolom `kunci_aktif` dan `kunci_utama` di basis data, bukan hanya di kode.

### D-221 · Susunan pengurus, bagan, dan ekspor
`SusunanPengurus` menjadi satu-satunya sumber daftar pengurus: satu baris per formasi, termasuk posisi kosong ("Belum ditetapkan, Menunggu SK susulan") dan keterangan rangkap. Bagan dan Excel memakainya sekarang; Lampiran SK dan SPA memakainya di 12G-2. Bagan dibuat dengan daftar bertingkat dan CSS tanpa pustaka baru, sehingga markup desktop dan HP sama.

### D-222 · Sasaran dan konfirmasi SOP
SOP bisa ditujukan ke divisi atau jabatan; tanpa sasaran berarti semua pegawai dalam cakupan unitnya. Konfirmasi tercatat per versi, sehingga versi baru wajib dikonfirmasi ulang. Pegawai hanya bisa mengonfirmasi untuk dirinya sendiri dan hanya versi yang berlaku. Menerbitkan versi naik dari R1 ke R2, dan pencabutan dipisah ke `CabutSop` (R2) dengan alasan. Berkas PDF disimpan di disk privat dan hanya dikirim ke sasaran atau pengelola. **Batas:** konfirmasi membuktikan tombolnya ditekan oleh akun itu, bukan bahwa isinya dipahami.

### D-223 · Izin organisasi dan peran kesekretariatan
Modul izin baru `organisasi`: `view`, `kelola`, `tugaskan`, `pantau`. Semua peran staf mendapat `view`; psikolog eksternal, santri, wali, dan alumni tidak. Peran baru `kesekretariatan` mengelola organisasi, SOP, dan surat untuk semua unit. `admin_unit` terbatas pada unitnya. Mudir memegang seluruh izin organisasi. Tool MCP untuk modul ini ditunda ke Fase 13.

## Tahap 12G-2 (2026-12-24): Surat Resmi per Unit

### D-224 · Profil kop, kode, dan nomor per penerbit
Penerbit surat adalah Pondok (`unit_id` kosong) atau satu unit. Tiap penerbit punya satu baris `surat_profil`: identitas kop, logo, kode lembaga, pola nomor, kode jenis, dan penandatangan bawaan. Kode lembaga tidak boleh sama dengan penerbit lain, termasuk kode lama yang pernah dipakai di surat sah. Nomor urut dihitung per penerbit, jenis surat, dan tahun di `surat_counter` dengan baris terkunci, dan baru diberikan saat surat disahkan, sehingga draf yang batal tidak membuat nomor berlubang. Lembaga yang sudah punya surat bernomor di luar aplikasi mengisi "Nomor terakhir". Logo hanya PNG atau JPG; SVG ditolak karena bisa memuat skrip.

### D-225 · Koreksi tanggal Hijriah hanya untuk surat
Perhitungan Hijriah aplikasi lebih awal satu hari dari dokumen pondok yang dijadikan acuan. Pengaturan `surat.koreksi_hijriah` (bawaan +1) dan koreksi per surat (−2 sampai +2 hari) berlaku untuk semua tanggal di satu surat, sehingga tanggal penetapan dan tenggat tidak pernah bertentangan. Rapor dan ijazah tidak berubah.

### D-226 · Alur pengesahan surat resmi
Draf, Diajukan, lalu Disahkan (R2). Pembuat dan pengaju tidak boleh mengesahkan. Surat Pondok disahkan Pimpinan; surat unit disahkan kepala unit (`units.kepala_user_id`) atau Pimpinan. Hak kepala unit melekat pada jabatannya, tidak butuh izin tambahan, dan tidak berlaku lewat token agent. Sidik isi dan kop disimpan saat diajukan; bila berubah sebelum disahkan, pengesahan ditolak. Surat sah dirender dari `data` beku, dan berkas logonya bernama SHA-256 sehingga tidak pernah tertimpa. Modul izinnya `surat_resmi`, terpisah dari `surat.*`, karena beberapa peran memegang wildcard `surat.*`. Surat keluar lama menjadi jenis `umum` dengan alur, nomor, dan API yang tetap.

### D-227 · SK pengurus, SK susulan, dan pencabutan
Satu masa khidmat hanya punya satu SK penuh yang sah. Posisi yang terisi belakangan dimuat di SK susulan, dan kesalahan diperbaiki lewat penggantian. Surat lama baru berstatus Diganti saat penggantinya disahkan. Mencabut SK ikut mencabut SPA-nya dan mengosongkan nomor SK di penugasan; SK yang masih punya susulan sah tidak bisa dicabut. Status QR surat hanya diubah lewat alur surat, tidak lewat menu verifikasi dokumen.

### D-228 · SPA massal
SPA hanya dibuat dari SK sah, satu per orang, dengan rangkap jabatan digabung. Penandatangan SK dilewati. `kunci_spa` menjaga satu SPA aktif per orang per SK. Bila SK diganti, SPA barunya otomatis menggantikan yang lama. Pengesahan massal menjalankan `SahkanSurat` satu per satu sesuai susunan pengurus supaya nomornya urut. Cetak lebih dari 10 surat lewat antrean, dan hasilnya tidak bisa diunduh lagi bila salah satu suratnya dicabut.

### D-229 · Disposisi berjenjang dan surat rahasia
Penerima disposisi boleh meneruskannya ke pegawai lain atau ke divisi (diterima pejabat teratas yang aktif). Disposisi tidak bisa selesai selama terusannya masih terbuka. Penerima tidak memerlukan izin surat; ia hanya melihat miliknya di Surat & Disposisi Saya. Surat rahasia hanya terlihat oleh pencatat, pemegang hak disposisi, dan penerimanya, dan isinya tidak ikut ke notifikasi, ekspor, dasbor, atau audit. Untuk yang terakhir, `Action::auditInput()` memungkinkan sebuah Action menyembunyikan input yang kerahasiaannya bergantung pada datanya.

### D-230 · Menu panel berkelompok menggantikan flyout Filament
Flyout bawaan (dropdown Filament) terpotong di bawah layar dan menampilkan sampai 60 menu tanpa kelompok. Gantinya satu panel `position: fixed` berisi sub-kelompok accordion, dipasang lewat API resmi `sidebarLivewireComponent()` (`App\Filament\Livewire\SidebarMenu`), jadi tidak ada view vendor yang ditimpa dan tidak ada dependensi baru. `SubNavigasi` adalah satu-satunya peta kelompok dan urutan menu; `navigationGroup`, rute, dan izin di tiap Resource/Page tidak berubah. Menu yang lupa dipetakan tetap tampil di kelompok "Lainnya", dan `MenuPanelTest` gagal.

`MenuPanel` membaca item langsung dari tiap kelas yang `canAccess()`, bukan dari `filament()->getNavigation()`. Filament membuang menu anak bila menu induknya tidak boleh dibuka, sehingga *Pelanggaran* hilang untuk ustadz dan musyrif, dan *Ekstrakurikuler* hilang untuk wakil kurikulum, padahal mereka berhak. Keduanya kini tampil tanpa perubahan izin. `navigationParentItem` tidak lagi memengaruhi tampilan menu.

Klik tab pil topbar kini membuka panel, tidak lagi langsung ke menu pertama. Label panjang tab dihapus karena enam tab tidak muat bahkan di 1920 px. Panel bergantung pada `translate: none` di `.fi-sidebar`; `transform` tidak boleh ikut ditulis di aturan itu karena minifier melebur keduanya menjadi `translate(0)`, yang membuat panel terjangkar ke rel.

### D-231 · Kartu Santri portrait untuk lanyard
Kartu menjadi CR80 portrait. NISN serta tempat dan tanggal lahir dihapus karena kartu tergantung di leher dan mudah hilang. QR tetap `NUQTH:S:<uuid>`. Barcode berisi NIS karena UUID terlalu panjang untuk lebar 46 mm. Rute dan izin tidak berubah; `?lembar=a4` memilih lembar 3 × 3 bolak-balik.

NIS hanya unik per unit. Kasir (`App\Support\Keuangan\KartuSantri::cari()`) mengambil santri pertama bila dua unit punya NIS yang sama. Ini perilaku lama, tetapi barcode membuatnya lebih mungkin terjadi. Diperbaiki di D-233.

### D-232 · Dokumen ujian memakai kerangka resmi
Semua dokumen Pusat Cetak, kartu peserta, dan kartu CBT lama pindah ke kerangka 12D-2 dengan kop unit dari `ProfilSurat`. Tiga dokumen baru: Daftar Hadir Pengawas, Denah Ruang, dan Label Nomor Meja; ketiganya hanya butuh `ujian_event.view` dan diaudit seperti dokumen lain. Denah seluruh ruang memakai lanskap bila ada ruang lebih dari lima kolom, karena satu berkas DomPDF hanya punya satu orientasi.

### D-233 · Kasir menolak NIS ganda
NIS yang dimiliki lebih dari satu santri aktif tidak lagi dikenali di kasir. Kasir diminta memindai QR, yang selalu menunjuk satu santri. Kode itu juga tidak dicoba sebagai NIY pegawai. NIS yang hanya dimiliki satu santri aktif, kartu RFID, dan QR tetap seperti semula.

### D-234 · 24 templat PDF lama pindah ke kerangka resmi
PDF berkerangka dibuat lewat satu pintu, `DokumenAkademik::pdf()`; pembuat PDF di dokumen santri, layanan, pembinaan, keuangan, dan laporan kehadiran memakainya. Kop dokumen milik unit mengikuti unit, selain itu Pondok. Nama lembaga di rapor dan SKL tetap dari data beku. Tidak ada QR verifikasi baru: strip verifikasi hanya di SKL dan surat keluar, yang sudah punya kode publik.

Kwitansi, kwitansi donasi, dan slip gaji berukuran setengah A4 supaya dua lembar pas dari satu A4. KKM di legger dan leger CBT dipindah ke kepala kolom supaya ikut berulang. Label ruang, kartu pemilih, dan kartu angket memakai `_lembar`, sehingga jumlah per halaman pasti. Partial `_gaya`, `_kop`, dan `_kop-akademik` dihapus karena tidak ada pemakainya. Cetak surat keluar lama yang gagal karena `$fontArab` tidak dikirim ikut beres.

### D-235 · Katalog MCP final: 89 tool dan 18 skop baru
Sisa SPEC §13.6 dan modul 12B–12G masuk katalog. `tools/list` dikirim dalam satu halaman (batas 120) karena sebagian klien tidak mengikuti `nextCursor`; isinya tetap disaring menurut skop token. Izin efektif token adalah izin penanggung jawab yang juga dibuka skopnya, jadi tiap skop baru ikut memuat izin pembatas cakupan (misalnya `santri.view_kelas` atau `nilai.view`). Tanpa itu kelas `Akses*` salah membaca hak penanggung jawab.

### D-236 · Tool yang memakai antrean R2 sebagai pengganti status draf
- `santri_draf_tambah`: santri tidak punya status draf dan `BuatSantri` langsung mengaktifkan.
- `soal_buat_draf`: bank soal tidak punya penanda "perlu ditinjau".
- `bukti_transfer_usul_cocok`: bukti transfer tidak punya penanda usulan. Verifikasi hanya diajukan bila tepat satu bukti cocok (nominal sama, tanggal ±3 hari); selain itu tool hanya menampilkan calon.
- `bk_catat_pelanggaran`: R1, naik ke R2 bila poinnya memicu tindakan disiplin, karena surat panggilan bernomor terbit otomatis.

`santri_impor_periksa` tidak dibuat karena MCP tidak menerima unggahan berkas.

### D-237 · Batas laju `/mcp` per token
Batas 240 permintaan per menit semula dihitung per IP, sehingga lima agent di satu server saling memblokir. Sekarang per token (`RateLimiter::for('mcp')`). Batas 120 panggilan tool per menit per token di `AgentTool` tidak berubah.

### D-238 · Data yang sengaja dihilangkan dari hasil tool
`potensi_profil_santri` membuang bagian IQ dan penalaran, dan menyembunyikan EQ/SQ bila izin wali tidak aktif. `potensi_draf_narasi` tidak menyebut adanya data IQ atau penalaran dan menolak profil yang sudah disetujui BK. `potensi_kualitas_instrumen` tidak memasangkan kode butir dengan dimensinya. `kepribadian_status` hanya berisi jumlah per rombel karena `AksesKepribadian` menolak agent. Surat bersifat rahasia tidak muncul di `surat_masuk_belum_diproses`. Rincian rupiah syarat ijazah hanya keluar bila token juga punya `keuangan:read`.

Audit katalog lama menemukan tiga tool SPMB yang tidak menyaring unit karena `SpmbPendaftar` tidak punya global scope. Semua tool SPMB kini lewat `PendaftarTerjangkau`.

### D-239 · Header keamanan dan CSP dua tingkat
`HeaderKeamanan` dipasang global dan tidak menimpa header yang sudah diisi pengendali. Halaman publik, portal, dan kiosk memakai CSP ber-nonce. Zona Livewire (panel, CBT, Tugas Ujian, angket, pengisian potensi) memakai `unsafe-inline` dan `unsafe-eval`, karena Filament menulis skrip inline dan Alpine mengevaluasi ekspresi. Halaman baru di zona ketat tidak boleh memakai atribut `onclick` dan sejenisnya. Avatar inisial dibuat sendiri, sehingga nama pengguna tidak lagi terkirim ke `ui-avatars.com`.

### D-240 · Proxy tepercaya lewat `TRUSTED_PROXIES`
Dibaca lewat config, bukan `env()` di `bootstrap/app.php`, karena `env()` kosong setelah `config:cache`. Header Host dari proxy sengaja tidak dipercaya. Kosong berarti tidak ada proxy yang dipercaya.

### D-241 · Detak dan `pondok:periksa`
Penjadwal mencatat detak tiap menit dan antrean tiap lima menit di cache. `pondok:periksa` hanya membaca, dan keluar dengan kode 1 bila ada syarat wajib yang gagal. Hal yang bergantung pada pilihan pondok (backup, email, 2FA) hanya peringatan.

### D-242 · Pemeriksaan hak tidak memakai scope unit
Beberapa Action mencari data dengan scope unit aktif, mendapat hasil kosong, lalu menganggap kosong sebagai boleh. `authorize()` wajib mencari dengan `withoutGlobalScopes()` dan memeriksa unitnya. Pemilihan e-voting tanpa unit hanya dikelola pengguna lintas unit. `IsolasiUnduhanTest` gagal bila ada rute unduhan baru yang belum punya kasus lintas unit.

### D-243 · Backup terenkripsi tanpa paket baru
`mysqldump` dan zip dienkripsi dengan `sodium` memakai kunci turunan `APP_KEY`, sehingga pondok hanya menyimpan satu kunci. Akibatnya `APP_KEY` wajib disimpan terpisah. Pemulihan selalu ke target kosong dan tidak punya opsi paksa. Salinan luar berupa folder terpasang (NAS atau rclone), bukan driver S3. Folder luar yang hilang membuat perintah gagal, bukan dibuat ulang, supaya salinan tidak diam-diam jatuh di disk yang sama.

### D-244 · `pondok:install`
Tabel dan data bawaan dipasang dulu, lalu identitas, unit pertama, dan Super Admin disimpan dalam satu transaksi lewat Action yang sudah ada. Yang sudah ada tidak ditimpa. Sandi hanya lewat `NUQTH_ADMIN_PASSWORD` atau dibuat acak dan tampil sekali, karena argumen perintah terlihat di daftar proses.

### D-245 · Data skala hanya di `nuqth_bench`
`PenjagaSkala` menolak production dan basis data selain `nuqth_bench`, sebelum kueri tulis pertama. `SkalaSeeder` menyisipkan massal di atas data demo; kebenarannya dibuktikan oleh pemeriksaan integritas dan subledger Papan Kendali, bukan oleh Action satu per satu. `skala:ukur` meminta halaman lewat kernel HTTP dalam proses, jadi angkanya untuk membandingkan, bukan janji untuk server.

### D-246 · Optimasi yang dibuktikan
Urutannya: hilangkan N+1, perbaiki predikat, indeks, lalu cache. Indeks baru hanya dipasang bila waktunya turun dengan dan tanpa indeks itu; calon yang ditolak dicatat di `docs/PERFORMA.md`. `Settings` dan `FeatureFlags` memakai `Cache::memo()`, sehingga nilainya tetap selama satu permintaan. Laporan keuangan sengaja tidak di-cache supaya saldo selalu terbaru. Cache analitik memakai kunci bersidik data (jumlah, waktu ubah terakhir, total) karena nilai diubah dari banyak jalur; konsekuensinya, pembukaan pertama setelah ada perubahan tetap sekitar 5 detik pada 3.000 santri.

### D-247 · Penjaga jumlah kueri, bukan waktu
CI membandingkan jumlah kueri pada 3 dan 12 santri serta plafonnya. Waktu tidak diuji karena bergantung pada mesin. Cache dalam tes ini memakai basis data seperti di server, supaya pembacaan cache per baris ikut terhitung.

### D-248 · Satu panduan untuk sekelompok halaman
107 halaman yang belum punya panduan dilayani 34 view bersama ditambah beberapa view lama. Yang membedakan halaman adalah `ringkas`, satu kalimat di `Panduan::PETA`. Kalimat itu tampil di atas panduan dan dipakai Pemandu AI. `PanduanLengkapTest` gagal bila halaman menu baru belum punya panduan, bila ada view yatim, atau bila tur menunjuk elemen yang tidak ada.

### D-249 · Butir rilis yang sengaja dibiarkan terbuka
Cakupan 70%, tes browser tujuh alur, alur umum salinan data UU PDP, penanda izin foto galeri, dan skenario agent lewat Claude Code tidak dikerjakan di Fase 13. Masing-masing dicatat di `docs/RELEASE.md` dengan alasan, dampak, dan cara menutupnya. Butir yang membutuhkan VPS tidak pernah dicentang dari laptop.

## Beranda publik senada website induk (2026-12-25)

### D-250 · Beranda `/` sebagai pintu masuk operasional
> Bagian "halaman publik lain, login, dan panel tetap memakai palet D-110" digantikan D-252.

**Palet.** Beranda memakai palet `nuqth-web` lewat token `--nq-pb-*` dan hanya di `body.nq-pb--beranda`. Halaman publik lain, login, dan panel tetap memakai palet D-110. `#D4AF37` pernah dilarang sebagai sisa Toska–Emas; kini boleh di satu baris `tokens.css` saja, dijaga `SesiBTest` dan `PortalPublikDesainTest`. Emas itu hanya 3,7:1 di atas teal, jadi teks emas memakai `#F0D27A` dan teks di tombol emas memakai `#062B28`.

**Isi.** Karusel, awan, bilah SPMB, angka pondok, dan konten contoh dihapus dari beranda. Galeri, berita, agenda, unit, logo, dan kontak hanya tampil bila datanya ada. Galeri beranda berisi paling banyak 8 foto Unggulan; foto Hero punya kartu sendiri (D-251).

**SPMB.** `BerandaPublik::spmb()` menilai modul per unit, sehingga unit yang modulnya mati tidak ikut tampil walau gelombangnya terbuka. Hasil `null` berarti modul mati di semua unit dan pintunya disembunyikan.

**Gerak.** Animasi masuk dan kilau memakai CSS, berjalan sekali, dan tidak ada saat gerak dikurangi. Isi tetap terlihat tanpa JS. Cincin fokus memakai `outline` karena bayangan tombol menimpa `--nq-fokus`.

**Yang ditolak.** WebGL dan aset berat dari website induk, serta penyelarasan halaman login (ditunda).

### D-251 · Foto hero berbingkai dan Layanan ringkas di beranda
**Sumber foto.** Urutannya: slot Hero di Galeri Pondok (3 teratas), lalu `pondok.foto_hero` bila berkasnya ada di disk `public`, lalu emblem Rub el Hizb. Foto contoh tidak pernah tampil. `pondok.foto_hero` dibaca di luar cache `publik:versi`, karena menyimpan pengaturan tidak menaikkan versi cache itu.

**Kartu.** Rasio tetap 4:3 di layar lebar dan 16:10 di bawah 1000 px, varian `detail`, caption dari `judul`. Foto pertama ber-`fetchpriority="high"`; foto berikutnya baru diunduh saat gilirannya. Cahaya dan bayangan memakai gradien, tanpa `filter: blur`.

**Lebih dari satu foto.** `hero-foto.js` memutar foto tiap 7 detik, dengan titik pilihan dan tombol jeda (WCAG 2.2.2). Putaran berhenti saat gerak dikurangi, tab tersembunyi, atau kartu disorot dan difokus. Tanpa JS, foto pertama tampil tanpa kontrol.

**Layanan.** Pita gading berisi paling banyak lima kartu. Kartu SPMB dan Koperasi mengikuti modulnya. Kartu Koperasi menuju `/portal/tagihan`, tempat saldo dan riwayat belanja tampil. Panduan pemasangan memakai `<details>`; di layar lebar isinya melayang supaya kartu lain tidak ikut meninggi.

**Akibatnya.** Foto hero tidak lagi menautkan ke halaman programnya dari beranda, dan foto Hero keempat dan seterusnya hanya tampil di `/galeri`.

## Tema aplikasi senada nuqth.id (2026-12-26)

### D-252 · Satu palet untuk seluruh aplikasi
**Keputusan.** Panel, portal, login, kiosk, CBT, dan halaman publik memakai palet website induk: Ivory, Emerald Teal, Midnight Teal, dan Antique Gold. Ini menggantikan palet D-110 dan pembatasan palet di D-250. Menu, label, rute, dan logika tidak berubah.

**Sumber warna.** Warna induk ditulis sekali di `--nq-pb-*`. Token `--nuqth-*` dan `--nq-*` menjadi alias, sehingga CSS modul ikut berganti tanpa diubah satu per satu. `@theme` di `app.css` juga merujuk token. `SesiBTest` tidak dilonggarkan: `#D4AF37` tetap hanya boleh di satu baris `tokens.css`.

**Emas.** `--nq-sc-primary` berubah dari mint menjadi `#F0D27A` dan hanya untuk teks, ikon, dan fokus. Latar tombol memakai `--nuqth-gold` bertinta `--on-gold`. `#D4AF37` di atas teal hanya 3,7:1, jadi hanya untuk garis dan ornamen.

**Hijau yang tersisa.** `#22C55E` hanya untuk grafik dan juz berstatus hijau. Oval wajah kiosk saat siap memakai `--nq-sc-ok` supaya artinya tetap hijau. Warna mint lama dilarang `SistemDesainTest`.

**Ornamen.** Bintang-8 (SVG yang sudah ada) dan garis emas hanya di kartu KPI unggulan, header HP dan portal, banner Rapor Mutu, dan login. Nuqthoh menandai pil peran dan menu aktif. Antrean, tabel, dan formulir tetap polos.

**Header HP.** Topbar teal berlaku di semua halaman panel di bawah 768 px, bukan hanya beranda, supaya pergantian halaman tidak berkedip dari gelap ke terang. Kolom ketiga sapaan dicadangkan untuk dua tombol 44 px, dan pil peran selalu di baris sendiri.

**Yang tetap.** Palet cetak PDF (D-115), warna semantik, cincin skor, dan warna `gold` Filament `#C9A227` (larangan `#D4AF37` di PHP dari `SesiBTest`).

**Yang ditolak.** WebGL, aset 3D, `filter: blur` baru, dan pustaka baru.

## Ikon tab per pondok (2026-12-26)

### D-253 · Ikon tab mengikuti logo pondok
**Keputusan.** Ikon tab semua halaman dibaca dari `pondok.logo` lewat `App\Support\Publik\IkonTab` dan dicetak `<x-nq.ikon-tab />`. Ikon NUQTH dipakai bila logo kosong, berkasnya hilang, atau path-nya tidak wajar (`..`, awalan `/`, atau skema URL).

**Cache.** Path dibaca dari cache `Settings`; keberadaan dan waktu ubah berkas diperiksa setiap halaman. Tidak ada cache kedua, jadi logo baru langsung berlaku. URL relatif ke root dan memuat `?v=<waktu ubah>`.

**Panel.** Dipasang lewat render hook `STYLES_BEFORE`, bukan `->favicon()`, karena Filament mencetaknya tanpa `type` dan `apple-touch-icon`. Closure-nya tidak ikut dibekukan `filament:optimize` atau `config:cache`.

**Batasnya.** `apple-touch-icon` memakai logo hanya bila PNG atau JPG. Manifest PWA tetap ikon NUQTH karena butuh ukuran tepat dan versi maskable. Halaman galat bawaan dan tab PDF belum memakai logo karena browser meminta `/favicon.ico` langsung.
