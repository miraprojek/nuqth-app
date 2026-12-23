# Spesifikasi Sistem & Skema — Analisis Kecerdasan Majemuk (KM), IQ, EQ, SQ

> **Dokumen acuan untuk NUQTH APP (nuqth.id)**
> Disusun oleh Mira Projek · 23 Desember 2026 · versi dokumen 1.0
>
> **Sumber:** kode Aplikasi Kecerdasan Majemuk SIT An Naba (Google Apps Script, versi 1.0.0, sudah lolos 43/43 uji). Seluruh aturan skor, skema, dan alur di **Bagian A** diambil langsung dari kode tersebut, bukan rekaan.
>
> **Lampiran wajib:** `km_master_data.json`, yang berisi 4 instrumen, 12 dimensi lengkap dengan 13 kolom deskripsi, 152 butir, 25 teks master, template narasi, 28 arketipe kombinasi, dan 24 data uji paritas. Letakkan file ini bersama dokumen ini.

---

## 0. Cara memakai dokumen ini (untuk Claude Code)

1. **Bagian A** menjelaskan sistem KM yang sudah berjalan. Perlakukan sebagai *kebenaran acuan*: modul KM di NUQTH harus menghasilkan skor, dominan, band, dan flag yang **identik**. Buktinya adalah uji paritas di §A5.6.
2. **Bagian B** adalah rancangan modul baru **"Analisis Potensi Santri"** di NUQTH, yang mencakup KM, IQ, EQ, dan SQ dalam satu mesin instrumen generik.
3. **Bagian C** berisi rencana fase dan kriteria terima. Kerjakan per fase; setiap fase wajib berisi kode lengkap dan siap produksi, tanpa bagian yang disingkat.
4. Stack NUQTH tidak diasumsikan. Skema di Bagian B ditulis dalam gaya relasional (tipe ala PostgreSQL) dengan kolom `tenant_id` untuk multi-pondok (subdomain `namapondok.nuqth.id`). Sesuaikan dengan stack dan ORM yang dipakai NUQTH.
5. Istilah: *santri* = peserta didik; *BK* = Bimbingan & Konseling; *instrumen* = satu angket/tes; *dimensi* = aspek yang diukur; *butir* = satu pernyataan/soal.

---

# BAGIAN A — Sistem KM yang sudah berjalan

## A1. Ringkasan

| Hal | Isi |
|---|---|
| Tujuan | Memetakan 8 kecerdasan majemuk (teori Howard Gardner) lewat angket *self-report* Ya/Tidak, lalu menghasilkan profil, narasi, rekomendasi, laporan cetak ber-QR, rekap kelas, dan pengelompokan belajar |
| Asal | Membangun ulang aplikasi Excel **ALMAS KM-v2.6** milik SIT An Naba. Skor web dibuktikan identik dengan Excel (24/24 sampel) |
| Instrumen inti | 80 butir, 8 dimensi × 10 butir, skala YA_TIDAK |
| Pengguna | ADMIN, BK, WALI (wali kelas), KEPSEK, SISWA |
| Sifat hasil | **Profil kecenderungan, bukan tes klinis dan bukan ukuran IQ.** Teks disclaimer ini tercetak di setiap laporan (`teks.kategori = disclaimer`) |

## A2. Arsitektur saat ini (GAS)

```
Browser (SPA Tailwind + Chart.js + SweetAlert2 + Lucide)
   │  google.script.run → apiJson(action, payload, token)  [transport JSON string]
   ▼
Code.gs  ── router: ROUTE_PROVIDERS → { 'modul.aksi': { roles:[...], fn } }
   ├─ Auth.gs        login staf (hash SHA-256 ×256 + salt), login siswa (NIS+token), sesi CacheService
   ├─ Master.gs      periode, kelas, instrumen, dimensi, butir, teks master
   ├─ Siswa.gs       data siswa, token tes, kartu login, impor
   ├─ Asesmen.gs     sesi tes, portal siswa (autosave), input manual, impor lama, hitung ulang
   ├─ Scoring.gs     mesin skor murni (tanpa I/O) + uji paritas Excel
   ├─ Narasi.gs      narasi berbasis aturan (tanpa AI), template dapat diedit
   ├─ Analitik.gs    dashboard, rekap/heatmap, perbandingan, riwayat, triangulasi, KR-20
   ├─ Grouping.gs    auto-grouping heterogen/homogen (PRNG ber-seed)
   ├─ Laporan.gs     data laporan, kode verifikasi QR, arsip PDF ke Drive
   ├─ Pemeliharaan.gs backup harian, cek kesiapan 18 butir
   └─ DB.gs          lapisan data Google Sheets (cache, lock, anti-injeksi formula)
Google Sheets (1 sheet = 1 tabel) · Drive (logo, foto, PDF, backup)
```

Prinsip desain yang **wajib dibawa ke NUQTH**:
- **Mesin skor murni.** Fungsinya menerima input dan mengembalikan output tanpa akses database, sehingga mudah diuji.
- **Kunci jawaban tidak pernah dikirim ke browser siswa.** `kode_dimensi` butir hanya ada di server.
- **Autosave idempoten.** Klien selalu mengirim peta jawaban lengkap, bukan delta.
- **Skor dihitung ulang di server** saat siswa menekan "Selesai"; nilai dari klien tidak dipercaya.
- **Konten terpisah dari kode.** Butir, deskripsi dimensi, dan template narasi tersimpan di tabel master dan bisa diubah tanpa deploy.

## A3. Skema database KM (15 tabel)

Tipe: `id` kunci · `str` teks pendek · `text` teks panjang · `int`/`num` angka · `bool` · `json` · `date`/`datetime`.

### A3.1 CONFIG — pengaturan key-value
`key` (id) · `value` · `kategori` · `tipe` (text/number/bool/json/color/image/date) · `keterangan` · `updated_at`

Kunci penting (nilai default):

| Kunci | Default | Fungsi |
|---|---|---|
| `skor.ambang_dominan` | 70 | Persen minimal agar dimensi dinyatakan dominan |
| `skor.fallback_maks` | true | Jika tidak ada dimensi ≥ ambang, dimensi dengan persen tertinggi menjadi dominan |
| `skor.band_rendah_max` / `sedang_max` / `tinggi_max` | 3 / 6 / 8 | Batas band dalam skala skor 0–10; dikali 10 menjadi persen |
| `kualitas.min_detik` | 120 | Durasi wajar untuk 80 butir; diskalakan proporsional jumlah butir |
| `kualitas.flag_seragam` | true | Tandai jawaban semua Ya / semua Tidak |
| `modul.eksistensial` | false | Dimensi ke-9 Eksistensial-Spiritual (uji coba) |
| `modul.vak` | false | Instrumen gaya belajar VAK (uji coba) |
| `modul.vak_indikasi` | true | Indikasi gaya belajar turunan profil KM |
| `modul.multirater` | false | Angket versi Orang Tua & Guru |
| `portal.aktif` / `portal.tampil_hasil` / `portal.panjang_token` | true / true / 6 | Portal tes siswa |
| `laporan.kertas` / `ttd_mode` / `tampil_qr` / `judul` | A4 / penjab / true / ANALISIS KECERDASAN MAJEMUK | Laporan cetak |
| `auth.max_gagal` / `auth.kunci_menit` / `auth.session_jam` | 5 / 10 / 6 | Keamanan login |
| `lembaga.*`, `kop.*`, `logo.*`, `ttd.*` | — | Identitas, kop surat, logo, tanda tangan, stempel |

### A3.2 Data induk
- **USERS**: `user_id`, `username`, `password_hash`, `salt`, `nama`, `email`, `role` (ADMIN/BK/WALI/KEPSEK), `kelas_akses` (json), `status`, `wajib_ganti_pw`, `gagal_login`, `last_login`, `created_at`, `updated_at`
- **PERIODE**: `periode_id`, `tahun_ajaran`, `semester` (Ganjil/Genap), `label`, `tgl_mulai`, `tgl_selesai`, `is_aktif`, `created_at`
- **KELAS**: `kelas_id`, `periode_id`, `jenjang`, `tingkat`, `nama_kelas`, `wali_kelas`, `nip_wali`, `user_wali`, `status` (AKTIF/ARSIP), `created_at`, `updated_at`
- **SISWA**: `siswa_id`, `nisn`, `nis`, `nama`, `jk` (L/P), `tempat_lahir`, `tgl_lahir`, `agama`, `kelas_id`, `nama_ayah`, `nama_ibu`, `hp_ortu`, `email`, `foto_url`, `token_tes`, `status` (AKTIF/LULUS/PINDAH/NONAKTIF), `created_at`, `updated_at`

> Di NUQTH, tabel santri, kelas, periode, dan pengguna **sudah ada**. Modul Analisis Potensi cukup mereferensikan tabel-tabel itu; jangan membuat duplikat.

### A3.3 Master instrumen
- **M_INSTRUMEN**: `instrumen_id`, `kode`, `nama`, `deskripsi`, `responden` (SISWA/ORTU/GURU), `dimensi_ref` (instrumen pemilik dimensi; KM_ORTU dan KM_GURU memakai dimensi KM), `skala` (YA_TIDAK), `jml_item`, `ambang_dominan`, `acak_soal`, `petunjuk`, `status_validasi` (BAKU/UJI_COBA), `aktif`, `urut`
- **M_DIMENSI**: `dimensi_id`, `instrumen_id`, `kode`, `urut`, `nama`, `nama_en`, `warna`, `ikon`, lalu **13 kolom deskripsi** yang dipakai narasi dan laporan: `kemampuan`, `kepribadian`, `kekuatan`, `karakteristik`, `ekstrakurikuler`, `optimalkan`, `media_belajar`, `mapel_pendukung`, `jurusan_kuliah`, `contoh_tokoh`, `karier_potensial`, `saran`, `strategi_guru`; serta `aktif`
- **M_ITEM**: `item_id`, `instrumen_id`, `no_urut`, `teks`, `kode_dimensi`, `aktif`
- **M_TEKS**: `teks_id`, `kategori`, `urut`, `judul`, `isi`, `aktif`. Kategori yang ada: `konsep` (7), `saran_umum` (5), `pertimbangan_karir` (10) + `_intro` (1), `tokoh` (1), `disclaimer` (1), dan `template_narasi` (opsional, menimpa template bawaan)

### A3.4 Transaksi asesmen
- **SESI_TES**: `sesi_id`, `periode_id`, `nama_sesi`, `instrumen_id`, `responden`, `kelas_ids` (json), `mulai`, `selesai`, `acak_soal`, `tampil_hasil`, `status` (DRAFT/AKTIF/DITUTUP), `dibuat_oleh`, `created_at`, `updated_at`
- **JAWABAN** (satu lembar per peserta per sesi): `jawaban_id`, `sesi_id`, `siswa_id`, `responden`, `nama_responden`, `jawaban_json` (`{item_id: 1|0}`), `urutan_json` (urutan acak butir milik peserta ini), `progres` (%), `mulai_at`, `selesai_at`, `durasi_detik`, `status` (PROSES/SELESAI/DIRESET), `device`, `updated_at`
- **HASIL** (satu per lembar jawaban selesai): `hasil_id`, `jawaban_id`, `sesi_id`, `siswa_id`, `instrumen_id`, `responden`, `skor_json`, `persen_json`, `total_ya`, `skor_maks` (persen tertinggi), `dominan_kode` (dipisah spasi, mis. `"B G K"`), `dominan_nama`, `band_json`, `gaya_belajar`, `flag_kualitas` (json array), `narasi_json`, `kode_verifikasi`, `dihitung_at`

### A3.5 Pendukung
- **GROUPING**: `run_id`, `sesi_id`, `kelas_id`, `metode` (HETEROGEN/HOMOGEN), `jml_kelompok`, `parameter_json`, `hasil_json`, `dibuat_oleh`, `dibuat_at`
- **VERIFIKASI**: `kode` (format `KM-XXXX-XXXX`), `hasil_id`, `siswa_id`, `nama_siswa`, `kelas`, `jenis_dokumen`, `diterbitkan_at`, `diterbitkan_oleh`, `jml_cetak`
- **AUDIT_LOG**: `log_id`, `ts`, `user`, `role`, `aksi`, `entitas`, `entitas_id`, `detail` (dipangkas otomatis hingga 20.000 baris terakhir)

### A3.6 Relasi

```
PERIODE 1─n KELAS 1─n SISWA
PERIODE 1─n SESI_TES n─1 M_INSTRUMEN 1─n M_ITEM
                                   └─(dimensi_ref)─ M_DIMENSI
SESI_TES 1─n JAWABAN 1─1 HASIL 1─n VERIFIKASI
SISWA 1─n JAWABAN
SESI_TES + KELAS 1─n GROUPING
```

## A4. Instrumen & konten (ada di `km_master_data.json`)

| instrumen_id | Responden | Butir | Ambang | Status | Aktif bawaan |
|---|---|---|---|---|---|
| KM | SISWA | 80 (+10 butir dimensi S, nonaktif) | 70 | BAKU | ya |
| VAK | SISWA | 30 (V/A/K × 10) | 70 | UJI_COBA | tidak |
| KM_ORTU | ORTU | 16 (8 dimensi × 2) | 50 | UJI_COBA | tidak |
| KM_GURU | GURU | 16 (8 dimensi × 2) | 50 | UJI_COBA | tidak |

Dimensi KM (urutan resmi, menentukan urutan tampilan dan tie-break):

| Urut | Kode | Nama | Nama EN | Warna |
|---|---|---|---|---|
| 1 | B | Berbahasa | Linguistic | #2563EB |
| 2 | L | Logika | Logical-Mathematical | #7C3AED |
| 3 | G | Gambar-Spasial | Visual-Spatial | #DB2777 |
| 4 | K | Kinestetik | Bodily-Kinesthetic | #EA580C |
| 5 | M | Musikal | Musical | #CA8A04 |
| 6 | R | Interpersonal | Interpersonal | #16A34A |
| 7 | I | Intrapersonal | Intrapersonal | #0891B2 |
| 8 | N | Naturalis | Naturalist | #65A30D |
| 9 | S | Eksistensial-Spiritual | Existential-Spiritual | #0F766E (nonaktif, uji coba) |

**Kunci kode dimensi butir 1–80** (karakter ke-n = `kode_dimensi` butir ke-n). Jangan diubah:

```
MBIRMKGLNGMNIKKLGRRBBNLIKMMKMLLGMMNLRRBLINMBLIIGGRIRGKKRNIRIKRNILMBGBBKGBNKNBNGL
```

## A5. Mesin skor (aturan pasti)

### A5.1 Normalisasi jawaban
- `null`, `undefined`, atau `''` → **belum dijawab**
- `true`/`1` → Ya; `false`/`0` → Tidak
- Teks `0, tidak, no, n, false, t, -, x0, bukan` (huruf kecil) → Tidak
- **Karakter lain apa pun → Ya.** Ini meniru Excel lama, di mana sel berisi apa saja dihitung sebagai centang.

### A5.2 Rumus

```
untuk setiap dimensi aktif d:
  maks[d]   = jumlah butir aktif berkode d
  skor[d]   = jumlah butir berkode d yang dijawab Ya
  persen[d] = round2(skor[d] × 100 / maks[d])

ambang = M_INSTRUMEN.ambang_dominan, atau CONFIG skor.ambang_dominan bila kosong
DOMINAN = { d | persen[d] ≥ ambang }                      → dasar_dominan = 'AMBANG'
jika DOMINAN kosong DAN fallback_maks DAN persen tertinggi > 0:
  DOMINAN = { d | persen[d] = persen tertinggi }          → 'TERTINGGI' (bila seri, semuanya ikut)
jika tetap kosong                                         → 'KOSONG'

dominan_kode = DOMINAN dalam urutan dimensi (B L G K M R I N), dipisah spasi
urutan       = semua dimensi diurutkan persen menurun, tie-break oleh urut dimensi
```

Mode impor data lama (`kosongTidak = true`): butir yang tidak dijawab dihitung **Tidak**, dan `terjawab` dianggap sama dengan jumlah butir.

### A5.3 Band intensitas
Batas band (persen) = `band_*_max × 10`. Dengan default 3/6/8:

| Persen | Band |
|---|---|
| ≤ 30 | Rendah |
| ≤ 60 | Sedang |
| ≤ 80 | Tinggi |
| > 80 | Sangat Tinggi |

### A5.4 Flag kualitas jawaban

| Flag | Kondisi |
|---|---|
| `TIDAK_LENGKAP` | terjawab < jumlah butir |
| `SERAGAM_YA` / `SERAGAM_TIDAK` | semua butir terjawab dan semuanya Ya / semuanya Tidak (bila `flag_seragam`) |
| `TERLALU_CEPAT` | durasi < `round(min_detik × jml_butir / 80)` |
| `SEMUA_DOMINAN` | semua dimensi dominan dan jumlah dimensi > 2 |

Jika ada flag, narasi menambahkan catatan agar hasil dikonfirmasi lewat wawancara atau pengamatan BK.

### A5.5 Indikasi gaya belajar (turunan KM, bukan tes VAK)

```
Visual     = persen[G]
Auditori   = (persen[B] + persen[M]) / 2
Kinestetik = persen[K]
urutkan menurun; jika nilai teratas 0 → ''
jika selisih dua teratas < 10 → "Multi (X & Y)" atau "Multi (Visual, Auditori, Kinestetik)"
selain itu → nama yang teratas
```

Untuk instrumen VAK, `gaya_belajar` diisi nama dimensi dominan yang digabung dengan " & ".

### A5.6 Uji paritas (kriteria terima wajib)
`km_master_data.json → uji_paritas.sampel` berisi 24 baris. Untuk setiap baris: ubah 80 karakter `jawaban` menjadi Ya/Tidak untuk butir no_urut 1–80, lalu hitung dengan pengaturan `ambang 70, fallback true, kosongTidak true`. Hasil `skor` (urutan B L G K M R I N) dan `dominan_kode` **harus sama persis** dengan nilai di sampel. Target: **24/24**.

### A5.7 Bentuk keluaran `hitung()`

```json
{
  "skor": {"B":7,"L":6,"G":8,"K":7,"M":5,"R":2,"I":3,"N":7},
  "maks": {"B":10,"L":10,"G":10,"K":10,"M":10,"R":10,"I":10,"N":10},
  "persen": {"B":70,"L":60,"G":80,"K":70,"M":50,"R":20,"I":30,"N":70},
  "band": {"B":"Tinggi","L":"Sedang","G":"Tinggi","K":"Tinggi","M":"Sedang","R":"Rendah","I":"Rendah","N":"Tinggi"},
  "total_ya": 45, "total_item": 80, "terjawab": 80,
  "skor_maks": 80, "skor_tertinggi": 8,
  "dominan": ["B","G","K","N"], "dominan_kode": "B G K N",
  "dominan_nama": "Berbahasa, Gambar-Spasial, Kinestetik, Naturalis",
  "dasar_dominan": "AMBANG", "ambang": 70,
  "urutan": ["G","B","K","N","L","M","I","R"],
  "gaya_belajar": "Visual",
  "flag_kualitas": []
}
```

(Contoh ini adalah keluaran asli mesin untuk sampel paritas NIS 1001.)

## A6. Narasi otomatis (berbasis aturan, tanpa AI)

Narasi disusun dari paragraf-paragraf berikut, yang hanya muncul bila datanya ada:

| Kunci | Isi |
|---|---|
| `ringkasan` | 1 dominan → `NARASI_RINGKASAN`; ≥ 3 dominan → `_MULTI`; dasar TERTINGGI (di bawah ambang) → `_RENDAH` |
| `intensitas` | Maksimal 4 dimensi dominan: band, persen, dan kalimat pertama kolom `kekuatan` |
| `kombinasi` | Dua kode teratas diurutkan menurut urutan master → kunci 2 huruf (mis. `LN`) → arketipe dari 28 pasangan (`narasi.kombinasi`) dengan label, deskripsi, dan bidang |
| `pengembangan` | Dimensi terendah (band Rendah/Sedang) beserta `saran` |
| `posisi` | Dimensi yang lebih tinggi daripada rata-rata kelas (+n poin) |
| `gaya` | Indikasi gaya belajar dan `media_belajar` |
| `ortu`, `guru` | `saran` dan `strategi_guru` dari dimensi fokus |
| `kualitas` | Bila ada flag (label di `narasi.flag_label`) |
| `penutup` | Doa/harapan Islami dengan nama panggilan (kata "Muhammad", "Muh.", "M." dilewati) |

Keluaran juga memuat `label_profil` (mis. "Ilmuwan Alam"; bila hanya 1 dominan → "Unggul {nama}") dan `rekomendasi` terstruktur: `kekuatan`, `belajar`, `ekskul`, `jurusan`, `karier` per dimensi fokus (dominan, atau 2 teratas, maksimal 3).

Template memakai placeholder `{nama}`, `{panggilan}`, `{dominan}`, `{jumlah}`, `{ambang}`, `{dimensi}`, `{band}`, `{persen}`, `{kekuatan}`, `{a}`, `{b}`, `{label}`, `{deskripsi}`, `{bidang}`, `{saran}`, `{unggul}`, `{gaya}`, `{media}`, `{strategi}`, `{masalah}`. Template bawaan bisa ditimpa per pondok.

## A7. Analitik

| Fitur | Logika |
|---|---|
| Dashboard | Hasil KM **terbaru per siswa** pada periode aktif: rata-rata persen per dimensi, distribusi dominan, perbandingan L/P, kemajuan per kelas, jumlah flag kualitas |
| Rekap sesi/kelas | Agregat per dimensi (rata-rata, simpangan baku, jumlah dominan, distribusi band) + heatmap siswa × dimensi + 3 dimensi teratas kelas dengan rekomendasi strategi mengajar |
| Perbandingan siswa | Per dimensi: persen, **persentil kelas** (`(di bawah + 0,5 × sama) / n × 100`), selisih dari rata-rata kelas |
| Riwayat | Semua hasil seorang siswa lintas sesi/periode (tren) |
| Triangulasi | KM (diri) vs KM_ORTU vs KM_GURU; `sepakat` = dimensi yang dominan menurut ≥ 2 sumber |
| Kualitas instrumen | Per dimensi: **KR-20** = `k/(k−1) × (1 − Σpq / varTotal)`; analisis butir: p (proporsi Ya) dan korelasi butir-sisa (catatan "daya beda rendah" bila r < 0,2). Interpretasi (n ≥ 10): ≥0,8 Sangat baik · ≥0,7 Baik · ≥0,6 Cukup · selain itu Perlu ditinjau |

## A8. Auto-grouping

- **HETEROGEN** (kelompok kerja seimbang): urutkan siswa berdasarkan kecerdasan teratas lalu persennya, bagi secara *snake*, lalu perbaiki dengan *local search* (tukar anggota) menggunakan PRNG **mulberry32 ber-seed** agar hasilnya bisa diulang. Fungsi biaya: deviasi profil rata-rata kelompok dari profil kelas, ketimpangan putra/putri, dan kurangnya ragam kecerdasan dominan. Keluaran: `skorKeseimbangan` 0–100 = `max(0, round(100 − rata-rata deviasi × 2))`.
- **HOMOGEN** (kelompok minat/ekskul): kelompok per kecerdasan teratas, dengan batas jumlah kelompok dan kapasitas opsional. Siswa yang tidak muat dialihkan ke pilihan berikutnya sesuai urutan profilnya. Keluaran: persentase siswa yang ditempatkan di kecerdasan teratasnya.
- Hasil bisa diedit dengan *drag-and-drop*, disimpan ke riwayat, dan diekspor ke WhatsApp atau CSV.

## A9. Alur proses

```
[Admin/BK] buat SESI_TES (DRAFT) → pilih instrumen, kelas, jadwal → AKTIF
      │
[Siswa] login portal (NIS + token) → portal.sesiSaya
      → portal.mulai   : buat/ambil JAWABAN, acak urutan butir (disimpan di urutan_json)
      → portal.simpan  : autosave peta jawaban lengkap (idempoten), progres %
      → portal.selesai : server memanggil Scoring.hitung → HASIL + Narasi + kode verifikasi
      → (bila tampil_hasil) profil ringkas di HP
      │
[BK] monitor (belum/sedang/selesai/perlu perhatian) · reset peserta · tutup sesi (DITUTUP)
[BK] input angket kertas · impor data Excel/Google Form lama · hitung ulang
[BK/Wali] hasil → narasi → laporan cetak / PDF arsip → QR → halaman verifikasi publik
```

Status sesi: `DRAFT → AKTIF → DITUTUP`. Jendela waktu: `BELUM_MULAI | BERLANGSUNG | BERAKHIR | NONAKTIF` (dengan masa tenggang).
Status lembar: `PROSES → SELESAI`, atau `DIRESET` oleh BK.

## A10. Laporan & verifikasi

Delapan jenis dokumen, dirender di sisi klien dengan CSS `@page` A4/F4, radar SVG, dan QR:
1. Laporan individu (kop, identitas, radar, tabel skor + band, narasi, rekomendasi, tanda tangan, QR) — maksimal 3 halaman
2. Laporan massal (semua siswa satu kelas)
3. Rekap kelas (lanskap)
4. Cover
5. Lampiran konsep (teks `konsep`)
6. Angket kertas (untuk input manual)
7. Kartu login (NIS + token, 8 per halaman)
8. Arsip PDF ke Drive

Verifikasi: kode `KM-XXXX-XXXX` (alfanumerik acak). Halaman publik `?page=verifikasi&kode=…` menampilkan status SAH, nama siswa, **NIS yang disamarkan** (mis. `2•••`), kelas, sesi, kecerdasan menonjol, tanggal tes, dan tanggal terbit.

## A11. Keamanan & hak akses

| Kemampuan | ADMIN | BK | WALI | KEPSEK | SISWA |
|---|---|---|---|---|---|
| Pengaturan, pengguna, backup | ✔ | | | | |
| Master instrumen/teks, sesi, impor, hitung ulang | ✔ | ✔ | | | |
| Lihat hasil & laporan | semua | semua | **kelasnya saja** | semua | **miliknya saja** |
| Auto-grouping | ✔ | ✔ | ✔ (kelasnya) | lihat | |
| Mengerjakan tes | | | | | ✔ |

Kontrol lain: akun terkunci 10 menit setelah 5 kali salah password; wajib ganti password bawaan; hanya 8 rute publik; batas payload 8 MB; *escape* HTML; penjaga injeksi formula (`= + - @` di awal sel diberi awalan `'`) di database dan ekspor CSV; audit log; backup mingguan (8 salinan terakhir).

## A12. Daftar rute API (referensi penamaan)

`auth.*` (login, loginSiswa, logout, me, changePassword) · `users.*` · `config.*` · `master.{periode,kelas,instrumen,dimensi,item,teks}.*` · `master.modul.set` · `siswa.*` (list, get, save, delete, importTable, generateToken, kartu, pindahKelas, setStatus, template) · `asesmen.sesi.*` (list, get, save, delete, setStatus, monitor, resetPeserta) · `asesmen.{inputManual,importLegacy,importGoogleSheet,hitungUlang}` · `asesmen.hasil.{list,get}` · `portal.{sesiSaya,mulai,simpan,selesai,hasilSaya,hasilDetail}` · `scoring.{setelan,ujiExcel}` · `narasi.{hasil,generateSesi,template.list,template.save}` · `analitik.{dashboard,rekapSesi,perbandingan,riwayat,triangulasi,kualitasInstrumen}` · `grouping.{run,simpan,list,get,delete}` · `laporan.{individu,batch,rekap,cover,konsep,angket,kop,pdfArsip}` · `verifikasi.cek` · `sistem.{kesiapan,backup,pemicu,pemeliharaanInfo,pemeliharaanSekarang}`

---

# BAGIAN B — Rancangan Modul "Analisis Potensi Santri" di NUQTH

## B1. Tujuan & cakupan

Satu modul yang menyatukan empat analisis dalam **satu mesin instrumen generik**:

| Kode | Analisis | Sifat | Sumber data |
|---|---|---|---|
| **KM** | Kecerdasan Majemuk | Angket kecenderungan (*self-report*) | Port 1:1 dari Bagian A |
| **IQ** | Kecerdasan Intelektual | **Data hasil tes psikolog berlisensi** (jalur utama) dan/atau tes penalaran internal yang **bukan IQ** (jalur opsional) | Input/impor dari biro psikologi, atau tes pilihan ganda internal |
| **EQ** | Kecerdasan Emosional | Angket Likert *self-report* (+ opsional versi wali asuh/guru) | Butir disusun dan divalidasi oleh pondok |
| **SQ** | Kecerdasan Spiritual | Angket Likert reflektif, bernuansa pesantren | Butir disusun dan divalidasi oleh pondok |

Keluaran utama: **Profil Potensi Santri** terpadu (satu halaman ringkas + laporan lengkap) untuk bimbingan, penjurusan, penempatan kegiatan, dan komunikasi dengan wali santri.

## B2. Prinsip & batasan (WAJIB dipatuhi kode dan UI)

1. **IQ bukan angket.** Skor IQ yang sah hanya berasal dari alat tes psikologi terstandar dan berlisensi yang diadministrasikan serta diinterpretasi oleh psikolog. NUQTH **tidak boleh** membuat soal sendiri lalu menampilkan hasilnya sebagai "IQ". Jalur yang diizinkan:
   - **IQ-A (utama):** mencatat hasil dari biro/psikolog, yaitu nilai, alat tes, klasifikasi *apa adanya* dari laporan psikolog, nama psikolog/lembaga, tanggal tes, dan lampiran PDF laporan asli.
   - **IQ-B (opsional):** "Tes Penalaran Internal" pilihan ganda buatan pondok. Hasilnya **dinamai "Skor Penalaran"** dan dilaporkan sebagai persentil terhadap norma lokal pondok, **bukan** angka IQ dan **bukan** klasifikasi IQ.
2. **EQ dan SQ adalah profil kecenderungan**, bukan diagnosis, dan bukan penilaian atas keimanan atau akhlak santri. Hasil **tidak boleh** dipakai untuk hukuman, peringkat santri, atau syarat kenaikan kelas. UI dan laporan wajib menampilkan disclaimer.
3. **Butir EQ/SQ harus orisinal milik pondok.** Jangan menyalin butir dari instrumen berhak cipta (mis. MSCEIT, EQ-i, atau skala SQ komersial). Contoh butir di §B6 hanya **draf** yang harus ditelaah ahli (BK/psikolog) dan diuji coba. Instrumen baru selalu berstatus `UJI_COBA` sampai lolos validasi (§B6.4).
4. **Perlindungan data.** Data anak termasuk *data pribadi spesifik* dalam UU No. 27 Tahun 2022 tentang Pelindungan Data Pribadi (Pasal 4 ayat 2), dan pemrosesan data pribadi anak wajib mendapat persetujuan orang tua/wali (Pasal 25). Konsekuensi teknis:
   - Simpan **persetujuan wali santri** (`persetujuan_asesmen`) sebelum santri mengerjakan EQ/SQ atau sebelum data IQ dimasukkan.
   - Hak akses berlapis per jenis analisis (§B8). **IQ paling ketat**: hanya BK/psikolog dan Mudir, sedangkan wali kelas hanya melihat ringkasan yang disetujui BK.
   - Enkripsi kolom data IQ dan lampiran laporan psikolog *at rest*; audit setiap kali dibaca (`aksi = 'potensi.iq.view'`).
   - Masa simpan dan penghapusan mengikuti kebijakan pondok; sediakan ekspor dan penghapusan per santri.
5. **AI agent (MCP) hanya membaca ringkasan dan menyiapkan draf.** Agent tidak boleh mengubah skor, butir kunci, atau data IQ, dan tidak boleh mengirim hasil ke pihak luar tanpa persetujuan manusia (§B9).

## B3. Model konsep: mesin instrumen generik

Semua analisis memakai pola yang sama dengan KM: **Instrumen → Dimensi → Butir → Sesi → Lembar Jawaban → Hasil → Narasi → Laporan**. Yang berbeda hanya tiga hal: **jenis skala**, **metode skor**, dan **norma/kategori**.

| Jenis skala (`skala`) | Bentuk jawaban | Dipakai oleh |
|---|---|---|
| `YA_TIDAK` | 1/0 | KM, VAK, KM_ORTU, KM_GURU |
| `LIKERT_4` | 1–4 (STS, TS, S, SS), tanpa pilihan tengah | EQ, SQ (disarankan untuk remaja agar tidak menumpuk di tengah) |
| `LIKERT_5` | 1–5 | Opsional |
| `PILIHAN_GANDA` | id opsi; ada kunci benar | IQ-B (Tes Penalaran Internal) |
| `INPUT_EKSTERNAL` | tidak ada butir; formulir hasil | IQ-A (hasil psikolog) |

| Metode skor (`metode_skor`) | Rumus per dimensi | Dipakai oleh |
|---|---|---|
| `HITUNG_YA` | persen = jumlah Ya / butir × 100 (Bagian A) | KM |
| `RERATA_LIKERT` | skor butir (dibalik bila `arah = NEGATIF`: `nilai' = min + max − nilai`); rerata dimensi; persen = (rerata − min) / (max − min) × 100 | EQ, SQ |
| `JUMLAH_BENAR` | jumlah benar → skor mentah → persentil norma lokal | IQ-B |
| `EKSTERNAL` | tidak dihitung; disimpan apa adanya | IQ-A |

Kategori atau band untuk persen 0–100 diatur di tabel `potensi_kategori` per instrumen, sehingga KM tetap memakai band KM (≤30/≤60/≤80/>80), sementara EQ/SQ bisa memakai band sendiri. Contoh untuk EQ/SQ: ≤40 Perlu Dikembangkan · ≤60 Berkembang · ≤80 Baik · >80 Sangat Baik.

## B4. Skema database NUQTH (relasional, multi-tenant)

> Semua tabel memiliki `tenant_id` (pondok) dan indeks gabungan `(tenant_id, …)`. Tabel `santri`, `kelas`, `periode`, dan `users` milik NUQTH direferensikan, tidak dibuat ulang. Prefiks tabel: `potensi_`.

```sql
-- ===== MASTER =====
CREATE TABLE potensi_instrumen (
  id               uuid PRIMARY KEY,
  tenant_id        uuid NULL,            -- NULL = instrumen global bawaan NUQTH (mis. KM), bisa disalin per pondok
  kode             varchar(30) NOT NULL, -- KM, KM_ORTU, KM_GURU, VAK, EQ, EQ_WALI, SQ, IQ_EKS, PENALARAN
  jenis_analisis   varchar(10) NOT NULL, -- KM | IQ | EQ | SQ | VAK
  nama             varchar(200) NOT NULL,
  deskripsi        text,
  responden        varchar(10) NOT NULL, -- SANTRI | WALI_SANTRI | GURU | WALI_ASUH | PSIKOLOG
  dimensi_ref_id   uuid NULL REFERENCES potensi_instrumen(id), -- versi pendek ortu/guru memakai dimensi instrumen induk
  skala            varchar(20) NOT NULL, -- YA_TIDAK | LIKERT_4 | LIKERT_5 | PILIHAN_GANDA | INPUT_EKSTERNAL
  metode_skor      varchar(20) NOT NULL, -- HITUNG_YA | RERATA_LIKERT | JUMLAH_BENAR | EKSTERNAL
  ambang_dominan   numeric(5,2) NULL,    -- KM: 70; ORTU/GURU: 50; EQ/SQ: biasanya NULL (pakai kategori)
  fallback_maks    boolean DEFAULT true,
  acak_soal        boolean DEFAULT true,
  batas_waktu_menit int NULL,            -- hanya PENALARAN
  min_detik_wajar  int NULL,             -- untuk flag TERLALU_CEPAT (KM: 120 per 80 butir)
  petunjuk         text,
  disclaimer       text NOT NULL,
  status_validasi  varchar(10) NOT NULL DEFAULT 'UJI_COBA', -- BAKU | UJI_COBA
  versi            int NOT NULL DEFAULT 1,
  aktif            boolean DEFAULT false,
  urut             int,
  created_at timestamptz, updated_at timestamptz,
  UNIQUE (tenant_id, kode, versi)
);

CREATE TABLE potensi_dimensi (
  id            uuid PRIMARY KEY,
  instrumen_id  uuid NOT NULL REFERENCES potensi_instrumen(id),
  kode          varchar(10) NOT NULL,   -- KM: B L G K M R I N S | EQ: KD PD MD EM KS | SQ: lihat §B6.3
  urut          int NOT NULL,
  nama          varchar(100) NOT NULL,
  nama_en       varchar(100),
  warna         char(7),
  ikon          varchar(40),
  deskripsi     jsonb NOT NULL DEFAULT '{}',
  -- KM: {kemampuan, kepribadian, kekuatan, karakteristik, ekstrakurikuler, optimalkan,
  --      media_belajar, mapel_pendukung, jurusan_kuliah, contoh_tokoh, karier_potensial, saran, strategi_guru}
  -- EQ/SQ: {pengertian, ciri_tinggi, ciri_berkembang, saran_santri, saran_wali, strategi_ustadz}
  aktif         boolean DEFAULT true,
  UNIQUE (instrumen_id, kode)
);

CREATE TABLE potensi_butir (
  id            uuid PRIMARY KEY,
  instrumen_id  uuid NOT NULL REFERENCES potensi_instrumen(id),
  kode_butir    varchar(20) NOT NULL,   -- KM-001 … (pertahankan id lama KM)
  no_urut       int NOT NULL,
  teks          text NOT NULL,
  kode_dimensi  varchar(10) NOT NULL,   -- RAHASIA: tidak pernah dikirim ke klien peserta
  arah          varchar(8) NOT NULL DEFAULT 'POSITIF', -- POSITIF | NEGATIF (dibalik saat skor Likert)
  opsi          jsonb NULL,             -- PILIHAN_GANDA: [{id:'a',teks:'...'},...]
  kunci         varchar(10) NULL,       -- PILIHAN_GANDA: id opsi benar. RAHASIA
  media_url     text NULL,              -- gambar soal penalaran
  aktif         boolean DEFAULT true,
  UNIQUE (instrumen_id, kode_butir)
);

CREATE TABLE potensi_kategori (        -- band/kategori per instrumen (atau per dimensi bila dimensi_kode diisi)
  id            uuid PRIMARY KEY,
  instrumen_id  uuid NOT NULL REFERENCES potensi_instrumen(id),
  dimensi_kode  varchar(10) NULL,
  batas_atas    numeric(6,2) NOT NULL,  -- persen ≤ batas_atas → label ini (urut naik)
  label         varchar(40) NOT NULL,
  warna         char(7)
);

CREATE TABLE potensi_norma (           -- hanya PENALARAN: konversi skor mentah → persentil lokal
  id            uuid PRIMARY KEY,
  instrumen_id  uuid NOT NULL REFERENCES potensi_instrumen(id),
  tenant_id     uuid NOT NULL,
  kelompok      varchar(40) NOT NULL,   -- mis. 'SMP-7', 'TMI-1'
  skor_mentah   int NOT NULL,
  persentil     numeric(5,2) NOT NULL,
  n_sampel      int NOT NULL,
  dibuat_at     timestamptz
);

CREATE TABLE potensi_teks (            -- konsep, saran umum, disclaimer, template narasi, arketipe
  id uuid PRIMARY KEY, tenant_id uuid NULL, jenis_analisis varchar(10),
  kategori varchar(40), kunci varchar(60), urut int, judul text, isi text, aktif boolean DEFAULT true
);

-- ===== PERSETUJUAN =====
CREATE TABLE potensi_persetujuan (
  id uuid PRIMARY KEY, tenant_id uuid NOT NULL,
  santri_id uuid NOT NULL REFERENCES santri(id),
  wali_user_id uuid NULL,                 -- akun wali santri bila persetujuan via aplikasi
  cakupan text[] NOT NULL,                -- {'KM','EQ','SQ','IQ'}
  disetujui boolean NOT NULL,
  cara varchar(20),                       -- APLIKASI | FORMULIR_KERTAS
  bukti_url text NULL,
  disetujui_at timestamptz, dicabut_at timestamptz NULL
);

-- ===== TRANSAKSI =====
CREATE TABLE potensi_sesi (
  id uuid PRIMARY KEY, tenant_id uuid NOT NULL,
  periode_id uuid NOT NULL REFERENCES periode(id),
  instrumen_id uuid NOT NULL REFERENCES potensi_instrumen(id),
  nama varchar(200) NOT NULL,
  responden varchar(10) NOT NULL,
  kelas_ids uuid[] NOT NULL DEFAULT '{}',
  mulai timestamptz, selesai timestamptz,
  acak_soal boolean DEFAULT true, tampil_hasil boolean DEFAULT true,
  status varchar(10) NOT NULL DEFAULT 'DRAFT',  -- DRAFT | AKTIF | DITUTUP
  dibuat_oleh uuid, created_at timestamptz, updated_at timestamptz
);

CREATE TABLE potensi_lembar (           -- = JAWABAN di KM
  id uuid PRIMARY KEY, tenant_id uuid NOT NULL,
  sesi_id uuid NOT NULL REFERENCES potensi_sesi(id),
  santri_id uuid NOT NULL REFERENCES santri(id),
  responden varchar(10) NOT NULL,
  penilai_user_id uuid NULL,              -- wali santri / guru / wali asuh yang mengisi
  jawaban jsonb NOT NULL DEFAULT '{}',    -- {butir_id: nilai}
  urutan jsonb NOT NULL DEFAULT '[]',
  progres int DEFAULT 0,
  mulai_at timestamptz, selesai_at timestamptz, durasi_detik int,
  status varchar(10) NOT NULL DEFAULT 'PROSES', -- PROSES | SELESAI | DIRESET
  device text, updated_at timestamptz,
  UNIQUE (sesi_id, santri_id, responden, penilai_user_id)
);

CREATE TABLE potensi_hasil (            -- satu baris per lembar selesai (KM/EQ/SQ/PENALARAN)
  id uuid PRIMARY KEY, tenant_id uuid NOT NULL,
  lembar_id uuid UNIQUE REFERENCES potensi_lembar(id),
  sesi_id uuid, santri_id uuid NOT NULL, instrumen_id uuid NOT NULL,
  jenis_analisis varchar(10) NOT NULL, responden varchar(10) NOT NULL,
  skor jsonb NOT NULL,        -- {kode: skor mentah}
  maks jsonb NOT NULL,
  persen jsonb NOT NULL,      -- {kode: 0..100}
  kategori jsonb NOT NULL,    -- {kode: label band/kategori}
  rerata jsonb NULL,          -- Likert: {kode: rerata 1..4/5}
  skor_total numeric NULL,    -- Likert: rerata keseluruhan dalam persen; PENALARAN: jumlah benar
  persentil numeric NULL,     -- PENALARAN
  dominan text[] NOT NULL DEFAULT '{}', -- KM: kode dominan; EQ/SQ: kekuatan utama (kategori tertinggi)
  dasar_dominan varchar(10),
  urutan text[],
  gaya_belajar varchar(60),
  flag_kualitas text[] NOT NULL DEFAULT '{}',
  narasi jsonb NOT NULL DEFAULT '{}',
  label_profil varchar(80),
  kode_verifikasi varchar(20) UNIQUE,
  versi_mesin int NOT NULL,   -- naikkan bila aturan skor berubah, agar hasil lama dapat dihitung ulang
  dihitung_at timestamptz
);

CREATE TABLE potensi_iq_eksternal (     -- IQ-A: hasil psikolog berlisensi (DATA SENSITIF, terenkripsi)
  id uuid PRIMARY KEY, tenant_id uuid NOT NULL,
  santri_id uuid NOT NULL REFERENCES santri(id),
  tanggal_tes date NOT NULL,
  alat_tes varchar(120) NOT NULL,         -- nama alat tes sebagaimana tertulis di laporan psikolog
  skala_skor varchar(60),                 -- mis. "Wechsler (rerata 100, SB 15)" sesuai laporan
  skor_iq_enc bytea NOT NULL,             -- nilai IQ terenkripsi
  klasifikasi varchar(80) NOT NULL,       -- disalin APA ADANYA dari laporan; JANGAN dihitung ulang oleh NUQTH
  aspek jsonb NULL,                       -- subskala bila ada di laporan (verbal, performa, dll.)
  rekomendasi_psikolog text NULL,
  psikolog_nama varchar(150) NOT NULL,
  psikolog_sipp varchar(60) NULL,         -- nomor izin praktik bila tercantum
  lembaga varchar(150),
  lampiran_url text NULL,                 -- PDF laporan asli (privat)
  ringkasan_untuk_wali_kelas text NULL,   -- teks ringkas yang DISETUJUI BK untuk dibagikan
  diinput_oleh uuid NOT NULL, diinput_at timestamptz,
  diverifikasi_oleh uuid NULL, diverifikasi_at timestamptz NULL
);

CREATE TABLE potensi_profil (           -- profil terpadu terbaru per santri per periode (materialized)
  id uuid PRIMARY KEY, tenant_id uuid NOT NULL,
  santri_id uuid NOT NULL, periode_id uuid NOT NULL,
  hasil_km_id uuid NULL, hasil_eq_id uuid NULL, hasil_sq_id uuid NULL,
  hasil_penalaran_id uuid NULL, iq_eksternal_id uuid NULL,
  ringkasan jsonb NOT NULL DEFAULT '{}', -- lihat §B7
  narasi_terpadu jsonb NOT NULL DEFAULT '{}',
  status varchar(12) DEFAULT 'DRAF',     -- DRAF | DISETUJUI_BK
  disetujui_oleh uuid NULL, disetujui_at timestamptz NULL,
  UNIQUE (tenant_id, santri_id, periode_id)
);

CREATE TABLE potensi_grouping (...sama dengan GROUPING KM + tenant_id + jenis_analisis...);
CREATE TABLE potensi_verifikasi (...sama dengan VERIFIKASI KM + tenant_id; prefiks kode per jenis: KM-, EQ-, SQ-, PP- (profil)...);
-- Audit memakai tabel audit NUQTH yang sudah ada, dengan aksi berprefiks 'potensi.'
```

**Indeks yang disarankan:** `potensi_hasil(tenant_id, santri_id, jenis_analisis, dihitung_at DESC)`, `potensi_lembar(tenant_id, sesi_id, status)`, `potensi_butir(instrumen_id, no_urut)`.

**Pemetaan dari KM (GAS) ke NUQTH:**

| KM (Sheets) | NUQTH |
|---|---|
| M_INSTRUMEN | potensi_instrumen (+ `jenis_analisis`, `metode_skor`, `disclaimer`, `versi`) |
| M_DIMENSI (13 kolom deskripsi) | potensi_dimensi.deskripsi (jsonb) |
| M_ITEM | potensi_butir (+ `arah`, `opsi`, `kunci`) |
| M_TEKS | potensi_teks |
| SESI_TES / JAWABAN / HASIL | potensi_sesi / potensi_lembar / potensi_hasil |
| GROUPING / VERIFIKASI | potensi_grouping / potensi_verifikasi |
| CONFIG `skor.*`, `kualitas.*`, `modul.*` | kolom instrumen + pengaturan modul per tenant |
| SISWA, KELAS, PERIODE, USERS | tabel inti NUQTH |

## B5. Mesin skor generik

Wajib berupa fungsi murni dengan antarmuka berikut, dan wajib diuji unit:

```ts
type Skala = 'YA_TIDAK'|'LIKERT_4'|'LIKERT_5'|'PILIHAN_GANDA'|'INPUT_EKSTERNAL';
type Metode = 'HITUNG_YA'|'RERATA_LIKERT'|'JUMLAH_BENAR'|'EKSTERNAL';

interface InputSkor {
  instrumen: { skala: Skala; metode_skor: Metode; ambang_dominan?: number|null;
               fallback_maks: boolean; min_detik_wajar?: number|null; kode: string };
  dimensi:  { kode: string; nama: string; urut: number; aktif: boolean }[];
  butir:    { id: string; kode_dimensi: string; arah: 'POSITIF'|'NEGATIF'; kunci?: string|null; aktif: boolean }[];
  jawaban:  Record<string, unknown>;
  kategori: { dimensi_kode?: string|null; batas_atas: number; label: string }[];
  durasiDetik?: number|null;
  kosongTidak?: boolean;          // impor lama KM
  norma?: { skor_mentah: number; persentil: number }[]; // PENALARAN
}
function hitungPotensi(input: InputSkor): HasilSkor;   // tanpa I/O
```

Aturan per metode:
- **HITUNG_YA**: persis §A5 (normalisasi, persen, dominan + fallback, band dari `kategori`, flag, gaya belajar). **Harus lolos uji paritas 24/24.**
- **RERATA_LIKERT**:
  - Jawaban valid adalah bilangan bulat `min..max` (1..4 atau 1..5); selain itu dianggap belum dijawab.
  - Butir `NEGATIF` dibalik: `v' = min + max − v`.
  - `rerata[d]` dihitung dari butir terjawab; `persen[d] = round2((rerata[d] − min) / (max − min) × 100)`.
  - `skor_total` = rerata persen semua dimensi.
  - Kategori diambil dari `potensi_kategori`.
  - `dominan` = dimensi dengan persen tertinggi (seri ikut semua), yang di laporan disebut "kekuatan utama".
  - `area_kembang` = dimensi dengan kategori terendah.
  - Flag: `TIDAK_LENGKAP`; `TERLALU_CEPAT`; `POLA_LURUS` (≥ 90% jawaban bernilai sama); `INKONSISTEN` (rerata butir positif dan butir negatif yang sudah dibalik dalam satu dimensi berselisih > 1,5 poin), yang menandakan jawaban asal.
- **JUMLAH_BENAR**: benar bila `jawaban[id] === kunci`. `skor_total` = jumlah benar. Persentil diambil dari `potensi_norma` untuk kelompok santri; bila norma belum ada (n < 30), simpan skor mentah dan tandai `NORMA_BELUM_ADA`. **Tidak ada konversi ke angka IQ.**
- **EKSTERNAL**: tidak dihitung. Validasi formulir saja: nilai numerik dalam rentang wajar (mis. 40–160), alat tes, psikolog, dan klasifikasi wajib diisi.

## B6. Spesifikasi per analisis

### B6.1 KM — port 1:1
- Impor `km_master_data.json` sebagai instrumen global (`tenant_id NULL`): KM (80 butir aktif + 10 butir S nonaktif), KM_ORTU, KM_GURU, VAK, beserta 9+3 dimensi, 25 teks, template narasi, dan 28 arketipe.
- Pondok boleh menyalin instrumen ke tenant-nya untuk mengubah teks deskripsi, tetapi **`kode_dimensi` butir KM-001..KM-080 dikunci**.
- Semua fitur Bagian A (narasi, rekap, heatmap, triangulasi, KR-20, grouping, laporan, verifikasi) dibawa.

### B6.2 EQ — Kecerdasan Emosional (draf)
Kerangka 5 domain yang lazim dipakai dalam literatur kecerdasan emosional populer (Goleman), dirumuskan ulang untuk santri:

| Kode | Domain | Yang diamati |
|---|---|---|
| KD | Kesadaran Diri | Mengenali emosi sendiri, kekuatan, dan kelemahan |
| PD | Pengelolaan Diri | Menahan amarah, tenang saat tertekan, sabar |
| MD | Motivasi Diri | Gigih, bangkit dari kegagalan, menunda kesenangan demi tujuan |
| EM | Empati | Peka terhadap perasaan teman, peduli |
| KS | Keterampilan Sosial | Berkomunikasi, bekerja sama, menyelesaikan konflik, ukhuwah |

- Skala `LIKERT_4` (1 Sangat Tidak Sesuai … 4 Sangat Sesuai). Target 8 butir per domain (40 butir), dengan 25–30% butir `NEGATIF`.
- Versi `EQ_WALI` (diisi wali asuh/musyrif atau wali kelas) memakai 2 butir per domain untuk triangulasi, mengikuti pola KM_ORTU/KM_GURU.
- Contoh butir **DRAF** (wajib ditelaah dan diuji coba):
  - KD+: "Saya bisa menyebutkan apa yang sedang saya rasakan saat suasana hati berubah."
  - KD−: "Saya sering bingung mengapa saya tiba-tiba marah."
  - PD+: "Ketika kesal pada teman, saya menenangkan diri dulu sebelum berbicara."
  - PD−: "Saya mudah membanting barang ketika kecewa."
  - MD+: "Jika nilai hafalan saya kurang, saya mengulang sampai bisa."
  - EM+: "Saya menyadari ketika teman sekamar sedang sedih walaupun ia tidak bercerita."
  - KS+: "Saya bisa menyelesaikan perselisihan dengan teman tanpa bertengkar."
  - KS−: "Saya lebih suka menghindar daripada bekerja dalam kelompok."

### B6.3 SQ — Kecerdasan Spiritual (draf, nuansa pesantren)
Kerangka reflektif yang memadukan gagasan umum tentang kecerdasan spiritual (makna, nilai, kesadaran diri, ketabahan) dengan nilai pesantren. Dimensi **perlu ditetapkan bersama BK dan dewan asatidz**:

| Kode | Dimensi (usulan) | Yang diamati |
|---|---|---|
| MT | Makna & Tujuan Hidup | Menyadari tujuan belajar dan hidup sebagai ibadah |
| MQ | Muraqabah (Kesadaran Diri di hadapan Allah) | Merasa diawasi Allah, jujur saat tidak dilihat orang |
| SB | Sabar & Ketabahan | Tabah menghadapi kesulitan dan musibah |
| SY | Syukur & Qana'ah | Mensyukuri nikmat, tidak mudah iri |
| IH | Ihsan & Kepedulian | Berbuat baik kepada sesama dan lingkungan |
| NI | Nilai & Integritas | Teguh pada prinsip, amanah, menepati janji |

- Skala `LIKERT_4`, target 6 butir per dimensi (36 butir), dengan sebagian butir `NEGATIF`.
- **Bahasa butir reflektif ("Saya …"), bukan pertanyaan menilai ibadah** seperti jumlah shalat sunnah. Tujuannya refleksi diri, bukan audit amalan.
- Laporan SQ memakai bahasa penguatan, tidak menghakimi. Untuk santri, kategori terendah ditampilkan sebagai "sedang tumbuh".
- Contoh butir **DRAF**:
  - MT+: "Saya merasa belajar di pondok adalah bagian dari ibadah saya."
  - MQ+: "Saya tetap jujur mengerjakan tugas walaupun tidak ada ustadz yang mengawasi."
  - SB+: "Ketika menghadapi kesulitan, saya yakin ada hikmah di baliknya."
  - SY−: "Saya sering merasa iri dengan apa yang dimiliki teman."
  - IH+: "Saya senang membantu teman yang kesulitan memahami pelajaran."
  - NI+: "Saya berusaha menepati janji walaupun itu merepotkan."
- Hubungan dengan dimensi KM `S` (Eksistensial-Spiritual, 10 butir Ya/Tidak): pertahankan `S` sebagai bagian KM (opsional). SQ adalah instrumen terpisah yang lebih dalam; jangan menggabungkan skornya.

### B6.4 Prosedur validasi instrumen baru (EQ, SQ, PENALARAN)
1. **Telaah ahli**: BK/psikolog dan 2 asatidz menilai kesesuaian butir dengan dimensi, bahasa, dan kepantasan. Catat di `potensi_teks` kategori `catatan_validasi`.
2. **Uji keterbacaan**: 5–10 santri membaca butir dan menjelaskan maksudnya dengan kata-kata sendiri.
3. **Uji coba**: minimal 100 santri. Analisis per dimensi:
   - Reliabilitas **Cronbach's alpha** (Likert) atau **KR-20** (dikotomus); target ≥ 0,70.
   - Korelasi butir-total terkoreksi ≥ 0,30. Butir dengan r < 0,20 direvisi atau dibuang.
   - Untuk PENALARAN: indeks kesukaran p 0,3–0,8 dan daya beda ≥ 0,30.
4. Butir yang lolos → `status_validasi = BAKU`, `versi + 1`. Hasil dari versi uji coba tetap tersimpan dan ditandai.
5. Ulangi analisis setiap tahun dengan fitur "Kualitas Instrumen" (perluasan §A7: tambahkan alpha untuk Likert).

### B6.5 IQ
- **IQ-A (formulir hasil psikolog):** input satu santri atau impor CSV dari biro. Wajib melampirkan PDF laporan. Status `diverifikasi_oleh` (BK) sebelum hasil muncul di profil.
  - Tampilan bagi wali kelas hanya `ringkasan_untuk_wali_kelas`, tanpa angka.
  - Tampilan bagi wali santri: sesuai kebijakan pondok, disarankan lewat sesi konsultasi, bukan notifikasi otomatis.
- **IQ-B (Tes Penalaran Internal, opsional):** bank soal pilihan ganda (penalaran verbal, numerik, figural) buatan pondok dengan batas waktu.
  - Hasil: skor mentah, persentil norma lokal, dan profil subtes.
  - Label UI: **"Skor Penalaran (bukan IQ)"**.
  - Bila hasil psikolog tersedia, laporan mengutamakan hasil psikolog.

## B7. Profil Potensi Santri (terpadu)

`potensi_profil.ringkasan` (contoh):

```json
{
  "km":  { "dominan": ["L","N"], "label_profil": "Ilmuwan Alam", "gaya_belajar": "Kinestetik",
           "persen": {"B":50,"L":80,"G":60,"K":70,"M":30,"R":60,"I":50,"N":80}, "flag": [] },
  "eq":  { "skor_total": 72.5, "kategori_total": "Baik", "kekuatan": ["EM"], "area_kembang": ["PD"],
           "persen": {"KD":70,"PD":55,"MD":75,"EM":85,"KS":77}, "flag": [] },
  "sq":  { "skor_total": 78.0, "kategori_total": "Baik", "kekuatan": ["IH","SB"], "area_kembang": ["SY"],
           "persen": {"MT":80,"MQ":75,"SB":82,"SY":60,"IH":85,"NI":78}, "flag": [] },
  "penalaran": { "persentil": 74, "kelompok": "SMP-8", "label": "Skor Penalaran (bukan IQ)" },
  "iq": { "tersedia": true, "tampil": "RINGKASAN", "ringkasan": "Kemampuan intelektual mendukung program reguler; lihat laporan psikolog." },
  "rekomendasi": {
    "belajar": ["…"], "kegiatan": ["…"], "penjurusan": ["…"], "pendampingan": ["…"]
  },
  "sumber": { "km": "hasil_id…", "eq": "hasil_id…", "sq": "hasil_id…", "iq": "iq_eksternal_id…" }
}
```

Aturan penyusunan narasi terpadu (berbasis aturan, template di `potensi_teks`):
1. Pembuka: arketipe KM (§A6) sebagai poros "potensi dan minat".
2. EQ: kekuatan utama dan satu area pengembangan, dengan saran konkret untuk santri, wali asuh, dan wali santri.
3. SQ: kalimat penguatan pada kekuatan dan ajakan pada satu area yang sedang tumbuh, tanpa nada menghakimi.
4. IQ/penalaran: hanya bila tersedia **dan** peran pembaca berhak (§B8). Kalimatnya netral dan mengacu ke laporan psikolog.
5. Silang-analisis sederhana (contoh aturan):
   - KM `R` dominan **dan** EQ `KS` ≥ Baik → rekomendasi peran ketua kelompok/organisasi santri.
   - KM `I` dominan **dan** EQ `PD` Perlu Dikembangkan → rekomendasi pendampingan pengelolaan emosi oleh BK.
   - EQ `MD` tinggi **dan** SQ `SB` tinggi → santri tangguh; cocok sebagai mentor sebaya.
   - Simpan aturan ini sebagai data (`potensi_teks` kategori `aturan_silang`, format JSON kondisi → teks) agar bisa diubah tanpa deploy.
6. Penutup Islami (pola `NARASI_PENUTUP` KM).
7. Profil berstatus `DRAF` sampai disetujui BK (`DISETUJUI_BK`). Hanya profil yang sudah disetujui yang bisa dicetak atau dibagikan ke wali santri.

Laporan "Profil Potensi Santri": maksimal 2 halaman ringkas (radar KM, batang EQ, batang SQ, kotak penalaran/IQ sesuai hak akses, rekomendasi, tanda tangan BK, QR `PP-XXXX-XXXX`), ditambah lampiran laporan per analisis.

## B8. Peran & hak akses NUQTH

| Data / aksi | Admin Pondok | BK / Konselor | Psikolog (eksternal) | Mudir / Kepsek | Wali Kelas | Wali Asuh / Musyrif | Wali Santri | Santri |
|---|---|---|---|---|---|---|---|---|
| Kelola instrumen & sesi | ✔ | ✔ | | | | | | |
| Isi angket diri (KM/EQ/SQ/Penalaran) | | | | | | | | ✔ (bila ada persetujuan) |
| Isi angket penilai (KM_GURU, EQ_WALI) | | | | | ✔ | ✔ | ✔ (KM_ORTU) | |
| Lihat hasil KM / EQ / SQ | ringkasan | semua | semua | semua | kelasnya | santri asuhnya | anaknya (profil disetujui) | miliknya (ringkas) |
| Input / verifikasi IQ eksternal | | verifikasi | input | | | | | |
| Lihat angka IQ & PDF psikolog | | ✔ | ✔ | ✔ | ✗ (ringkasan saja) | ✗ | kebijakan pondok | ✗ |
| Setujui profil terpadu | | ✔ | | lihat | | | | |
| Kelola persetujuan wali | ✔ | ✔ | | | | | ✔ (miliknya) | |

Semua akses baca data IQ dan profil dicatat di audit.

## B9. API & alat MCP

**Rute API** (mengikuti pola penamaan KM): `potensi.instrumen.*`, `potensi.dimensi.*`, `potensi.butir.*`, `potensi.kategori.*`, `potensi.norma.hitungUlang`, `potensi.persetujuan.*`, `potensi.sesi.*` (termasuk monitor dan resetPeserta), `potensi.portal.{sesiSaya,mulai,simpan,selesai,hasilSaya}`, `potensi.hasil.{list,get,hitungUlang}`, `potensi.iq.{input,import,verifikasi,get}`, `potensi.profil.{susun,get,setujui,cetak}`, `potensi.analitik.{dashboard,rekap,perbandingan,riwayat,triangulasi,kualitasInstrumen}`, `potensi.grouping.*`, `potensi.laporan.*`, `potensi.verifikasi.cek` (publik).

**Alat MCP untuk AI agent** (Hermes/Claude Code). Setiap alat membawa konteks tenant dan peran pengguna yang mendelegasikan:

| Alat | Jenis | Catatan |
|---|---|---|
| `potensi_list_sesi` | baca | Filter periode/kelas/status |
| `potensi_monitor_sesi` | baca | Jumlah belum/sedang/selesai/flag, **tanpa jawaban butir** |
| `potensi_rekap_kelas` | baca | Agregat per dimensi; tanpa data IQ |
| `potensi_profil_santri` | baca | Mengikuti hak akses peran; angka IQ **tidak pernah** dikembalikan ke agent |
| `potensi_draf_sesi` | tulis (draf) | Membuat sesi berstatus DRAFT; aktivasi tetap oleh manusia |
| `potensi_draf_narasi` | tulis (draf) | Menyusun atau memperhalus narasi profil berstatus DRAF; persetujuan tetap oleh BK |
| `potensi_draf_pesan_wali` | tulis (draf) | Draf pesan undangan konsultasi; pengiriman wajib dikonfirmasi manusia |
| `potensi_kualitas_instrumen` | baca | Alpha/KR-20 dan butir bermasalah |

**Dilarang lewat MCP:** mengubah `potensi_butir.kode_dimensi`/`kunci`, mengubah `potensi_hasil` (skor), membaca atau menulis `potensi_iq_eksternal`, mengubah persetujuan wali, dan mengirim hasil ke luar sistem.

---

# BAGIAN C — Rencana implementasi & kriteria terima

## C1. Fase

| Fase | Isi | Kriteria terima |
|---|---|---|
| **P0 — Fondasi** | Migrasi tabel `potensi_*`, seeder dari `km_master_data.json`, pengaturan modul per tenant, kerangka hak akses §B8 | Migrasi naik/turun bersih; seeder menghasilkan 4 instrumen, 12 dimensi, 152 butir, 25 teks; tenant A tidak bisa membaca data tenant B (uji otomatis) |
| **P1 — Mesin skor** | `hitungPotensi()` untuk keempat metode + uji unit | **Paritas KM 24/24**; uji Likert dengan butir negatif, flag POLA_LURUS/INKONSISTEN; uji JUMLAH_BENAR + norma; EKSTERNAL menolak data tidak lengkap |
| **P2 — Sesi & portal** | Sesi, persetujuan wali, portal santri (autosave idempoten, acak butir, kunci tidak terkirim), penilai (wali asuh/guru/wali santri), monitor, reset, input kertas, impor lama KM | Uji: respons portal tidak memuat `kode_dimensi`/`kunci`; autosave yang dikirim berulang tetap menghasilkan state sama; santri tanpa persetujuan ditolak |
| **P3 — Hasil & narasi** | Hasil per analisis, narasi KM (port §A6), narasi EQ/SQ, template editable | Narasi KM untuk 3 profil contoh identik dengan aplikasi GAS |
| **P4 — IQ** | Formulir & impor IQ-A, enkripsi, verifikasi BK, audit baca; opsional bank soal Penalaran + norma | Wali kelas hanya menerima ringkasan; angka IQ tidak pernah muncul di respons API untuk peran tanpa hak; setiap baca tercatat di audit |
| **P5 — Profil terpadu** | Penyusunan `potensi_profil`, aturan silang (data-driven), persetujuan BK, akses wali santri | Profil DRAF tidak bisa dicetak atau dibagikan; aturan silang dapat ditambah lewat data |
| **P6 — Analitik & grouping** | Dashboard, rekap/heatmap per analisis, perbandingan persentil, riwayat, triangulasi, Kualitas Instrumen (KR-20 + alpha), grouping (port §A8, bisa memakai profil KM+EQ) | KR-20 sama dengan aplikasi GAS untuk data yang sama; grouping dengan seed sama menghasilkan kelompok yang sama |
| **P7 — Laporan & verifikasi** | 8 dokumen KM + laporan EQ, SQ, dan Profil Potensi; QR per jenis; halaman verifikasi publik (NIS disamarkan) | Laporan individu KM ≤ 3 halaman A4; Profil Potensi ≤ 2 halaman; kode palsu ditolak |
| **P8 — MCP & penguatan** | Alat MCP §B9 dengan pembatasan; uji keamanan; ekspor/hapus data per santri | Uji: alat MCP gagal saat mencoba mengubah skor atau membaca data IQ; ekspor dan hapus per santri berfungsi |

## C2. Uji wajib (ringkas)
1. Paritas skor KM 24/24 (data di JSON).
2. Isolasi tenant.
3. Kunci jawaban dan kode dimensi tidak bocor ke klien peserta.
4. Autosave idempoten; skor selalu dihitung ulang di server.
5. Hak akses per peran sesuai matriks §B8, terutama untuk IQ.
6. Persetujuan wali wajib sebelum EQ/SQ/IQ.
7. Penjaga injeksi formula pada ekspor CSV/Excel.
8. Batasan MCP (§B9).

## C3. Catatan migrasi dari aplikasi GAS SIT An Naba (bila diperlukan)
- Ekspor sheet `HASIL`, `JAWABAN`, `SESI_TES`, `GROUPING`, `VERIFIKASI` ke CSV → petakan `siswa_id` ke `santri_id` NUQTH lewat NIS/NISN → impor ke `potensi_*` dengan `versi_mesin = 1`.
- Jalankan `potensi.hasil.hitungUlang` untuk memastikan skor hasil impor identik dengan aslinya.
- Pertahankan kode verifikasi lama (`KM-XXXX-XXXX`) agar QR di laporan yang sudah tercetak tetap bisa diverifikasi.

---

## Lampiran — Ringkasan isi `km_master_data.json`

| Kunci | Isi |
|---|---|
| `instrumen` | KM, VAK, KM_ORTU, KM_GURU (lengkap dengan petunjuk dan status) |
| `dimensi` | B L G K M R I N S (KM) + V A K (VAK), masing-masing dengan 13 kolom deskripsi |
| `item` | 152 butir (KM 90 termasuk 10 butir S nonaktif, VAK 30, ORTU 16, GURU 16) |
| `teks` | konsep (7), saran_umum (5), pertimbangan_karir (10) + intro (1), tokoh (1), disclaimer (1) |
| `narasi.template` | 12 template paragraf |
| `narasi.kombinasi` | 28 arketipe pasangan kecerdasan (label, deskripsi, bidang) |
| `narasi.flag_label` | Label flag kualitas untuk narasi |
| `uji_paritas` | 24 sampel Excel beserta aturan uji |
