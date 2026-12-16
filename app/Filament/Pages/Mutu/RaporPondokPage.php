<?php

namespace App\Filament\Pages\Mutu;

use App\Actions\Mutu\PerbaruiRaporPondok;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Models\RaporPondokSnapshot;
use App\Mutu\KonteksRapor;
use App\Mutu\RaporPondok;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/**
 * Rapor Pondok (SPEC §8.2): skor 0–100 (bila ≥ 3 bidang cukup data), 8 bidang dengan rumus & syarat datanya,
 * dan tren snapshot harian. Tombol "Perbarui" menghitung ulang cache lewat Action Mutu\PerbaruiRaporPondok.
 */
class RaporPondokPage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedHeart;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Sdm;

    protected static ?string $navigationLabel = 'Rapor Pondok';

    protected static ?string $title = 'Rapor Pondok';

    protected static ?string $slug = 'mutu/rapor-pondok';

    protected static ?int $navigationSort = 60;

    protected string $view = 'filament.pages.mutu.rapor-pondok';

    public static function canAccess(): bool
    {
        return Aksi::bisa('mutu.view');
    }

    public function getSubheading(): ?string
    {
        return 'Delapan indikator kesehatan pondok dari data yang sudah dicatat. Baik ≥ 80 · Perlu penguatan 60–79 · Perlu perbaikan < 60.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('perbarui')->label('Perbarui')->icon(Heroicon::OutlinedArrowPath)
                ->action(fn () => Aksi::jalankanAtauBeritahu(app(PerbaruiRaporPondok::class), [])),
            Action::make('kesiapan')->label('Kesiapan Data')->icon(Heroicon::OutlinedClipboardDocumentCheck)->color('gray')
                ->url(fn (): string => KesiapanData::getUrl()),
        ];
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $konteks = KonteksRapor::untuk(Aksi::actor());
        $rapor = app(RaporPondok::class);

        return [
            'rapor' => $rapor->hasil($konteks),
            'indikator' => $rapor->indikator(),
            'tren' => RaporPondokSnapshot::query()->where('cakupan', $konteks->cakupan())->orderByDesc('tanggal')->limit(12)->get()->reverse()->values(),
        ];
    }
}
