<?php

namespace App\Filament\Pages\Pembinaan;

use App\Agent\Actor;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\Pilihan;
use App\Models\Kelas;
use App\Queries\Potensi\DasborPotensi as Data;
use App\Support\Potensi\AksesPotensi;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Livewire\Attributes\Url;
use UnitEnum;

/** Dasbor Analisis Potensi: hasil Kecerdasan Majemuk terbaru tiap santri pada tahun ajaran aktif (Tahap 12E-1). */
class DasborPotensi extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPuzzlePiece;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Pembinaan;

    protected static ?string $navigationLabel = 'Analisis Potensi';

    protected static ?string $title = 'Dasbor Analisis Potensi';

    protected static ?string $slug = 'pembinaan/potensi';

    protected static ?int $navigationSort = 60;

    protected string $view = 'filament.pages.potensi.dasbor';

    #[Url]
    public string $unit = '';

    #[Url]
    public string $kelas = '';

    public static function canAccess(): bool
    {
        // Musyrif hanya memegang `hasil_kamar`, jadi cukup Hasil Individu dan Profil Terpadu.
        return Aksi::bisa('potensi.view') && (Aksi::bisa('potensi.hasil_semua') || Aksi::bisa('potensi.hasil_kelas') || Aksi::bisa('potensi.sesi'));
    }

    public function updatedUnit(): void
    {
        $this->kelas = '';
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $actor = Aksi::actor();
        $unit = is_numeric($this->unit) ? (int) $this->unit : null;
        $pilihan = self::pilihanKelas($actor, $unit);

        return [
            'd' => Data::untuk($actor, $unit, isset($pilihan[(int) $this->kelas]) ? (int) $this->kelas : null),
            'units' => Pilihan::unit(), 'pilihanKelas' => $pilihan,
        ];
    }

    /** @return array<int, string> */
    private static function pilihanKelas(Actor $actor, ?int $unit): array
    {
        $wali = $actor->can('potensi.hasil_semua') ? null : AksesPotensi::kelasWali($actor);

        return Kelas::query()->with(['unit', 'tahunAjaran'])->whereHas('tahunAjaran', fn ($t) => $t->where('is_aktif', true))
            ->when($unit !== null, fn ($q) => $q->where('unit_id', $unit))->when($wali !== null, fn ($q) => $q->whereIn('id', $wali ?? []))
            ->orderBy('unit_id')->orderBy('tingkat')->orderBy('nama')->get()->mapWithKeys(fn (Kelas $k): array => [$k->id => $k->labelLengkap()])->all();
    }
}
