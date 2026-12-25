# Keamanan NUQTH APP

Matriks OWASP ASVS 4.0.3 Level 1, disusun pada Tahap 13B (Desember 2026). Status hanya ditulis **Terpenuhi** bila ada kode dan bukti yang bisa dijalankan ulang. Berkas tes ditulis relatif terhadap `tests/Feature/`.

| Status | Arti |
|---|---|
| Terpenuhi | Ada kontrol dan tes atau hasil pemeriksaan |
| Sebagian | Kontrol ada, tetapi masih ada risiko sisa (lihat bagian "Risiko sisa") |
| Wajib di server | Hanya bisa dibuktikan di server production |

## Matriks

| Bab | Syarat (ringkas) | Kontrol | Bukti | Status |
|---|---|---|---|---|
| V1 | Kontrol keamanan terpusat | Semua tulis lewat `ActionRunner`: izin, validasi, transaksi, audit | `ActionRunnerTest`, `../Unit/ArchTest` | Terpenuhi |
| V2.1 | Kekuatan sandi | Minimal 8 karakter; di production ditambah huruf, angka, dan cek kebocoran | `Akun/AkunTest` | Sebagian (R1) |
| V2.2 | Tahan percobaan berulang | 5 percobaan masuk per menit; kode email 3 per 10 menit; kode TOTP 5 per menit | `Keamanan/KeamananAkunTest`, `Auth/MasukTerpaduTest` | Terpenuhi |
| V2.2 | Pesan tidak membocorkan akun | Pesan gagal masuk, kode, dan lupa sandi selalu sama | `Auth/MasukTerpaduTest` | Terpenuhi |
| V2.5 | Pemulihan akun | Tautan dan kode sekali pakai, tersimpan sebagai hash | `Auth/MasukTerpaduTest` | Terpenuhi |
| V2.8 | Faktor kedua | TOTP wajib untuk Super Admin, Bendahara, dan Mudir; semua jalur masuk berakhir di `GerbangMasuk` | `Keamanan/KeamananAkunTest`, `Auth/MasukTerpaduTest` | Terpenuhi |
| V3.2–3.3 | Umur dan pencabutan sesi | Sesi di basis data, 120 menit tanpa aktivitas, diganti saat masuk, dihapus saat keluar | `config/session.php`, `Auth/MasukTerpaduTest` | Terpenuhi |
| V3.4 | Atribut cookie | `HttpOnly` dan `SameSite=Lax` bawaan; `Secure` diperiksa `pondok:periksa` | `Keamanan/PondokPeriksaTest` | Sebagian (R2) |
| V4.1 | Akses ditolak secara bawaan | Semua rute di luar daftar publik beralasan menolak tamu | `Keamanan/SapuanRuteTest` | Terpenuhi |
| V4.2 | Tidak ada IDOR | Semua rute unduhan panel ber-ID menolak staf unit lain yang memegang semua izin, dan menerima staf unit pemilik | `Keamanan/IsolasiUnduhanTest` | Terpenuhi |
| V4.2 | CSRF | Token CSRF di semua rute web; kiosk memakai cookie perangkat `SameSite=Strict` | `bootstrap/app.php` | Terpenuhi |
| V5.1–5.2 | Validasi dan pembersihan masukan | `rules()` di tiap Action; HTML berita dan soal lewat `HtmlAman` dan `HtmlSoal` | `Unit/Cbt/HtmlSoalTest`, `Publik/BerandaPublikTest` | Terpenuhi |
| V5.2 | SSRF | Tujuan webhook wajib HTTPS dan bukan alamat privat | `Api/WebhookTest` | Terpenuhi |
| V5.3 | Injeksi SQL, XSS, formula | Eloquent dengan binding; Blade meng-escape; ekspor Excel lewat `SelAman` | `Koperasi/DokumenKoperasiTest`, `Cbt/HasilCbtTest` | Terpenuhi |
| V6 | Kriptografi data tersimpan | NIK, rekening, konseling, kesehatan, IQ, vektor wajah, dan pelapor perundungan terenkripsi (`APP_KEY`) | `MasterData/SantriTest`, `MasterData/PegawaiTest`, `Pembinaan/DisiplinKonselingTest`, `Potensi/IqEksternalTest` | Terpenuhi |
| V7.1 | Log tanpa rahasia | Audit menyamarkan sandi, PIN, NIK, dan token | `Koperasi/KasirPinTest`, `Api/TokenApiTest`, `MasterData/SantriTest` | Terpenuhi |
| V7.1 | Log keamanan | Masuk, gagal masuk, dan unduhan sensitif diaudit; model menolak ubah dan hapus; tidak ada penghapusan berkala | `app/Models/AuditLog.php` | Sebagian (R3) |
| V7.4 | Galat tidak membocorkan rincian | `APP_DEBUG=false` diperiksa `pondok:periksa`; API memakai Problem Details | `Keamanan/PondokPeriksaTest`, `Api/FondasiApiTest` | Terpenuhi |
| V8.2–8.3 | Data sensitif di browser | Unduhan privat `private, no-store`; tidak ada data pribadi di URL | Pengendali `Unduh*` | Terpenuhi |
| V9.1 | TLS di semua koneksi | HSTS satu tahun saat HTTPS | `Keamanan/HeaderKeamananTest`; sertifikat nyata | Wajib di server |
| V10.3 | Integritas kode pihak ketiga | Semua skrip dari server sendiri, kecuali Turnstile bila diaktifkan | `Keamanan/HeaderKeamananTest` | Terpenuhi |
| V11.1 | Anti-otomatisasi | Semua rute publik yang menulis ber-`throttle` | `Keamanan/SapuanRuteTest` | Terpenuhi |
| V12.1–12.4 | Unggahan | Setiap isian membatasi tipe dan ukuran serta memakai disk privat, kecuali konten Portal Publik dan suara bel | `Keamanan/SapuanUnggahanTest` | Terpenuhi |
| V12.5 | Berkas publik tidak dijalankan | Nginx: `/storage` memakai `sandbox` dan `nosniff`, tanpa PHP | `docs/INSTALASI.md` | Wajib di server |
| V13.1–13.2 | API | Token berskop, batas laju per token, cakupan unit | `Api/FondasiApiTest`, `Mcp/` | Terpenuhi |
| V14.2 | Dependensi | CI gagal bila `composer audit` menemukan advisori atau `npm audit` menemukan tingkat tinggi dan kritis | `.github/workflows/ci.yml` | Terpenuhi |
| V14.4 | Header HTTP | CSP, `nosniff`, `Referrer-Policy`, `X-Frame-Options`, `Permissions-Policy` di semua zona | `Keamanan/HeaderKeamananTest` | Sebagian (R4) |

## Celah yang ditemukan dan ditutup di 13B

| Celah | Dampak | Perbaikan |
|---|---|---|
| `akademik/rapor-cetak/{id}` | Staf dengan `rapor.cetak` bisa mengunduh rapor satu kelas milik unit lain | Kelas dicari tanpa scope unit, lalu unitnya diperiksa |
| `keuangan/slip-gaji/{id}` | Staf dengan `gaji.view` bisa membuka slip pegawai unit lain | Pegawai dimuat tanpa scope unit |
| `layanan/foto-kerusakan/{id}` | Foto laporan ruang unit lain terbuka | Ruang dimuat tanpa scope unit |
| `layanan/kartu-pemilih/{id}` | Kode suara pemilihan unit lain bisa dicetak; pemilihannya juga bisa dibuka, diubah, dan ditutup | Unit pemilihan diperiksa di semua Action e-voting |
| `spmb/berkas/{id}` | Tautan sah bisa dibuka staf unit lain yang punya izin SPMB | Unit pendaftar diperiksa |
| Rute ber-`auth` untuk tamu | Membalas 500 karena rute `login` tidak ada | Dialihkan ke `/admin/login` |
| `portal/rapor/{id}`, `tugas-ujian/ruang/{id}/…` | Tamu bisa membedakan ID yang ada dan tidak ada | Login diperiksa sebelum data dicari |
| Avatar bawaan panel | Inisial pengguna dan alamat IP terkirim ke `ui-avatars.com` | Avatar dibuat di server sendiri |

Tiga celah pertama punya akar yang sama: data dicari dengan scope unit aktif, hasilnya kosong, lalu "kosong" dianggap boleh. **Aturan:** pemeriksaan hak wajib mencari data tanpa scope unit, lalu memanggil `AksesUnit::boleh()`.

## Rute yang terlihat janggal tetapi aman

- **`GET` dan `DELETE /mcp`** didaftarkan pustaka MCP dan selalu menjawab `405` dengan `Allow: POST`. `POST /mcp` tanpa token menjawab `401`.
- **`GET` dan `PUT /storage/{path}`** didaftarkan Laravel untuk disk privat. Keduanya menolak permintaan tanpa tanda tangan (`403`, atau `404` di production). Tautan baca tidak bisa dipakai menulis, dan aplikasi tidak pernah menerbitkan tautan tulis.
- **`POST /livewire-*/update`** sengaja tanpa `throttle`: satu kelas CBT memakai satu alamat IP. Pembatasnya ada di komponen masuk, dan setiap snapshot ber-checksum.

Ketiganya dijaga `Keamanan/SapuanRuteTest`.

## Risiko sisa

- **R1. Panjang sandi.** ASVS meminta 12 karakter, SPEC §14 menetapkan 8. Ditahan oleh cek kebocoran sandi, batas percobaan, dan 2FA wajib untuk peran berisiko. Cek kebocoran mengirim lima karakter awal hash SHA-1 ke `api.pwnedpasswords.com`, bukan sandinya.
- **R2. Nama cookie.** Belum memakai awalan `__Host-`. Bisa dipasang lewat `SESSION_COOKIE` bila satu domain hanya dipakai aplikasi ini.
- **R3. Audit log.** Model menolak perubahan, tetapi orang yang memegang akses langsung ke basis data tetap bisa mengubahnya. Salinan backup di luar server menjadi pembanding.
- **R4. CSP panel.** Panel, CBT, Tugas Ujian, angket, dan pengisian potensi memakai Livewire dan Alpine, yang membutuhkan `unsafe-inline` dan `unsafe-eval`. Di zona ini CSP **tidak** menahan skrip sisipan; pertahanannya adalah escaping Blade dan pembersih HTML. Portal, halaman publik, dan kiosk memakai nonce tanpa keduanya. `style-src` memakai `unsafe-inline` di semua zona. Kiosk memakai `wasm-unsafe-eval` untuk pengenalan wajah.
- **R5. HSTS `includeSubDomains`.** Semua subdomain dari alamat aplikasi harus HTTPS. Periksa dulu sebelum memasang di domain utama.
- **R6. Logo SVG.** Logo pondok boleh SVG di disk publik. Berkas statis dilayani Nginx, bukan Laravel, jadi header `sandbox` di `docs/INSTALASI.md` wajib dipasang.
- **R7. Data yang sengaja lintas unit.** Kasir melihat foto santri semua unit lewat tautan bertanda tangan, buku digital perpustakaan dipakai bersama, dan judul pemilihan e-voting tampil di semua unit karena pemilihnya bisa lintas unit.
- **R8. Belum diuji pihak luar.** Matriks ini hasil audit internal, bukan uji penetrasi.

## Pihak ketiga yang menerima data

Hanya aktif bila dikonfigurasi: penyedia AI (setelah `FilterPii`), gateway WhatsApp, gateway pembayaran, Google (masuk), Cloudflare Turnstile, layanan push peramban, dan cek kebocoran sandi (R1).

## Melaporkan kerentanan

Sampaikan langsung ke pengelola aplikasi, jangan lewat laporan publik. Sertakan langkah untuk mengulangnya.
