<?php

namespace App\Filament\Pages\Mutu;

use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Mutu\KonteksRapor;
use App\Mutu\RaporPondok;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/**
 * Kesiapan Data Rapor Pondok (SPEC §8.2): tiap bidang dengan syarat data minimum, status terpenuhi/belum,
 * apa yang masih kurang, dan tombol langsung ke menu tempat datanya diisi.
 */
class KesiapanData extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentCheck;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Sdm;

    protected static ?string $navigationLabel = 'Kesiapan Data';

    protected static ?string $title = 'Kesiapan Data Rapor Pondok';

    protected static ?string $slug = 'mutu/kesiapan-data';

    protected static ?int $navigationSort = 61;

    protected string $view = 'filament.pages.mutu.kesiapan-data';

    public static function canAccess(): bool
    {
        return Aksi::bisa('mutu.view');
    }

    public function getSubheading(): ?string
    {
        return 'Skor total Rapor Pondok tampil setelah minimal '.RaporPondok::MIN_BIDANG.' bidang memenuhi syarat data. Lengkapi bidang yang masih kurang lewat tombol di setiap baris.';
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $rapor = app(RaporPondok::class);

        return ['rapor' => $rapor->hasil(KonteksRapor::untuk(Aksi::actor())), 'indikator' => $rapor->indikator()];
    }
}
