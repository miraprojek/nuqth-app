<?php

namespace App\Filament\Pages;

use App\Enums\KegiatanAlumni;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\Pilihan;
use App\Models\Alumni;
use App\Queries\Alumni\RingkasanAlumni;
use App\Support\FeatureFlags;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Url;
use UnitEnum;

/** Dasbor Alumni: sebaran per Angkatan ke- atau tahun lulus, kegiatan, dan kota (Tahap 12D-2). */
class DasborAlumni extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartPie;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Sdm;

    protected static ?string $navigationParentItem = 'Alumni';

    protected static ?string $title = 'Dasbor Alumni';

    protected static ?string $slug = 'layanan/dasbor-alumni';

    protected static ?int $navigationSort = 89;

    protected string $view = 'filament.pages.alumni.dasbor';

    #[Url]
    public string $kelompok = 'angkatan_ke';

    #[Url]
    public string $nilai = '';

    #[Url]
    public string $unit = '';

    #[Url]
    public string $jalur = '';

    public static function canAccess(): bool
    {
        return app(FeatureFlags::class)->enabled('alumni') && (auth()->user()?->can('alumni.kelola') ?? false);
    }

    public function updatedKelompok(): void
    {
        $this->nilai = '';
    }

    /** @return 'angkatan'|'angkatan_ke' */
    private function kolom(): string
    {
        return $this->kelompok === 'angkatan' ? 'angkatan' : 'angkatan_ke';
    }

    /** @return Builder<Alumni> */
    private function saring(): Builder
    {
        return Alumni::query()
            ->when(is_numeric($this->nilai), fn (Builder $q) => $q->where($this->kolom(), (int) $this->nilai))
            ->when(is_numeric($this->unit), fn (Builder $q) => $q->where('unit_id', (int) $this->unit))
            ->when(in_array($this->jalur, ['pondok_tmi', 'formal'], true), fn (Builder $q) => $q->whereJsonContains('jalur', [['jalur' => $this->jalur]]));
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $r = app(RingkasanAlumni::class)->hitung($this->saring(), $this->kolom());
        $kegiatan = [];

        foreach ($r['kegiatan'] as $k => $n) {
            $kegiatan[KegiatanAlumni::tryFrom((string) $k)?->getLabel() ?? (string) $k] = $n;
        }

        $perAngkatan = [];

        foreach ($r['per_angkatan'] as $k => $n) {
            $perAngkatan[$this->kolom() === 'angkatan' ? "Lulus {$k}" : "Angkatan {$k}"] = $n;
        }

        return [
            'r' => $r, 'perAngkatan' => $perAngkatan, 'kegiatan' => $kegiatan, 'units' => Pilihan::unit(),
            'pilihan' => Alumni::query()->whereNotNull($this->kolom())->distinct()->orderByDesc($this->kolom())->pluck($this->kolom())->all(),
            'baru' => $this->saring()->with('unit')->latest('id')->limit(6)->get(),
        ];
    }
}
