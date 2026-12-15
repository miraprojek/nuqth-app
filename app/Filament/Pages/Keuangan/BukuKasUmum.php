<?php

namespace App\Filament\Pages\Keuangan;

use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\Pilihan;
use App\Filament\Support\PilihanKeuangan;
use App\Queries\Keuangan\BukuKas;
use App\Support\AksesUnit;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Livewire\Attributes\Url;
use UnitEnum;

/**
 * Buku Kas Umum & buku pembantu (SPEC §6.11): mutasi satu akun kas/bank dengan saldo berjalan, dibaca dari jurnal.
 */
class BukuKasUmum extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBookOpen;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Keuangan;

    protected static ?string $navigationLabel = 'Buku Kas Umum';

    protected static ?string $title = 'Buku Kas Umum & Buku Pembantu';

    protected static ?string $slug = 'keuangan/buku-kas';

    protected static ?int $navigationSort = 79;

    protected string $view = 'filament.pages.keuangan.buku-kas';

    #[Url(as: 'akun')]
    public ?int $akunId = null;

    #[Url]
    public string $dari = '';

    #[Url]
    public string $sampai = '';

    #[Url(as: 'unit')]
    public ?int $unitId = null;

    public static function canAccess(): bool
    {
        return Aksi::bisa('keuangan.laporan');
    }

    public function mount(): void
    {
        $this->dari = $this->dari ?: now()->startOfMonth()->toDateString();
        $this->sampai = $this->sampai ?: now()->toDateString();
        $akun = PilihanKeuangan::kasBank();

        if ($this->akunId === null || ! isset($akun[$this->akunId])) {
            $this->akunId = array_key_first($akun);
        }
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $unit = $this->unitId !== null && AksesUnit::boleh(Aksi::actor(), $this->unitId) ? $this->unitId : null;
        $valid = strtotime($this->dari) !== false && strtotime($this->sampai) !== false && $this->dari <= $this->sampai;

        return [
            'akunPilihan' => PilihanKeuangan::kasBank(),
            'unitPilihan' => Pilihan::unit(),
            'valid' => $valid,
            'bku' => $this->akunId !== null && $valid ? BukuKas::mutasi($this->akunId, $this->dari, $this->sampai, $unit) : null,
        ];
    }
}
