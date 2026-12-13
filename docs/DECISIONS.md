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

### D-008 · Gerbang panel admin sementara = `users.status = aktif`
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

### D-012 · Terjemahan pesan validasi Indonesia penuh ditunda ke Fase 1
`APP_LOCALE=id`; Filament sudah punya terjemahan `id`. File `lang/id/validation.php` ditambahkan di Fase 1 bersama form akun.
