<?php

namespace App\Providers\Filament;

use App\Actions\Potensi\Cetak\CatatUnduhPotensi;
use App\Filament\Livewire\SidebarMenu;
use App\Filament\Pages\Auth\MasukTerpadu;
use App\Filament\Pages\Auth\Profil;
use App\Filament\Pages\PengaturanPondok;
use App\Filament\Pages\Ringkasan;
use App\Filament\Support\AvatarInisial;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\NavigasiBawah;
use App\Filament\Support\Palet;
use App\Filament\Support\Panduan;
use App\Filament\Support\TabGrup;
use App\Http\Controllers\Ai\PemanduDanTur;
use App\Http\Controllers\AudioSetoran;
use App\Http\Controllers\CetakDokumen;
use App\Http\Controllers\CetakKoperasi;
use App\Http\Controllers\FotoBuktiAbsen;
use App\Http\Controllers\FotoJurnal;
use App\Http\Controllers\NotifikasiPeramban;
use App\Http\Controllers\UnduhAkademik;
use App\Http\Controllers\UnduhIjazah;
use App\Http\Controllers\UnduhKepribadian;
use App\Http\Controllers\UnduhKeuangan;
use App\Http\Controllers\UnduhLaporanKehadiran;
use App\Http\Controllers\UnduhLayanan;
use App\Http\Controllers\UnduhOrganisasi;
use App\Http\Controllers\UnduhPembinaan;
use App\Http\Controllers\UnduhPotensi;
use App\Http\Controllers\UnduhSurat;
use App\Http\Controllers\UnduhUjian;
use App\Http\Middleware\PastikanKeamananAkun;
use App\Http\Middleware\WajibkanDuaLangkah;
use App\Models\User;
use App\Queries\IdentitasPondok;
use App\Support\PengalihSesi;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\FontProviders\LocalFontProvider;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\View\PanelsRenderHook;
use Illuminate\Contracts\View\View;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            // Halaman masuk tunggal untuk semua peran (Tahap 12A, D-132).
            ->login(MasukTerpadu::class)
            ->databaseNotifications()
            ->profile(Profil::class, isSimple: false)
            // Verifikasi dua langkah TOTP (SPEC §3, §14; D-017). "Wajib" diterapkan per peran oleh WajibkanDuaLangkah.
            ->multiFactorAuthentication(
                [AppAuthentication::make()->recoverable()],
                isRequired: true,
            )
            ->multiFactorAuthenticationRequiredMiddlewareName(WajibkanDuaLangkah::class)
            ->defaultAvatarProvider(AvatarInisial::class)
            ->brandName(fn (): string => (string) pengaturan('pondok.nama', config('app.name')))
            ->brandLogo(fn (): ?string => self::urlLogo())
            ->brandLogoHeight('2.5rem')
            // Sistem desain v2 (SPEC v1.3 §15A.7; D-047, D-110, D-252): Ivory, Emerald Teal, Midnight Teal & Antique Gold, tanpa dark mode di v1.
            ->navigationGroups(GrupNavigasi::untukPanel())
            ->colors([
                'primary' => Palet::zamrud(),       // Emerald Teal #0D5C58 dipatok di shade 600 (lihat Palet)
                'gray' => Palet::netral(),          // netral hangat: kanvas #FAF9F6, garis #E7E1D3, teks redup #4F635F, Midnight Teal #062B28
                'success' => Color::hex('#15803D'), // Hijau lampu lalu lintas (putih 5,0:1)
                'warning' => Color::hex('#B45309'), // Amber (putih 5,0:1) — terpisah dari Kuningan brand
                'danger' => Color::hex('#B91C1C'),  // Merah kritis (putih 6,5:1)
                'info' => Color::hex('#1D4ED8'),    // Biru informasi (putih 6,7:1)
                'gold' => Color::hex('#C9A227'),    // Kuningan: khusus AI/MCP & prestasi; teks di atasnya #062B28
            ])
            ->font('Plus Jakarta Sans Variable', provider: LocalFontProvider::class)
            ->monoFont('JetBrains Mono Variable', provider: LocalFontProvider::class)
            ->viteTheme('resources/css/filament/admin/theme.css')
            ->darkMode(false)
            // Rel ikon putih melayang ≥ 1024 px (D-113): sidebar selalu ringkas; 5,5rem = rel ±64 px + margin.
            ->sidebarCollapsibleOnDesktop()
            ->sidebarLivewireComponent(SidebarMenu::class)
            ->collapsedSidebarWidth('5.5rem')
            ->globalSearchKeyBindings(['mod+k']) // ⌘K di Mac, Ctrl+K di Windows/Android (sufiks ikut platform)
            ->globalSearchFieldKeyBindingSuffix()
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([
                Ringkasan::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->renderHook(PanelsRenderHook::CONTENT_START, fn (): string => self::bannerMasukSebagai().self::bannerIdentitas())
            // Ikon tab = logo pondok (D-253). Bukan ->favicon(): Filament mencetaknya tanpa type dan apple-touch-icon.
            ->renderHook(PanelsRenderHook::STYLES_BEFORE, fn (): string => Blade::render('<x-nq.ikon-tab />'))
            // Komponen UI wajib (SPEC §15A.6) & gerak dua zona (§15A.8).
            ->renderHook(PanelsRenderHook::BODY_START, fn (): string => view('filament.banner-jaringan')->render())
            ->renderHook(PanelsRenderHook::BODY_END, fn (): string => NavigasiBawah::render())
            // Slide-over Panduan · Pemandu AI · Tur + data skenario tur (Fase 12, D-129/D-130).
            ->renderHook(PanelsRenderHook::BODY_END, fn (array $scopes): string => Panduan::lembar($scopes))
            ->renderHook(PanelsRenderHook::PAGE_HEADER_ACTIONS_AFTER, fn (array $scopes): string => Panduan::tombol($scopes))
            // Shell Light Fintech (D-113): tab pil grup di tengah topbar & pil "Panduan & Contoh" di sebelah pencarian.
            ->renderHook(PanelsRenderHook::TOPBAR_LOGO_AFTER, fn (): string => TabGrup::render())
            ->renderHook(PanelsRenderHook::GLOBAL_SEARCH_AFTER, fn (): string => view('filament.shell.panduan-pil')->render())
            ->renderHook(PanelsRenderHook::SIMPLE_LAYOUT_START, fn (): string => view('filament.login-hiasan')->render())
            ->renderHook(PanelsRenderHook::SCRIPTS_AFTER, fn (): string => Blade::render('@vite("resources/js/filament/admin.js")'))
            ->middleware([
                DisableBladeIconComponents::class,
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                AuthenticateSession::class,
                SubstituteBindings::class,
                DispatchServingFilamentEvent::class,
            ])
            // Dokumen PDF (kartu santri, buku induk, surat mutasi) — di dalam panel agar 2FA & cakupan berlaku.
            ->authenticatedRoutes(function (): void {
                // Pemandu AI panel (Fase 12, D-130): JSON, R0, konteks halaman terenkripsi.
                Route::post('pemandu', [PemanduDanTur::class, 'pemanduAdmin'])->middleware('throttle:12,1')->name('pemandu');
                Route::get('cetak/kartu-santri', [CetakDokumen::class, 'kartu'])->name('cetak.kartu-santri');
                Route::get('cetak/buku-induk/{santri}', [CetakDokumen::class, 'bukuInduk'])->name('cetak.buku-induk');
                Route::get('cetak/surat-mutasi/{mutasi}', [CetakDokumen::class, 'suratMutasi'])->name('cetak.surat-mutasi');
                Route::get('cetak/surat-izin/{izin}', [CetakDokumen::class, 'suratIzin'])->name('cetak.surat-izin');
                Route::get('laporan/kehadiran.{format}', UnduhLaporanKehadiran::class)->name('laporan.kehadiran');
                Route::get('absensi-lokasi/{absensiWajah}/foto', FotoBuktiAbsen::class)->middleware('signed')->name('absensi-lokasi.foto');
                Route::get('akademik/jurnal/{jurnal}/foto', FotoJurnal::class)->whereNumber('jurnal')->middleware('signed')->name('akademik.jurnal-foto');
                // Dokumen akademik (Fase 4) — setiap unduhan tercatat di audit (CatatUnduhAkademik).
                Route::get('akademik/rapor-cetak/{raporCetak}', [UnduhAkademik::class, 'raporCetak'])->name('akademik.rapor-cetak');
                Route::get('akademik/rapor/{kelas}/{semester}', [UnduhAkademik::class, 'rapor'])->whereNumber('semester')->name('akademik.rapor');
                Route::get('akademik/rapor-dokumen/{kelas}/{semester}', [UnduhAkademik::class, 'raporDokumen'])->whereNumber('semester')->name('akademik.rapor-dokumen');
                Route::get('akademik/analitik/unduh', [UnduhAkademik::class, 'analitik'])->name('akademik.analitik');
                Route::get('akademik/profil-perkembangan/{kelas}/{semester}', [UnduhAkademik::class, 'profil'])->whereNumber('semester')->name('akademik.profil');
                Route::get('akademik/legger/{kelas}/{semester}.{format}', [UnduhAkademik::class, 'legger'])->whereNumber('semester')->name('akademik.legger');
                Route::get('akademik/transkrip/{transkrip}', [UnduhAkademik::class, 'transkrip'])->whereNumber('transkrip')->name('akademik.transkrip');
                Route::get('ijazah/{ijazah}/cetak', [UnduhIjazah::class, 'cetak'])->whereNumber('ijazah')->name('ijazah.cetak');
                Route::get('ijazah/contoh/{unit}', [UnduhIjazah::class, 'contoh'])->whereNumber('unit')->name('ijazah.contoh');
                Route::get('ijazah/pengajuan/{pengajuan}/pratinjau', [UnduhIjazah::class, 'pratinjau'])->whereNumber('pengajuan')->name('ijazah.pratinjau');
                Route::get('ijazah/berkas/{berkas}', [UnduhIjazah::class, 'berkas'])->whereNumber('berkas')->name('ijazah.berkas');
                Route::get('akademik/skl/{skl}', [UnduhAkademik::class, 'skl'])->name('akademik.skl');
                Route::get('akademik/ujian/{ujian}/kartu', [UnduhAkademik::class, 'kartuUjian'])->name('akademik.kartu-ujian');
                Route::get('akademik/event-ujian/{ujianEvent}/kartu', [UnduhAkademik::class, 'kartuEvent'])->whereNumber('ujianEvent')->name('akademik.kartu-event');
                // Pusat cetak ujian tulis & lisan (Tahap 12C-2) — tercatat lewat CatatCetakUjian.
                Route::get('ujian/event/{ujianEvent}/kalender.ics', [UnduhUjian::class, 'ics'])->whereNumber('ujianEvent')->name('ujian.ics');
                Route::get('ujian/event/{ujianEvent}/cetak/{jenis}.{format}', [UnduhUjian::class, 'cetak'])->whereNumber('ujianEvent')->where('jenis', '[a-z-]+')->whereIn('format', ['pdf', 'xlsx'])->name('ujian.cetak');
                Route::get('ujian/ttd/{ruangSesi}', [UnduhUjian::class, 'ttd'])->whereNumber('ruangSesi')->middleware('signed')->name('ujian.ttd');
                Route::get('ujian/naskah/{naskah}/v{versi}', [UnduhUjian::class, 'naskah'])->whereNumber(['naskah', 'versi'])->middleware('signed')->name('ujian.naskah');
                Route::get('akademik/cbt/{ujian}/rekap.{format}', [UnduhAkademik::class, 'rekapCbt'])->whereNumber('ujian')->whereIn('format', ['pdf', 'xlsx'])->name('akademik.rekap-cbt');
                Route::get('akademik/cbt/{ujian}/leger/{kelas}.{format}', [UnduhAkademik::class, 'legerCbt'])->whereNumber(['ujian', 'kelas'])->whereIn('format', ['pdf', 'xlsx'])->name('akademik.leger-cbt');
                Route::get('akademik/rencana-ajar/{rencanaAjar}', [UnduhAkademik::class, 'rencanaAjar'])->whereNumber('rencanaAjar')->name('akademik.rencana-ajar');
                // Analisis Potensi (Tahap 12E-1) — hak dan catatan unduhan lewat CatatUnduhPotensi.
                Route::get('kepribadian/{laporan}/pdf', [UnduhKepribadian::class, 'laporan'])->whereNumber('laporan')->name('kepribadian.laporan');
                Route::get('kepribadian/cetak/{cetak}', [UnduhKepribadian::class, 'massal'])->whereNumber('cetak')->name('kepribadian.massal');
                Route::get('potensi/hasil/{hasil}/pdf', [UnduhPotensi::class, 'individu'])->whereNumber('hasil')->name('potensi.individu');
                Route::get('potensi/profil/{profil}/pdf', [UnduhPotensi::class, 'profil'])->whereNumber('profil')->name('potensi.profil');
                Route::get('potensi/iq/{iq}/laporan', [UnduhPotensi::class, 'iq'])->whereNumber('iq')->name('potensi.iq');
                Route::get('potensi/data/{santri}', [UnduhPotensi::class, 'data'])->whereNumber('santri')->name('potensi.data');
                Route::get('potensi/sesi/{sesi}/{kelas}/{jenis}', [UnduhPotensi::class, 'kelas'])->whereNumber(['sesi', 'kelas'])->whereIn('jenis', CatatUnduhPotensi::KELAS)->name('potensi.kelas');
                Route::get('potensi/cetak/{cetak}', [UnduhPotensi::class, 'massal'])->whereNumber('cetak')->name('potensi.massal');
                Route::get('potensi/kelompok/{grouping}.{format}', [UnduhPotensi::class, 'grouping'])->whereNumber('grouping')->whereIn('format', ['xlsx', 'csv'])->name('potensi.grouping');
                // Dokumen pembinaan (Fase 5) — tercatat lewat CatatUnduhPembinaan.
                Route::get('pembinaan/surat-panggilan/{surat}', [UnduhPembinaan::class, 'suratPanggilan'])->whereNumber('surat')->name('pembinaan.surat-panggilan');
                Route::get('pembinaan/setoran/{setoran}/audio', [AudioSetoran::class, 'panel'])->whereNumber('setoran')->name('pembinaan.audio-setoran');
                Route::get('pembinaan/raport-tahfidz/{santri}', [UnduhPembinaan::class, 'raportTahfidz'])->whereNumber('santri')->name('pembinaan.raport-tahfidz');

                // Koperasi (Tahap 12F-1): struk, label barcode, dan pas foto konfirmasi di kasir.
                Route::get('koperasi/struk/{penjualan}', [CetakKoperasi::class, 'struk'])->whereNumber('penjualan')->name('koperasi.struk');
                Route::get('koperasi/label', [CetakKoperasi::class, 'label'])->name('koperasi.label');
                Route::get('koperasi/foto-santri/{santri}', [CetakKoperasi::class, 'foto'])->whereNumber('santri')->middleware('signed')->name('koperasi.foto-santri');
                Route::get('koperasi/dokumen/{jenis}/{id}', [CetakKoperasi::class, 'dokumen'])->whereIn('jenis', ['shift', 'po', 'opname', 'shu'])->whereNumber('id')->name('koperasi.dokumen');
                Route::get('koperasi/ekspor/{jenis}', [CetakKoperasi::class, 'ekspor'])->whereIn('jenis', ['shift', 'po', 'opname', 'reward'])->name('koperasi.ekspor');
                Route::get('koperasi/laporan.{format}', [CetakKoperasi::class, 'laporan'])->whereIn('format', ['pdf', 'xlsx'])->name('koperasi.laporan');

                Route::get('keuangan/kwitansi/{pembayaran}', [UnduhKeuangan::class, 'kwitansi'])->whereNumber('pembayaran')->name('keuangan.kwitansi');
                Route::get('keuangan/slip-gaji/{slip}', [UnduhKeuangan::class, 'slipGaji'])->whereNumber('slip')->name('keuangan.slip-gaji');
                Route::get('keuangan/kwitansi-donasi/{donasi}', [UnduhKeuangan::class, 'kwitansiDonasi'])->whereNumber('donasi')->name('keuangan.kwitansi-donasi');
                Route::get('keuangan/laporan/{jenis}.{format}', [UnduhKeuangan::class, 'laporan'])->name('keuangan.laporan');
                Route::get('keuangan/bukti-transfer/{bukti}/berkas', [UnduhKeuangan::class, 'buktiTransfer'])->whereNumber('bukti')->name('keuangan.bukti-transfer');

                // Komunikasi & layanan (Fase 8) — unduhan tercatat lewat CatatUnduhLayanan.
                Route::get('layanan/surat-keluar/{surat}', [UnduhLayanan::class, 'suratKeluar'])->whereNumber('surat')->name('layanan.surat-keluar');
                Route::get('layanan/label-ruang', [UnduhLayanan::class, 'labelRuang'])->name('layanan.label-ruang');
                Route::get('layanan/kartu-pemilih/{evoting}', [UnduhLayanan::class, 'kartuPemilih'])->whereNumber('evoting')->name('layanan.kartu-pemilih');
                Route::get('layanan/buku-digital/{buku}', [UnduhLayanan::class, 'bukuDigital'])->whereNumber('buku')->name('layanan.buku-digital');
                Route::get('layanan/foto-kerusakan/{laporan}', [UnduhLayanan::class, 'fotoKerusakan'])->whereNumber('laporan')->name('layanan.foto-kerusakan');
                // Organisasi (Tahap 12G-1): ekspor susunan pengurus, tercatat lewat CatatEksporPengurus.
                Route::get('organisasi/pengurus/{masa}.xlsx', [UnduhOrganisasi::class, 'pengurus'])->whereNumber('masa')->name('organisasi.pengurus');
                Route::get('organisasi/sop/{versi}/berkas', [UnduhOrganisasi::class, 'sop'])->whereNumber('versi')->name('organisasi.sop');

                // Surat resmi, pindaian surat masuk, dan agenda (Tahap 12G-2), tercatat lewat CatatUnduhSurat/CatatEksporAgenda.
                Route::get('surat/resmi/{surat}.pdf', [UnduhSurat::class, 'surat'])->whereNumber('surat')->name('surat.resmi');
                Route::get('surat/cetak/{cetak}.pdf', [UnduhSurat::class, 'cetak'])->whereNumber('cetak')->name('surat.cetak');
                Route::get('surat/masuk/{surat}/berkas', [UnduhSurat::class, 'masuk'])->whereNumber('surat')->name('surat.masuk');
                Route::get('surat/agenda-{arah}.xlsx', [UnduhSurat::class, 'agenda'])->whereIn('arah', ['masuk', 'keluar'])->name('surat.agenda');
                // Web Push tickle (D-095).
                Route::get('notifikasi/terbaru', [NotifikasiPeramban::class, 'terbaru'])->name('notifikasi.terbaru');
                Route::post('notifikasi/langganan', [NotifikasiPeramban::class, 'langganan'])->middleware('throttle:20,1')->name('notifikasi.langganan');
            })
            ->authMiddleware([
                Authenticate::class,
                PastikanKeamananAkun::class,
            ]);
    }

    private static function urlLogo(): ?string
    {
        $logo = pengaturan('pondok.logo');

        return is_string($logo) && $logo !== '' ? Storage::disk('public')->url($logo) : null;
    }

    /** Banner "identitas belum lengkap" untuk pemegang izin ubah pengaturan. */
    private static function bannerIdentitas(): string
    {
        $user = auth()->user();

        if (! $user instanceof User || ! $user->can('pengaturan.update')) {
            return '';
        }

        $kurang = app(IdentitasPondok::class)->belumLengkap();

        if ($kurang === []) {
            return '';
        }

        /** @var View $view */
        $view = view('filament.banner-identitas', ['kurang' => $kurang, 'url' => PengaturanPondok::getUrl()]);

        return $view->render();
    }

    private static function bannerMasukSebagai(): string
    {
        if (! PengalihSesi::sedangAktif()) {
            return '';
        }

        /** @var View $view */
        $view = view('filament.banner-masuk-sebagai', [
            'nama' => auth()->user()->name ?? '',
            'asal' => PengalihSesi::asal()->name ?? '',
        ]);

        return $view->render();
    }
}
