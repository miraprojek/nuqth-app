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
- Desain & warna WAJIB merujuk Bagian 15A docs/SPEC.md (v1.3) dan `resources/css/tokens.css` (palet senada nuqth.id, D-252: Kanvas Ivory `#FAF9F6`, kartu putih, teks & navigasi aktif Midnight Teal `#062B28`, tombol Emerald Teal `#0D5C58`, Antique Gold `#D4AF37` untuk aksen/AI/Mutu/Keuangan dan tombol di zona gelap; zona gelap `--nq-sc-*` hanya untuk topbar & header beranda HP, kapsul navigasi bawah, header portal, login, kiosk, hero publik). Jangan pakai warna bawaan Filament/Tailwind tanpa token.
- Larangan kontras: JANGAN pernah memasang teks putih di atas latar emas (`#D4AF37`/`#F0D27A`) atau zamrud cerah (`#22C55E`); selalu gunakan `--on-gold` (`#062B28`) atau `--on-cerah` (`#0E1A16`). Amber `#B45309` memakai teks putih (`--on-warn`). Teks kecil di kartu `--nq-sorot` wajib di atas alas kaca `--nq-sorot-kaca`. Status lampu lalu lintas (hijau/amber/merah) wajib disertai ikon atau teks.
- Angka keuangan & nilai wajib memakai `tabular-nums` (rupiah rata kanan); teks Arab wajib `dir="rtl" lang="ar"` dengan font `Amiri` / `Noto Naskh Arabic`. Dark mode dinonaktifkan di v1.
- Gunakan sistem animasi mikro & hierarki visual yang sudah dipasang di repo (ikuti pola Zona Showcase vs Zona Operasional di Bagian 15A.8; jaga durasi mikro 150–250 ms, kompatibel dengan Livewire morphing, dan hormati `prefers-reduced-motion`).
- JANGAN menambah library frontend berat baru (terutama React/Framer Motion) tanpa persetujuan di `docs/DECISIONS.md`; maksimalkan stack animasi yang sudah terdaftar di `package.json`.

## Sistem desain di repo (SPEC v1.3 §15A)
- Token: `resources/css/tokens.css` (diimpor tema panel `resources/css/filament/admin/theme.css` + `showcase.css` (dasbor bento & header HP) + `subhalaman.css`, `resources/css/app.css`, dan `resources/css/kiosk.css`). Skala warna Filament di `App\Filament\Support\Palet` (`zamrud()`, `netral()`). Nama token `--nuqth-*`/`--status-*` dipertahankan; jangan menulis HEX lama Toska–Emas atau mint `#3CC6A0`. `--nq-sc-primary` hanya untuk teks, ikon, dan fokus; latar tombol emas = `--nuqth-gold` + `--on-gold` (D-252).
- Komponen Blade: `<x-nq.empty-state>`, `<x-nq.status>` (ikon + teks), `<x-nq.arab>`, `<x-nq.skeleton>`, pola sub-halaman `<x-nq.ringkas-angka>`, `<x-nq.progres>`, `<x-nq.pintasan-baris>`; kelas utilitas `.nq-angka`, `.nq-arab`, `.nq-kode`, `.nq-skeleton`, `.nq-ubin`.
- Grup navigasi: enum `App\Filament\Support\GrupNavigasi` (5 grup ber-ikon + Ringkasan). Resource/Page baru WAJIB memakai salah satu case-nya.
- Shell admin (D-113): desktop ≥ 1024 px = rel ikon + panel menu berkelompok (sidebar selalu ringkas, dikunci CSS), tab pil grup topbar (`App\Filament\Support\TabGrup`), pil Panduan topbar (event `nq-buka-panduan`); < 1024 px = kapsul navigasi bawah gelap untuk semua pengguna (`NavigasiBawah`, ikon di `IkonGaris`).
- Menu panel (D-230): Resource/Page baru WAJIB didaftarkan di `App\Filament\Support\SubNavigasi::kelas()` (dijaga `MenuPanelTest`); pilarnya sama dengan `navigationGroup`. Susunan dan izin menu hanya lewat `MenuPanel`; tampilan di `filament/shell/sidebar.blade.php`, `resources/js/filament/menu.js`, `menu.css`.
- Beranda publik `/` (D-250): `--nq-pb-*` adalah warna induk; hanya `tokens.css` dan `resources/css/publik/beranda.css` (berlaku di `body.nq-pb--beranda`) yang boleh memakainya; teks emas memakai `--nq-pb-gold-teks`, bukan `--nq-pb-gold`. Bagian tanpa data tidak dirender; status SPMB hanya lewat `BerandaPublik::spmb()`, foto hero hanya lewat `BerandaPublik::hero()` (slot Hero, lalu `pondok.foto_hero`, lalu emblem; tanpa foto contoh) (D-251).
- Ikon tab (D-253): layout baru ber-`<head>` (selain PDF) WAJIB memuat `<x-nq.ikon-tab />`; jangan menulis `<link rel="icon">` sendiri atau memakai `->favicon()`. Isinya hanya lewat `App\Support\Publik\IkonTab`.
- Panduan & Contoh: tambah view `resources/views/panduan/*.blade.php` lalu daftarkan di `App\Filament\Support\Panduan::PETA`; tombol "?" hanya muncul bila konten ada.
- Animasi: Zona Operasional = CSS + Alpine `x-transition` (token `--nq-dur-1..3`); Zona Showcase = stagger CSS `[data-nq-muncul]` + modul `resources/js/showcase/` (`latar.js` Canvas 2D untuk `canvas[data-nq-latar]` dalam `wire:ignore`; `muncul.js` Motion mini + `inView` untuk `data-nq-tampak`/`data-nq-cincin`/`data-nq-grafik`), dimuat dinamis. Nilai akhir selalu dirender server. Lihat D-047…D-053, D-110…D-114.

## AI Agent, Tur & Pemandu (Fase 12, D-125…D-131)
- Tool MCP: `app/Mcp/Tools/<Domain>/*` turunan `AgentTool` (`$scope`, `$risk`), daftar di `PondokServer::TOOLS`; baca → `app/Queries/**`, tulis → `$this->jalankan(Action)` (ActionRunner). Teks pengguna → `untrusted_text`. R2 → `AntreanAgent`; R3 tidak pernah jadi tool. Skenario evaluasi: `tests/AgentEvals/*.md`.
- Skop baru WAJIB memuat izin pembatas cakupan (`santri.view_kelas`, `nilai.view`, dst.) di `config/nuqth_skop.php` (D-235). Model tanpa global scope unit WAJIB disaring manual: pendaftar lewat `PendaftarTerjangkau`, sesi potensi lewat `SesiTerjangkau`, `unit_id` surat lewat `diUnit()`.
- Tool tulis baru didaftarkan di dataset `tests/Mcp/TulisKatalogTest.php`; tool baca otomatis ikut `BocorKatalogTest` (penanda data terlarang).
- AI apa pun lewat `AiGateway::obrolan(PermintaanAi)` (kuota, anggaran rupiah, FilterPii, sirkuit, `ai_pemakaian`); tes memakai `aiPalsu()` (driver `fake`, HTTP keluar diblokir).
- Tur Interaktif: tandai elemen dengan `data-nq-tur="<kunci>"`, lalu tambahkan langkah di `App\Support\Tur\RegistriTur` (skenario per peran; target desktop/HP/`pilih`). Mesin: `resources/js/tur/mesin.js` (satu overlay, aman `livewire:navigated`). Progres: Action `CatatProgresTur`.
- Pemandu AI: konteks dari `App\Support\Pemandu\PetaFitur` (hanya halaman yang `canAccess()`); tombol hanya dari kunci `[AKSI:buka|tur:<kunci>]` yang ada di peta pengguna. Slide-over Panduan (tab Panduan · Tanya Pemandu AI · Tur) dirender di semua halaman panel.
- AI Tutor: `TanyaTutor` (santri pemilik akun saja), teks Arab jawaban lewat `TeksArab::segmen()` + `portal.tutor-teks`; pengawasan riwayat via `AksesTutor` + `BukaRiwayatTutor` (diaudit).

## Masuk terpadu (Tahap 12A, D-132…D-134)
- Satu halaman masuk `/admin/login` (`App\Filament\Pages\Auth\MasukTerpadu`) untuk staf, santri, dan wali; identitas Email/NISN/NIP(NIY/NUPTK)/No. HP lewat `App\Support\Auth\PenentuIdentitas`. GET `/portal/masuk` hanya pengalihan.
- Jalur masuk baru (kode email, Google, passkey, dst.) WAJIB berakhir di `GerbangMasuk::lanjutkan()` — akun ber-TOTP selalu ditantang kode aplikasi; jangan pernah memanggil `Auth::login` langsung untuk akun itu.
- Pesan gagal masuk/kirim kode/lupa sandi selalu generik (jangan bocorkan keberadaan akun); kode & tautan tidak pernah disimpan polos atau dikirim lewat outbox.
- URL disk `public` root-relatif (`/storage`); jangan kembalikan ke `APP_URL` (pratinjau FileUpload macet lintas origin).

## Dua rombel & kurikulum (Tahap 12B, D-135…D-143)
- Satu santri bisa punya dua rombel aktif (`pondok_tmi` + `formal`). `santri.kelas_id` = rombel **utama** saja; daftar peserta rombel WAJIB lewat `Santri::anggotaRombel()` / `AnggotaRombel`, bukan `where('kelas_id', …)`.
- Kemurnian rumpun hanya lewat `KonteksRombel::pastikanMurni()`. Periode lintas unit dicocokkan lewat **nama** (`Periode`), bukan `tahun_ajaran_id`.
- Isi silabus dibaca lewat `PetaSilabus` (kelas intensif memakai pemetaan); jadwal santri lewat `JadwalGabungan`; stempel foto jurnal lewat `StempelFoto`.
- Teks Arab panjang di PDF wajib dipecah `ArabPdf::tampil($teks, $maks)`; jangan biarkan DomPDF membungkusnya.

## Event ujian & CBT (Tahap 12C-1, D-144…D-148)
- `ujian_event_peserta` = peserta event (nomor, QR, kelayakan); `ujian_peserta` = **sesi** pengerjaan CBT. Jangan tertukar.
- Mesin baru hanya untuk `ujian` ber-`bank_soal_id` (`app/Actions/Cbt`, `app/Support/Cbt`); ujian lama tetap di `app/Actions/Akademik/Ujian`.
- `kunci_json` DILARANG sampai ke browser/Livewire peserta: kirim kode posisi lewat `UrutanBeku::keBrowser()`, terjemahkan dengan `dariBrowser()`.
- Bentrok sesi lewat `BentrokSesi`; skor lewat `SkorCbt`; saran esai (kata kunci/AI) tidak pernah langsung menjadi skor.
- Hapus sesi = arsip ke `ujian_sesi_arsip`. Ekspor Excel wajib lewat `SelAman`.

## Perintah
- Test: php artisan test --parallel (Windows: tambah --processes=4)
- Gaya: ./vendor/bin/pint && ./vendor/bin/phpstan analyse
- Reset data demo: php artisan migrate:fresh --seed --seeder=DemoSeeder
- MCP lokal: lihat docs/AGENT.md

## Ujian tulis & lisan (Tahap 12C-2, D-149…D-163)
- Satuan hari-H = `ujian_ruang_sesi` (event × tanggal × sesi × ruang); roster lewat `RosterRuang`. Bentrok lewat `RadarUjian` (merah memblokir tahap berlangsung) — jangan cek bentrok sendiri.
- Generator (`app/Support/Ujian/*`, `app/Support/Lisan/*`) murni & deterministik; Action mengunci event, menampilkan pratinjau (dry_run), dan tidak menggeser baris `dikunci`.
- Mode Pengawas/Penguji di `/tugas-ujian` diakses lewat **penugasan**, bukan izin panel. Layar `/layar/lisan/{token}` tanpa nama/NIS/kelas.
- Naskah & tanda tangan di disk privat + URL bertanda tangan; unduhan dokumen ujian lewat rute `ujian.cetak` (`DokumenUjian`) dan selalu diaudit `CatatCetakUjian`.
- Honor hanya estimasi (`EstimasiHonor`), tanpa jurnal/kuitansi/pajak; nominatif tanpa NIK/rekening. Sinkron nilai gabungan hanya lewat `SinkronNilaiGabungan` (R2, `PenulisNilai`).

## Standar PDF, transkrip, ijazah & alumni (Tahap 12D-2, D-178…D-185)
- Semua PDF resmi mengikuti `docs/STANDAR-PDF.md`: kerangka `dokumen/_layout-*`, komponen `<x-pdf.*>`, dan palet cetak SPEC §15A. Jangan membuat bingkai, kop, atau strip QR sendiri.
- Tabel panjang lewat `<x-pdf.tabel>`; kartu/label potong lewat `dokumen/ujian/_lembar`. Isi Kartu Santri hanya lewat `DataKartuSantri` (tanpa NIK, NISN, tanggal lahir, PIN, saldo; 9 mm teratas kosong untuk lanyard) (D-231, D-232).
- PDF berkerangka hanya dibuat lewat `DokumenAkademik::pdf()` dengan `kop` dari `DokumenAkademik::kop($unitId)` (null = Pondok) dan `@include('dokumen._kop-resmi')`. Struk dan label koperasi tetap HTML (D-234).
- Dokumen ber-QR baru: `periode_label` WAJIB memuat jalur/unit, supaya dokumen Pondok dan Formal satu santri tidak saling menandai DIGANTI (D-180).
- Isi transkrip lewat `DataTranskrip`, isi ijazah lewat `DataIjazah` + `RedaksiIjazah` (L/P); keduanya dibekukan di `data` saat terbit. Syarat ijazah hanya lewat `PeriksaClearance`, dihitung ulang saat terbit.
- Nilai Niha'i & Ujian Praktik kelas akhir hanya dibaca lewat `NilaiKelasAkhir` (D-186, D-187). `nilai_ujian_sekolah` WAJIB difilter `jalur`; komponen praktik diubah lewat `id`, tidak dihapus.
- Ornamen contoh hanya untuk pratinjau; penerbitan resmi wajib ornamen unggahan lembaga. Scan dan ornamen di disk `local` lewat `BerkasPrivat`, dikirim `UnduhIjazah::kirim()` (`private, no-store`) dan diaudit.
- `alumni.angkatan` = tahun lulus, `alumni.angkatan_ke` = nomor angkatan. Alumni boleh tanpa `santri_id`: di Portal pakai `KonteksPortal::alumni()`, jangan menganggap `santri()` selalu ada. Halaman Portal baru untuk alumni didaftarkan di `AksesPortal::RUTE_ALUMNI`.
- Menjalankan beberapa proses tes sekaligus di luar `--parallel` WAJIB memberi `TEST_TOKEN` dan basis data berbeda; tanpa itu `Storage::fake` saling menghapus.

## Analisis Potensi (Tahap 12E-1, D-188…D-193)
- Acuan: `docs/SPEK-ANALISIS-POTENSI.md` + `database/data/km_master_data.json`. Skor hanya lewat `HitungPotensi` (murni; paritas 24 sampel di `tests/Unit/Potensi`), penyimpanan hasil hanya lewat `PengolahHasil`.
- `kode_dimensi` dan `kunci` DILARANG sampai ke HTML/snapshot Livewire pengisi. Kode dimensi KM-001…080 terkunci.
- Cakupan data lewat `AksesPotensi` (`hasil`, `sesi`, `kelasSesi`), bukan `where('unit_id', …)`; peserta lewat `PotensiSesi::peserta()` (unik per santri).
- Instrumen baru (EQ/SQ/IQ, 12E-2): tambah baris master + case `JenisDokumenVerifikasi`, bukan tabel atau mesin baru.
- Halaman publik QR tidak menampilkan kecerdasan dominan; ekspor tetap lewat `SelAman`.

## EQ, SQ, IQ & Profil Terpadu (Tahap 12E-2, D-194…D-199)
- Izin wali hanya lewat `PersetujuanPotensi` (`pastikan`/`saring`); Action baru untuk EQ/SQ/PENALARAN/IQ WAJIB memanggilnya.
- Angka dan PDF IQ hanya lewat `BukaIqEksternal` / `BukaProfilPotensi` (audit `potensi.iq.view`) dan `AksesPotensi::bolehIq()`. DILARANG menaruhnya di `ringkasan`, properti publik Livewire, metadata QR, log, atau API/MCP.
- Label penalaran selalu "Skor Penalaran (bukan IQ)"; jangan dikonversi ke angka atau klasifikasi IQ.
- Profil `DRAF` tidak dicetak dan tidak tampil ke wali. Hapus data santri = soft delete (D-195).

## Laporan Kepribadian & rekaman setoran (Tahap 12E-3, D-201…D-204)
- Rekaman hanya lewat `SimpanAudioSetoran`/`HapusAudioSetoran`; akses lewat `AksesAudio` (`bolehRekam`, `bolehDengar`). Portal hanya memutar. Berkas di disk `local`, dikirim `AudioSetoran` (`private, no-store`, Range 206); jangan membuat URL publik.
- Isi laporan hanya lewat `DataLaporanKepribadian`. DILARANG menambah kueri ke `konseling*`, `kasus_bk`, `laporan_perundungan`, `uks_*`, `potensi_iq_eksternal`, atau hasil penalaran. Pelanggaran hanya jumlah dan poin.
- Laporan `terbit` dirender dari `data` beku lewat `DokumenKepribadian`; ubah isi = `TarikLaporanKepribadian` lalu terbitkan ulang.
- Pencabutan izin wali atau penghapusan data potensi WAJIB lewat `PenarikanLaporan` supaya laporan yang memuat EQ/SQ ikut ditarik.
- Izin baru di `config/nuqth_izin.php` baru berlaku di basis data lama setelah `db:seed --class=PeranSeeder`.

## Koperasi operasional (Tahap 12F-1, D-205…D-211)
- Stok dan nilainya hanya diubah lewat `App\Support\Koperasi\Persediaan` (`masuk`, `keluar`, `sesuaikan`); `SUM(produk.nilai_stok)` WAJIB sama dengan saldo akun 1301. Jangan menulis `stok` atau `harga_pokok` langsung.
- Urutan kunci: outlet (`ShiftKasir::kunciOutlet`) → PO/opname/batas belanja → produk urut `id` → santri.
- Uang yang keluar dari kas outlet selama shift terbuka dicegah `ShiftKasir::pastikanBukanLaci`; Action baru yang mengkredit kas outlet WAJIB memanggilnya.
- PIN belanja: gagal = `ActionResult::rejected` (bukan exception), hash tidak pernah keluar dari model, kasir tanpa hak PIN.
- Batas belanja dibaca lewat `SaldoSantri::batasHarian()`; batas wali hanya lewat `AturBatasWali`.
- Dokumen koperasi lewat `DokumenKoperasi` + `CetakDokumenKoperasi`; metadata publik hanya `lembaga` dan `cakupan`, tanpa nominal atau vendor.

## SHU, laporan koperasi & saldo pegawai (Tahap 12F-2, D-213…D-218)
- Hasil usaha koperasi hanya lewat `HasilUsaha` (dari `jurnal_baris`), dipakai bersama oleh SHU dan `LaporanKoperasi`. Pembagian SHU hanya lewat `AlokasiShu` (basis poin, jumlah tepat 10.000).
- SHU sah dirender dari `data` beku; memperbaiki isi = `AjukanPembatalan` lalu susun ulang. Pengesahan hanya memindahkan aset neto; insentif baru menjadi beban saat reward disetujui.
- Saldo pegawai hanya diubah lewat `App\Support\Keuangan\SaldoPegawai::mutasi`; `SUM(saldo_pegawai_mutasi.jumlah)` WAJIB sama dengan saldo akun 2108. Urutan kunci: SHU → reward → pegawai (urut `id`); di kasir: outlet → produk → pegawai.
- PIN pegawai selalu wajib dan hanya dipasang pemiliknya (`AturPinPegawai`); petugas hanya membuka kunci atau menghapus. Pemeriksaan PIN santri dan pegawai lewat `PinBelanja`.
- Metode bayar baru: tambah di `Penjualan::METODE`; hanya `tunai` yang masuk kas shift.
- Laporan berjalan tidak ber-QR (D-215); rekap reward tanpa NIK dan rekening.

## Organisasi, tupoksi & SOP (Tahap 12G-1, D-219…D-223)
- `struktur_organisasi` = master jabatan; orangnya hanya di `penugasan_pengurus` per `masa_khidmat`. Kolom lama `user_id`, `nama_pejabat`, dan `nomor_sk` di `struktur_organisasi` DILARANG dipakai lagi.
- Pondok = `unit_id` NULL. Izin tulis memakai `AksesUnit::boleh($actor, $unitId)`, bukan hanya `bolehUnitInput` (yang lolos bila kuncinya tidak dikirim).
- Daftar pengurus (bagan, ekspor, Lampiran SK, SPA) hanya lewat `SusunanPengurus::untuk()`; jangan menyusun ulang rangkap atau posisi kosong.
- Jabatan utama hanya diubah lewat Action di `app/Actions/Organisasi`; `kunci_aktif` dan `kunci_utama` WAJIB ikut dikosongkan saat penugasan berakhir.
- Sasaran dan status baca SOP lewat `SopPegawai`; pencabutan lewat `CabutSop`. Berkas SOP di disk `local`, dikirim `UnduhOrganisasi` (`private, no-store`).

## Surat resmi & disposisi (Tahap 12G-2, D-224…D-229)
- Kop, kode, logo, dan penandatangan hanya lewat `ProfilSurat::untuk($unitId)`; nomor hanya lewat `PenomoranSurat::berikut()` saat pengesahan. Rapor tetap memakai `KopLembaga`.
- `surat_keluar.jenis_surat = 'umum'` = alur lama (Fase 8). Jenis lain WAJIB lewat `app/Actions/Surat/{SimpanSuratResmi,AjukanSurat,SahkanSurat,CabutSurat,GantiSurat}`; kueri alur lama wajib memfilter `umum`.
- Isi surat hanya disusun `DataSurat`; surat sah dirender dari `data` beku lewat `DokumenSurat`. Berkas `surat-logo/<sha256>` DILARANG dihapus atau ditimpa.
- Hak akses lewat `AksesSurat` (`kelola`, `putuskan`, `resmi`, `pemilik`, `bacaMasuk`, `saringRahasia`), bukan hanya izin; kepala unit tidak memegang izin `surat_resmi`.
- Tanggal ganda lewat `TanggalSurat` (memuat koreksi Hijriah); jangan memanggil `Hijriah::dari()` langsung di surat.
- Isi surat `rahasia` DILARANG masuk notifikasi, ekspor, dasbor, API, atau audit; Action yang menerimanya mengganti `auditInput()`.

## Keamanan, backup & instalasi (Tahap 13B, D-239…D-244)
- Acuan: `docs/KEAMANAN.md`, `docs/RESTORE.md`, `docs/INSTALASI.md`. Header dan CSP hanya di `HeaderKeamanan`; view publik, portal, dan kiosk DILARANG memakai handler inline, dan `<script>`-nya wajib ber-nonce.
- `authorize()` yang mencari data WAJIB `withoutGlobalScopes()` lalu memeriksa unit (`AksesUnit::boleh`, `CakupanUnit::bolehUnitTarget`). Hasil `null` tidak boleh dianggap boleh.
- Rute unduhan ber-ID baru didaftarkan di `IsolasiUnduhanTest`; rute publik baru di `SapuanRuteTest` beserta alasannya; rute tulis publik wajib `throttle`.
- `FileUpload` baru wajib `disk('local')`, `acceptedFileTypes`, dan `maxSize` (dijaga `SapuanUnggahanTest`).
- Backup hanya lewat `ArsipCadangan`; sandi basis data tidak pernah menjadi argumen proses. Folder data baru di `storage/app` di luar `private` dan `public` tidak ikut dicadangkan.
- Pengaturan yang wajib untuk production ditambahkan di `pondok:periksa` dan blok PRODUCTION `.env.example`.

## Performa, panduan & rilis (Tahap 13C, D-245…D-249)
- Acuan: `docs/PERFORMA.md`. Data skala dan `skala:ukur` hanya di `nuqth_bench` lewat variabel lingkungan proses; jangan mengubah `.env`. Jangan mengendurkan `PenjagaSkala`.
- Halaman daftar baru yang sibuk ditambahkan ke `AnggaranKueriTest`. Menaikkan plafon hanya dengan alasan tertulis; jumlah kueri yang naik bersama jumlah baris adalah N+1 dan wajib diperbaiki.
- Filter tanggal pada kolom `date` memakai `where('tanggal', …)`, bukan `whereDate()`. Indeks baru wajib disertai angka dengan dan tanpa indeks di `docs/PERFORMA.md`.
- Nilai banyak santri atau mapel dimuat lewat `LembarNilai::bekal()`, bukan `untuk()` berulang. Tabel sumber baru untuk analitik lembaga WAJIB masuk sidik data di `AnalitikHasilBelajar::lembaga()`.
- Resource/Page baru WAJIB punya entri di `Panduan::PETA`; bila memakai view bersama, isi `ringkas` (istilah lewat penanda `{santri}`, `{ustadz}`, dan seterusnya). Peran baru wajib punya tur utama di `RegistriTur`.
- `docs/RELEASE.md`: `[x]` hanya dengan bukti dan tanggal; butir "Wajib di server" tidak boleh dicentang dari laptop.
