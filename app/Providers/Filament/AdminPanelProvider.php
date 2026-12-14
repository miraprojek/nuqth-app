<?php

namespace App\Providers\Filament;

use App\Filament\Pages\Auth\Profil;
use App\Filament\Pages\PengaturanPondok;
use App\Http\Controllers\CetakDokumen;
use App\Http\Controllers\FotoBuktiAbsen;
use App\Http\Controllers\UnduhLaporanKehadiran;
use App\Http\Middleware\PastikanKeamananAkun;
use App\Http\Middleware\WajibkanDuaLangkah;
use App\Models\User;
use App\Queries\IdentitasPondok;
use App\Support\PengalihSesi;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\View\PanelsRenderHook;
use Filament\Widgets\AccountWidget;
use Illuminate\Contracts\View\View;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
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
            ->login()
            ->profile(Profil::class, isSimple: false)
            // Verifikasi dua langkah TOTP (SPEC §3, §14; D-017). "Wajib" diterapkan per peran oleh WajibkanDuaLangkah.
            ->multiFactorAuthentication(
                [AppAuthentication::make()->recoverable()],
                isRequired: true,
            )
            ->multiFactorAuthenticationRequiredMiddlewareName(WajibkanDuaLangkah::class)
            ->brandName(fn (): string => (string) pengaturan('pondok.nama', config('app.name')))
            ->brandLogo(fn (): ?string => self::urlLogo())
            ->brandLogoHeight('2.5rem')
            ->navigationGroups(['Kehadiran', 'Perangkat & Kartu', 'Kesantrian', 'Akademik', 'Kepegawaian', 'Data Master', 'Sistem & Pengaturan'])
            ->colors([
                'primary' => Color::Emerald,
            ])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->widgets([
                AccountWidget::class,
            ])
            ->renderHook(PanelsRenderHook::CONTENT_START, fn (): string => self::bannerMasukSebagai().self::bannerIdentitas())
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
                Route::get('cetak/kartu-santri', [CetakDokumen::class, 'kartu'])->name('cetak.kartu-santri');
                Route::get('cetak/buku-induk/{santri}', [CetakDokumen::class, 'bukuInduk'])->name('cetak.buku-induk');
                Route::get('cetak/surat-mutasi/{mutasi}', [CetakDokumen::class, 'suratMutasi'])->name('cetak.surat-mutasi');
                Route::get('cetak/surat-izin/{izin}', [CetakDokumen::class, 'suratIzin'])->name('cetak.surat-izin');
                Route::get('laporan/kehadiran.{format}', UnduhLaporanKehadiran::class)->name('laporan.kehadiran');
                Route::get('absensi-lokasi/{absensiWajah}/foto', FotoBuktiAbsen::class)->middleware('signed')->name('absensi-lokasi.foto');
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
