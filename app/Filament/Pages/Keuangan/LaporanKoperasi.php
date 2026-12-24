<?php

namespace App\Filament\Pages\Keuangan;

use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Models\Outlet;
use App\Models\Unit;
use App\Queries\Koperasi\LaporanKoperasi as Laporan;
use App\Support\AksesUnit;
use App\Support\FeatureFlags;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Url;
use UnitEnum;

/** Laporan koperasi untuk pimpinan dan bendahara (D-215): hasil usaha, penjualan, barang terlaris, persediaan, dan pencocokan dengan buku besar. */
class LaporanKoperasi extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Keuangan;

    protected static ?string $navigationLabel = 'Laporan Koperasi';

    protected static ?string $title = 'Laporan Koperasi';

    protected static ?string $slug = 'keuangan/koperasi-laporan';

    protected static ?int $navigationSort = 67;

    protected string $view = 'filament.pages.keuangan.laporan-koperasi';

    #[Url]
    public string $dari = '';

    #[Url]
    public string $sampai = '';

    #[Url(as: 'unit')]
    public ?int $unitId = null;

    #[Url(as: 'outlet')]
    public ?int $outletId = null;

    public static function canAccess(): bool
    {
        return app(FeatureFlags::class)->enabled('koperasi') && Aksi::bisa('keuangan.laporan');
    }

    public function mount(): void
    {
        ['dari' => $this->dari, 'sampai' => $this->sampai, 'unit_id' => $this->unitId, 'outlet_id' => $this->outletId] = $this->saringan();
    }

    public function updatedUnitId(): void
    {
        $this->outletId = null;
    }

    /** @return array{dari: string, sampai: string, unit_id: int|null, outlet_id: int|null} saringan yang sudah dibatasi ke unit pengguna */
    private function saringan(): array
    {
        $tanggal = fn (string $t, Carbon $bawaan): string => Carbon::hasFormat($t, 'Y-m-d') ? $t : $bawaan->toDateString();
        $dari = $tanggal($this->dari, today()->startOfMonth());
        $sampai = max($dari, $tanggal($this->sampai, today()));
        $actor = Aksi::actor();
        $unit = AksesUnit::boleh($actor, $this->unitId) ? $this->unitId : (AksesUnit::ids($actor)[0] ?? 0); // 0 = tanpa unit: kosong
        $outlet = $this->outletId !== null && Outlet::query()->withoutGlobalScopes()->whereKey($this->outletId)->when($unit !== null, fn ($q) => $q->where('unit_id', $unit))->exists() ? $this->outletId : null;

        return ['dari' => $dari, 'sampai' => min($sampai, Carbon::parse($dari)->addYear()->toDateString()), 'unit_id' => $unit, 'outlet_id' => $outlet];
    }

    protected function getHeaderActions(): array
    {
        $unduh = fn (string $format): string => route('filament.admin.koperasi.laporan', ['format' => $format, ...array_filter($this->saringan())]);

        return [
            Action::make('pdf')->label('Unduh PDF')->icon(Heroicon::OutlinedPrinter)->color('gray')->url(fn (): string => $unduh('pdf'), shouldOpenInNewTab: true),
            Action::make('xlsx')->label('Ekspor Excel')->icon(Heroicon::OutlinedArrowDownTray)->color('gray')->url(fn (): string => $unduh('xlsx')),
        ];
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $s = $this->saringan();

        return [
            's' => $s, 'l' => Laporan::untuk($s['dari'], $s['sampai'], $s['unit_id'], $s['outlet_id']),
            'semuaUnit' => AksesUnit::ids(Aksi::actor()) === null,
            'units' => Unit::query()->orderBy('nama')->pluck('nama', 'id')->all(),
            'outlets' => Outlet::query()->when($s['unit_id'] !== null, fn ($q) => $q->where('unit_id', $s['unit_id']))->orderBy('nama')->pluck('nama', 'id')->all(),
        ];
    }
}
