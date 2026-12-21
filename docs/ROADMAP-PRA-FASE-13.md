# Peta Jalan Pra-Fase 13

Fase 0–12 selesai dan sudah di-merge ke `main` (PR #9, 805 tes hijau, `composer audit` 0 advisori).
Sebelum **Fase 13 Pengerasan & rilis**, delapan tahap berikut dikerjakan berurutan. Setiap tahap punya
branch sendiri (`fase-12x-…`), diakhiri tes hijau + pembaruan `PROGRESS.md` dan `docs/DECISIONS.md`.

| Tahap | Cakupan | Status |
| --- | --- | --- |
| **12A** | Portal Login Terpadu & Perbaikan Bug `FileUpload` | SELESAI (2026-12-21) |
| **12B** (Revisi) | Sistem **Dua Rombel Murni Terintegrasi** + Modul Kurikulum | SELESAI (2026-12-21) |
| **12C-1** | Fondasi Event Ujian & Kartu Peserta QR + Upgrade Sistem CBT | SELESAI (2026-12-21) |
| **12C-2** | Ujian Tulis (Tahriri) & Ujian Lisan (Syafahi) | SEDANG DIKERJAKAN |
| **12D** | Rapor 2 Versi, KHS, Transkrip, Ijazah + Data Alumni & Tracer Study | BELUM |
| **12E** | Analisis Kecerdasan Majemuk, IQ, EQ, dan SQ | BELUM |
| **12F** | Koperasi Profesional | BELUM |
| **12G** | Struktur Organisasi, SOP, Tupoksi + Sistem Surat Menyurat | BELUM |

## 12A · Portal Login Terpadu & Perbaikan Bug `FileUpload`
- Perbaiki `FileUpload` Filament yang tertahan di *"Menunggu ukuran berkas / Memuat"* (Pengaturan Pondok, Galeri Pondok, dan seluruh form unggah gambar), plus tes regresi.
- Satu pintu masuk `Email / NISN / NIP / No. HP` untuk semua peran: staf/ustadz/admin → `/admin` (2FA tetap ditegakkan), santri & wali → `/portal`.
- Lupa kata sandi, masuk dengan kode email (OTP 6 digit, 10 menit, di-hash, sekali pakai, ter-throttle), Google OAuth, Passkey (sidik jari/wajah), halaman Keamanan Akun.
- Tampilan login sesuai referensi (HP 375 px: hero + kartu menumpuk; desktop 1440 px: layar terbelah 2 kolom).

## 12B (Revisi) · Dua Rombel Murni Terintegrasi + Modul Kurikulum
- Dua jenis rombel murni: `pondok_tmi` khusus mapel `kepesantrenan_tmi`, dan `formal` khusus mapel `umum_terintegrasi` / `kejuruan_formal`.
- Tampilan kelas dinamis mengikuti rumpun mapel; jadwal gabungan anti-bentrok lintas rombel; sumber tunggal nilai umum di rombel formal.
- Modul Kurikulum: Silabus, RPP / I'dad Tadris, Jurnal Mengajar terkunci konteks + foto berstempel GPS & waktu (via GD), Capaian Target.
- Keputusan: D-135…D-143. Diserahkan ke 12D: pembobotan & tata letak dua versi rapor.

## 12C-1 · Fondasi Event Ujian + Upgrade CBT
- `ujian_event` (siklus DRAFT → ARSIP), jenis ujian dinamis, ruang event, dan satu kartu peserta ber-QR yang dipakai bersama CBT, Tulis, dan Lisan.
- CBT menurut [`referensi/cbt-an-naba.md`](referensi/cbt-an-naba.md): bank soal 5 tipe + impor Excel, sesi bergiliran, token dinamis, satu perangkat, anti-curang, monitoring, saran koreksi esai, analisis butir, rekap & leger.
- Keputusan: D-144…D-148. Diserahkan ke Fase 13: tool MCP CBT dan uji beban.

## 12C-2 · Ujian Tulis (Tahriri) & Ujian Lisan (Syafahi)
- Mengacu `BLUEPRINT.md` SIAGA Ujian. **Berkas ini belum ada di repo; perlu disediakan sebelum tahap dimulai.**
- Memakai event, ruang, dan kartu peserta dari 12C-1; menambah naskah, berita acara, dan penilaian lisan.

## 12D · Rapor 2 Versi, KHS, Transkrip, Ijazah + Alumni
- Rapor Pondok/TMI & Rapor Umum, KHS, Transkrip.
- Ijazah: Umum (unggah) & Pondok (PDF otomatis) dengan clearance syarat bebas tunggakan.
- Data Alumni & Tracer Study.

## 12E · Kecerdasan Majemuk, IQ, EQ, SQ
- Instrumen, penilaian, dan analisis kecerdasan majemuk, IQ, EQ, dan SQ per santri.

## 12F · Koperasi Profesional
- POS + barcode, PO/stok, stock opname, shift kasir, limit belanja santri, SHU terintegrasi ISAK 35.

## 12G · Organisasi & Surat Menyurat
- Struktur organisasi, SOP, tupoksi.
- Surat Tugas, Surat Keterangan, SK, QR verifikasi, disposisi.
