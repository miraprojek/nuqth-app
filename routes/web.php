<?php

use App\Http\Controllers\Ai\AiTutorPortal;
use App\Http\Controllers\Ai\PemanduDanTur;
use App\Http\Controllers\AudioSetoran;
use App\Http\Controllers\Auth\KeamananAkun;
use App\Http\Controllers\Auth\MasukGoogle;
use App\Http\Controllers\Auth\MasukPasskey;
use App\Http\Controllers\DokumentasiApiController;
use App\Http\Controllers\GambarSoal;
use App\Http\Controllers\HalamanAman;
use App\Http\Controllers\KembaliDariMasukSebagai;
use App\Http\Controllers\LayananPublik;
use App\Http\Controllers\Perangkat\ApiPerangkat;
use App\Http\Controllers\Perangkat\LayarKiosk;
use App\Http\Controllers\Perangkat\LayarLayanan;
use App\Http\Controllers\Portal\AksiPortal;
use App\Http\Controllers\Portal\HalamanPortal;
use App\Http\Controllers\Portal\MasukPortal;
use App\Http\Controllers\Publik\PortalPublik;
use App\Http\Controllers\Publik\SpmbPublik;
use App\Http\Controllers\TugasUjian\AntreanPengawas;
use App\Http\Controllers\Ujian\LayarRuangTunggu;
use App\Http\Controllers\UnduhPotensi;
use App\Http\Controllers\VerifikasiDokumen;
use App\Http\Controllers\VerifikasiSkl;
use App\Http\Controllers\VerifikasiUjian;
use App\Http\Controllers\WebhookPembayaran;
use App\Http\Middleware\AksesPortal;
use App\Http\Middleware\AksesTugasUjian;
use App\Livewire\Cbt\Kerjakan as CbtKerjakan;
use App\Livewire\Cbt\Masuk as CbtMasuk;
use App\Livewire\Cbt\Ruang as CbtRuang;
use App\Livewire\Potensi\DaftarAngketGuru;
use App\Livewire\Potensi\IsiAngket;
use App\Livewire\TugasUjian\Daftar as TugasUjianDaftar;
use App\Livewire\TugasUjian\ModePengawas;
use App\Livewire\TugasUjian\ModePenguji;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Route;

// Portal Publik sinematik (SPEC §11, Fase 10, D-117).
Route::get('/', [PortalPublik::class, 'beranda'])->name('beranda');
Route::get('/program/{slug}', [PortalPublik::class, 'program'])->where('slug', '[a-z0-9-]+')->name('publik.program');
Route::get('/galeri', [PortalPublik::class, 'galeri'])->name('publik.galeri');
Route::get('/berita', [PortalPublik::class, 'berita'])->name('publik.berita');
Route::get('/berita/{slug}', [PortalPublik::class, 'bacaBerita'])->where('slug', '[a-z0-9-]+')->name('publik.berita.baca');
Route::get('/privasi', [PortalPublik::class, 'privasi'])->name('publik.privasi');
Route::get('/hapus-data', [PortalPublik::class, 'hapusData'])->name('publik.hapus-data');
Route::post('/hapus-data', [PortalPublik::class, 'hapusDataKirim'])->middleware('throttle:5,10')->name('publik.hapus-data.kirim');

// SPMB online publik (SPEC §6.2, Fase 10).
Route::get('/daftar', [SpmbPublik::class, 'formulir'])->name('spmb.daftar');
Route::post('/daftar', [SpmbPublik::class, 'kirim'])->middleware('throttle:6,10')->name('spmb.kirim');
Route::get('/daftar/bukti/{nomor}', [SpmbPublik::class, 'bukti'])->middleware('signed')->name('spmb.bukti');
Route::get('/daftar/bukti/{nomor}/pdf', [SpmbPublik::class, 'buktiPdf'])->middleware('signed')->name('spmb.bukti.pdf');
Route::get('/daftar/status', [SpmbPublik::class, 'status'])->name('spmb.status');
Route::post('/daftar/status', [SpmbPublik::class, 'cekStatus'])->middleware('throttle:10,1')->name('spmb.status.cek');
Route::post('/daftar/status/berkas', [SpmbPublik::class, 'unggahPerbaikan'])->middleware('throttle:10,10')->name('spmb.status.berkas');
Route::post('/daftar/status/keluar', [SpmbPublik::class, 'keluarStatus'])->middleware('throttle:30,1')->name('spmb.status.keluar');
Route::get('/sandi/atur/{token}', [SpmbPublik::class, 'sandi'])->name('sandi.atur');
Route::post('/sandi/atur/{token}', [SpmbPublik::class, 'aturSandi'])->middleware('throttle:6,10')->name('sandi.atur.kirim');
Route::get('/spmb/berkas/{dokumen}', [SpmbPublik::class, 'berkas'])->middleware('signed')->name('spmb.berkas');

// Login terpadu (Tahap 12A, D-132/D-133): halaman tunggal /admin/login. Jalur Google & sidik jari/wajah berakhir di
// GerbangMasuk (akun ber-TOTP tetap diminta kode aplikasi).
Route::get('/masuk/google', [MasukGoogle::class, 'arahkan'])->middleware('throttle:10,1')->name('masuk.google');
Route::get('/masuk/google/kembali', [MasukGoogle::class, 'kembali'])->middleware('throttle:10,1')->name('masuk.google.kembali');
Route::post('/masuk/passkey/opsi', [MasukPasskey::class, 'opsi'])->middleware('throttle:20,1')->name('masuk.passkey.opsi');
Route::post('/masuk/passkey', [MasukPasskey::class, 'masuk'])->middleware('throttle:10,1')->name('masuk.passkey');
Route::middleware('auth')->prefix('akun/keamanan')->name('akun.keamanan.')->group(function (): void {
    Route::get('/google', [MasukGoogle::class, 'tautkan'])->middleware('throttle:6,1')->name('google');
    Route::post('/google/lepas', [KeamananAkun::class, 'lepasGoogle'])->middleware('throttle:6,1')->name('google.lepas');
    Route::post('/passkey/opsi', [KeamananAkun::class, 'opsiPasskey'])->middleware('throttle:10,1')->name('passkey.opsi');
    Route::post('/passkey', [KeamananAkun::class, 'simpanPasskey'])->middleware('throttle:10,1')->name('passkey.simpan');
    Route::delete('/passkey/{passkey}', [KeamananAkun::class, 'hapusPasskey'])->whereNumber('passkey')->middleware('throttle:10,1')->name('passkey.hapus');
});

// Portal santri & wali (SPEC §2 prinsip 5, Fase 10, D-118): login email/HP + sandi, isolasi lewat KonteksPortal.
Route::get('/portal/masuk', [MasukPortal::class, 'formulir'])->name('portal.masuk');
Route::post('/portal/masuk', [MasukPortal::class, 'masuk'])->middleware('throttle:10,1')->name('portal.masuk.kirim');
Route::post('/portal/keluar', [MasukPortal::class, 'keluar'])->middleware('throttle:30,1')->name('portal.keluar');
Route::get('/portal/luring', [HalamanPortal::class, 'luring'])->name('portal.luring');
Route::middleware(AksesPortal::class)->prefix('portal')->group(function (): void {
    Route::get('/', [HalamanPortal::class, 'beranda'])->name('portal');
    Route::get('/kehadiran', [HalamanPortal::class, 'kehadiran'])->name('portal.kehadiran');
    Route::post('/izin', [AksiPortal::class, 'izin'])->middleware('throttle:10,1')->name('portal.izin');
    Route::get('/hafalan', [HalamanPortal::class, 'hafalan'])->name('portal.hafalan');
    Route::get('/hafalan/{setoran}/audio', [AudioSetoran::class, 'portal'])->whereNumber('setoran')->middleware('throttle:120,1')->name('portal.hafalan.audio');
    Route::get('/nilai', [HalamanPortal::class, 'nilai'])->name('portal.nilai');
    Route::get('/rapor/{rapor}', [HalamanPortal::class, 'rapor'])->whereNumber('rapor')->name('portal.rapor');
    Route::get('/dokumen/{jenis}/{id}', [HalamanPortal::class, 'dokumen'])->whereIn('jenis', ['rapor', 'asts', 'khs', 'profil', 'transkrip', 'ijazah', 'ijazah-umum', 'laporan-kepribadian'])->whereNumber('id')->middleware('throttle:20,1')->name('portal.dokumen');
    // Tahap 12E-3: ringkasan Laporan Kepribadian; PDF-nya lewat portal.dokumen.
    Route::get('/kepribadian', [HalamanPortal::class, 'kepribadian'])->name('portal.kepribadian');
    // Tahap 12D-2: brankas berkas, ijazah, dan tracer alumni.
    Route::get('/berkas', [HalamanPortal::class, 'berkas'])->name('portal.berkas');
    Route::get('/berkas/{berkas}', [HalamanPortal::class, 'unduhBerkas'])->whereNumber('berkas')->middleware('throttle:20,1')->name('portal.berkas.unduh');
    Route::get('/ijazah', [HalamanPortal::class, 'ijazah'])->name('portal.ijazah');
    Route::post('/ijazah', [AksiPortal::class, 'ijazah'])->middleware('throttle:6,10')->name('portal.ijazah.ajukan');
    Route::get('/tracer', [HalamanPortal::class, 'tracer'])->name('portal.tracer');
    Route::post('/tracer', [AksiPortal::class, 'tracer'])->middleware('throttle:20,10')->name('portal.tracer.simpan');
    Route::post('/tracer/{riwayat}/arsip', [AksiPortal::class, 'arsipTracer'])->whereNumber('riwayat')->middleware('throttle:20,10')->name('portal.tracer.arsip');
    // Tahap 12E-1: angket potensi santri & wali, hasil ringkas, dan PDF laporannya.
    Route::get('/potensi', [HalamanPortal::class, 'potensi'])->name('portal.potensi');
    Route::livewire('/potensi/isi/{sesi}', IsiAngket::class)->whereNumber('sesi')->name('portal.potensi.isi');
    Route::get('/potensi/{hasil}/pdf', [UnduhPotensi::class, 'portal'])->whereNumber('hasil')->middleware('throttle:20,1')->name('portal.potensi.pdf');
    Route::get('/potensi/profil/{profil}/pdf', [UnduhPotensi::class, 'profil'])->whereNumber('profil')->middleware('throttle:20,1')->name('portal.potensi.profil');
    Route::post('/potensi/persetujuan', [AksiPortal::class, 'setujuiPotensi'])->middleware('throttle:20,10')->name('portal.potensi.setujui');
    Route::post('/potensi/persetujuan/cabut', [AksiPortal::class, 'cabutPotensi'])->middleware('throttle:20,10')->name('portal.potensi.cabut');
    Route::get('/tagihan', [HalamanPortal::class, 'tagihan'])->name('portal.tagihan');
    Route::post('/transfer', [AksiPortal::class, 'transfer'])->middleware('throttle:6,10')->name('portal.transfer');
    // Tahap 12F-1: wali mengatur batas belanja harian dan PIN belanja anak.
    Route::post('/belanja/batas', [AksiPortal::class, 'batasBelanja'])->middleware('throttle:12,10')->name('portal.belanja.batas');
    Route::post('/belanja/pin', [AksiPortal::class, 'pinBelanja'])->middleware('throttle:6,10')->name('portal.belanja.pin');
    Route::get('/pesan', [HalamanPortal::class, 'pesan'])->name('portal.pesan');
    Route::post('/tiket', [AksiPortal::class, 'tiket'])->middleware('throttle:6,10')->name('portal.tiket');
    Route::get('/jadwal', [HalamanPortal::class, 'jadwal'])->name('portal.jadwal');
    // Fase 12 M5: AI Tutor santri (D-131).
    Route::get('/tutor', [AiTutorPortal::class, 'halaman'])->name('portal.tutor');
    Route::post('/tutor/tanya', [AiTutorPortal::class, 'tanya'])->middleware('throttle:20,1')->name('portal.tutor.tanya');
    Route::get('/profil', [HalamanPortal::class, 'profil'])->name('portal.profil');
    Route::post('/profil', [AksiPortal::class, 'profil'])->middleware('throttle:6,10')->name('portal.profil.simpan');
    // Fase 12: Pemandu AI portal (D-130).
    Route::post('/pemandu', [PemanduDanTur::class, 'pemanduPortal'])->middleware('throttle:12,1')->name('portal.pemandu');
});

// Tur Panduan Interaktif (Fase 12, D-129): progres per pengguna (R1, diri sendiri) — panel & portal.
Route::middleware('auth')->group(function (): void {
    Route::post('/tur/progres', [PemanduDanTur::class, 'progres'])->middleware('throttle:30,1')->name('tur.progres');
    Route::post('/tur/nanti', [PemanduDanTur::class, 'nanti'])->middleware('throttle:30,1')->name('tur.nanti');
});

// Kembali dari "masuk sebagai" (SPEC §6.1, hanya Super Admin, tercatat di audit).
Route::post('/admin/masuk-sebagai/kembali', KembaliDariMasukSebagai::class)
    ->middleware('auth')
    ->name('masuk-sebagai.kembali');

// Mode Kiosk (SPEC §6.4): tablet gerbang, tanpa login pengguna; autentikasi = cookie perangkat.
Route::get('/kiosk', [LayarKiosk::class, 'tampil'])->name('kiosk');
Route::get('/kiosk/aktivasi/{kode}', [LayarKiosk::class, 'aktivasi'])->middleware('throttle:10,1')->name('kiosk.aktivasi');
Route::prefix('kiosk')->middleware(['perangkat', 'throttle:perangkat'])->name('kiosk.')->group(function (): void {
    Route::get('ping', [ApiPerangkat::class, 'ping'])->name('ping');
    Route::post('tempel', [ApiPerangkat::class, 'tempel'])->name('tempel');
    Route::post('wajah', [ApiPerangkat::class, 'wajah'])->name('wajah');
});

// Layar Bel & kiosk Buku Tamu (Fase 8): diaktifkan seperti kiosk (cookie perangkat).
Route::get('/layar-bel', [LayarLayanan::class, 'bel'])->name('layar-bel');
Route::get('/layar-bel/status', [LayarLayanan::class, 'status'])->middleware(['perangkat', 'throttle:perangkat'])->name('layar-bel.status');
Route::get('/buku-tamu/kiosk', [LayarLayanan::class, 'bukuTamu'])->name('buku-tamu.kiosk');
Route::post('/buku-tamu/kiosk', [LayarLayanan::class, 'catatTamu'])->middleware(['perangkat', 'throttle:perangkat'])->name('buku-tamu.kiosk.catat');

// Layanan publik Fase 8 (SPEC §11): lapor kerusakan via QR ruang, tracer study bertoken, bilik e-voting berkode.
Route::get('/lapor/{kode}', [LayananPublik::class, 'laporForm'])->middleware('throttle:30,1')->name('lapor.form');
Route::post('/lapor/{kode}', [LayananPublik::class, 'laporKirim'])->middleware('throttle:5,10')->name('lapor.kirim');
Route::get('/tracer/{token}', [LayananPublik::class, 'tracerForm'])->middleware('throttle:30,1')->name('tracer.isi');
Route::post('/tracer/{token}', [LayananPublik::class, 'tracerKirim'])->middleware('throttle:10,10')->name('tracer.kirim');
Route::get('/e-voting', [LayananPublik::class, 'evoting'])->name('evoting.publik');
Route::post('/e-voting/cek', [LayananPublik::class, 'evotingCek'])->middleware('throttle:10,1')->name('evoting.cek');
Route::post('/e-voting/pilih', [LayananPublik::class, 'evotingPilih'])->middleware('throttle:10,1')->name('evoting.pilih');

// Verifikasi QR kartu peserta ujian (Tahap 12C-1, D-145) — publik, tanpa data sensitif.
Route::get('/verifikasi/ujian/{token}', VerifikasiUjian::class)->middleware('throttle:30,1')->name('verifikasi.ujian');
Route::get('/cbt/gambar/{gambar}', GambarSoal::class)->whereNumber('gambar')->middleware('signed:relative')->name('cbt.gambar');

// Verifikasi QR dokumen akademik terpadu (Tahap 12D-1, D-164) — publik, tanpa nilai/NIK/alamat/HP/tunggakan.
Route::get('/verifikasi/dokumen/{kode}', VerifikasiDokumen::class)->middleware('throttle:30,1')->name('verifikasi.dokumen');

// Verifikasi QR SKL/E-Ijazah (SPEC §6.3) & surat keluar (Fase 8) — publik, hanya data minimum.
Route::get('/verifikasi/{kode}', VerifikasiSkl::class)->middleware('throttle:30,1')->name('verifikasi.skl');

// CBT santri (SPEC §6.3, D-060): tanpa akun; NIS + kode akses + token ujian.
Route::livewire('/cbt', CbtMasuk::class)->name('cbt.masuk');
Route::livewire('/cbt/ujian', CbtKerjakan::class)->name('cbt.ujian');
// Mesin CBT baru (Tahap 12C-1, D-146): dari /cbt (kode kartu) atau Portal Santri (akun santri).
Route::livewire('/cbt/ruang/{peserta?}', CbtRuang::class)->whereNumber('peserta')->name('cbt.ruang');

// Mode Pengawas/Penguji di HP (Tahap 12C-2, D-151): sesi masuk terpadu; akses tiap halaman = penugasan.
Route::middleware(AksesTugasUjian::class)->prefix('tugas-ujian')->name('tugas-ujian.')->group(function (): void {
    Route::livewire('/', TugasUjianDaftar::class)->name('daftar');
    Route::livewire('/ruang/{ruangSesi}', ModePengawas::class)->whereNumber('ruangSesi')->name('ruang');
    Route::livewire('/majelis/{majelis}', ModePenguji::class)->whereNumber('majelis')->name('majelis');
    Route::post('/ruang/{ruangSesi}/antrean', AntreanPengawas::class)->whereNumber('ruangSesi')->middleware('throttle:60,1')->name('antrean');
});

// Angket pengamatan guru (Tahap 12E-1): akses lewat penugasan mengajar/perwalian, dicek tiap halaman.
Route::middleware(AksesTugasUjian::class)->prefix('angket-guru')->group(function (): void {
    Route::livewire('/', DaftarAngketGuru::class)->name('angket-guru');
    Route::livewire('/{sesi}/{santri}', IsiAngket::class)->whereNumber(['sesi', 'santri'])->name('angket-guru.isi');
});

// Layar Ruang Tunggu ujian lisan (Tahap 12C-2, D-158): publik lewat token acak, tanpa data pribadi.
Route::get('/layar/lisan/{token}', [LayarRuangTunggu::class, 'halaman'])->middleware('throttle:30,1')->name('layar.lisan');
Route::get('/layar/lisan/{token}/data', [LayarRuangTunggu::class, 'data'])->middleware('throttle:30,1')->name('layar.lisan.data');

// Program Pondok Aman & Nyaman (BSAN, D-070): lapor perundungan & survei rasa aman — publik, anonim, throttle.
Route::get('/lapor-aman', [HalamanAman::class, 'lapor'])->name('bsan.lapor');
Route::post('/lapor-aman', [HalamanAman::class, 'kirim'])->middleware('throttle:5,10')->name('bsan.kirim');
Route::get('/lapor-aman/cek', [HalamanAman::class, 'cek'])->middleware('throttle:20,1')->name('bsan.cek');
Route::get('/survei-aman/{kode?}', [HalamanAman::class, 'survei'])->middleware('throttle:30,1')->name('bsan.survei');
Route::post('/survei-aman/{kode}', [HalamanAman::class, 'isiSurvei'])->middleware('throttle:10,10')->name('bsan.isi-survei');

// Webhook payment gateway (SPEC §7.6, D-083): tanpa sesi/CSRF; keaslian = signature gateway. Throttle longgar.
Route::post('/webhook/pembayaran/{gateway}', WebhookPembayaran::class)
    ->withoutMiddleware([ValidateCsrfToken::class])
    ->middleware('throttle:240,1')
    ->where('gateway', 'midtrans|xendit')
    ->name('webhook.pembayaran');

// Dokumentasi REST API v1 (SPEC §12, D-124) — hanya admin berizin `api.view`.
Route::get('/docs/api', [DokumentasiApiController::class, 'index'])->name('docs.api');
Route::get('/docs/api/openapi.json', [DokumentasiApiController::class, 'json'])->name('docs.api.json');
