# Peta Jalan Pra-Fase 13

Fase 0–12 selesai dan sudah di-merge ke `main` (PR #9, 805 tes hijau, `composer audit` 0 advisori).
Sebelum **Fase 13 Pengerasan & rilis**, tahap-tahap berikut dikerjakan berurutan. Setiap tahap punya
branch sendiri (`fase-12x-…`), diakhiri tes hijau + pembaruan `PROGRESS.md` dan `docs/DECISIONS.md`.

| Tahap | Cakupan | Status |
| --- | --- | --- |
| **12A** | Portal Login Terpadu & Perbaikan Bug `FileUpload` | SELESAI (2026-12-21) |
| **12B** (Revisi) | Sistem **Dua Rombel Murni Terintegrasi** + Modul Kurikulum | SELESAI (2026-12-21) |
| **12C-1** | Fondasi Event Ujian & Kartu Peserta QR + Upgrade Sistem CBT | SELESAI (2026-12-21) |
| **12C-2** | Ujian Tulis (Tahriri) & Ujian Lisan (Syafahi) | SELESAI (2026-12-22) |
| **12D-1** | Mesin QR Verifikasi Dokumen, Rapor 2 Versi (Pondok TMI 3 bahasa & Umum Kurikulum Merdeka), ASTS, KHS berbobot, Analitik Lembaga & Profil Perkembangan | SELESAI (2026-12-22) |
| **12D-2** | Transkrip 2 Versi, Ijazah Pondok/Umum + Clearance & Data Alumni | SELESAI (2026-12-23) |
| **12E-1** | Fondasi Mesin Potensi + Kecerdasan Majemuk (KM) | SELESAI (2026-12-23) |
| **12E-2** | EQ, SQ, dan IQ terenkripsi + Profil Potensi Terpadu | SELESAI (2026-12-23) |
| **12E-3** | Laporan Kepribadian Santri Non-Akademik + Rekaman Suara Bukti Setoran Tahfidz | SELESAI (2026-12-23) — blok 12E selesai |
| **12F-1** | Koperasi Profesional: operasional (persediaan, kasir, shift, PO, opname, batas dan PIN belanja) | SELESAI (2026-12-23) |
| **12F-2** | Koperasi Profesional: SHU, laporan, ekspor, dan Saldo Reward Kinerja Asatidz & Ustadzah | SELESAI (2026-12-23) |
| **12G-1** | Struktur Organisasi, Masa Khidmat, Rangkap Jabatan, Tupoksi, SOP + Konfirmasi Pemahaman | SELESAI (2026-12-24) |
| **12G-2** | Surat Resmi: kop dan nomor per unit, SK + Lampiran, SPA massal, surat tugas/keterangan, disposisi | SELESAI (2026-12-24), blok 12G selesai |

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
- Mengacu SIAGA Ujian ([`referensi/siaga-ujian-blueprint.md`](referensi/siaga-ujian-blueprint.md)) di atas event, ruang, dan kartu peserta 12C-1.
- Tulis: jadwal otomatis + Conflict Radar, skor kesiapan, Smart Seating L/P, Fair-Load pengawas, naskah privat, amplop, Command Center & Mode Pengawas offline, berita acara, insiden, susulan, nilai/kunci/analisis/leger.
- Lisan: template aspek, pos, kelompok merata, rotasi Latin square, penguji (termasuk santri senior), Mode Penguji, rekap & finalisasi, layar ruang tunggu publik, info giliran portal.
- Bersama: pembagian tugas, estimasi honor & draf RAB (tanpa jurnal), sinkron nilai gabungan (R2), pusat cetak, notifikasi tugas & tenggat naskah.
- Keputusan: D-149…D-163. Diserahkan: OMR/pindai LJK, service worker offline penuh, tool MCP ujian (Fase 13), penomoran SK & surat tugas (12G), pembayaran honor (Keuangan).

## 12D-1 · Mesin QR Dokumen, Rapor 2 Versi, ASTS, KHS & Analitik
- Mesin verifikasi dokumen terpadu (`dokumen_verifikasi`, kode `R.`/`ASTS.`/`KHS.`/`ANL.`/`PRF.`, siap `T.`/`IJZ.`), halaman publik `/verifikasi/dokumen/{kode}` tanpa data pribadi, pencabutan R2 teraudit.
- Rapor Pondok TMI (sampul, data lembaga, identitas, PAS Indonesia/Arab/Inggris), ASTS, KHS berbobot (PH + NK + ASTS + ASAS) — Nilai Akhir KHS = angka rapor pondok.
- Rapor Umum Kurikulum Merdeka SMP/SMA/SMK (capaian kompetensi, kokurikuler P5, ekstrakurikuler, PKL).
- Laporan Analitik Lembaga & Profil Perkembangan per santri (jalur Formal & Pondok) + EWS, unduhan aman di Portal Wali/Santri.
- Keputusan: D-164…D-171. Diserahkan ke 12D-2: transkrip (`T.`) & ijazah (`IJZ.`) memakai mesin QR yang sama; tool MCP rapor/analitik ke Fase 13.

## 12D-2 · Transkrip, Ijazah + Alumni
- Standar Desain PDF Resmi (`docs/STANDAR-PDF.md`) berlaku untuk semua dokumen, termasuk 12E–12G.
- Transkrip 2 versi: Pondok 12/6 semester tiga bahasa, Formal + Lampiran dengan Nilai Ujian Sekolah, QR `T.`.
- Ijazah Pondok berornamen (redaksi Arab L/P, QR `IJZ.`) dan arsip scan Ijazah Umum; pengajuan, clearance, dispensasi, dan persetujuan pimpinan (R2).
- Alumni sejak Angkatan 1 (manual, impor Excel, konversi otomatis), akun & Portal Alumni, brankas berkas, riwayat tracer, Dasbor Alumni.
- Keputusan: D-178…D-185. Diserahkan: tool MCP transkrip/ijazah/alumni ke Fase 13; tanda tangan elektronik tersertifikasi dan integrasi PDSS/Dapodik belum dijadwalkan.

## 12E · Analisis Potensi Santri
Acuan: [`SPEK-ANALISIS-POTENSI.md`](SPEK-ANALISIS-POTENSI.md) dan `database/data/km_master_data.json`.

### 12E-1 · Fondasi Mesin Potensi + KM
- Mesin instrumen generik (`potensi_*`, 4 metode skor), angket KM/VAK/KM_ORTU/KM_GURU, pengisian di Portal dan oleh guru.
- Narasi otomatis, analitik, triangulasi, kualitas instrumen, auto-grouping, PDF ber-QR `KM.`.
- Tool MCP potensi (§B9) ditunda ke Fase 13.

### 12E-2 · EQ, SQ, IQ + Profil Terpadu
- Persetujuan wali (Portal atau formulir kertas) sebagai gerbang EQ, SQ, penalaran, dan IQ.
- Instrumen EQ 40, EQ_WALI 10, SQ 36, dan penalaran 15 butir berstatus `UJI_COBA`; validasi ke `BAKU` membuat versi baru.
- Hasil IQ psikolog terenkripsi, verifikasi BK, dan audit setiap pembukaan; Skor Penalaran tidak pernah disebut IQ.
- Profil Potensi Terpadu (`DRAF` → `DISETUJUI_BK`), PDF ber-QR `EQ.`/`SQ.`/`PP.`, ekspor dan hapus data per santri.
- Keputusan: D-194…D-199. Tool MCP potensi (§B9) tetap di Fase 13.

### 12E-3 · Laporan Kepribadian + Rekaman Setoran
- PDF Laporan Kepribadian 2 halaman ber-QR `KPR.`: ibadah, tahfidz, akhlak, prestasi, talenta, catatan pembina. Tersedia di Panel, Portal, dan Brankas Alumni.
- Rekaman suara setoran oleh ustadz, musyrif, atau admin berizin; wali dan santri hanya memutar.
- Keputusan: D-201…D-204.

## 12F · Koperasi Profesional
Dikerjakan dalam dua sesi.

### 12F-1 · Operasional
- POS + barcode, foto dan PIN belanja, struk dan label; shift kasir dengan verifikasi terpisah; PO dan penerimaan bertahap; stock opname per sesi; batas belanja dari wali.
- Keputusan: D-205…D-211.

### 12F-2 · SHU, laporan, dan Saldo Reward Asatidz
- **SHU unit usaha** (tanpa anggota atau simpanan) per unit per tahun, terintegrasi ISAK 35: pendapatan dikurangi HPP, selisih persediaan, selisih kas shift, dan beban operasional koperasi. Hanya setelah tahun ditutup; penyusun bukan pengesah (R3); sisa pembulatan dicatat eksplisit.
- **Laporan koperasi dan ekspor** Excel/PDF.
- **Saldo Reward Kinerja Asatidz & Ustadzah**:
  - pengajuan reward kinerja satuan atau massal, ditambah opsi dari insentif SHU, dengan persetujuan R2;
  - akun COA baru Beban Reward dan Liabilitas Saldo Pegawai, dengan jurnal otomatis ISAK 35;
  - metode bayar **Saldo Pegawai** di POS Kasir tanpa mencampuri kas fisik shift;
  - riwayat reward dan belanja di akun pegawai.
- Keputusan: D-213…D-218.

## 12G · Organisasi & Surat Menyurat
- **12G-1** Struktur organisasi, tupoksi, dan SOP (D-219…D-223): masa khidmat, rangkap jabatan, bagan, sasaran dan konfirmasi SOP, Amanah & SOP Saya.
- **12G-2** Surat resmi: profil kop dan nomor per unit, SK dengan Lampiran, SPA, Surat Tugas, Surat Keterangan, QR verifikasi, disposisi berjenjang.
- Keputusan: D-224…D-229. Diserahkan: tool MCP surat (Fase 13). Blok 12G selesai; berikutnya Fase 13.
