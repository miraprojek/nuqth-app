<?php

namespace App\Filament\Pages\Mutu;

use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Kinerja\PegawaiAktor;
use App\Kinerja\RaporKinerjaUstadz;
use App\Mutu\KonteksRapor;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/**
 * Rapor Kinerja Ustadz (SPEC §6.8): skor otomatis dari kehadiran, jurnal, ketepatan nilai, dan supervisi.
 * Pemegang kinerja.view melihat semua ustadz dalam cakupan unitnya; ustadz (kinerja.mandiri) melihat dirinya.
 */
class RaporKinerja extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPresentationChartLine;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Sdm;

    protected static ?string $navigationLabel = 'Rapor Kinerja Ustadz';

    protected static ?string $title = 'Rapor Kinerja Ustadz';

    protected static ?string $slug = 'kinerja/rapor';

    protected static ?int $navigationSort = 40;

    protected string $view = 'filament.pages.mutu.rapor-kinerja';

    public static function canAccess(): bool
    {
        return Aksi::bisa('kinerja.view') || Aksi::bisa('kinerja.mandiri');
    }

    public function getSubheading(): ?string
    {
        $b = RaporKinerjaUstadz::BOBOT;

        return 'Skor 0–100 · kehadiran '.$b['kehadiran'].'%, jurnal '.$b['jurnal'].'%, ketepatan nilai '.$b['nilai'].'%, supervisi '.$b['supervisi'].'%. Komponen tanpa data dilewati.';
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $actor = Aksi::actor();
        $rapor = app(RaporKinerjaUstadz::class);

        if (Aksi::bisa('kinerja.view')) {
            $baris = $rapor->semua(KonteksRapor::untuk($actor));
        } else {
            $id = PegawaiAktor::id($actor);
            $saya = $id === null ? null : $rapor->untuk($id);
            $baris = $saya === null ? [] : [$saya];
        }

        return ['baris' => $baris, 'label' => RaporKinerjaUstadz::LABEL, 'semua' => Aksi::bisa('kinerja.view')];
    }
}
