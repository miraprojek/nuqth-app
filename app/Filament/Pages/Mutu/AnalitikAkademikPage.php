<?php

namespace App\Filament\Pages\Mutu;

use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Mutu\AnalitikAkademik;
use App\Mutu\KonteksRapor;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/** Analitik Akademik (SPEC §6.9): rata-rata, ketuntasan per kelas & mapel, dan sebaran nilai semester aktif. */
class AnalitikAkademikPage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartPie;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Akademik;

    protected static ?string $navigationLabel = 'Analitik Akademik';

    protected static ?string $title = 'Analitik Akademik';

    protected static ?string $slug = 'mutu/analitik';

    protected static ?int $navigationSort = 90;

    protected string $view = 'filament.pages.mutu.analitik-akademik';

    public static function canAccess(): bool
    {
        return Aksi::bisa('mutu.analitik');
    }

    public function getSubheading(): ?string
    {
        return 'Semester aktif. Tuntas = nilai ≥ KKM mapel.';
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        return ['a' => app(AnalitikAkademik::class)->ringkas(KonteksRapor::untuk(Aksi::actor()))];
    }
}
