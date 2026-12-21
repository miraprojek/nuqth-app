# CBT An Naba — Dokumen Sistem & Skema

> **Tujuan dokumen:** acuan untuk membangun/memperbarui modul **CBT (Computer Based Test)** di **NUQTH APP**.
> Isinya diambil dari kode final CBT An Naba (Google Apps Script + Google Sheets, 21 file `.gs` + 21 file `.html`).
> Bagian 1–11 menjelaskan **perilaku dan aturan bisnis** (harus dipertahankan). Bagian 12 berisi **panduan migrasi** ke arsitektur NUQTH (multi-pondok, subdomain, MCP).

| Item | Nilai |
|---|---|
| Nama modul | CBT An Naba (Ujian Online CAT/CBT) |
| Versi sumber | 1.0 + fitur sesi bergiliran + koreksi esai otomatis + perbaikan API key Gemini |
| Platform asal | Google Apps Script (web app) + Google Sheets (database) + Google Drive (file) |
| Zona waktu | `Asia/Jakarta` |
| Kapasitas rancangan | maks. 30 siswa per sesi per ruang; banyak ruang & sesi paralel |
| Tanggal dokumen | 21 Desember 2026 |

---

## Daftar Isi

1. [Ringkasan Fitur](#1-ringkasan-fitur)
2. [Peran & Hak Akses](#2-peran--hak-akses)
3. [Arsitektur Sistem Asal](#3-arsitektur-sistem-asal)
4. [Skema Database](#4-skema-database)
5. [Format Data JSON](#5-format-data-json)
6. [Daftar API (Route)](#6-daftar-api-route)
7. [Alur Bisnis Utama](#7-alur-bisnis-utama)
8. [Aturan Penilaian](#8-aturan-penilaian)
9. [Koreksi Esai Otomatis](#9-koreksi-esai-otomatis)
10. [Analisis Butir Soal](#10-analisis-butir-soal)
11. [Keamanan & Anti-Curang](#11-keamanan--anti-curang)
12. [Panduan Migrasi ke NUQTH APP](#12-panduan-migrasi-ke-nuqth-app)
13. [Lampiran](#13-lampiran)

---

## 1. Ringkasan Fitur

| Kelompok | Fitur |
|---|---|
| Master data | Pengguna (Admin/Guru/Pengawas), Kelas, Ruang, Mapel (dengan arah teks LTR/RTL), Siswa (foto, QR token, impor Excel), Pengaturan lembaga & logo |
| Bank soal | Bank per mapel; 5 tipe soal (PG, PGK, BS, JODOH, ESAI); editor rich text (Quill) dengan teks Arab RTL; gambar soal; bobot, mode skor parsial/mutlak, level kognitif C1–C6, pembahasan; impor Excel; duplikat bank/soal; **bank terkunci setelah dikerjakan siswa** |
| Jadwal ujian | Tanggal, jam, durasi, batas telat, jumlah soal tampil, acak soal/opsi, token, tampilkan nilai, izinkan cetak, maks. pelanggaran; **sesi bergiliran** (maks. 6 sesi/jadwal); penugasan pengawas per ruang; **cek bentrok per sesi** untuk kelas yang sama |
| Kartu & kehadiran | Kartu peserta dengan QR; scan QR/ketik no. peserta/NIS (kamera atau scanner USB); status HADIR/IZIN/SAKIT/ALPA; peringatan beda ruang/sesi; aksi massal |
| Pengerjaan ujian | Token 6 karakter berganti otomatis; navigasi nomor soal; tanda ragu-ragu; autosave lokal + sinkron berkala ke server; timer dari jam server; lanjut di perangkat sama tanpa token; anti-curang 3 peringatan → kumpul paksa |
| Monitoring | Status real-time per peserta; aksi KUNCI, BUKA (+menit), TAMBAH_WAKTU, HAPUS_PERINGATAN, RESET_LOGIN, KUMPULKAN, HAPUS_SESI; pemicu otomatis menutup sesi kedaluwarsa tiap 5 menit |
| Koreksi | Koreksi uraian manual; nilai 0 otomatis untuk jawaban kosong; **saran skor otomatis** (kata kunci + AI Gemini opsional) yang harus disetujui guru; umumkan/sembunyikan nilai |
| Analisis & laporan | Tingkat kesukaran (P), daya pembeda (D), efektivitas pengecoh, alfa Cronbach; rekap nilai per ujian; leger nilai per kelas; ekspor Excel; cetak |
| UI | Mode gelap, responsif, font Plus Jakarta Sans + Amiri (Arab) |

---

## 2. Peran & Hak Akses

| Peran | Cara login | Hak akses |
|---|---|---|
| **ADMIN** | username + password | Semua fitur, termasuk pengguna, siswa, pengaturan, API key AI, `HAPUS_SESI` |
| **GURU** | username + password | Bank soal **miliknya** + bank **mapel yang ia ampu** (`Users.mapel_ids`); jadwal; sesi; koreksi; analisis; laporan; kehadiran & monitoring untuk jadwal mapelnya atau yang ia jaga |
| **PENGAWAS** | username + password | Kehadiran, token, dan monitoring **hanya** untuk jadwal/ruang yang ditugaskan (`Tugas_Pengawas`) |
| **SISWA** | **nomor peserta atau NIS** + password | Dashboard, ikut ujian kelasnya, lihat hasil bila diumumkan, cetak bukti bila diizinkan. **Satu perangkat aktif** |

Aturan login:
- 5× salah password → akun dikunci 5 menit.
- Sesi login berlaku 6 jam (`sesi_login_jam`), diperpanjang selama dipakai.
- Menonaktifkan akun / reset login oleh pengawas → semua sesi orang itu dicabut (`Auth_revokeSessionsFor`).

---

## 3. Arsitektur Sistem Asal

```
Browser (SPA: Bootstrap 5.3, SweetAlert2, Chart.js, Quill 2, SheetJS,
         qrcode-generator, html5-qrcode, jsQR)
   │  google.script.run.api(action, payload, token)   ← SATU pintu
   ▼
Code.gs  api() → ROUTES_()  → cek sesi & role → svc_xxx(payload, session)
   │                                   └─ selalu balas { ok, data } | { ok:false, error, code }
   ▼
Lapisan layanan (MasterData, Siswa, BankSoal, Jadwal, Sesi, Kehadiran,
                 Ujian, Scoring, Monitoring, Koreksi, EsaiOtomatis,
                 Analisis, Laporan, Dashboard)
   ▼
DB.gs (Sheets ORM ringan): kolom berdasar nama header, cast tipe,
       LockService (withLock), CacheService (cache tabel master),
       TextFinder (cari baris), sanitasi formula injection
   ▼
Google Sheets (17 tabel)   +   Google Drive (foto, gambar soal, logo, ekspor)
                           +   Script Properties (PEPPER, API key Gemini)
```

**Kode error standar** (`code`): `VALIDATION`, `NOT_FOUND`, `FORBIDDEN`, `SESSION_EXPIRED`, `CONFLICT`, `LOCKED`, `IN_USE`, `TOKEN`, `NOT_OPEN`, `LATE`, `FINISHED`, `SCHEMA`, `SERVER_ERROR`.

**Konvensi ID:** prefix + acak, mis. `USR…`, `SIS…`, `SOL…` (lihat kolom *Prefix* di bawah).

---

## 4. Skema Database

### 4.1 Konvensi

- Kolom pertama = **primary key**.
- Akhiran tipe di skema: `:n` angka, `:b` boolean, `:a` daftar (disimpan CSV `"K1,K2"`).
- Kolom berakhiran `_json` disimpan sebagai JSON string, otomatis di-parse.
- Waktu disimpan sebagai teks `yyyy-MM-dd HH:mm:ss` (WIB).

### 4.2 Diagram relasi

```mermaid
erDiagram
  Users ||--o{ Bank_Soal : "guru_id"
  Mapel ||--o{ Bank_Soal : "mapel_id"
  Bank_Soal ||--o{ Soal : "bank_id"
  Kelas ||--o{ Siswa : "kelas_id"
  Ruang ||--o{ Siswa : "ruang_id"
  Bank_Soal ||--o{ Jadwal : "bank_id"
  Mapel ||--o{ Jadwal : "mapel_id"
  Jadwal ||--o{ Pembagian_Sesi : "jadwal_id"
  Siswa ||--o{ Pembagian_Sesi : "siswa_id"
  Jadwal ||--o{ Tugas_Pengawas : "jadwal_id"
  Ruang ||--o{ Tugas_Pengawas : "ruang_id"
  Users ||--o{ Tugas_Pengawas : "pengawas_id"
  Jadwal ||--o{ Sesi_Ujian : "jadwal_id"
  Siswa ||--o{ Sesi_Ujian : "siswa_id"
  Jadwal ||--o{ Kehadiran : "jadwal_id"
  Siswa ||--o{ Kehadiran : "siswa_id"
  Sesi_Ujian ||--o{ Log_Pelanggaran : "sesi_id"
  Sesi_Ujian ||--o{ Jawaban_Detail : "sesi_id"
  Soal ||--o{ Jawaban_Detail : "soal_id"
  Jadwal ||--o{ Analisis_Butir : "jadwal_id"
  Soal ||--o{ Analisis_Butir : "soal_id"
```

> `Jadwal.kelas_ids` adalah relasi banyak-ke-banyak Jadwal ↔ Kelas yang disimpan sebagai daftar. Di database relasional sebaiknya dipecah menjadi tabel `jadwal_kelas`.

### 4.3 Tabel

#### Config — pengaturan (PK `key`, tanpa prefix, di-cache)
| Kolom | Tipe | Keterangan |
|---|---|---|
| key | teks | nama pengaturan |
| value | teks | nilai |
| keterangan | teks | penjelasan |

Nilai default:

| key | default | arti |
|---|---|---|
| nama_aplikasi | CBT An Naba | judul aplikasi |
| nama_sekolah | PONPES AN NABA AL-ISLAMIYYAH | kop kartu & laporan |
| alamat_sekolah | Bogor, Jawa Barat | kop cetak |
| kepala_sekolah | | nama kepala/mudir |
| tahun_ajaran | 2026/2027 | |
| semester | Ganjil | Ganjil/Genap |
| logo_file_id | | file logo |
| default_durasi_menit | 90 | |
| default_batas_telat_menit | 15 | |
| default_max_pelanggaran | 3 | peringatan sebelum kumpul paksa |
| default_tampilkan_nilai | FALSE | |
| token_interval_menit | 15 | pergantian token (min. 5) |
| sync_interval_detik | 30 | sinkron jawaban |
| gemini_model | gemini-2.5-flash | model AI esai |
| sesi_login_jam | 6 | masa sesi login |
| folder_*_id | | folder Drive (diisi setup) |

#### Users — staf (prefix `USR`, di-cache)
| Kolom | Tipe | Keterangan |
|---|---|---|
| user_id | teks PK | |
| username | teks unik | |
| password_hash, salt | teks | SHA-256 + salt + PEPPER, 25 iterasi |
| nama | teks | |
| role | enum | `ADMIN` `GURU` `PENGAWAS` |
| mapel_ids | daftar | mapel yang diampu (guru) |
| no_hp | teks | |
| status | enum | `AKTIF` `NONAKTIF` |
| last_login, created_at, updated_at | waktu | |

#### Kelas (prefix `KLS`, di-cache)
`kelas_id` PK · `nama_kelas` · `tingkat` · `wali_kelas_id` (→ Users) · `created_at`

#### Ruang (prefix `RNG`, di-cache)
`ruang_id` PK · `nama_ruang` · `kapasitas:n` · `keterangan` · `created_at`

#### Mapel (prefix `MPL`, di-cache)
`mapel_id` PK · `kode_mapel` · `nama_mapel` · `guru_ids:a` · `arah_teks` (`LTR`/`RTL`, default arah soal) · `created_at`

#### Siswa (prefix `SIS`)
| Kolom | Tipe | Keterangan |
|---|---|---|
| siswa_id | teks PK | |
| nis | teks unik | wajib |
| nisn | teks | |
| no_peserta | teks unik | dipakai login & kartu |
| nama | teks | |
| jk | enum | `L` `P` |
| kelas_id | FK Kelas | |
| ruang_id | FK Ruang | ruang ujian default |
| password_hash, salt | teks | |
| foto_file_id | teks | file foto |
| qr_token | teks acak | isi QR kartu (tanpa data pribadi), bisa diganti |
| status | enum | `AKTIF` `NONAKTIF` |
| created_at, updated_at | waktu | |

#### Bank_Soal (prefix `BNK`, di-cache)
`bank_id` PK · `mapel_id` · `nama_bank` · `tingkat` · `guru_id` (pemilik) · `jumlah_soal:n` · `status` · `created_at` · `updated_at`

> `updated_at` bank dipakai sebagai versi cache paket soal — setiap perubahan soal wajib memperbarui `updated_at` bank.

#### Soal (prefix `SOL`)
| Kolom | Tipe | Keterangan |
|---|---|---|
| soal_id | teks PK | |
| bank_id | FK | |
| nomor | angka | urutan di bank |
| tipe | enum | `PG` `PGK` `BS` `JODOH` `ESAI` |
| pertanyaan_html | HTML | sudah disanitasi |
| opsi_json | JSON | lihat §5.1 |
| kunci_json | JSON | lihat §5.1 — **tidak pernah dikirim ke siswa** |
| bobot | angka | 0 < bobot ≤ 100; default PG 1, ESAI 5 (impor) |
| mode_skor | enum | `PARSIAL` / `MUTLAK` (hanya PGK, BS, JODOH) |
| level_kognitif | enum | `C1`–`C6` atau kosong |
| arah_teks | enum | `LTR` / `RTL` |
| pembahasan | HTML | |
| created_at, updated_at | waktu | |

#### Jadwal (prefix `JDW`, di-cache)
| Kolom | Tipe | Keterangan |
|---|---|---|
| jadwal_id | teks PK | |
| nama_ujian | teks | |
| bank_id, mapel_id | FK | |
| kelas_ids | daftar | kelas peserta |
| tanggal | `yyyy-MM-dd` | |
| jam_mulai | `HH:mm` | jam sesi 1 |
| batas_telat_menit | angka | |
| durasi_menit | angka | |
| jumlah_soal_tampil | angka | 0 = semua |
| acak_soal, acak_opsi | boolean | |
| pakai_token | boolean | |
| tampilkan_nilai | boolean | juga diubah lewat "umumkan nilai" |
| izinkan_cetak | boolean | siswa boleh cetak bukti |
| max_pelanggaran | angka | default 3 |
| status | enum | `DRAFT` / `AKTIF` (keadaan waktu dihitung, lihat §7.3) |
| created_by, created_at, updated_at | | |
| sesi_json | JSON | `[{ "jam_mulai": "07:30" }, …]`; kosong/1 item = 1 sesi |

#### Pembagian_Sesi (prefix `PBS`)
`pembagian_id` PK · `jadwal_id` · `siswa_id` · `sesi_ke:n` · `updated_at`
> Siswa tanpa baris di sini dianggap **sesi 1**.

#### Tugas_Pengawas (prefix `TGS`, di-cache)
`tugas_id` PK · `jadwal_id` · `ruang_id` · `pengawas_id` · `created_at`

#### Sesi_Ujian — satu baris per siswa per jadwal (prefix `SES`)
| Kolom | Tipe | Keterangan |
|---|---|---|
| sesi_id | teks PK | |
| jadwal_id, siswa_id | FK | **unik bersama** |
| status | enum | `MENGERJAKAN` `DIKUNCI` `SELESAI` `DIKICK` |
| waktu_mulai | waktu | |
| deadline | waktu | `min(mulai + durasi, akhir jendela sesi)`, bisa ditambah pengawas |
| waktu_selesai | waktu | |
| urutan_soal_json | JSON | lihat §5.2 |
| jawaban_json | JSON | lihat §5.3 |
| ragu_json | JSON | `{ soal_id: true }` |
| jumlah_terjawab | angka | |
| pelanggaran | angka | |
| last_sync | waktu | detak untuk monitoring |
| device_info | teks | `resume_key|user_agent` |
| nilai_objektif, nilai_esai, nilai_akhir | angka | nilai akhir 0–100 |
| status_koreksi | enum | `''` (tidak ada esai) · `MENUNGGU` · `SELESAI` |

#### Kehadiran (prefix `HDR`)
`hadir_id` PK · `jadwal_id` · `siswa_id` · `ruang_id` · `status` (`HADIR` `IZIN` `SAKIT` `ALPA`) · `metode` (`QR` `KODE` `MANUAL` `UJIAN`) · `waktu_scan` · `pengawas_id`
> Metode `UJIAN` = tercatat hadir otomatis saat siswa memulai ujian tanpa discan.

#### Log_Pelanggaran (prefix `PLG`)
`log_id` PK · `sesi_id` · `jadwal_id` · `siswa_id` · `jenis` (`TAB` `BLUR` `FULLSCREEN` `LAINNYA`) · `ke:n` · `waktu`

#### Jawaban_Detail — skor per soal per siswa (prefix `JWB`)
| Kolom | Tipe | Keterangan |
|---|---|---|
| detail_id | teks PK | |
| sesi_id, jadwal_id, siswa_id, soal_id | FK | |
| tipe | enum | |
| jawaban_json | JSON | jawaban soal itu |
| benar | boolean | null untuk esai |
| skor | angka | **nilai resmi**; esai null sampai dikoreksi |
| skor_maks | angka | = bobot |
| dikoreksi_oleh, waktu_koreksi | | |
| catatan | teks | catatan guru |
| skor_saran | angka | saran otomatis (esai) |
| sumber_saran | enum | `KATA_KUNCI` / `AI` |
| alasan_saran | teks | penjelasan saran |

#### Analisis_Butir (prefix `ANL`)
`analisis_id` · `jadwal_id` · `soal_id` · `n_peserta:n` · `jml_benar:n` · `p:n` · `kategori_p` · `d:n` · `kategori_d` · `rekomendasi` · `dihitung_at`

#### Log_Aktivitas (prefix `LOG`)
`log_id` · `waktu` · `user_id` · `role` · `aksi` · `detail` (JSON)

Contoh `aksi`: `MULAI_UJIAN`, `LANJUT_UJIAN_PERANGKAT_BARU`, `KUMPUL_UJIAN`, `MONITOR_<AKSI>`, `TAMBAH_JADWAL`, `UBAH_JADWAL`, `KEHADIRAN_MASSAL`, `KOREKSI_KOSONG_NOL`, `UMUMKAN_NILAI`, `SEMBUNYIKAN_NILAI`.

---

## 5. Format Data JSON

### 5.1 Opsi & kunci per tipe soal

| Tipe | `opsi_json` | `kunci_json` | Batas |
|---|---|---|---|
| **PG** | `[{"k":"A","t":"<html>"}, …]` | `"C"` | 2–6 opsi (A–F) |
| **PGK** | `[{"k":"A","t":"…"}, …]` | `["A","D"]` (urut, unik) | 2–6 opsi, min. 1 kunci |
| **BS** | `[{"k":"1","t":"pernyataan"}, …]` | `{"1":"B","2":"S"}` | 1–20 pernyataan |
| **JODOH** | `{"kiri":[{"k":"1","t":"…"}], "kanan":[{"k":"a","t":"…"}]}` | `{"1":"c","2":"a"}` | kiri 2–10; kanan ≥ kiri, maks. 12 (a–l) |
| **ESAI** | `null` | `{"rubrik":"<html>", "kata_kunci":[{"k":["sabar","kesabaran"],"b":2}, …]}` | |

Gambar di HTML soal ditulis sebagai `https://drive.google.com/thumbnail?id=FILE_ID&sz=w1200`; server mengirim isi gambar terpisah (peta `images`) agar file tetap privat.

### 5.2 `urutan_soal_json` (dibuat saat ujian dimulai, tetap selama sesi)

```json
[
  { "id": "SOL001", "o": ["C","A","D","B"] },   // PG/PGK: urutan opsi tampil
  { "id": "SOL007", "k": ["b","d","a","c"] },   // JODOH: urutan kolom kanan (selalu diacak)
  { "id": "SOL010" }                             // BS / ESAI
]
```
Huruf opsi yang **dilihat siswa** dihitung dari posisi di `o`; yang **disimpan** tetap kunci asli (`k`), jadi penilaian tidak terpengaruh pengacakan.

### 5.3 `jawaban_json` (per `soal_id`)

| Tipe | Contoh |
|---|---|
| PG | `"C"` |
| PGK | `["A","D"]` |
| BS | `{"1":"B","2":"S"}` |
| JODOH | `{"1":"c","2":"a"}` |
| ESAI | `"teks uraian"` (maks. 5.000 karakter/soal; total JSON maks. 45.000) |

---

## 6. Daftar API (Route)

Semua lewat `api(action, payload, token)`. Peran: A=Admin, G=Guru, P=Pengawas, S=Siswa.

| Kelompok | Route | Peran |
|---|---|---|
| Sistem | `system.ping` (publik), `system.status` | A |
| Auth | `auth.login` (publik), `auth.logout`, `auth.me`, `auth.changePassword` | semua |
| Dashboard | `dashboard.summary` | A G P S |
| Master | `master.options` | A G P |
| | `users.list/save/resetPassword/delete` | A |
| | `kelas.*`, `ruang.*`, `mapel.*` (list/save/delete) | A |
| | `siswa.list/save/delete/resetPassword/regenerateQr/bulkUpdate/uploadFoto/deleteFoto/import` | A |
| | `siswa.foto` | A G P |
| | `settings.get/save/uploadLogo/deleteLogo` | A |
| Bank soal | `bank.list/save/delete/duplicate` | A G |
| | `soal.list/save/delete/reorder/duplicate/uploadImage/import` | A G |
| Jadwal | `jadwal.options/list/save/delete/duplicate`, `jadwal.pengawasGet/pengawasSave` | A G |
| | `jadwal.token` | A G P |
| Sesi bergiliran | `sesi.get` (bagi otomatis saat pertama dibuka), `sesi.auto`, `sesi.save` | A G |
| Kartu & hadir | `kartu.data` | A |
| | `hadir.options/list/scan/set/bulk` | A G P |
| Ujian siswa | `ujian.prepare/start/sync/violation/submit/hasil` | S |
| Monitoring | `monitor.data`, `monitor.action` | A G P |
| Koreksi | `koreksi.jadwal/data/save/autoKosong/publish/auto/terimaSaran` | A G |
| AI | `ai.status/save/test` | A |
| Hasil siswa | `hasil.saya` | S |
| Analisis | `analisis.jadwal/hitung` | A G |
| Laporan | `laporan.options/nilai/leger` | A G |

Payload penting:

| Route | Payload |
|---|---|
| `ujian.start` | `{ jadwal_id, token?, resume_key?, device? }` → `{ sesi_id, resume_key, jadwal{…, max_pelanggaran, arah}, soal[{id,no,tipe,html,arah,opsi (sudah diurutkan)}], images, jawaban, ragu, pelanggaran, deadline_ms, server_now_ms, sync_ms }` |
| `ujian.sync` | `{ sesi_id, jawaban, ragu, pelanggaran }` → `{ status, server_now_ms, deadline_ms, pelanggaran, pel_reset }` |
| `ujian.violation` | `{ sesi_id, jenis, jawaban?, ragu?, count? }` |
| `ujian.submit` | `{ sesi_id, jawaban, ragu, pelanggaran }` |
| `monitor.action` | `{ aksi, sesi_id?, siswa_id?, menit? }` |
| `soal.import` | `{ bank_id, rows[], mode: 'tambah'|'ganti' }` (semua baris divalidasi dulu; satu salah = tidak ada yang disimpan) |
| `siswa.import` | `{ rows[], mode: 'tambah'|'perbarui', create_missing }` (maks. 1.000 baris) |

---

## 7. Alur Bisnis Utama

### 7.1 Persiapan ujian (Admin/Guru)

```mermaid
flowchart LR
  A[Master data: kelas, ruang, mapel, guru, siswa] --> B[Bank soal + butir soal]
  B --> C[Jadwal: DRAFT]
  C --> D[Atur sesi bergiliran & pembagian siswa]
  D --> E[Tugaskan pengawas per ruang]
  E --> F[Status AKTIF → cek bentrok]
  F --> G[Cetak kartu peserta QR]
```

### 7.2 Hari ujian

```mermaid
sequenceDiagram
  participant P as Pengawas
  participant S as Siswa
  participant Srv as Server
  P->>Srv: hadir.scan (QR / no. peserta / NIS)
  P->>Srv: jadwal.token (token 6 karakter)
  S->>Srv: auth.login → ujian.prepare
  S->>Srv: ujian.start {token}
  Srv-->>S: soal tanpa kunci + urutan + deadline + resume_key
  loop tiap ~30 detik (+jitter)
    S->>Srv: ujian.sync {jawaban, ragu, pelanggaran}
  end
  S->>Srv: ujian.violation (pindah tab/blur/keluar fullscreen)
  P->>Srv: monitor.data / monitor.action
  S->>Srv: ujian.submit → nilai objektif langsung
```

### 7.3 Waktu, sesi bergiliran & bentrok

- **Jendela sesi ke-n:** mulai = `tanggal + jam_mulai sesi n`; batas masuk = mulai + `batas_telat_menit`; selesai = mulai + telat + durasi.
- **Keadaan jadwal:** `DRAFT` (tersimpan) atau dihitung: `MENDATANG` / `BERLANGSUNG` / `SELESAI` dari sesi pertama s.d. sesi terakhir.
- **Validasi sesi:** maks. 6 sesi; sesi n+1 harus mulai ≥ mulai sesi n + durasi + batas telat. Durasi & batas telat sama untuk semua sesi.
- **Bagi otomatis:** siswa dibagi rata per ruang ke tiap sesi; siswa yang sudah mulai mengerjakan tidak dipindahkan.
- **Cek bentrok (saat AKTIF):** dibandingkan **per sesi** — jadwal ditolak hanya jika ada jendela sesi yang benar-benar tumpang tindih dengan jadwal lain yang memuat **kelas yang sama** (`a.mulai < b.selesai && b.mulai < a.selesai`). Jadwal dua mapel yang sesinya selang-seling untuk kelas yang sama tetap boleh.
- **Token:** tersedia dari 30 menit sebelum mulai sampai jadwal selesai.

### 7.4 Mulai ujian (`ujian.start`)

1. Kelas siswa harus termasuk `kelas_ids`; jadwal bukan DRAFT.
2. **Sudah punya sesi:** `SELESAI`/`DIKICK` → tolak; `DIKUNCI` → tolak; perangkat sama (`resume_key` cocok) → lanjut tanpa token; perangkat baru → wajib token terbaru, lalu `resume_key` baru (perangkat lama otomatis tidak berlaku).
3. **Sesi baru:** harus ≥ jam mulai sesinya dan ≤ batas masuk; token valid bila `pakai_token`.
4. Bentuk daftar soal: ambil `jumlah_soal_tampil` (acak bila `acak_soal`); bila acak → **soal objektif diacak di depan, esai diacak di belakang**; opsi PG/PGK diacak bila `acak_opsi`; kolom kanan JODOH selalu diacak.
5. `deadline = min(sekarang + durasi, akhir jendela sesi)`.
6. Insert `Sesi_Ujian` di dalam lock (cegah dobel klik/dua tab) + catat Kehadiran `HADIR/UJIAN` bila belum ada.

### 7.5 Sinkron, kumpul & penutupan

- Browser menyimpan jawaban di `localStorage` setiap perubahan dan mengirim `ujian.sync` berkala.
- Jawaban yang tiba setelah `deadline + 120 detik` (masa tenggang jaringan) diabaikan.
- Jawaban dibersihkan: hanya `soal_id` milik sesi, panjang dibatasi.
- `ujian.submit` → `Ujian_finalize_` (aman dipanggil berulang): hitung skor, tulis `Jawaban_Detail`, isi nilai; status `SELESAI`, atau `DIKICK` bila pelanggaran > maks.
- Pemicu tiap 5 menit menutup & menilai sesi `MENGERJAKAN` yang sudah lewat deadline + tenggang.

### 7.6 Aksi monitoring

| Aksi | Efek |
|---|---|
| `KUNCI` | status → `DIKUNCI` (siswa tidak bisa lanjut) |
| `BUKA` | kembali `MENGERJAKAN`, opsional + menit |
| `TAMBAH_WAKTU` | deadline = max(deadline, sekarang) + 1–120 menit |
| `HAPUS_PERINGATAN` | pelanggaran → 0; hitungan lama di browser diabaikan sekali |
| `RESET_LOGIN` | cabut sesi login siswa (pindah perangkat) |
| `KUMPULKAN` | kumpul paksa & nilai |
| `HAPUS_SESI` | hapus sesi agar siswa mengulang (**khusus Admin**) |

---

## 8. Aturan Penilaian

Skor per soal = **bobot × pecahan benar**.

| Tipe | PARSIAL | MUTLAK |
|---|---|---|
| PG | 1 jika sama dengan kunci, selain itu 0 | — |
| PGK | `max(0, (benar dipilih − salah dipilih) / jumlah kunci)` | 1 hanya jika persis sama |
| BS | pernyataan benar / jumlah pernyataan | 1 hanya jika semua benar |
| JODOH | pasangan benar / jumlah premis | 1 hanya jika semua benar |
| ESAI | skor dari guru (0 – bobot) | — |

- **Nilai akhir (0–100)** = (skor objektif + skor esai) / total bobot × 100, dibulatkan 2 desimal.
- Jika ada esai: `status_koreksi = MENUNGGU`, `nilai_akhir` kosong sampai **semua** esai siswa itu dinilai.
- "Terjawab": PG tidak kosong; PGK ≥1 pilihan; BS/JODOH ≥1 isian; ESAI teks tidak kosong.
- `koreksi.autoKosong`: esai yang tidak dijawab langsung diberi 0.
- Nilai hanya terlihat siswa bila `tampilkan_nilai = TRUE` (diatur lewat `koreksi.publish`).

---

## 9. Koreksi Esai Otomatis

Hasilnya selalu **saran** (`skor_saran`, `sumber_saran`, `alasan_saran`). Kolom `skor` resmi baru terisi setelah guru menyetujui (`koreksi.terimaSaran`) atau mengisi sendiri.

### 9.1 Metode KATA_KUNCI (gratis, data tidak keluar)
- Format kata kunci di sel Excel/editor: `sabar|kesabaran|menahan diri=2; empati` (pisah `;` atau baris baru, alternatif `|`, bobot `=n`, default 1).
- Skor saran = (jumlah bobot kata kunci yang ditemukan / total bobot) × skor maksimal.
- Normalisasi sebelum dicocokkan: huruf kecil, tanda baca dibuang; **Arab:** harakat & tatweel dihapus, variasi alif (أ إ آ) → ا, ة → ه, ى → ي.
- Pencocokan kata/frasa utuh. Dihitung otomatis saat siswa mengumpulkan.

### 9.2 Metode AI (Google Gemini, opsional)
- API key disimpan di **Script Properties** (bukan di spreadsheet). Model dari Config `gemini_model`.
- Endpoint: `POST https://generativelanguage.googleapis.com/v1beta/models/{model}:generateContent`, header `x-goog-api-key`.
- `temperature 0.1`, `responseMimeType: application/json`, `responseSchema { skor: NUMBER, alasan: STRING }`; skor dijepit ke 0–maks.
- Yang dikirim: teks soal, rubrik, kata kunci, teks jawaban — **tanpa nama/identitas siswa**.
- Simpan key: dibersihkan dulu (spasi, baris baru, karakter tak terlihat, tanda kutip, awalan `GEMINI_API_KEY=`), diterima 20–300 karakter ASCII, lalu diverifikasi dengan `GET …/v1beta/models?pageSize=1`. Hanya ditolak jika Google pasti menolak (key salah, API belum aktif, dibatasi referrer/IP).

---

## 10. Analisis Butir Soal

| Ukuran | Rumus | Kategori |
|---|---|---|
| Tingkat kesukaran **P** | rata-rata (skor butir / skor maks butir) | < 0,30 sukar · 0,30–0,70 sedang · > 0,70 mudah |
| Daya pembeda **D** | P kelompok atas − P kelompok bawah; kelompok 27% (peserta ≥ 30) atau 50% (< 30) | ≥ 0,40 sangat baik · 0,30–0,39 baik · 0,20–0,29 cukup · < 0,20 jelek · negatif bermasalah |
| Pengecoh (PG/PGK) | efektif bila dipilih ≥ 5% peserta | |
| Reliabilitas | alfa Cronbach (bila semua siswa mendapat soal yang sama) | |

Hanya sesi `SELESAI`/`DIKICK` yang dihitung. Hasil disimpan di `Analisis_Butir` bersama rekomendasi:

| Kondisi | Rekomendasi |
|---|---|
| P atau D belum bisa dihitung | Belum bisa dianalisis |
| D < 0 | Ganti soal |
| D < 0,20 | Revisi soal |
| P < 0,30 atau P > 0,70 | Diterima, tinjau kesukaran |
| selain itu | Diterima |

---

## 11. Keamanan & Anti-Curang

| Aspek | Penerapan |
|---|---|
| Password | SHA-256 × 25 iterasi + salt per akun + PEPPER rahasia server |
| Sesi | token acak di cache server; cek role di setiap route |
| Kunci jawaban | tidak pernah dikirim ke browser; paket publik & paket kunci dipisah |
| Waktu | deadline dari jam server; browser hanya menghitung mundur dengan koreksi selisih jam |
| Token ujian | `HMAC-SHA256(PEPPER, jadwal_id + ':' + floor(now / interval))`, 6 karakter dari alfabet tanpa karakter mirip (`ABCDEFGHJKLMNPQRSTUVWXYZ…23456789`); tidak disimpan; token jendela sebelumnya masih diterima |
| Perangkat | siswa satu perangkat aktif; `resume_key` 24 karakter per perangkat |
| Anti-curang | `visibilitychange` (TAB), `blur` (BLUR), keluar fullscreen (FULLSCREEN); tiap kejadian dicatat; hitungan browser & server diambil yang terbesar; pelanggaran > `max_pelanggaran` (default 3) → kumpul paksa status `DIKICK` |
| Input | HTML soal disanitasi; jawaban dibatasi panjangnya; sel diawali `= + - @` di-escape (formula injection) |
| Konkurensi | LockService pada insert/update penting; cek ulang di dalam lock |
| File | gambar & foto privat di Drive, dikirim sebagai data URL |
| Privasi AI | hanya teks soal/jawaban tanpa identitas |

---

## 12. Panduan Migrasi ke NUQTH APP

> Bagian ini adalah **rekomendasi**. Sesuaikan dengan stack dan skema inti NUQTH yang sudah ada.

### 12.1 Prinsip

1. **Pertahankan aturan bisnis** di bagian 5, 7, 8, 9, 10, 11 — itu inti CBT.
2. **Jangan duplikasi master data.** Siswa, kelas, guru/asatidz, mapel, dan ruang sebaiknya memakai tabel inti NUQTH. Modul CBT hanya menambah kolom/relasi khusus ujian (no_peserta, qr_token, password ujian bila perlu).
3. **Multi-pondok:** setiap tabel CBT wajib punya `pondok_id` (tenant). Semua query & cek akses difilter per tenant (subdomain `namapondok.nuqth.id`).
4. Satu pintu API tetap dipertahankan polanya: setiap endpoint memeriksa sesi → role → tenant → kepemilikan data.

### 12.2 Pemetaan teknologi

| GAS (asal) | Padanan di NUQTH |
|---|---|
| Google Sheets (17 sheet) | Tabel database relasional (mis. PostgreSQL) |
| Kolom `:a` (CSV) | Tabel relasi (`jadwal_kelas`, `user_mapel`, `mapel_guru`) |
| Kolom `_json` | Kolom JSON/JSONB |
| Waktu teks WIB | `timestamptz`; tampilkan dalam zona waktu pondok |
| `LockService.withLock` | Transaksi database + unique constraint |
| `CacheService` (paket soal, sesi login) | Cache server (mis. Redis) atau tabel cache; versi dari `bank.updated_at` |
| `Script Properties` (PEPPER, API key) | Secret manager / variabel lingkungan; API key AI **per pondok** disimpan terenkripsi |
| Google Drive (foto, gambar soal) | Object storage privat + URL bertanda tangan (signed URL) |
| Pemicu waktu 5 menit | Cron job / scheduled worker |
| `google.script.run.api()` | REST atau RPC (`POST /api/cbt/{action}`) |
| Hash SHA-256 + PEPPER | Gunakan skema hash password standar NUQTH (mis. bcrypt/argon2) |
| Polling monitoring | Boleh tetap polling (5–10 dtk) atau naik ke realtime (WebSocket/SSE) |

### 12.3 Usulan tabel CBT (relasional)

```sql
-- Semua tabel: id UUID/ULID PK, pondok_id FK wajib, created_at, updated_at
cbt_bank_soal      (id, pondok_id, mapel_id, nama_bank, tingkat, guru_id, jumlah_soal, status)
cbt_soal           (id, pondok_id, bank_id, nomor, tipe, pertanyaan_html, opsi jsonb, kunci jsonb,
                    bobot numeric, mode_skor, level_kognitif, arah_teks, pembahasan)
cbt_jadwal         (id, pondok_id, nama_ujian, bank_id, mapel_id, tanggal date, jam_mulai time,
                    batas_telat_menit, durasi_menit, jumlah_soal_tampil, acak_soal, acak_opsi,
                    pakai_token, tampilkan_nilai, izinkan_cetak, max_pelanggaran, status,
                    sesi jsonb, created_by)
cbt_jadwal_kelas   (jadwal_id, kelas_id)                         -- PK gabungan
cbt_pembagian_sesi (jadwal_id, siswa_id, sesi_ke)                -- UNIQUE(jadwal_id, siswa_id)
cbt_tugas_pengawas (id, jadwal_id, ruang_id, pengawas_id)
cbt_peserta        (siswa_id, pondok_id, no_peserta, qr_token, ruang_id)   -- tambahan ke siswa inti
cbt_sesi_ujian     (id, pondok_id, jadwal_id, siswa_id, status, waktu_mulai, deadline, waktu_selesai,
                    urutan_soal jsonb, jawaban jsonb, ragu jsonb, jumlah_terjawab, pelanggaran,
                    last_sync, resume_key, user_agent, nilai_objektif, nilai_esai, nilai_akhir,
                    status_koreksi)                              -- UNIQUE(jadwal_id, siswa_id)
cbt_kehadiran      (id, jadwal_id, siswa_id, ruang_id, status, metode, waktu_scan, pengawas_id)
                                                                 -- UNIQUE(jadwal_id, siswa_id)
cbt_log_pelanggaran(id, sesi_id, jenis, ke, waktu)
cbt_jawaban_detail (id, sesi_id, soal_id, tipe, jawaban jsonb, benar, skor, skor_maks,
                    dikoreksi_oleh, waktu_koreksi, catatan, skor_saran, sumber_saran, alasan_saran)
                                                                 -- UNIQUE(sesi_id, soal_id)
cbt_analisis_butir (id, jadwal_id, soal_id, n_peserta, jml_benar, p, kategori_p, d, kategori_d,
                    rekomendasi, dihitung_at)
cbt_pengaturan     (pondok_id, key, value)                       -- pengganti sheet Config
```

Indeks yang disarankan: `cbt_sesi_ujian(jadwal_id, status)`, `cbt_soal(bank_id, nomor)`, `cbt_kehadiran(jadwal_id)`, `cbt_jawaban_detail(soal_id)` (untuk analisis), `cbt_jadwal(pondok_id, tanggal)`.

### 12.4 Hal yang bisa ditingkatkan saat migrasi

| Keterbatasan di GAS | Peluang di NUQTH |
|---|---|
| Batas sel 50.000 karakter → jawaban total maks. 45.000 | Batas lebih longgar (tetap batasi per soal) |
| Kuota eksekusi & kunci global LockService | Transaksi per baris; skala ratusan peserta serentak |
| Monitoring polling | Realtime push |
| Gambar lewat data URL | Signed URL + CDN |
| API key AI satu untuk semua | Per pondok, dengan kuota & log biaya |
| Laporan dibuat di browser (SheetJS) | Bisa tetap, atau ekspor di server (antrean) |

### 12.5 Usulan tool MCP untuk AI agent

Semua tool wajib memakai identitas pengguna + `pondok_id`, mengikuti hak akses peran, dan **tidak pernah** membuka kunci jawaban ke konteks siswa.

| Tool | Fungsi | Peran minimal |
|---|---|---|
| `cbt_list_jadwal` | daftar jadwal & keadaan waktu | Guru |
| `cbt_create_bank_soal` / `cbt_import_soal` | buat bank & impor butir dari teks/Excel | Guru |
| `cbt_create_jadwal` | buat jadwal (DRAFT) + validasi sesi & bentrok | Guru |
| `cbt_atur_sesi` | bagi siswa ke sesi otomatis | Guru |
| `cbt_get_token` | token aktif jadwal | Pengawas |
| `cbt_monitor` | ringkasan peserta (mengerjakan/selesai/pelanggaran) | Pengawas |
| `cbt_koreksi_saran` | jalankan saran skor esai (kata kunci/AI) | Guru |
| `cbt_rekap_nilai` / `cbt_leger` | rekap & leger nilai | Guru |
| `cbt_analisis_butir` | hitung P, D, pengecoh, alfa | Guru |

Aksi yang mengubah nilai, menghapus sesi, atau mengumumkan nilai sebaiknya **butuh konfirmasi manusia** (mode draft → setujui).

### 12.6 Urutan pengerjaan yang disarankan

1. Skema tabel CBT + relasi ke master data inti NUQTH + `pondok_id`.
2. Bank soal & 5 tipe soal (editor, impor Excel, RTL Arab).
3. Jadwal, sesi bergiliran, pengawas, cek bentrok.
4. Kartu peserta QR & kehadiran (scan).
5. Mesin ujian siswa (start/sync/submit, token, anti-curang, resume perangkat).
6. Monitoring + cron penutup sesi.
7. Penilaian, koreksi esai + saran otomatis.
8. Analisis butir, laporan, ekspor.
9. Tool MCP + pengujian beban (≥ 30 siswa × beberapa ruang serentak).

### 12.7 Daftar uji penerimaan (acceptance)

- [ ] Kunci jawaban tidak muncul di respons API apa pun untuk role siswa.
- [ ] Siswa tidak bisa mulai sebelum jam sesinya / setelah batas masuk.
- [ ] Refresh di perangkat sama melanjutkan tanpa token; perangkat lain wajib token baru dan perangkat lama berhenti.
- [ ] Jawaban terkirim setelah deadline + 120 detik diabaikan.
- [ ] Pelanggaran ke-(maks+1) mengumpulkan paksa dengan status DIKICK.
- [ ] HAPUS_PERINGATAN benar-benar mereset hitungan di browser.
- [ ] Pengacakan opsi tidak mengubah hasil penilaian.
- [ ] PGK/BS/JODOH parsial & mutlak sesuai rumus §8.
- [ ] Nilai akhir kosong selama ada esai belum dinilai.
- [ ] Jadwal selang-seling dua mapel untuk kelas yang sama diterima; yang benar-benar tumpang tindih ditolak.
- [ ] Data satu pondok tidak terlihat dari pondok lain.
- [ ] Teks Arab (RTL, harakat) tampil benar di soal, opsi, cetak, dan pencocokan kata kunci.

---

## 13. Lampiran

### 13.1 Template impor soal (Excel)

| Kolom | Isi |
|---|---|
| tipe | PG / PGK / BS / JODOH / ESAI (alias: Pilihan Ganda, PG Kompleks, Benar Salah, Menjodohkan, Uraian, Essay) |
| pertanyaan | teks soal |
| opsi_a … opsi_f | opsi (PG/PGK), pernyataan (BS), atau `premis = jawaban` (JODOH; premis kosong = pengecoh) |
| kunci | PG `C`; PGK `A,D`; BS `B,S,B` (juga Benar/Salah/T/F); ESAI = rubrik |
| kata_kunci | khusus ESAI: `sabar|kesabaran=2; empati` |
| bobot | default PG 1, ESAI 5 |
| level | C1–C6 |
| mode_skor | PARSIAL / MUTLAK |
| pembahasan | opsional |

Mode impor: `tambah` atau `ganti`. Bank yang sudah dikerjakan siswa tidak bisa diimpor.

### 13.2 Template impor siswa (Excel)

`nis` (wajib) · `nisn` · `no_peserta` · `nama` (wajib) · `jk` (L/P) · `kelas` (wajib, nama) · `ruang` (nama) · `password` (min. 6). Mode `tambah` / `perbarui` (berdasar NIS); opsi buat kelas/ruang yang belum ada.

### 13.3 Peta file sumber

| File | Isi |
|---|---|
| Code.gs | doGet, router `api()`, daftar route, menu spreadsheet |
| Config.gs | konstanta, skema tabel, default Config, tipe soal |
| DB.gs | lapisan database Sheets, cast tipe, lock, cache |
| Utils.gs, Setup.gs, DriveService.gs | utilitas, setup & data dummy, file Drive |
| Auth.gs, Dashboard.gs | login, sesi, ringkasan dashboard, `Jadwal_waktu()` |
| MasterData.gs, Siswa.gs | master data & siswa |
| BankSoal.gs | bank, soal, validasi, impor |
| Jadwal.gs, Sesi.gs | jadwal, pengawas, token, cek bentrok, sesi bergiliran |
| Kehadiran.gs | kartu & kehadiran |
| Ujian.gs, Scoring.gs | mesin ujian & penilaian |
| Monitoring.gs | monitoring & pemicu otomatis |
| Koreksi.gs, EsaiOtomatis.gs | koreksi esai, saran kata kunci/AI |
| Analisis.gs, Laporan.gs | analisis butir, rekap, leger |
| Perbaikan.gs | `hitungUlangSemuaNilai()` (utilitas sekali jalan) |
| Index, Login, Css, CssApp, JsCore, JsApp, UiKit, JsPrint | kerangka SPA, gaya, komponen, cetak |
| View_*.html | layar: Dashboard, Master, Siswa, BankSoal, Jadwal, Kartu, Kehadiran, Ujian, Monitoring, Koreksi, Analisis, Laporan |
