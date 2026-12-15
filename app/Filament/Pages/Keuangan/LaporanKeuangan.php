<?php

namespace App\Filament\Pages\Keuangan;

use App\Enums\Dana;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Models\Unit;
use App\Queries\Keuangan\FilterLaporan;
use App\Support\AksesUnit;
use App\Support\Keuangan\DokumenKeuangan;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Livewire\Attributes\Url;
use UnitEnum;

/**
 * Laporan keuangan ISAK 35 (SPEC §6.11): posisi keuangan, penghasilan komprehensif, perubahan aset neto,
 * arus kas, CALK, neraca saldo, piutang & umur piutang, riwayat pembatalan — dihitung dari jurnal_baris,
 * disaring per unit & dana, ekspor PDF/Excel.
 */
class LaporanKeuangan extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPresentationChartBar;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Keuangan;

    protected static ?string $navigationLabel = 'Laporan Keuangan';

    protected static ?string $title = 'Laporan Keuangan (ISAK 35)';

    protected static ?string $slug = 'keuangan/laporan';

    protected static ?int $navigationSort = 80;

    protected string $view = 'filament.pages.keuangan.laporan';

    #[Url(as: 'lap')]
    public string $jenis = 'posisi';

    #[Url]
    public string $dari = '';

    #[Url]
    public string $sampai = '';

    #[Url(as: 'unit')]
    public ?int $unitId = null;

    #[Url]
    public string $dana = '';

    public static function canAccess(): bool
    {
        return Aksi::bisa('keuangan.laporan');
    }

    public function mount(): void
    {
        $this->dari = $this->dari ?: now()->startOfYear()->toDateString();
        $this->sampai = $this->sampai ?: now()->toDateString();

        if (! isset(DokumenKeuangan::LAPORAN[$this->jenis])) {
            $this->jenis = 'posisi';
        }
    }

    public function filter(): FilterLaporan
    {
        $unit = $this->unitId !== null && AksesUnit::boleh(Aksi::actor(), $this->unitId) ? $this->unitId : null;

        return FilterLaporan::dari(['dari' => $this->dari, 'sampai' => $this->sampai, 'unit_id' => $unit, 'dana' => $this->dana]);
    }

    /** @return array<string, string> */
    private function parameter(): array
    {
        $f = $this->filter();

        return array_filter(['dari' => $f->dari, 'sampai' => $f->sampai, 'unit_id' => $f->unitId !== null ? (string) $f->unitId : null, 'dana' => $f->dana?->value]);
    }

    protected function getHeaderActions(): array
    {
        return [
            ActionGroup::make([
                Action::make('pdf')->label('Unduh PDF')->icon(Heroicon::OutlinedDocumentArrowDown)
                    ->url(fn (): string => route('filament.admin.keuangan.laporan', ['jenis' => $this->jenis, 'format' => 'pdf', ...$this->parameter()]), shouldOpenInNewTab: true),
                Action::make('xlsx')->label('Unduh Excel')->icon(Heroicon::OutlinedTableCells)
                    ->url(fn (): string => route('filament.admin.keuangan.laporan', ['jenis' => $this->jenis, 'format' => 'xlsx', ...$this->parameter()])),
            ])->label('Ekspor')->icon(Heroicon::OutlinedArrowDownTray)->button()->color('gray'),
        ];
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $f = $this->filter();

        return [
            'daftar' => DokumenKeuangan::LAPORAN,
            'unitPilihan' => Unit::query()->orderBy('kode')->pluck('nama', 'id')->all(),
            'danaPilihan' => collect(Dana::cases())->mapWithKeys(fn (Dana $d): array => [$d->value => $d->getLabel()])->all(),
            'filterObj' => $f,
            'd' => app(DokumenKeuangan::class)->data($this->jenis, $f),
        ];
    }
}
