# 🧭 BLUEPRINT — SIAGA Ujian
**Sistem Informasi Administrasi & Tata Kelola Ujian — Exam Administration ERP (multi-sekolah)**
Platform: Google Apps Script + Google Sheets (database) + Drive/Docs (dokumen)
Dikembangkan oleh: Mira Projek · Disusun: 1 November 2026 · Status: **Fase 1–16 selesai — versi 3.2.0 (Akses Agen AI Hanya-Baca)**

---

## 1. Filosofi Arsitektur

1. **Multi-tenant.** Setiap tabel data memiliki kolom `sekolah_id`. Satu deployment melayani satu yayasan dengan banyak unit (SD/SMP/SMA/SMK/Pesantren). Super Admin dapat berpindah sekolah melalui School Switcher.
2. **Event-centric.** Semua aktivitas ujian berinduk pada satu **Event Ujian** (contoh: "SAS Ganjil 2026/2027 — SMP"). Topbar memiliki Event Switcher sehingga modul jadwal, ruang, pengawas, nilai, dan honor otomatis terfilter ke event aktif.
3. **Lifecycle-driven.** Status event: `DRAFT → PERSIAPAN → BERLANGSUNG → KOREKSI → SELESAI → ARSIP`. Tiap status membuka/mengunci fitur tertentu (misal nilai hanya bisa diinput saat KOREKSI, jadwal terkunci saat BERLANGSUNG).

---

## 2. Modul & Fitur

### A. Konfigurasi Dinamis
- **Profil Sekolah**: jenjang (SD/MI/SMP/MTs/SMA/MA/SMK/Pesantren), NPSN, kurikulum (Merdeka/K13/Pesantren/Kustom), kepala sekolah, logo kiri/kanan, tanda tangan & stempel (Drive).
- **Kop Surat Builder**: editor visual + live preview (baris teks, 1–2 logo, garis ganda), disimpan sebagai JSON, dipakai di semua dokumen.
- **Tahun Ajaran & Periode**: Semester (Ganjil/Genap) atau Trimester; satu periode aktif per sekolah.
- **Jenis Ujian Kustom**: kode bebas (PAS, PAT, SAS, SAT, STS, US, UKK, TKA, Syafahi, Tahriri), kategori, mode (PBT/CBT/Praktik/Lisan), tingkat berlaku, toggle perlu kartu/ruang/naskah/berita acara.
- **🧠 Kamus Istilah Dinamis**: label otomatis mengikuti kurikulum (KKM ↔ KKTP, PAS ↔ SAS, Siswa ↔ Peserta Didik ↔ Santri). Label tingkat bisa diatur (7 → "VII").
- **Format Penomoran**: pola nomor peserta `{KODE}-{TA}-{TINGKAT}-{URUT:4}` dan nomor surat `{NO}/{KODE}/{SKL}/{BLN_ROMAWI}/{THN}` dengan counter otomatis.
- **Registry Template Dokumen**: template HTML bawaan atau Google Docs milik sekolah dengan placeholder `{{nama_siswa}}`.
- **Tema Brand**: warna primer sekolah menjadi variabel CSS; dark/light mode.
- **User & RBAC Dinamis**: Super Admin, Admin Sekolah, Ketua Panitia, Sekretaris, Bendahara, Kepala Sekolah, Guru, Pengawas, Wali Kelas, Siswa + matriks izin (view/create/update/delete/approve/export) per modul.
- **Audit Log** lengkap dengan diff data lama/baru.

### B. Master Data
- Siswa, Guru/PTK, Kelas/Rombel, Jurusan, Mapel, Pengampu, Ruang, Slot Waktu.
- **Import Excel cerdas** (SheetJS) dengan preview & validasi per baris, template Excel bisa diunduh.
- **Ruang dengan geometri** (kapasitas, baris × kolom) untuk denah duduk visual.
- Data guru untuk honor (status kepegawaian, golongan, NPWP, rekening, ketersediaan, batas sesi harian).
- Akomodasi khusus siswa (tambahan waktu/ruang terpisah). Nama mapel aksara Arab (pesantren).

### C. Pra-Ujian & Penjadwalan
- **Event Wizard** & **🧠 Clone Event**.
- **Timeline/Gantt** kegiatan dengan PIC, progress, countdown.
- **Jadwal Builder drag & drop** (hari × slot × tingkat).
- **🧠 Conflict Radar**: bentrok ruang, pengawas dobel, siswa dobel, guru mengawas mapelnya sendiri, melebihi batas sesi.
- **🧠 Auto-Generate Jadwal** (greedy + constraint).
- **Kelayakan Peserta** (kehadiran, administrasi) → LAYAK / DITANGGUHKAN / DISPENSASI dengan alasan & audit.
- **🧠 Smart Seating**: urut absen, acak, silang tingkat, silang kelas + denah visual drag-to-swap.
- **🧠 Plotting Pengawas Fair-Load** + indikator keadilan + cadangan.
- **Kepanitiaan** (sumber SK Panitia).
- **Workflow Naskah Soal**: BELUM → DIKIRIM → REVIEW → REVISI → DISETUJUI → DIGANDAKAN, folder Drive per mapel, pengingat deadline.
- **🧠 Kalkulator Penggandaan** + label amplop.
- **🧠 Ujian Lisan (Syafahi)**: majelis penguji + antrean siswa.

### D. Pelaksanaan
- **🧠 Command Center Hari-H** (live status ruang, kehadiran, insiden).
- **📱 Mode Pengawas** (mobile-first).
- **Presensi scan QR kartu** (HMAC, anti kartu palsu) + input manual.
- **🧠 Offline Queue** untuk scan saat sinyal hilang.
- **Check-in pengawas** + saran pengganti dari cadangan.
- **Berita Acara Digital** + tanda tangan digital + PDF otomatis.
- **🧠 Chain-of-Custody Amplop** (scan ambil/kembali, deteksi selisih LJK).
- **Log Insiden** & **Ujian Susulan**.

### E. Pasca-Ujian & Penilaian
- Tracking koreksi, input nilai (grid/import), penguncian nilai.
- Remedial & pengayaan otomatis dari KKM/KKTP.
- **🧠 Analisis Butir Soal** (tingkat kesukaran, daya beda, pengecoh).
- Statistik & **insight otomatis**, legger, laporan pelaksanaan otomatis.
- **Ujian Lisan (Fase 11)**: template penilaian per mata uji (aspek, skala & predikat, bahasa blangko Arab/Inggris/Indonesia), Mode Penguji di HP (ketuk nilai 3–8 per aspek), pembagian aspek per penguji, rekap & koreksi ketua majelis, finalisasi → nilai akhir (rata-rata aspek, 1 desimal; 0–100 = ×10) masuk N_NILAI/legger + presensi, impor rekap Excel, 4 dokumen blangko syafahi.
- **Tur & Panduan Interaktif (Fase 12)**: sambutan pertama kali sesuai peran, tur pengenalan bersorot (spotlight) untuk menu/event aktif/pencarian/notifikasi/akun, tur singkat 9 halaman utama dengan petunjuk "baru di halaman ini?", panel **Langkah memulai** yang tercentang otomatis dari data, tombol Bantuan (?) di topbar untuk mengaktifkan ulang semuanya; status tur tersimpan per akun (`USERS.panduan_json`).
- **Ujian Lisan Bergiliran (Fase 13)**: peserta masuk ruang majelis per giliran 1–3 orang (bisa berbeda per majelis), jam rencana dari durasi & jeda, kalkulator kebutuhan majelis, putra & putri selalu dipisah (penguji sesama jenis diutamakan), **rotasi** dua mata uji lisan sehari tanpa bentrok (jeda pindah ruang ≥ 5 menit), antrean langsung (panggil, masuk, selesai, lewati, antre ulang) dengan perkiraan jam & keterlambatan, **layar ruang tunggu** publik, nomor giliran di portal siswa, Command Center, serta 3 dokumen (jadwal giliran pintu, slip antrean, rekap antrean harian).
- **Ujian Lisan sebagai Event Terpisah (Fase 14)**: event bermoda Lisan tidak memakai jadwal per tingkat, denah kursi, plotting pengawas, maupun naskah (menu tersebut disembunyikan). Alur: **pos ujian** tetap per mata uji × putra/putri (kode ruang A-01/B-01, 1–3 penguji, template penilaian) → **kelompok tetap** per putra/putri (peserta diurutkan per kelas lalu dibagikan bergiliran sehingga kelas tersebar merata; seret untuk memindah) → **rotasi harian** otomatis (pola Latin square: tiap kelompok menempuh tiap pos tepat sekali, tidak pernah di dua pos pada sesi yang sama; jumlah hari bebas ≥ minimum, kelebihan hari menjadi hari kosong yang tersebar; opsi 2 sesi & 2 mata uji per hari) → **penguji per pos per hari** (Ketua/Anggota, guru atau santri, otomatis sesuai jenis kelamin & pengampu, bisa diganti per hari; bentrok terdeteksi). Rotasi + penguji disinkronkan otomatis menjadi majelis (pos × hari × sesi) dan wadah nilai per mata uji, sehingga Mode Penguji, rekap/finalisasi, antrean (opsional), legger, analisis, portal ("Senin: Bahasa Arab, A-01, urutan ke-3"), dan honor (per peserta atau per hari) tetap berjalan. Dokumen baru: Kartu Ujian Lisan (kolom tanda tangan penguji, 2/4/8 per halaman, Indonesia/Inggris/Arab, QR opsional), Daftar Kelompok, Jadwal Rotasi per Pos, Papan Pintu Ruang (judul Arab, semboyan & penutup dapat diatur).
- **Pembagian Tugas (Fase 14, event lisan & tulis)**: tugas utama per hari (penguji/pengawas) + tugas lain yang dapat diatur sendiri (contoh: Nomerator & Konsumsi, Keamanan, Kebersihan, Dokumentasi, Piket Dapur, Jaga Malam), kebutuhan orang per hari, khusus putra/putri, boleh dirangkap; petugas dari guru, santri/siswa, atau nama lain; **isi otomatis** merata yang menghindari hari menguji/mengawas; rekap per orang; dokumen Pembagian Tugas (✓ per hari) & Rekap Tugas per Orang. Dicatat tanpa honor.

### F. Keuangan, Honorarium & RAB
- Master tarif honor (per sesi, naskah, review, LJK, panitia, transport) + % pajak.
- RAB builder + approval Bendahara → Ketua → Kepsek (verifikasi Ketua bisa dimatikan), usulan RAB dari data event, salin dari event lain.
- **🧠 Honor Auto-Calculate** dari data aktual + jejak bukti.
- Bruto → pajak → netto, transaksi & kuitansi terbilang, realisasi vs anggaran, daftar nominatif.

### G. Print Center & Dokumen
- Engine **HTML Print** (presisi mm) + **Google Docs Template Merge** (surat resmi editable).
- Kartu Ujian ber-QR, Daftar Hadir, Daftar Peserta Ruang, Denah, Label Meja, Jadwal, Jadwal Pengawas, SK Panitia, Surat Tugas, Undangan, Berita Acara, Label Amplop, Daftar Nominatif Honor, Kuitansi, Rekap Nilai/Legger, Laporan Pelaksanaan, Tata Tertib Peserta & Pengawas (teks dapat diatur), Lembar Jawaban Ujian (kosong / per peserta ber-QR).
- **🧠 Verifikasi keaslian publik** `?verify=TOKEN`.

### H. Fitur Cerdas Lintas Modul
- **🎯 Exam Readiness Score** (0–100%) + checklist.
- Command Palette (Ctrl+K), notifikasi email otomatis, sinkron Google Calendar, Portal Siswa/Wali, Job Queue, Recycle Bin, Snapshot Backup.
- **🧠 Pengingat harian otomatis** (pengawas H-1, deadline naskah & koreksi, timeline), unduh jadwal **.ics**, **Kesehatan Sistem** (kapasitas sel, migrasi kolom, kuota), ekspor data sekolah, panduan pengguna di dalam aplikasi, menu **Siapkan Database Produksi**.

---

## 3. Skema Database (52 sheet)

Konvensi: 🔑 PK (format `PREFIX-XXXXXXXX`), 🔗 FK. Tipe: `STR INT NUM BOOL DATE DATETIME ENUM CSV JSON FILE`.
Kolom standar di tabel data: `created_at, created_by, updated_at, updated_by, is_deleted`.
Definisi kolom lengkap (beserta daftar ENUM) ada di **Config.gs → SCHEMA_RAW**, yang menjadi single source of truth.

| Grup | Sheet |
|---|---|
| Sistem & Konfigurasi (13) | CFG_SEKOLAH, CFG_TAHUN_AJARAN, CFG_PERIODE, CFG_JENIS_UJIAN, CFG_PENGATURAN, CFG_TEMPLATE_DOKUMEN, USERS, ROLE_PERMISSION, SYS_AUDIT_LOG, SYS_AKSES_AGEN, SYS_COUNTER, SYS_JOBS, SYS_NOTIFIKASI |
| Master Data (8) | M_GURU, M_JURUSAN, M_KELAS, M_SISWA, M_MAPEL, M_PENGAMPU, M_RUANG, M_SLOT_WAKTU |
| Event & Pra-Ujian (15) | U_EVENT, U_TIMELINE, U_KEPANITIAAN, U_JADWAL, U_RUANG_EVENT, U_PESERTA, U_PENGAWAS, U_NASKAH, U_LISAN_MAJELIS, U_LISAN_GILIRAN, L_POS, L_KELOMPOK, L_ROTASI, U_TUGAS, U_PENUGASAN |
| Pelaksanaan (5) | X_AMPLOP, X_PRESENSI, X_BERITA_ACARA, X_INSIDEN, X_SUSULAN |
| Penilaian (6) | N_KOREKSI, N_NILAI, N_ANALISIS_BUTIR, N_LISAN, L_TEMPLATE, L_KOMPONEN |
| Keuangan (4) | K_TARIF, K_RAB, K_HONOR, K_TRANSAKSI |
| Dokumen (1) | D_ARSIP |

Penyesuaian kecil saat implementasi:
- Fase 16 (v3.2.0): sheet `SYS_AKSES_AGEN` (kode akses agen AI: `kode_hash` = HMAC kode, `kode_hint` 4 karakter terakhir, `modul_csv`, `samarkan`, `sekali_pakai`, `berlaku_hingga`, statistik login, `dicabut_at/oleh`). Kode asli tidak pernah disimpan. Sesi agen berperan `AGEN_AI` (bukan baris USERS), izin hanya `view` pada modul yang dicentang, hanya endpoint di daftar `AGEN_ROUTES`, dan `DB.setReadOnly()` menolak semua penulisan sheet kecuali `SYS_AUDIT_LOG` selama permintaan agen. Respons agen dibersihkan dari hash/salt/token dan disamarkan (opsional). Aksi audit baru `VIEW`.
- Fase 14 (v3.0.0): sheet `L_POS` (pos ujian: mapel, putra/putri, kode ruang, jumlah penguji, template), `L_KELOMPOK` (kelompok tetap + urutan anggota), `L_ROTASI` (tanggal × sesi × pos → kelompok), `U_TUGAS` (jenis tugas lain, kebutuhan per hari, putra/putri, boleh rangkap), `U_PENUGASAN` (penguji per pos per hari dengan peran Ketua/Anggota, dan petugas tugas lain; rujukan guru/santri/nama lain). Kolom baru: `U_EVENT.lisan_cfg_json` (penanda event lisan Fase 14 + pengaturan hari, sesi, giliran, antrean, sebutan putra/putri, papan pintu, kartu, mode honor), `U_LISAN_MAJELIS.pos_id/kelompok_id/tanggal/sesi/jam_mulai/jam_selesai`. Wadah nilai = baris `U_JADWAL` moda LISAN **tanpa tingkat**, satu per mata uji (diikuti semua peserta event). Event lisan lama (tanpa `lisan_cfg_json`) tetap memakai cara Fase 11–13; jadwal lisan **baru** di event tulis tidak lagi diizinkan.
- Fase 15 (v3.1.0): kolom `M_MAPEL.kesukaran` (RINGAN/SEDANG/BERAT, kosong = Sedang) & `M_MAPEL.non_tulis` (mapel tidak pernah diujikan tulis); `U_EVENT.mapel_nonaktif_csv` (mapel yang tidak diujikan tulis pada event tertentu) & `U_EVENT.pisah_jk` (ruang putra/putri terpisah); `U_RUANG_EVENT.jk_khusus` (kunci ruang L/P). Generator jadwal menimbang bobot kesukaran (1/2/3): mapel berat ditempatkan lebih dulu, ke hari dengan mapel berat paling sedikit, di sesi paling pagi; mapel lain ke hari dengan skor beban terkecil. Conflict Radar: `BERAT_SEHARI`, `MAPEL_NON_TULIS`. Smart Seating membagi ruang menjadi ruang putra & putri (titik potong yang meminimalkan peserta tanpa kursi, menghormati kunci ruang), lalu menjalankan pola silang di dalam masing-masing kelompok.
- v2.3.1: kolom `U_EVENT.hari_minggu` (opsi "Ujian juga dilaksanakan pada hari Minggu"): Minggu dihitung sebagai hari ujian, bisa diisi jadwal dengan semua slot waktu, tidak memicu peringatan radar, ikut saat event disalin.
- Fase 13: sheet `U_LISAN_GILIRAN` (nomor giliran, posisi antrean, peserta, jam rencana, status MENUNGGU/DIPANGGIL/BERLANGSUNG/SELESAI/DILEWATI, stempel waktu). Kolom baru: `U_JADWAL.lisan_per_giliran/lisan_menit/lisan_jeda/lisan_urutan/lisan_rotasi_id`, `U_LISAN_MAJELIS.jk/per_giliran/menit_giliran`, `U_EVENT.lisan_layar_token`.
- Fase 12: kolom `USERS.panduan_json` (status sambutan, tur yang selesai/dilewati, kartu Langkah memulai disembunyikan, penanda atur ulang). Tanpa sheet baru (tetap 45 sheet).
- Fase 11: `N_LISAN` (nilai aspek per penguji; baris `penguji_id = *` = rekap ketua: kehadiran & koreksi), `L_TEMPLATE` & `L_KOMPONEN` (template & aspek). Kolom baru: `U_JADWAL.lisan_template_id`, `U_LISAN_MAJELIS.ketua_guru_id/aspek_json/status_nilai/final_at/final_by`, `N_NILAI.nilai_skala/rincian_json`. Modul hak akses baru `lisan`.
- Fase 10: `U_JADWAL` diberi kolom `cal_event_id` (ID acara Google Calendar); pengaturan sistem global (backup, status trigger, waktu pengingat terakhir) disimpan di Script Properties.
- `CFG_PENGATURAN` memakai PK `pengaturan_id` (+ kolom `key`), agar satu key bisa berbeda per sekolah.
- Semua tabel tenant (termasuk CFG_PERIODE, U_TIMELINE, U_JADWAL, dst.) diberi kolom `sekolah_id` untuk filter cepat.
- `SYS_AUDIT_LOG` diberi kolom `keterangan`; `SYS_JOBS`/`SYS_NOTIFIKASI` diberi `sekolah_id`.

### Relasi Inti
```
CFG_SEKOLAH ─┬─< CFG_TAHUN_AJARAN ─< CFG_PERIODE
             ├─< M_GURU, M_SISWA, M_MAPEL, M_RUANG, M_KELAS, USERS
             └─< U_EVENT ─┬─< U_JADWAL ─┬─< U_NASKAH, X_AMPLOP, N_KOREKSI
                          │             ├─< X_PRESENSI >─ U_PESERTA >─ M_SISWA
                          │             └─< X_BERITA_ACARA, X_INSIDEN
                          ├─< U_PESERTA >─ M_RUANG
                          ├─< U_PENGAWAS >─ M_GURU
                          ├─< U_KEPANITIAAN, U_TIMELINE
                          ├─< N_NILAI ─ N_ANALISIS_BUTIR
                          └─< K_RAB, K_HONOR >─ K_TARIF, K_TRANSAKSI
```

### Struktur Google Drive (otomatis)
```
📁 SIAGA Ujian/
 └─ 📁 {Nama Sekolah}/
     ├─ 📁 _Aset (logo, ttd, stempel, foto siswa)
     └─ 📁 {TA}/{Nama Event}/ 01_Naskah · 02_Kartu & Daftar Hadir · 03_Berita Acara · 04_Keuangan · 05_Laporan
```

---

## 4. Arsitektur & Tech Stack

```
[Browser SPA]  Alpine.js stores ─ Router ─ Komponen UI
      │  API.call('dashboard.summary', payload) → google.script.run
      ▼
[Code.gs] apiRouter(action, payload, token)
      │  ① validasi session  ② cek RBAC  ③ sanitasi  ④ JSON-safe response
      ▼
[Service Layer] Svc_*.gs
      ▼
[DB.gs Repository] all · find · insert · bulkInsert · update · updateMany · softDelete
      │  memo per eksekusi · CacheService ber-chunk · LockService · ID generator · auto-expand baris
      ▼
[Google Sheets]  +  [Drive / Docs / Mail / Calendar]
```
Format respons: `{ success, data, message, code }`.

### Struktur File (status per fase)
```
Code.gs            → doGet, include(), apiRouter, App (bootstrap/switch)      [F1]
Config.gs          → APP, ENUMS, ISTILAH, MODULES, SCHEMA_RAW (52 sheet), template lisan bawaan [F1→F16]
Svc_Agen.gs        → Akses agen AI hanya-baca: kode akses, login tanpa password, daftar endpoint baca, penyamaran, audit [F16]
Utils.gs           → tanggal, uid, hash, HMAC, terbilang, romawi, pola nomor  [F1]
DB.gs              → repository generik Sheets                              [F1]
Auth.gs            → login, hash+salt, session, rate limit, RBAC            [F1]
Setup.gs           → setupDatabase, resetDatabase, setupDriveFolders, menu  [F1]
Seed.gs            → dummy data 2 sekolah                                   [F1]
Svc_Config.gs      → Settings, Assets, Provisioner, Konfig, Pengguna, AuditLog [F1→F2]
Svc_Dashboard.gs   → KPI, readiness score, chart, timeline, aktivitas       [F1]
Svc_Master.gs      → MASTER_DEF 7 entitas, CRUD, guard relasi, import/ekspor, pengampu [F3]
Svc_Event.gs       → EventSvc (wizard, clone, siklus status), Timeline, Jadwal (builder, Conflict Radar, generator) [F4]
Svc_Peserta.gs     → Peserta (sinkron, nomor, kelayakan + impor), RuangEvt, Smart Seating [F5]
Svc_Scheduler.gs   → PengawasSvc (fair-load), Panitia, Lisan (majelis)      [F5]
Svc_Naskah.gs      → naskah: penugasan, berkas privat, alur review, penggandaan [F5]
Lib_QR.gs          → generator QR server-side (qrcode-generator, MIT) — tanpa layanan luar [F6]
Svc_Document.gs    → katalog dokumen, 33 template HTML (Daftar Nominatif, Kuitansi, Tata Tertib Peserta/Pengawas, LJK di F9; 4 blangko ujian lisan di F11; jadwal giliran, slip antrean & rekap antrean di F13; kartu lisan, daftar kelompok, rotasi, papan pintu, pembagian & rekap tugas di F14), merge Google Docs, nomor surat, arsip PDF, verifikasi QR [F6]
Svc_Execution.gs   → Command Center, Mode Pengawas, sinkron presensi offline, check-in & pengganti, amplop, BA digital, insiden, susulan [F7]
Svc_Grading.gs     → tracking koreksi, nilai (PG otomatis dari kunci), impor, kunci nilai, remedial & pengayaan, analisis butir, insight, legger, ringkasan laporan [F8]
Svc_Finance.gs     → tarif honor, RAB (persetujuan berjenjang, usulan dari data, salin, realisasi), honor otomatis + bukti, pajak NPWP, bayar → kuitansi, buku kas [F9]
Svc_Notify.gs      → notifikasi + email (antrean), job queue bertahap, pengingat harian, Google Calendar & .ics, trigger [F10]
Svc_System.gs      → backup database (retensi), ekspor data sekolah, Recycle Bin, kesehatan sistem [F10]
Svc_Antrean.gs     → giliran ujian lisan, penyusun rotasi tanpa bentrok, antrean langsung, layar ruang tunggu, info portal & Command Center [F13]
Svc_LisanMode.gs   → event ujian lisan terpisah: pos, kelompok merata, rotasi Latin square (hari fleksibel), penguji per hari, sinkron ke majelis & wadah nilai, portal [F14]
Svc_Tugas.gs       → pembagian tugas: tugas utama per hari, tugas lain kustom, isi otomatis merata, rekap per orang [F14]
Svc_DocLisanMode.gs→ dokumen kartu ujian lisan, daftar kelompok, jadwal rotasi per pos, papan pintu, pembagian & rekap tugas [F14]
Svc_Panduan.gs     → status tur per pengguna & daftar Langkah memulai (dihitung dari data) [F12]
Svc_Lisan.gs       → template penilaian lisan, Mode Penguji, rekap & finalisasi ketua majelis, hasil, impor, data blangko [F11]
Svc_Portal.gs      → portal siswa & wali publik (NIS/NISN + tgl lahir, token bertanda tangan, rate limit) [F10]
Index.html         → shell SPA                                              [F1]
Stylesheet.html    → design tokens, dark mode, komponen, print              [F1]
JavaScript.html    → API, stores, router, menu, helper UI, command palette  [F1]
View_Auth.html     → login & panduan setup                                  [F1]
View_Dashboard.html→ dashboard                                              [F1]
View_Config.html   → profil & kop, daftar sekolah, TA, jenis ujian, pengaturan [F2]
View_Pengguna.html → pengguna, matriks hak akses, audit log                 [F2]
View_Master.html   → siswa, guru, kelas & jurusan, mapel & pengampu, ruang & slot [F3]
View_Event.html    → daftar event, Event Wizard, salin, detail + siklus + Gantt timeline [F4]
View_Jadwal.html   → jadwal builder drag & drop, palet mapel, Conflict Radar, generator [F4]
View_Peserta.html  → peserta, kelayakan, penomoran, ruang, Smart Seating, denah interaktif [F5]
View_Pengawas.html → matriks pengawas, beban guru, majelis lisan, kepanitiaan [F5]
View_Naskah.html   → pipeline naskah, detail & berkas, kunci PG, penggandaan [F5]
View_Print.html    → Print Center (katalog, opsi, pratinjau, cetak, arsip PDF) & Arsip Dokumen [F6]
View_Public.html   → halaman publik verifikasi QR (?v=token), tanpa login   [F6]
View_Pelaksanaan.html → Command Center & Mode Pengawas (scan QR, antrean offline, tanda tangan) [F7]
View_BeritaAcara.html → rekap, verifikasi & buka kembali berita acara       [F7]
View_Insiden.html  → log insiden, ujian susulan (jadwal otomatis), amplop naskah [F7]
View_Nilai.html    → tracking koreksi, input nilai grid & impor, remedial & pengayaan [F8]
View_Analisis.html → statistik, histogram, analisis butir, KR-20, insight   [F8]
View_Laporan.html  → legger nilai & laporan pelaksanaan otomatis            [F8]
View_Keuangan.html → RAB (anggaran, realisasi, tarif), honorarium, kas & kuitansi [F9]
View_Sistem.html   → Notifikasi & Otomatisasi (trigger, email, pengingat, kalender, portal, antrean), Backup & Pemulihan, Semua Notifikasi [F10]
View_Panduan.html  → panduan pengguna: mulai cepat per peran, alur kerja, topik per menu, tanya jawab [F10]
View_Layar.html    → layar ruang tunggu ujian lisan (publik, ?layar=token) [F13]
View_Tur.html      → sambutan, mesin tur bersorot, tur per halaman, petunjuk halaman, panel Langkah memulai [F12]
View_Lisan.html    → Ujian Lisan (ringkasan, penilaian penguji, rekap majelis, hasil & impor) dan Template Ujian Lisan [F11]
View_LisanMode.html→ Persiapan Lisan (pengaturan, pos & penguji, kelompok seret-lepas, rotasi harian & penguji per sel, cetak) [F14]
View_Tugas.html    → Pembagian Tugas (tugas lain & petugas per hari, isi otomatis, tugas utama, rekap per orang) [F14]
View_Portal.html   → halaman publik portal siswa & wali (?portal=ID_SEKOLAH), tanpa pustaka luar [F10]
```

### Library CDN
Tailwind CSS (Play CDN) · Alpine.js 3 · SweetAlert2 · Chart.js 4 · Day.js (locale id) · Lucide Icons · Plus Jakarta Sans.
Ditambahkan saat fasenya tiba: SheetJS (F3; drag & drop F4 memakai HTML5 native tanpa pustaka tambahan), QR dibuat di server dengan pustaka tertanam `Lib_QR.gs` (F6, tanpa CDN/layanan luar), html5-qrcode 2.3.8 dimuat saat pemindai dibuka (F7; tanda tangan digital memakai kanvas bawaan tanpa pustaka).

### Keamanan & Performa
- Password SHA-256 + salt (100 iterasi), session token di CacheService (sliding 6 jam), rate limit login (5x → kunci 5 menit).
- RBAC dicek di server. Fungsi setup/reset hanya bisa dijalankan pemilik skrip.
- Token QR ditandatangani HMAC (secret di Script Properties).
- Pencegahan formula injection (`= + - @`).
- Kolom teks berformat plain text (NISN/NIP/no HP dengan angka 0 di depan aman).
- Batch `getValues/setValues`, cache ber-chunk, job queue untuk proses > 6 menit.
- Portal siswa: token sesi ber-HMAC (berlaku 12 jam), kunci 15 menit setelah 5 kali salah, nilai hanya tampil bila event Selesai & nilai dikunci; portal tertutup secara default.
- Backup database terjadwal + retensi, Recycle Bin dengan cek bentrok kunci unik, Kesehatan Sistem memantau batas 10 juta sel & kolom yang belum dimigrasi.

---

## 5. Roadmap

| Fase | Cakupan | Status |
|---|---|---|
| 1 | Fondasi & Auto-Setup: schema 42 sheet, setupDatabase + dummy data, DB layer, Auth & RBAC, shell SPA, login, dashboard (KPI, readiness, chart) | ✅ Dibangun |
| 2 | Konfigurasi Dinamis: profil + upload aset, Kop Builder, TA/periode, jenis ujian, pengaturan & istilah, user, RBAC matrix, audit log | ✅ Dibangun |
| 3 | Master Data: data-table & form generik, CRUD semua master, import/export Excel, foto | ✅ Dibangun |
| 4 | Event & Penjadwalan: wizard, clone, lifecycle, timeline, jadwal drag & drop, conflict radar, auto-generate | ✅ Dibangun |
| 5 | Peserta, Ruang, Pengawas & Naskah: kelayakan, nomor peserta, smart seating, plotting fair-load, kepanitiaan, naskah, penggandaan, majelis lisan | ✅ Dibangun |
| 6 | Print Center & Document Engine: kartu QR, daftar hadir, denah, label, SK, surat tugas, amplop, Docs merge, verifikasi | ✅ Dibangun |
| 7 | Pelaksanaan: command center, mode pengawas, scan + offline queue, BA digital, amplop, insiden, susulan | ✅ Dibangun |
| 8 | Pasca-Ujian: koreksi, nilai, remedial, analisis butir, insight, legger, laporan | ✅ Dibangun |
| 9 | Keuangan: tarif, RAB, honor otomatis, pajak, transaksi, kuitansi, realisasi | ✅ Dibangun |
| 10 | Smart Features & Hardening: notifikasi, kalender, portal siswa, job queue, backup, performa, panduan | ✅ Dibangun |
| 11 | Ujian Lisan: template penilaian, Mode Penguji, rekap & finalisasi ketua majelis, blangko syafahi (Arab/Inggris), integrasi nilai, honor & pengingat | ✅ Dibangun |
| 12 | Tur & Panduan Interaktif: sambutan per peran, tur pengenalan bersorot, tur per halaman, Langkah memulai otomatis, tombol Bantuan | ✅ Dibangun |
| 13 | Ujian Lisan Bergiliran: giliran 1–3 orang, putra/putri terpisah, rotasi dua mapel tanpa bentrok, antrean langsung, layar tunggu, slip & jadwal giliran | ✅ Dibangun |
| 14 | Ujian Lisan sebagai Event Terpisah & Pembagian Tugas: pos tetap, kelompok merata, rotasi harian hari fleksibel, penguji 1–3 per pos per hari, kartu ujian lisan, papan pintu, pembagian tugas penguji/pengawas & piket | ✅ Dibangun |
| 15 | Jadwal Seimbang & Ruang Putra/Putri: tingkat kesukaran mapel, mapel tanpa ujian tulis, pemisahan putra/putri per ruang | ✅ Dibangun |
| 16 | Akses Agen AI Hanya-Baca: kode akses tanpa username/password, formulir kode aman, sesi hanya-baca berlapis, penyamaran data pribadi, audit tiap permintaan, cabut seketika | ✅ Dibangun |
