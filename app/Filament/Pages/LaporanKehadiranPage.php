<?php

namespace App\Filament\Pages;

use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\Pilihan;
use App\Support\Laporan\LaporanKehadiran;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Livewire\Attributes\Url;
use UnitEnum;

/** Laporan kehadiran harian per kelas / per santri dalam periode, dengan unduhan Excel & PDF. */
class LaporanKehadiranPage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Akademik;

    protected static ?string $navigationLabel = 'Laporan Kehadiran';

    protected static ?string $title = 'Laporan Kehadiran';

    protected static ?string $slug = 'laporan-kehadiran';

    protected static ?int $navigationSort = 10;

    protected string $view = 'filament.pages.kehadiran.laporan';

    #[Url]
    public ?int $kelas = null;

    #[Url]
    public ?string $dari = null;

    #[Url]
    public ?string $sampai = null;

    public static function canAccess(): bool
    {
        $user = auth()->user();

        // Ustadz/wali kelas hanya melihat kelas dalam cakupannya (AksesKelas lewat global scope).
        return $user !== null && $user->can('absensi.view') && ($user->can('santri.view') || $user->can('santri.view_kelas'));
    }

    public function mount(): void
    {
        $this->dari ??= now()->startOfMonth()->toDateString();
        $this->sampai ??= now()->toDateString();

        if ($this->kelas !== null && ! array_key_exists($this->kelas, Pilihan::kelas())) {
            $this->kelas = null;
        }
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('xlsx')->label('Unduh Excel')->icon(Heroicon::OutlinedTableCells)->color('gray')
                ->url(fn (): string => route('filament.admin.laporan.kehadiran', ['format' => 'xlsx', ...$this->parameter()])),
            Action::make('pdf')->label('Cetak PDF')->icon(Heroicon::OutlinedPrinter)->color('gray')
                ->url(fn (): string => route('filament.admin.laporan.kehadiran', ['format' => 'pdf', ...$this->parameter()]), shouldOpenInNewTab: true),
        ];
    }

    /** @return array<string, mixed> */
    private function parameter(): array
    {
        return array_filter(['kelas' => $this->kelas, 'dari' => $this->dari, 'sampai' => $this->sampai]);
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $dari = CarbonImmutable::parse((string) $this->dari);
        $sampai = CarbonImmutable::parse((string) $this->sampai);
        $galat = $sampai->lessThan($dari) ? 'Tanggal akhir sebelum tanggal awal.' : null;

        return [
            'pilihanKelas' => Pilihan::kelas(),
            'galat' => $galat,
            'data' => $galat === null ? app(LaporanKehadiran::class)->data($this->kelas, $dari, $sampai) : null,
            'kolom' => LaporanKehadiran::kolom($this->kelas !== null ? 'santri' : 'kelas'),
        ];
    }
}
