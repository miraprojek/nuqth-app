# CLAUDE.md — NUQTH APP

## Konteks
Aplikasi manajemen pondok pesantren (Laravel + Filament + Livewire) dengan REST API dan server MCP untuk AI agent.
Spesifikasi lengkap: docs/SPEC.md v1.2 (WAJIB dirujuk). Progres: PROGRESS.md. Keputusan: docs/DECISIONS.md.

## Aturan kerja
- Kerjakan hanya fase yang tertulis "SEDANG DIKERJAKAN" di PROGRESS.md. Akhiri fase dengan test hijau + update PROGRESS.md.
- Logika bisnis HANYA di app/Actions (atau app/Accounting untuk posting). Filament, API, Job, MCP Tool memanggil Action.
- Setiap Action yang menulis: Policy check → validasi → transaksi DB → audit log. Deklarasikan Risk (R0–R3).
- Uang = integer rupiah. Jurnal harus seimbang. Tidak ada edit transaksi terposting; pakai void + persetujuan.
- Teks UI Bahasa Indonesia; label peran/istilah diambil dari settings, bukan hardcode.
- Jangan hapus permanen data santri/nilai/keuangan. Soft delete.
- Jangan pernah mengembalikan password/OTP/token/NIK lengkap di API atau MCP.
- Tool MCP baru: turunkan dari AgentTool, isi scope + risk, tulis test di tests/Mcp (skop, risiko, dry_run, idempotency).
- Desain & warna WAJIB merujuk Bagian 15A docs/SPEC.md dan `resources/css/tokens.css` (Toska `#006D63`, Kanvas `#F9FBFB`, Teks `#0B2824`, Emas `#D4AF37` hanya untuk aksen/AI). Jangan pakai warna bawaan Filament/Tailwind tanpa token.
- Larangan kontras: JANGAN pernah memasang teks putih di atas latar Emas (`#D4AF37`/`#F4C447`); selalu gunakan `#0B2824`. Status lampu lalu lintas (hijau/amber/merah) wajib disertai ikon atau teks.
- Angka keuangan & nilai wajib memakai `tabular-nums` (rupiah rata kanan); teks Arab wajib `dir="rtl" lang="ar"` dengan font `Amiri` / `Noto Naskh Arabic`. Dark mode dinonaktifkan di v1.
- Gunakan sistem animasi mikro & hierarki visual yang sudah dipasang di repo (ikuti pola Zona Showcase vs Zona Operasional di Bagian 15A.8; jaga durasi mikro 150–250 ms, kompatibel dengan Livewire morphing, dan hormati `prefers-reduced-motion`).
- JANGAN menambah library frontend berat baru (terutama React/Framer Motion) tanpa persetujuan di `docs/DECISIONS.md`; maksimalkan stack animasi yang sudah terdaftar di `package.json`.

## Sistem desain di repo (SPEC v1.2 §15A)
- Token: `resources/css/tokens.css` (diimpor tema panel `resources/css/filament/admin/theme.css`, `resources/css/app.css`, dan `resources/css/kiosk.css`). Amber `#D97706` juga memakai tinta `#0B2824` (putih hanya 3,2:1).
- Komponen Blade: `<x-nq.empty-state>`, `<x-nq.status>` (ikon + teks), `<x-nq.arab>`, `<x-nq.skeleton>`; kelas utilitas `.nq-angka`, `.nq-arab`, `.nq-kode`, `.nq-skeleton`.
- Grup navigasi: enum `App\Filament\Support\GrupNavigasi` (5 grup + Ringkasan). Resource/Page baru WAJIB memakai salah satu case-nya.
- Panduan & Contoh: tambah view `resources/views/panduan/*.blade.php` lalu daftarkan di `App\Filament\Support\Panduan::PETA`; tombol "?" hanya muncul bila konten ada.
- Animasi: Zona Operasional = CSS + Alpine `x-transition` (token `--nq-dur-1..3`); Zona Showcase = CSS + `motion/mini` (khusus Kiosk). Lihat D-047…D-053.

## Perintah
- Test: php artisan test --parallel
- Gaya: ./vendor/bin/pint && ./vendor/bin/phpstan analyse
- Reset data demo: php artisan migrate:fresh --seed --seeder=DemoSeeder
- MCP lokal: lihat docs/AGENT.md
