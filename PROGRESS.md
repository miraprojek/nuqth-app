# PROGRESS

| Fase | Status | Tanggal | Catatan |
| --- | --- | --- | --- |
| 0 Fondasi | SELESAI | 2026-12-13 | 72 test hijau, Pint & Larastan (level 6) lolos, `migrate:fresh --seed` bersih. CI belum diverifikasi di GitHub (repo belum ada). |
| 1 Organisasi & akun | BELUM | | Fase berikutnya — ubah ke SEDANG DIKERJAKAN saat dimulai. |
| 2 Master data & impor | BELUM | | |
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
- Peran & izin nyata (spatie), 2FA, identitas pondok lengkap, terjemahan validasi Indonesia → Fase 1.
- Redis/Horizon, idempotency, antrean persetujuan agent → fase 8/11/12 (D-006, D-009).

## Pertanyaan terbuka untuk pemilik produk
(SPEC Lampiran C, butir 2–7 masih terbuka)
- Unit pendidikan pondok pertama dan modul ⚙ mana yang aktif (BOS, ANBK, P5, Rapor SMK, Pengabdian, Dapur).
- Gateway WA (self-hosted / Fonnte) dan gateway pembayaran (Midtrans / Xendit).
- Penyedia AI utama dan anggaran bulanan.
- Ambang "transaksi besar" dan daftar penyetuju.
- Rutinitas agent yang boleh R1 otomatis pada bulan pertama.
- Format rapor diniyah per unit.
