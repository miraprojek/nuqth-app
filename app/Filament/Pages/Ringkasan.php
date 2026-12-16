<?php

namespace App\Filament\Pages;

use App\Agent\Actor;
use App\Checkers\HasilKerja;
use App\Checkers\PenandaKerja;
use App\Filament\Pages\Mutu\KesiapanData;
use App\Filament\Pages\Mutu\RaporPondokPage;
use App\Models\User;
use App\Mutu\HasilRapor;
use App\Mutu\KonteksRapor;
use App\Mutu\RaporPondok;
use App\Queries\Dasbor\RingkasanDasbor;
use App\Queries\IdentitasPondok;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Pages\Dashboard;
use Filament\Support\Icons\Heroicon;

/**
 * Dasbor "Ringkasan" per peran (SPEC §8.1, D-106). Isi dijaga izin:
 * - semua pengguna: "Yang Perlu Anda Kerjakan" (mesin penanda kerja, §8.3) + pintasan;
 * - pemegang mutu.view: Skor Kesehatan Pondok (Zona Showcase) + 8 kartu bidang;
 * - staf seunit: kartu angka, grafik kehadiran 14 hari, antrean kerja, survei berjalan;
 * - peran operasional (ustadz, wali kelas, musyrif, bendahara): ringkasan sesuai tugasnya.
 *
 * Seluruh angka dibaca dari cache 5 menit per pengguna (RingkasanDasbor, PenandaKerja, RaporPondok).
 */
class Ringkasan extends Dashboard
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedHome;

    protected static ?string $title = 'Ringkasan';

    protected static ?string $navigationLabel = 'Ringkasan';

    protected string $view = 'filament.pages.ringkasan';

    public function getWidgets(): array
    {
        return [];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('muatUlang')->label('Muat ulang')->icon(Heroicon::OutlinedArrowPath)->color('gray')
                ->tooltip('Angka di dasbor disimpan sementara 5 menit. Tekan untuk menghitung sekarang.')
                ->action(function (): void {
                    $user = auth()->user();
                    if ($user instanceof User) {
                        RingkasanDasbor::lupakan($user);
                    }
                }),
        ];
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        /** @var User $user */
        $user = auth()->user();
        $actor = Actor::fromUser($user);
        $kerja = app(PenandaKerja::class)->untuk($actor);
        $rapor = $user->can('mutu.view') ? app(RaporPondok::class)->hasil(KonteksRapor::untuk($actor)) : null;

        return [
            'data' => app(RingkasanDasbor::class)->untuk($user),
            'kerja' => $kerja,
            'adaKerja' => array_filter($kerja, fn (HasilKerja $h): bool => $h->adaPekerjaan()),
            'lampuKerja' => PenandaKerja::lampuRingkas($kerja),
            'rapor' => $rapor,
            'urlRapor' => $rapor instanceof HasilRapor ? RaporPondokPage::getUrl() : null,
            'urlKesiapan' => $rapor instanceof HasilRapor ? KesiapanData::getUrl() : null,
            // Pemegang pengaturan.update sudah melihat banner di semua halaman (render hook); pemegang view-saja melihatnya di sini.
            'identitasKurang' => $user->can('pengaturan.view') && ! $user->can('pengaturan.update') ? app(IdentitasPondok::class)->belumLengkap() : [],
        ];
    }
}
