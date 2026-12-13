# PROGRESS

| Fase | Status | Tanggal | Catatan |
| --- | --- | --- | --- |
| 0 Fondasi | SELESAI | 2026-12-13 | 72 test hijau, Pint & Larastan (level 6) lolos, `migrate:fresh --seed` bersih. CI belum diverifikasi di GitHub (repo belum ada). |
| 1 Organisasi & akun | SELESAI | 2026-12-13 | 178 test hijau (termasuk matriks izin 19 peran), Pint & Larastan lolos, `migrate:fresh --seed` bersih, dicek manual di browser. Branch `fase-1-organisasi-akun`, belum di-push. |
| 2 Master data & impor | BELUM | | Fase berikutnya — ubah ke SEDANG DIKERJAKAN saat dimulai. |
| 3 Kehadiran | BELUM | | |
| 4 Akademik & rapor | BELUM | | |
| 5 Pembinaan | BELUM | | |
| 6 Keuangan inti | BELUM | | |
| 7 Keuangan lanjutan | BELUM | | |
| 8 Komunikasi & layanan | BELUM | | |
| 9 Dasbor & mutu | BELUM | | |
| 10 Portal, publik & PWA | BELUM | | |
| 11 REST API & webhook | BELUM | | |
| 12 MCP & AI Agent | BELUM | | |
| 13 Pengerasan & rilis | BELUM | | |

## Log sesi

### 2026-12-13 — Fase 1 Organisasi & akun
**Selesai**
- Paket: `spatie/laravel-permission` ^8.6, `bacon/bacon-qr-code` ^3.1 (QR 2FA). `composer audit` bersih. `lang/id/validation.php` lengkap (utang D-012 lunas).
- Skema: `yayasan`, `units` (+ pivot `unit_user`), `tahun_ajaran` (satu aktif per unit dijamin kolom generated + unique), `kalender_events`, tabel spatie, kolom akun di `users` (HP, 2FA, `wajib_ganti_sandi`, `last_login_at`, soft delete, created_by/updated_by), FK `feature_flags.unit_id → units`.
- RBAC: 19 peran bawaan SPEC §5.1 + registri izin `config/nuqth_izin.php` (modul → aksi, peran → pola izin); label peran dari istilah/pengaturan; `PeranSeeder` tidak menimpa kustomisasi pondok. `Actor::fromUser` membaca izin spatie; panel hanya untuk peran staf; cakupan unit lewat pivot + global scope `TerikatUnit`.
- Actions (Policy → validasi → transaksi → audit, risiko dideklarasikan): Organisasi (UbahYayasan, BuatUnit, UbahUnit, HapusUnit), Akademik (Buat/Ubah/Aktifkan/Tutup Tahun Ajaran, GantiSemesterAktif, Buat/Ubah/Hapus Agenda Kalender), Akun (BuatAkun, UbahAkun, UbahPeranAkun, UbahStatusAkun, ResetSandiAkun, Reset2faAkun, MasukSebagai, AkhiriMasukSebagai, BuatPeran, UbahIzinPeran, UbahProfilSendiri). `UbahPengaturan` diperluas (rekening, sponsor kartu, teks panjang).
- Query baca: `KalenderAkademik` (`isLibur`, `jumlahHariEfektif`, `agendaPada`) untuk absensi Fase 3; `IdentitasPondok::belumLengkap()`.
- UI Filament: Unit Pendidikan, Tahun Ajaran & Semester, Kalender Akademik, Pengguna & Akun (reset sandi, reset 2FA, nonaktifkan, masuk sebagai), Peran & Izin (checklist per modul), Pengaturan Pondok bertab (Identitas, Alamat & Kontak, Beranda, Surat & Kartu, Rekening, Yayasan, Istilah), Profil (ganti sandi + 2FA), banner "Identitas pondok belum lengkap" dan banner "Anda sedang masuk sebagai …", logo pondok jadi logo panel.
- Keamanan: 2FA TOTP + kode pemulihan (MFA bawaan Filament), wajib untuk Super Admin, Mudir, Bendahara; paksa ganti sandi setelah dibuat/direset admin; sesi diakhiri saat akun dinonaktifkan/sandi direset; Super Admin aktif maks. 2 dan yang terakhir dilindungi; tidak bisa mengubah peran/status diri sendiri.
- Seeder: `ProductionSeeder` + peran & izin + baris yayasan; `DemoSeeder` = identitas demo, 3 unit (TMI, SMP, SMK), TA 2026/2027 aktif, 8 agenda, 1 akun per peran (`<peran>@nuqth.test`, sandi `DEMO_ADMIN_PASSWORD`), semua lewat ActionRunner.

**Test yang ditambah (106, total 178)**: matriks akses halaman 19 peran × 14 halaman; Unit & Yayasan; Tahun Ajaran (satu aktif per unit di Action & DB, ditutup tak bisa diubah, cakupan admin unit); Kalender & hari efektif; Akun (cakupan unit, gabung unit, SoD, kuota & Super Admin terakhir, reset sandi tidak tercatat, sesi diakhiri, reset 2FA); Peran (izin kustom, Super Admin tetap, uraian pola); 2FA (wajib per peran, login TOTP benar/salah, batas 5 percobaan); santri/wali/alumni ditolak panel; paksa ganti sandi; masuk sebagai + kembali; Pengaturan Pondok bertab + unggah logo; banner tampil/hilang/tidak untuk peran tanpa izin; form Filament unit/akun/peran; risiko agent (R3 ditolak, R2 tidak langsung jalan, R1 jalan) & dry_run; Telepon; seeder idempoten.

**Verifikasi manual (browser)**: login Super Admin → dialihkan ke setup 2FA → aktifkan dengan kode TOTP → dasbor + banner identitas; buat unit MA dan akun ustadz (HP tersimpan `62…`) lewat panel; masuk sebagai ustadz (menu hanya Dasbor & Kalender, banner masuk-sebagai) → kembali; logout → login dengan tantangan TOTP; logo diisi → banner hilang dan logo tampil di panel. Uji ini menemukan & memperbaiki: nama pondok bawaan tidak terdeteksi sebagai "belum diisi" (kunci config bertitik), dua test URL `/edit` yang salah (seharusnya `/ubah`), akun demo kehilangan peran setelah rollback migrasi, dan checklist peran sempit di layar kecil.

**Tertunda / catatan**
- Impor akun dari Excel → Fase 2 (Pusat Impor). OTP WhatsApp → Fase 8.
- Persetujuan pengaju ≠ penyetuju untuk perubahan peran/izin → Fase 6 (tabel `persetujuan`); sementara aturan D-019.
- Cakupan izin `kelas:/halaqah:/kamar:` → fase yang membuat entitasnya.
- Aktivasi 2FA oleh pengguna sendiri dilakukan halaman bawaan Filament dan belum tercatat di audit (reset oleh admin tercatat).
- Teks bawaan Filament `id` salah ketik ("authenticatorp") di form 2FA — dari paket vendor, belum di-override.
- Lokal perlu `php artisan storage:link` agar logo yang diunggah tampil.
- CI di GitHub belum diverifikasi (repo belum ada).

### 2026-12-13 — Fase 0 Fondasi
**Selesai**
- Lingkungan: PHP 8.4.28 resmi (+intl), Composer, MySQL 8.4 lokal (`nuqth_dev`, `nuqth_test`).
- Laravel 13.46, Filament 5.12.6 (panel `/admin`), Livewire 4, Tailwind 4 (Vite), Pest 5.4, Pint, Larastan 3.16 level 6.
- Dokumen: `CLAUDE.md` (Lampiran A), `PROGRESS.md`, `docs/DECISIONS.md` (D-001…D-014), stub `docs/AGENT.md`, `docs/RESTORE.md`.
- Struktur folder SPEC §16 (`app/Actions/*`, `app/Agent`, `app/Mcp/*`, `app/Checkers`, dst.), `routes/ai.php` (belum dimuat).
- Lapisan Action: `Risk` (R0–R3), `Channel`, `Actor`, `RiskPolicy`, `ActionResult` (format §13.8), `ActionRunner` (modul → izin → validasi → risiko → dry_run / antrean / eksekusi + audit), kontrak `ApprovalQueue` + `NullApprovalQueue`.
- Audit log: tabel `audit_logs` + model immutable, `AuditLogger`, `Masker` (HP dimasking, rahasia disembunyikan).
- Feature flags (`feature_flags`, override per unit) dan settings (`settings`) dengan cache; helper `istilah()` dan `pengaturan()`.
- Action contoh: `Sistem\UbahPengaturan`, `Sistem\UbahModulAktif` (R3, ditolak untuk agent, tercatat di audit).
- UI: halaman Pengaturan Pondok (identitas dasar + istilah), Modul Aktif, Riwayat Aktivitas (hanya-baca); layout publik `/` dan portal `/portal`.
- Seeder: `ProductionSeeder` (pengaturan & modul bawaan), `DemoSeeder` (admin demo `admin@nuqth.test`, sandi dari `DEMO_ADMIN_PASSWORD`).
- CI: `.github/workflows/ci.yml` (MySQL 8.4, PHP 8.4, composer audit, Pint, Larastan, migrate+seed, test paralel).

**Test yang ditambah (72)**: Unit — RiskPolicy, Masker, Actor, Arch; Feature — ActionRunner, AuditLog immutable, FeatureFlags, Settings, UbahPengaturan, UbahModulAktif, panel Filament (login, akses, form → audit), halaman publik, seeder.

**Verifikasi manual**: login `/admin` dengan akun demo, ubah istilah → notifikasi tersimpan → entri muncul di Riwayat Aktivitas dengan before/after yang benar. Uji ini menemukan & memperbaiki 2 cacat (perubahan palsu `""→null` di audit; kunci flatten `pondok.telepon` tidak dimasking) — keduanya kini punya test.

**Tertunda / catatan**
- CI hijau di GitHub belum dikonfirmasi: repo GitHub belum dibuat. Langkah workflow sudah dijalankan lokal dan lolos.
- Lokal memakai user MySQL `root` (D-014).
- Peran & izin nyata (spatie), 2FA, identitas pondok lengkap, terjemahan validasi Indonesia → Fase 1 (selesai).
- Redis/Horizon, idempotency, antrean persetujuan agent → fase 8/11/12 (D-006, D-009).

## Pertanyaan terbuka untuk pemilik produk
(SPEC Lampiran C, butir 2–7 masih terbuka)
- Unit pendidikan pondok pertama dan modul ⚙ mana yang aktif (BOS, ANBK, P5, Rapor SMK, Pengabdian, Dapur).
- Gateway WA (self-hosted / Fonnte) dan gateway pembayaran (Midtrans / Xendit).
- Penyedia AI utama dan anggaran bulanan.
- Ambang "transaksi besar" dan daftar penyetuju.
- Rutinitas agent yang boleh R1 otomatis pada bulan pertama.
- Format rapor diniyah per unit.
