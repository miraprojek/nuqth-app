<?php

namespace App\Filament\Pages\Mutu;

use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Kinerja\RaporKinerjaUstadz;
use App\Mutu\EvaluasiMudir;
use App\Mutu\KonteksRapor;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/** Evaluasi Mudir (SPEC §6.9): kepatuhan ustadz, antrean pekerjaan lembaga, dan tren skor Rapor Pondok. */
class EvaluasiMudirPage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedScale;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Sdm;

    protected static ?string $navigationLabel = 'Evaluasi Mudir';

    protected static ?string $title = 'Evaluasi Mudir';

    protected static ?string $slug = 'mutu/evaluasi';

    protected static ?int $navigationSort = 59;

    protected string $view = 'filament.pages.mutu.evaluasi-mudir';

    public static function canAccess(): bool
    {
        return Aksi::bisa('mutu.evaluasi');
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $actor = Aksi::actor();

        return ['e' => app(EvaluasiMudir::class)->ringkas($actor, KonteksRapor::untuk($actor)), 'label' => RaporKinerjaUstadz::LABEL, 'urlKinerja' => RaporKinerja::getUrl()];
    }
}
