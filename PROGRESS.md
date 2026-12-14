# PROGRESS

| Fase | Status | Tanggal | Catatan |
| --- | --- | --- | --- |
| 0 Fondasi | SELESAI | 2026-12-13 | 72 test hijau, Pint & Larastan (level 6) lolos, `migrate:fresh --seed` bersih. CI belum diverifikasi di GitHub (repo belum ada). |
| 1 Organisasi & akun | SELESAI | 2026-12-13 | 178 test hijau (termasuk matriks izin 19 peran), Pint & Larastan lolos, `migrate:fresh --seed` bersih, dicek manual di browser. Branch `fase-1-organisasi-akun`, belum di-push. |
| 2 Master data & impor | SELESAI | 2026-12-13 | 240 test hijau (impor 500 santri + wali ≈ 2 detik), Pint & Larastan lolos, `migrate:fresh --seed --seeder=DemoSeeder` bersih (±35 detik), dicek manual di browser. Branch `fase-2-master-data`, belum di-push. |
| 3 Kehadiran | SELESAI (3A + 3B) | 2026-12-14 | 3A: 284 test hijau, branch `fase-3a-absensi`. 3B (geofence, absen wajah + embedding terenkripsi, antrean absen lokasi, deteksi fake GPS, kiosk, kedatangan santri, kartu RFID + API perangkat bertoken, persetujuan wali GPS/wajah): 341 test hijau, Pint & Larastan lolos, `migrate:fresh --seed --seeder=DemoSeeder` bersih. Dicek di browser 375px + curl API perangkat. Branch `fase-3b-wajah-lokasi`, belum di-push. |
| 4 Akademik & rapor | SELESAI | 2026-12-14 | Komponen nilai berbobot, input nilai grid (keyboard, simpan otomatis), ketuntasan & remedial, bank soal (Arab RTL + rumus MathML), tugas, CBT (tanpa akun, kunci perangkat, deteksi pindah tab, skor otomatis, koreksi esai), analisis butir, rapor per unit (nasional & diniyah Arab RTL) + antrean PDF, legger PDF/Excel, SKL + verifikasi QR publik. 405 test hijau, Pint & Larastan lolos, `migrate:fresh --seed` bersih, `npm run build` lolos. Rapor PDF 30 santri ±3 detik di job antrean (target < 60 detik). Branch `fase-4-akademik-rapor` (bercabang dari `fase-3b-wajah-lokasi` + commit sinkronisasi desain), belum di-push. |
| 5 Pembinaan | SELESAI | 2026-12-15 | Tahfidz (mushaf 6.236 ayat, setoran ziyadah/murajaah/tasmi', peta 30 juz, target, ujian tasmi', raport PDF, halaqah, BTQ), asrama (gedung, kamar, musyrif, penempatan, presensi malam/subuh, kejadian), BK (poin, ambang, **Surat Panggilan Wali PDF otomatis**, kasus, konseling terenkripsi, RIASEC), UKS (kunjungan prioritas, pemeriksaan IMT/gigi/mata, imunisasi), jurnal 7 Kebiasaan, ekskul, prestasi, BSAN publik anonim. 444 test hijau, Pint & Larastan lolos, `migrate:fresh --seed` bersih, `npm run build` lolos. Branch `fase-5-pembinaan` (dari `fase-4-akademik-rapor`), belum di-push. |
| 6 Keuangan inti | BELUM | | |
| 7 Keuangan lanjutan | BELUM | | |
| 8 Komunikasi & layanan | BELUM | | |
| 9 Dasbor & mutu | BELUM | | |
| 10 Portal, publik & PWA | BELUM | | |
| 11 REST API & webhook | BELUM | | |
| 12 MCP & AI Agent | BELUM | | |
| 13 Pengerasan & rilis | BELUM | | |

## Log sesi

### 2026-12-15 — Fase 5 Pembinaan
**Selesai**
- Skema (4 migrasi `2026_12_19_*`, 35 tabel): mushaf (`quran_surah`, `quran_ayat`), tahfidz (`halaqah`, `halaqah_anggota`, `tahfidz_target`, `setoran_hafalan`, `tahfidz_capaian`, `tasmi_ujian`, `btq_level`, `btq_santri`), asrama (`asrama_gedung`, `kamar`, `kamar_penghuni`, `presensi_asrama`, `kejadian_asrama`), BK (`pelanggaran_kategori`, `ambang_poin`, `pelanggaran`, `prestasi_santri`, `surat_panggilan`, `tindakan_disiplin`, `kasus_bk`, `konseling`, `konseling_peserta`, `tes_riasec`), UKS & kesiswaan (`uks_kunjungan`, `uks_pemeriksaan`, `imunisasi`, `kebiasaan_harian`, `ekskul`, `ekskul_anggota`, `ekskul_presensi`, `survei_aman`, `survei_aman_jawaban`, `laporan_perundungan`). Soft delete, `created_by/updated_by`, kolom sensitif terenkripsi.
- Izin baru: `tahfidz.*`, `asrama.*`, `bk.*`, `konseling.*`, `uks.*`, `kesiswaan.*`, `ekskul.*`, `bsan.*` dengan pemetaan per peran; policy `BerbasisPeta` (D-071). Setting baru `istilah.musyrif` + bagian tahfidz/BK di Pengaturan Pondok.
- Actions (`app/Actions/{Tahfidz,Asrama,Bk,Uks,Santri/Kesiswaan,Santri/Bsan}`, 51 Action, R1–R3, audit): setoran & pembatalan, target, halaqah & anggota, tasmi', BTQ, hitung ulang capaian; gedung/kamar/penempatan/presensi/kejadian; kategori & ambang poin, pelanggaran/prestasi/pembatalan, surat panggilan (draf/terbit/kirim/hasil/batal), tindakan disiplin, kasus BK, konseling (R3), RIASEC; kunjungan/selesai UKS, pemeriksaan, imunisasi; jurnal kebiasaan, ekskul (anggota/presensi/nilai); survei & laporan perundungan; unduh dokumen teraudit (`CatatUnduhPembinaan`).
- Kalkulasi murni: `Support/Tahfidz` (Mushaf, HitungTahfidz) dan `Support/Pembinaan` (PoinDisiplin, Imt, Riasec, SurveiRasaAman, AksesPembinaan). Kueri `Queries/Pembinaan/ProgresTahfidz`.
- PDF: Surat Panggilan Wali (kop, nomor, QR, poin, jadwal, tanda tangan; tanda DRAF) dan Raport Tahfidz (peta 30 juz Emas + tinta `#0B2824`, judul Arab lewat `ArabPdf`).
- UI panel (grup Pembinaan): **Tahfidz** (peta 30 juz per santri, bilah 30 segmen di daftar, status target berikon + teks), **Setoran Hafalan** (isian per halaqah, saran ayat lanjut, galat per baris), Halaqah, Target, Ujian Tasmi', Level BTQ; **Asrama** (kamar & penghuni), Gedung, **Presensi Asrama** (tombol segmen ≥ 44 px), Kejadian; **BK & Disiplin** (rekap poin + lampu), Pelanggaran, Prestasi, Surat Panggilan, Kasus, Konseling (buka catatan eksplisit), RIASEC, Kategori & Ambang; **UKS** (baris prioritas), Pemeriksaan, Imunisasi; **Kesiswaan** (jurnal 7 kebiasaan), Ekskul; **Aman & Nyaman** (laporan, survei). Item "Tahfidz" di navigasi bawah HP. Panduan: setoran, presensi asrama, pelanggaran, kunjungan UKS. CSS `resources/css/filament/admin/pembinaan.css` (token, 150–250 ms, `prefers-reduced-motion`).
- Publik: `/lapor-aman`, `/lapor-aman/cek`, `/survei-aman/{kode}` (D-070).
- Seeder: `PembinaanBawaanSeeder` (BTQ, 17 kategori poin, 4 ambang) + `MushafSeeder` dipanggil `ProductionSeeder`; `DemoPembinaanSeeder` (±15 detik) — 2 halaqah, ±2.500 setoran 3 bulan, target juz 29–30, 2 gedung/8 kamar, presensi 7 hari, 60+ pelanggaran → **2 Surat Panggilan Wali otomatis + PDF**, prestasi, kasus + konseling, RIASEC, 5 kunjungan UKS (2 prioritas), pemeriksaan, imunisasi, jurnal 7 hari, 3 ekskul, survei 24 responden, 2 laporan perundungan.

**Test**: 444 hijau (sebelumnya 405; +39). `php artisan test --parallel` (12 proses, ±13 menit): 443 lolos + 1 gagal di `SeederTest` (jumlah ustadz 45 → 46 karena akun demo `musyrif@` kini dijadikan pegawai) → asersi diperbarui + asersi Fase 5 ditambahkan, `SeederTest` dijalankan ulang: 4/4 lolos. Baru: `TahfidzTest` 5 (capaian 30 juz, validasi mushaf, cakupan pembimbing, pembatalan, target & tasmi'), `DisiplinKonselingTest` 3 (surat panggilan otomatis + PDF + unduh teraudit/403, sekali per TA, prestasi mengurangi poin, konseling terenkripsi & hanya konselor/mudir, agent ditolak), `AsramaUksKesiswaanTest` 3 (penempatan & kapasitas, presensi, UKS prioritas & penyamaran audit, jurnal kebiasaan, nilai ekskul), `BsanUiTest` 21 (lapor aman anonim tanpa IP, cek kode lacak, survei buka/tutup, 17 halaman panel, batas peran, raport tahfidz PDF), `tests/Unit/PembinaanHitungTest` 7 (mushaf, capaian, predikat, IMT, RIASEC, skor rasa aman). `npm run build`, Pint, Larastan lolos.

**Perbaikan yang ditemukan saat test**: `withoutGlobalScopes()` ikut melepas scope soft delete sehingga setoran yang dibatalkan tetap dihitung di capaian → semua kueri Pembinaan memakai `withoutGlobalScopes(['unit', 'kelas'])` (D-071); kolom `laporan_perundungan.status` terlalu pendek untuk `ditindaklanjuti` (14 → 20).

**Verifikasi browser (lokal, 375 px)**: `/lapor-aman` dan `/survei-aman/{kode}` — legend butir survei semula menabrak garis kartu, diperbaiki. Halaman panel (peta 30 juz, setoran, presensi asrama, rekap disiplin) diuji lewat test HTTP; belum dibuka visual karena butuh login + 2FA.

**Tertunda / catatan**: notifikasi WA ke wali (UKS prioritas, surat panggilan) → Fase 8; tool MCP Pembinaan → Fase 12; portal santri/wali untuk jurnal kebiasaan & survei → Fase 10.
### 2026-12-14 — Fase 4 Akademik & rapor
**Selesai**
- Skema (2 migrasi, 18 tabel): `komponen_nilai`, `pengaturan_rapor`, `penilaian`, `nilai`, `remedial`, `rapor`, `rapor_cetak`, `skl`, `soal`, `soal_opsi`, `ujian`, `ujian_kelas`, `ujian_soal`, `ujian_peserta`, `jawaban`, `ujian_kejadian`, `tugas`, `tugas_kumpul`. Soft delete untuk data nilai/soal/rapor, `created_by/updated_by`.
- Izin baru: `komponen_nilai` (view, kelola), `nilai` (view, input, finalkan, buka_kunci, remedial), `bank_soal` (view, kelola), `ujian` (view, kelola, awasi, koreksi), `tugas` (view, kelola), `rapor` (view, wali_kelas, terbitkan, cetak), `skl` (view, terbitkan, cabut). Cakupan nilai: kurikulum vs pengampu vs wali kelas (D-054).
- Actions (`app/Actions/Akademik/{Nilai,Rapor,Skl,Tugas,Ujian}` + komponen nilai): Simpan/Finalkan/Buka Kunci Nilai (R1/R1/R2), Catat Remedial, Atur Pengaturan Rapor, Simpan Catatan Rapor, Finalkan/Terbitkan Rapor, Cetak Rapor Kelas (antre) + Proses Cetak (job), Catat Unduh Akademik, Terbitkan/Cabut SKL, Buat/Nilai/Kirim Nilai Tugas, Buat/Ubah/Hapus Soal, Buat/Ubah/Terbitkan/Tutup Ujian, Perbarui Token, Atur Peserta CBT (jeda/tambah waktu/lanjut/reset), Masuk CBT, Simpan Jawaban, Catat Kejadian, Selesaikan, Koreksi Esai, Analisis Butir, Kirim Nilai Ujian. Semua: izin → validasi → transaksi → audit; nilai terkunci setelah final (buka kunci R2 + alasan).
- Kalkulasi murni di `app/Support/Akademik` (D-061): bobot & pembulatan (D-055), remedial (D-056), predikat, peringkat bersama, skor CBT (D-058), analisis butir (p, D 27%, pengecoh < 5%), rumus LaTeX → MathML (D-059), teks soal Arab RTL. PDF: `ArabPdf` (pembentuk huruf Arab untuk dompdf, D-057), templat rapor nasional & **rapor diniyah Arab RTL**, legger, SKL ber-QR, kartu ujian.
- UI: **Input Nilai** (grid spreadsheet: Tab/Enter/panah/Esc, Ctrl+S, simpan otomatis tanpa re-render sehingga kursor tidak lompat, kilat 250 ms pada sel tersimpan, sel kotor bertanda Amber, baris/sel aktif `#E5F6F4`, status Tuntas/Belum berikon + teks, angka `tabular-nums` rata kanan), **Ketuntasan & Remedial**, **Rapor Kelas** (catatan wali kelas, finalkan, terbitkan, cetak antre dengan status `wire:poll`, legger PDF/Excel, pengaturan rapor + tabel predikat), resource **Komponen Nilai**, **Bank Soal** (pratinjau Arab/rumus langsung), **Ujian** (+ layar **Awasi**: token, status peserta, jeda/+10 menit/reset, koreksi esai, analisis butir), **Tugas** (+ penilaian per santri), **SKL**. Panduan & Contoh untuk 4 halaman.
- Layar santri: **CBT** `/cbt` (D-060) — kanvas `#F9FBFB`, kartu soal putih border `#D9EAE7`, navigasi nomor (dijawab/ragu/belum), timer (Amber ≤ 5 menit, merah ≤ 1 menit), status simpan real-time + antrean ulang saat gagal/luring, pita peringatan pindah tab (tidak menggeser tata letak), lapisan jeda/pindah perangkat, pintasan ←/→ dan A–E; pengumpulan otomatis saat waktu habis (`cbt:kumpulkan-kedaluwarsa`). **Verifikasi SKL** `/verifikasi/{kode}` (publik, noindex, throttle 30/menit): lencana sah (aksen Emas) / dicabut / tidak ditemukan dengan cincin & ikon tergambar CSS (D-062), NIS disamarkan.
- DemoSeeder: `DemoAkademikSeeder` (±13 detik) — komponen bawaan & pengaturan rapor (TMI = diniyah Arab), nilai semester ganjil 7 kelas (±7.200 nilai), kelas perwalian `wali-kelas@` sampai rapor **terbit** + 3 remedial + catatan wali kelas + 1 SKL, bank soal 8 butir (Arab, rumus, semua jenis), 1 CBT selesai (26 peserta, 4 tidak hadir, esai sebagian dikoreksi, analisis butir), 1 CBT **sedang berlangsung 7 hari** untuk dicoba (kode akses ada di kartu ujian), 2 tugas. Total `migrate:fresh --seed` ±3 menit 20 detik.

**Test**: 405 hijau (sebelumnya 350; +55). `php artisan test --parallel` (12 proses, ±9,5 menit): 404 lolos + 1 gagal di asersi baru `SeederTest` (`template` di-cast enum sehingga `pluck` mengembalikan objek) → asersi diperbaiki dan `SeederTest` dijalankan ulang: 4/4 lolos. Baru: `NilaiTest` 10, `UjianCbtTest` 8, `RaporTest` 8 (termasuk PDF 30 santri < 60 detik di job antrean, rapor diniyah Arab, legger, SKL terbit/verifikasi/cabut), `TugasTest` 3, `AkademikUiTest` 13 (matriks akses 6 peran × 10 halaman, grid simpan + galat per sel, finalisasi → hanya-baca, remedial, rapor kelas lewat modal + cetak antre, unduhan teraudit & 403, bank soal Arab, layar awasi), `tests/Unit/AkademikHitungTest` 13 (bobot, pembulatan, predikat, remedial, peringkat, analisis butir, MathML, normalisasi isian Arab, pembentuk huruf PDF), `SeederTest` + asersi Fase 4. `npm run build`, Pint, Larastan lolos.

**Perbaikan yang ditemukan saat test**: closure `modifyQueryUsing(fn ($q) …)` di Ujian/Tugas/SKL membuat halaman daftar error 500 (Filament menyuntik parameter berdasarkan nama → wajib `$query`); `BuatTugas` menyimpan `instruksi` null ke kolom NOT NULL (kini string kosong).

**Verifikasi browser (lokal, 800 px)**: `/verifikasi/{kode}` sah & tidak ditemukan (404, lencana tergambar); `/cbt` masuk dengan peserta demo → soal teracak, simpan otomatis "Tersimpan HH:MM:SS", pintasan C & →, soal Arab RTL Amiri, isian campuran Latin–Arab, rumus. Pecahan inline semula terlalu kecil → `math-style: normal`. Muat ulang mempertahankan jawaban & sisa waktu dari server. Satu peserta demo di CBT berlangsung kini berstatus "sedang mengerjakan" (bisa di-reset dari layar Awasi).

**Belum dicek di browser**: halaman panel yang butuh login + 2FA (grid Input Nilai, Rapor Kelas, Awasi Ujian) — diuji lewat test Livewire/HTTP; deteksi pindah tab & mode luring CBT di peramban sungguhan; tampilan PDF dicek lewat test (isi & waktu), belum dibuka visual di penampil PDF.

**Tertunda / catatan**
- Tool MCP akademik (`nilai_rekap`, `nilai_input_batch`, `rapor_status_kesiapan`, `soal_buat_draf`, …) → Fase 12. Portal santri (kumpul tugas, lihat nilai/rapor) → Fase 10; unggah berkas tugas ikut portal.
- Rapor tahfidz, KHS/transkrip, P5/kokurikuler, XP/lencana, kelas daring, asisten AI pembuat soal → fase terkait (5/9/12).
- Mesin PDF tetap dompdf; Browsershot belum dipasang (cukup ubah `nuqth.pdf.bentuk_arab`, D-057). Antrean demo memakai `QUEUE_CONNECTION=database`, perlu `php artisan queue:work` agar cetak rapor berjalan di lokal.

### 2026-12-14 — Sinkronisasi Sistem Desain & Animasi (SPEC v1.2 §15A, §15A.8, Lampiran A)
**Selesai** (hanya tampilan; `app/Actions`, `app/Policies`, `database` tidak berubah — `git diff --stat` kosong)
- Fondasi: `resources/css/tokens.css` (token §15A.7, tinta di atas Amber/Emas, risiko R0–R3, durasi 150/200/250 ms, utilitas `.nq-angka`/`.nq-arab`/`.nq-kode`/`.nq-skeleton`, reduced-motion global), tema panel `resources/css/filament/admin/theme.css` (+ `kehadiran.css` pengganti gaya inline), `app.css` & `kiosk.css` memakai token yang sama. Font self-host (Plus Jakarta Sans, Amiri, JetBrains Mono). Paket npm baru: `motion`, 3 paket Fontsource.
- Panel: primer Deep Toska (palet eksplisit `Palet`, shade 600 = `#006D63`), warna semantik, dark mode mati, sidebar Deep Toska bisa diciutkan, Ctrl/Cmd+K, 5 grup navigasi enum `GrupNavigasi` (+ Ringkasan) untuk 35 Resource/Page, elevasi datar border `#D9EAE7`, widget hero Ringkasan (salam + pintasan sesuai izin).
- Komponen: `<x-nq.empty-state>`, `<x-nq.status>`, `<x-nq.arab>`, `<x-nq.skeleton>`; Empty State global + 8 resource (Santri → "Impor Data Santri"); slide-over Panduan & Contoh di 8 halaman; banner luring; ikon pada 4 enum status.
- Fase 3: tombol "Tandai Semua Hadir" (Absen Kelas & Absensi Pegawai), tombol status 44 px 1.2rem, Izin bertinta gelap, baris berwarna + ikon, Simpan dinonaktifkan saat luring, navigasi bawah ustadz (disembunyikan di layar fokus), antrean Absen Wajah & Lokasi jadi kartu (badge Amber, "Curiga fake GPS", Setujui Toska / Tolak merah outline), skeleton saat filter laporan.
- Showcase: Login (ornamen bintang-8 + sirkuit, kartu masuk bertahap), Kiosk terang (header Toska + jam besar, bingkai kamera, penanda kesiapan Kamera/Kartu RFID, panel hasil ±40% layar dengan nama 3rem: berhasil hijau + centang tergambar + cincin, sudah tercatat biru, gagal merah + goyang; Motion + cadangan tanpa gerak). Halaman pesan kiosk, portal, dan beranda publik memakai token.
- `CLAUDE.md`: 5 aturan UI/animasi Lampiran A v1.2 + ringkasan sistem desain di repo. Keputusan D-047…D-053.

**Test**: 350 hijau (tambah `SistemDesainTest` 9). `FeatureFlagsTest` memakai `unitId: 5` sebagai "unit lain" dan gagal saat paralel bila unit baru kebetulan ber-id 5 (auto-increment MySQL tidak ikut di-rollback); diganti `$tmi->id + 1` (hanya test). `npm run build` lolos (panel JS tambahan 0,5 KB gzip, kiosk JS 3,7 KB gzip, tema 77 KB gzip vs bawaan ±706 KB mentah). Pint & Larastan lolos.

**Verifikasi browser**: beranda publik & login (desktop + 375 px: ornamen, kartu bertahap, tombol Masuk Deep Toska setelah perbaikan palet — sebelumnya toska muda berteks gelap); layar Kiosk dirender tanpa menulis DB lalu dicek di 1280×800 & tablet tegak (layar mulai, panel hasil berhasil/gagal, tanpa galat konsol selain 401 ping karena tanpa cookie perangkat).

**Belum dicek di browser**: layar yang butuh login (sidebar, Ctrl+K, antrean kartu, alur Absen Kelas < 30 detik, navigasi bawah, banner luring) karena akun demo di DB lokal tidak memakai sandi bawaan seeder; perilakunya diuji lewat test HTTP/Livewire. Emulasi `prefers-reduced-motion` belum dicoba di browser (hanya kode). Kamera/RFID kiosk di tablet sungguhan belum.

### 2026-12-14 — Fase 3A Kehadiran
**Selesai**
- Skema: `absensi_harian` (unik santri+tanggal), `absensi_sesi` (unik jadwal+tanggal+santri, `metode` manual/qr, `waktu_scan`), `izin_santri` (nomor surat, status diajukan→disetujui→keluar→kembali / ditolak / batal, petugas & GPS keluar-kembali), `jurnal_mengajar` (+verifikasi), `penugasan_pengganti`, `jadwal_piket`, `laporan_keamanan_kelas` + `laporan_keamanan_santri`, `absensi_pegawai`. Soft delete, `created_by/updated_by`.
- Izin baru: `absensi` (view, catat_harian, catat_sesi, koreksi), `izin_santri` (view, create, putuskan, gerbang), `jurnal` (view, isi, verifikasi), `piket` (view, update, pengganti), `keamanan_kelas` (view, lapor, tindak_lanjut), `absensi_pegawai` (view, catat). Pengaturan baru `absensi.*` (hari sekolah, 3 ambang bolos, toleransi kembali) + tab **Kehadiran** di Pengaturan Pondok.
- Actions (`app/Actions/Absensi`, `Kepegawaian\CatatAbsensiPegawai`): Catat Absensi Harian (wali kelas, R1), Catat Absensi Sesi & Scan Kartu (ustadz pengampu/pengganti, R1), Koreksi Absensi (R2, alasan), Ajukan/Putuskan Izin (R1/R2, nomor `NNN/kode/IZN/romawi/tahun`), Catat Gerbang Izin (keluar/kembali, terlambat), Isi & Verifikasi Jurnal, Tugaskan Pengganti (R2, cek bentrok), Buat/Hapus Jadwal Piket, Lapor & Tindak Lanjut Keamanan Kelas, Catat Absensi Pegawai (R2).
- Query: `HariEfektif`, `SesiMengajar`, `KelasKosong`, `KartuSantri`, `IzinBerjalan`, `RekapKehadiran`, `PolaBolos`, `RekapAbsensiPegawai`.
- UI (grup navigasi **Kehadiran**): **Absen Saya** (mobile: sesi hari ini + kelas perwalian), **layar Absen Kelas** (tombol H/S/I/A/D besar, bawaan Hadir, Simpan menempel di bawah, jurnal disimpan dalam ketukan yang sama, izin terisi otomatis, mode pindai QR kamera/USB, koreksi tanggal lampau untuk pemegang izin), Laporan Kehadiran (per kelas/per santri, unduh Excel & PDF), Rekap Bolos, Izin Keluar/Masuk (+surat izin PDF A5 ber-QR, tercatat di audit cetak), Jurnal Mengajar (verifikasi per baris & massal), Kelas Kosong & Pengganti, Jadwal Piket, Keamanan Kelas, Absensi Pegawai (kisi harian + rekap bulan & jumlah jurnal).
- DemoSeeder: `DemoKehadiranSeeder` — 30 hari ke belakang: ±13.500 absen harian, ±54.600 absen sesi, ±1.640 jurnal (±75% terverifikasi), 12 santri berpola bolos (alpa tersebar, beruntun, bolos jam pelajaran), 40 izin (sebagian terlambat, ditolak, masih di luar), 36 jadwal piket, 10 laporan keamanan, ±1.080 absensi pegawai, 1 hari libur demo di tengah rentang, 2 pengganti hari ini. Kelas perwalian & sesi akun demo `ustadz@`/`wali-kelas@` hari ini sengaja belum diabsen supaya bisa dicoba. Deterministik, idempoten; `migrate:fresh --seed --seeder=DemoSeeder` ±2 menit 10 detik (sebelumnya ±35 detik).

**Test yang ditambah (44, total 284)**: absen harian/sesi (wali kelas vs kelas lain, anggota kelas, libur kalender, bukan hari sekolah, efektif khusus, tanggal lampau → koreksi beralasan, ustadz lain ditolak, hari selain jadwal, pengganti hanya pada tanggalnya, QR ganda/kelas lain/palsu, **32 santri dalam < 45 query**, agent R1 jalan & R2 tertahan, dry-run tidak menyimpan), izin (alur lengkap + nomor + terlambat 40 menit, irisan izin, cakupan wali kelas, prefill keluar vs sakit), jurnal (kunci setelah verifikasi, verifikasi massal lintas unit ditolak), kelas kosong (jam, libur, hilang setelah diabsen), pengganti (pengampu sendiri, bentrok jam), piket, keamanan kelas, absensi pegawai, rekap (hari efektif, belum tercatat ≠ alpa, %), pola bolos (beruntun melompati Jumat), matriks akses 10 peran × 12 halaman, alur Livewire (Absen Saya, **simpan 32 santri + jurnal satu ketukan**, prefill izin & pindai kartu, koreksi beralasan, verifikasi jurnal, tugaskan pengganti, setujui izin + cetak surat, laporan + unduh Excel/PDF, kisi absensi pegawai, pengaturan kehadiran).

**Verifikasi manual (browser 375×812, akun Ustadz demo)**: Absen Saya menampilkan 3 sesi hari ini; kelas 1B (30 santri) — tandai 1 Alpa + keterangan, 1 Sakit, isi materi jurnal, Simpan → kembali ke Absen Saya dengan lencana ✓ 30/30 dan Jurnal ✓, tersimpan 28 hadir/1 sakit/1 alpa + jurnal; **±11 detik** dari layar terbuka sampai tersimpan (termasuk jeda alat uji). Mode pindai di 3A: kartu santri lewat input pemindai USB → Hadir berlabel QR, kartu tak dikenal ditolak "Kartu bukan anggota kelas ini", sisanya otomatis Alpa; tanpa kamera muncul pesan cadangan. Tidak ada galat konsol. Kamera & `BarcodeDetector`/jsQR di HP sungguhan belum dicoba.

**Tertunda / catatan**
- Fase 3B: RFID, wajah, geofence/fake GPS, kiosk, absensi pegawai otomatis (D-032).
- Notifikasi WA ke wali saat alpa/izin/terlambat → Fase 8; pemeriksa harian & dasbor → Fase 9; tool MCP kehadiran → Fase 12.
- Hari sekolah masih global, belum per unit (D-033). Pelapor keamanan kelas oleh santri menunggu portal (Fase 10).
- Demo jadwal hanya 4 hari (Sab, Ahad, Sen, Sel), jadi absen sesi demo hanya di hari itu.
- `npm i -D jsqr` memperingatkan skrip instal esbuild tidak dijalankan (kebijakan npm 11); build Vite tidak dicek ulang di fase ini.

### 2026-12-13 — Fase 2 Master data & impor
**Selesai**
- Paket: `openspout/openspout` ^4.33, `barryvdh/laravel-dompdf` ^3.1. `composer audit` bersih.
- Skema: `ruang`, `pegawai`, `santri` (uuid untuk QR, NIK terenkripsi + `nik_hash`, status, kelas aktif), `wali` + pivot `santri_wali` (utama, terima notifikasi), `kelas` + riwayat `kelas_santri` (satu kelas aktif per santri per TA dijamin DB), `mapel`, `mapel_kelas` (pengampu), `jam_pelajaran` (profil pagi/sore/malam), `jadwal`, `mutasi_santri` (nomor surat otomatis), `impor_batch`. Soft delete, FK, `created_by/updated_by`.
- Izin baru: `santri` (+`lihat_nik`, `cetak`, `view_kelas`), `wali`, `pegawai` (+`lihat_rekening`), `kelas`, `mapel`, `jadwal`, `ruang`, `impor`, `mutasi`, `kenaikan_kelas`; cakupan kelas untuk ustadz & wali kelas (D-030).
- Actions: Santri (Buat/Ubah/Hapus, Hubungkan/Lepas Wali, Menempatkan Kelas, Mutasi masuk/keluar/pindah unit), Wali (Buat/Ubah), Kepegawaian (Buat/Ubah/Ubah Status Pegawai — membuat akun ustadz/tendik), Akademik (Ruang, Mapel, Jam Pelajaran, Kelas, Atur/Lepas Pengampu, Tempatkan Santri, Jadwal dengan deteksi bentrok ustadz/ruang/slot, Kenaikan Kelas Massal naik/tinggal/lulus), Impor (Santri+wali, Wali, Pegawai), Dokumen (`CatatCetakDokumen`).
- Dokumen PDF: kartu santri CR80 depan-belakang (logo, foto, QR uuid, janji santri, maks 4 logo sponsor) per santri/per kelas/aksi massal, buku induk (biodata, wali, riwayat kelas, mutasi), surat mutasi.
- UI Filament: Data Santri (tab Biodata/Alamat/Kesehatan, detail + relasi Wali/Riwayat Kelas/Mutasi, aksi Cetak & Mutasi), Data Wali Santri, Ustadz & Tendik, Kelas (anggota + pengampu), Mata Pelajaran, Jam Pelajaran, Ruang, Jadwal Pelajaran (peringatan bentrok sebelum simpan), Jadwal per Kelas (kisi hari × jam), Pusat Impor Data (unduh template + lembar Petunjuk, Periksa dulu, Simpan, riwayat), Kenaikan Kelas (saran otomatis, Pratinjau dry-run, Proses).
- DemoSeeder: `DemoMasterDataSeeder` — 18 kelas (6 per unit) + ruang, 24 mapel, jam pelajaran, 45 ustadz (termasuk akun demo `ustadz@` dan `wali-kelas@`), pengampu, 432 jadwal tanpa bentrok (lewat `BuatJadwal`), 540 santri & 700 wali lewat `ImporSantri` (150 pasang kakak-adik berbagi wali). Deterministik, idempoten.

**Test yang ditambah (62, total 240)**: Santri (enkripsi NIK di DB, duplikat via hash, masking di audit/hasil, cakupan unit & kelas, soft delete, wali kakak-adik, agent R2/R3), Pegawai (akun + peran, rekening rahasia), Jadwal (bentrok ustadz lintas unit beda profil jam, ruang, slot, beda hari/TA nonaktif tidak bentrok), Kelas & Mutasi (kapasitas, riwayat, kenaikan pratinjau = proses tanpa simpan, lulus, nomor surat), Impor (template dibaca ulang, >500 baris ditolak, Periksa dulu tidak menyimpan, galat per baris, simpan sebagian, email ada dilewati, NIK butuh izin, **500 santri + wali dari .xlsx < 30 detik** — terukur ±2 detik), Cetak PDF (kartu tepat 2 halaman per santri, per kelas, buku induk, surat mutasi, 403 tanpa izin, 404 di luar cakupan, audit), matriks akses 11 peran × 15 halaman Fase 2, alur Livewire (form santri, NIK tersembunyi, bentrok jadwal, Pusat Impor unggah→periksa→simpan, Kenaikan Kelas), seeder (jumlah data & idempoten).

**Verifikasi manual (browser, akun Admin Unit demo)**: Jadwal per Kelas 1A TMI terisi tanpa bentrok; Pusat Impor tampil dengan riwayat 6 batch demo; Kenaikan Kelas 3A → pratinjau 30 lulus tanpa menyimpan; kartu santri PDF. Uji ini menemukan & memperbaiki: kartu meluber jadi 4 halaman (elemen ber-`bottom` di dompdf), dan galat 500 di semua tabel Filament karena closure `modifyQueryUsing(fn (Builder $q) …)` — Filament menyuntik parameter berdasarkan nama, wajib `$query`.

**Tertunda / catatan**
- Foto santri/pegawai disimpan sebagai path di disk privat; unggah foto lewat form & medialibrary menunggu ekstensi `exif` (D-027).
- Bagian nilai di buku induk → Fase 4. Kamar/halaqah santri → Fase 5. Akun portal santri/wali → Fase 10.
- Impor berjalan sinkron (≤ 500 baris ±2 detik); antrean/Horizon bila nanti dibutuhkan (Fase 8).
- Persetujuan dua orang untuk mutasi/kenaikan massal (R3 untuk agent sudah ditolak) → tabel `persetujuan` Fase 6.
- Akun demo `wali-kelas@` kini juga berperan ustadz karena dicatat sebagai pegawai ustadz.


### 2026-12-13 — Fase 1 Organisasi & akun
**Selesai**
- Paket: `spatie/laravel-permission` ^8.6, `bacon/bacon-qr-code` ^3.1 (QR 2FA). `composer audit` bersih. `lang/id/validation.php` lengkap (utang D-012 lunas).
- Skema: `yayasan`, `units` (+ pivot `unit_user`), `tahun_ajaran` (satu aktif per unit dijamin kolom generated + unique), `kalender_events`, tabel spatie, kolom akun di `users` (HP, 2FA, `wajib_ganti_sandi`, `last_login_at`, soft delete, created_by/updated_by), FK `feature_flags.unit_id → units`.
- RBAC: 19 peran bawaan SPEC §5.1 + registri izin `config/nuqth_izin.php` (modul → aksi, peran → pola izin); label peran dari istilah/pengaturan; `PeranSeeder` tidak menimpa kustomisasi pondok. `Actor::fromUser` membaca izin spatie; panel hanya untuk peran staf; cakupan unit lewat pivot + global scope `TerikatUnit`.
- Actions (Policy → validasi → transaksi → audit, risiko dideklarasikan): Organisasi (UbahYayasan, BuatUnit, UbahUnit, HapusUnit), Akademik (Buat/Ubah/Aktifkan/Tutup Tahun Ajaran, GantiSemesterAktif, Buat/Ubah/Hapus Agenda Kalender), Akun (BuatAkun, UbahAkun, UbahPeranAkun, UbahStatusAkun, ResetSandiAkun, Reset2faAkun, MasukSebagai, AkhiriMasukSebagai, BuatPeran, UbahIzinPeran, UbahProfilSendiri). `UbahPengaturan` diperluas (rekening, sponsor kartu, teks panjang).
- Query baca: `KalenderAkademik` (`isLibur`, `jumlahHariEfektif`, `agendaPada`) untuk absensi Fase 3; `IdentitasPondok::belumLengkap()`.
- UI Filament: Unit Pendidikan, Tahun Ajaran & Semester, Kalender Akademik, Pengguna & Akun (reset sandi, reset 2FA, nonaktifkan, masuk sebagai), Peran & Izin (checklist per modul), Pengaturan Pondok bertab (Identitas, Alamat & Kontak, Beranda, Surat & Kartu, Rekening, Yayasan, Istilah), Profil (ganti sandi + 2FA), banner "Identitas pondok belum lengkap" dan banner "Anda sedang masuk sebagai …", logo pondok jadi logo panel.
- Keamanan: 2FA TOTP + kode pemulihan (MFA bawaan Filament), wajib untuk Super Admin, Mudir, Bendahara; paksa ganti sandi setelah dibuat/direset admin; sesi diakhiri saat akun dinonaktifkan/sandi direset; Super Admin aktif maks. 2 dan yang terakhir dilindungi; tidak bisa mengubah peran/status diri sendiri.
- Seeder: `ProductionSeeder` + peran & izin + baris yayasan; `DemoSeeder` = identitas demo, 3 unit (TMI, SMP, SMK), TA 2026/2027 aktif, 8 agenda, 1 akun per peran (`<peran>@nuqth.test`, sandi `DEMO_ADMIN_PASSWORD`), semua lewat ActionRunner.

**Test yang ditambah (106, total 178)**: matriks akses halaman 19 peran × 14 halaman; Unit & Yayasan; Tahun Ajaran (satu aktif per unit di Action & DB, ditutup tak bisa diubah, cakupan admin unit); Kalender & hari efektif; Akun (cakupan unit, gabung unit, SoD, kuota & Super Admin terakhir, reset sandi tidak tercatat, sesi diakhiri, reset 2FA); Peran (izin kustom, Super Admin tetap, uraian pola); 2FA (wajib per peran, login TOTP benar/salah, batas 5 percobaan); santri/wali/alumni ditolak panel; paksa ganti sandi; masuk sebagai + kembali; Pengaturan Pondok bertab + unggah logo; banner tampil/hilang/tidak untuk peran tanpa izin; form Filament unit/akun/peran; risiko agent (R3 ditolak, R2 tidak langsung jalan, R1 jalan) & dry_run; Telepon; seeder idempoten.

**Verifikasi manual (browser)**: login Super Admin → dialihkan ke setup 2FA → aktifkan dengan kode TOTP → dasbor + banner identitas; buat unit MA dan akun ustadz (HP tersimpan `62…`) lewat panel; masuk sebagai ustadz (menu hanya Dasbor & Kalender, banner masuk-sebagai) → kembali; logout → login dengan tantangan TOTP; logo diisi → banner hilang dan logo tampil di panel. Uji ini menemukan & memperbaiki: nama pondok bawaan tidak terdeteksi sebagai "belum diisi" (kunci config bertitik), dua test URL `/edit` yang salah (seharusnya `/ubah`), akun demo kehilangan peran setelah rollback migrasi, dan checklist peran sempit di layar kecil.

**Tertunda / catatan**
- Impor akun dari Excel → Fase 2 (Pusat Impor). OTP WhatsApp → Fase 8.
- Persetujuan pengaju ≠ penyetuju untuk perubahan peran/izin → Fase 6 (tabel `persetujuan`); sementara aturan D-019.
- Cakupan izin `kelas:/halaqah:/kamar:` → fase yang membuat entitasnya.
- Aktivasi 2FA oleh pengguna sendiri dilakukan halaman bawaan Filament dan belum tercatat di audit (reset oleh admin tercatat).
- Teks bawaan Filament `id` salah ketik ("authenticatorp") di form 2FA — dari paket vendor, belum di-override.
- Lokal perlu `php artisan storage:link` agar logo yang diunggah tampil.
- CI di GitHub belum diverifikasi (repo belum ada).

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
- Peran & izin nyata (spatie), 2FA, identitas pondok lengkap, terjemahan validasi Indonesia → Fase 1 (selesai).
- Redis/Horizon, idempotency, antrean persetujuan agent → fase 8/11/12 (D-006, D-009).

## Pertanyaan terbuka untuk pemilik produk
(SPEC Lampiran C, butir 2–7 masih terbuka)
- Unit pendidikan pondok pertama dan modul ⚙ mana yang aktif (BOS, ANBK, P5, Rapor SMK, Pengabdian, Dapur).
- Gateway WA (self-hosted / Fonnte) dan gateway pembayaran (Midtrans / Xendit).
- Penyedia AI utama dan anggaran bulanan.
- Ambang "transaksi besar" dan daftar penyetuju.
- Rutinitas agent yang boleh R1 otomatis pada bulan pertama.
- Format rapor diniyah per unit.

## Log Fase 3B — Wajah, Lokasi, Kiosk, RFID (2026-12-14)

- **Test**: 341 hijau (tambahan: WajahGeoTest, WajahLokasiTest 20, PerangkatApiTest 14, WajahLokasiUiTest 16, cek data demo 3B di SeederTest). Pint & Larastan lolos.
- **Embedding wajah** dihapus permanen saat persetujuan dicabut / wajah dihapus (keputusan pemilik produk, pengecualian aturan soft delete). Riwayat persetujuan, absen, dan audit tetap ada.
- **Verifikasi browser (375×812, akun Admin Unit demo)**: antrean Absen Wajah & Lokasi (6 menunggu, alasan fake GPS tampil, foto bukti lewat URL bertanda tangan → 200 image/jpeg no-store), setujui → tercatat Dinas Luar; Perangkat Absen → tambah pembaca RFID → token tampil sekali. curl `/api/perangkat/v1`: ping ok, tempel pegawai → masuk, tempel ganda → "sudah ditempel", kartu asing ditolak, token salah 401. Uji ini menemukan & memperbaiki: Select enum mengirim objek enum ke Action (helper `Aksi::polos`), modal kredensial meluber di layar sempit.
- **Belum dicek**: kamera & GPS di HP sungguhan (face-api di browser), aktivasi kiosk dan layar kiosk di tablet sungguhan, tampilan modal kredensial setelah perbaikan (belum dilihat ulang di browser). DECISIONS.md D-039…D-046 belum ditulis.
