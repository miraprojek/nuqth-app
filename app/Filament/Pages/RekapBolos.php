<?php

namespace App\Filament\Pages;

use App\Filament\Resources\Santri\SantriResource;
use App\Filament\Support\GrupNavigasi;
use App\Models\Kelas;
use App\Queries\PolaBolos;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/** Santri berpola bolos 30 hari terakhir (alpa berulang, alpa beruntun, bolos jam pelajaran). */
class RekapBolos extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedExclamationCircle;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Akademik;

    protected static ?string $navigationLabel = 'Rekap Bolos';

    protected static ?string $title = 'Rekap Bolos (30 hari)';

    protected static ?string $slug = 'rekap-bolos';

    protected static ?int $navigationSort = 11;

    protected string $view = 'filament.pages.kehadiran.rekap-bolos';

    public static function canAccess(): bool
    {
        return LaporanKehadiranPage::canAccess();
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $ids = Kelas::query()->whereHas('tahunAjaran', fn ($q) => $q->where('is_aktif', true))->pluck('id')->all();

        return [
            'baris' => app(PolaBolos::class)->deteksi($ids),
            'ambang' => [
                'alpa' => (int) pengaturan('absensi.ambang_alpa_30_hari', 3),
                'beruntun' => (int) pengaturan('absensi.ambang_alpa_beruntun', 2),
                'sesi' => (int) pengaturan('absensi.ambang_bolos_sesi', 3),
            ],
            'bolehLihatSantri' => auth()->user()?->can('santri.view') || auth()->user()?->can('santri.view_kelas'),
            'urlSantri' => fn (int $id): string => SantriResource::getUrl('view', ['record' => $id]),
        ];
    }
}
