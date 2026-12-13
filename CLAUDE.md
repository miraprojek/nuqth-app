# CLAUDE.md — NUQTH APP

## Konteks
Aplikasi manajemen pondok pesantren (Laravel + Filament + Livewire) dengan REST API dan server MCP untuk AI agent.
Spesifikasi lengkap: docs/SPEC.md (WAJIB dirujuk). Progres: PROGRESS.md. Keputusan: docs/DECISIONS.md.

## Aturan kerja
- Kerjakan hanya fase yang tertulis "SEDANG DIKERJAKAN" di PROGRESS.md. Akhiri fase dengan test hijau + update PROGRESS.md.
- Logika bisnis HANYA di app/Actions (atau app/Accounting untuk posting). Filament, API, Job, MCP Tool memanggil Action.
- Setiap Action yang menulis: Policy check → validasi → transaksi DB → audit log. Deklarasikan Risk (R0–R3).
- Uang = integer rupiah. Jurnal harus seimbang. Tidak ada edit transaksi terposting; pakai void + persetujuan.
- Teks UI Bahasa Indonesia; label peran/istilah diambil dari settings, bukan hardcode.
- Jangan hapus permanen data santri/nilai/keuangan. Soft delete.
- Jangan pernah mengembalikan password/OTP/token/NIK lengkap di API atau MCP.
- Tool MCP baru: turunkan dari AgentTool, isi scope + risk, tulis test di tests/Mcp (skop, risiko, dry_run, idempotency).

## Perintah
- Test: php artisan test --parallel
- Gaya: ./vendor/bin/pint && ./vendor/bin/phpstan analyse
- Reset data demo: php artisan migrate:fresh --seed --seeder=DemoSeeder
- MCP lokal: lihat docs/AGENT.md
