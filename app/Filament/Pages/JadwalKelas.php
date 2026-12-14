<?php

namespace App\Filament\Pages;

use App\Enums\Hari;
use App\Filament\Resources\Jadwal\JadwalResource;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\Pilihan;
use App\Models\Jadwal;
use App\Models\JamPelajaran;
use App\Models\Kelas;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Livewire\Attributes\Url;
use UnitEnum;

/** Jadwal per kelas dalam bentuk kisi hari × jam pelajaran. */
class JadwalKelas extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTableCells;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Akademik;

    protected static ?string $navigationLabel = 'Jadwal per Kelas';

    protected static ?string $title = 'Jadwal per Kelas';

    protected static ?string $slug = 'jadwal-kelas';

    protected static ?int $navigationSort = 43;

    protected string $view = 'filament.pages.jadwal-kelas';

    #[Url]
    public ?int $kelas = null;

    public static function canAccess(): bool
    {
        return auth()->user()?->can('jadwal.view') ?? false;
    }

    public function mount(): void
    {
        if ($this->kelas === null || ! array_key_exists($this->kelas, Pilihan::kelas())) {
            $this->kelas = array_key_first(Pilihan::kelas());
        }
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('tambah')
                ->label('Tambah jadwal')
                ->icon(Heroicon::OutlinedPlus)
                ->visible(fn (): bool => $this->kelas !== null && (auth()->user()?->can('jadwal.create') ?? false))
                ->url(fn (): string => JadwalResource::getUrl('create', ['kelas_id' => $this->kelas])),
        ];
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $kelas = $this->kelas === null ? null : Kelas::query()->with(['unit', 'waliKelas.user', 'ruang'])->find($this->kelas);

        if ($kelas === null) {
            return ['pilihan' => Pilihan::kelas(), 'kelasTerpilih' => null, 'jam' => collect(), 'hari' => [], 'isi' => []];
        }

        $jam = JamPelajaran::query()->where('unit_id', $kelas->unit_id)->where('profil', $kelas->profil_jam)->orderBy('urutan')->get();
        $isi = [];

        foreach (Jadwal::query()->with(['mapelKelas.mapel', 'mapelKelas.pengampu.user', 'ruang'])->where('kelas_id', $kelas->id)->get() as $j) {
            $isi[$j->hari->value][$j->jam_pelajaran_id] = $j;
        }

        $hari = array_filter(Hari::cases(), fn (Hari $h): bool => $h !== Hari::Ahad || isset($isi[$h->value]));

        return [
            'pilihan' => Pilihan::kelas(),
            'kelasTerpilih' => $kelas,
            'jam' => $jam,
            'hari' => $hari,
            'isi' => $isi,
            'bolehUbah' => auth()->user()?->can('jadwal.update') ?? false,
        ];
    }
}
