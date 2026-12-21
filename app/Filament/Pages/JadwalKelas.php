<?php

namespace App\Filament\Pages;

use App\Enums\Hari;
use App\Enums\TipeRombel;
use App\Filament\Resources\Jadwal\JadwalResource;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\Pilihan;
use App\Models\Jadwal;
use App\Models\JamPelajaran;
use App\Models\Kelas;
use App\Models\Santri;
use App\Models\User;
use App\Queries\Akademik\JadwalGabungan;
use App\Support\Akademik\KonteksRombel;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Livewire\Attributes\Url;
use UnitEnum;

/**
 * Jadwal per kelas: kisi hari × jam pelajaran, atau linimasa gabungan pondok + formal (D-138) untuk
 * seluruh rombel maupun satu santri.
 */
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

    /** Jalur rombel pada pilihan kelas; bawaan mengikuti rumpun yang diampu guru. */
    #[Url]
    public ?string $tipe = null;

    /** kisi | gabungan | pondok | formal */
    #[Url]
    public string $tampilan = 'kisi';

    #[Url]
    public ?int $santri = null;

    public static function canAccess(): bool
    {
        return auth()->user()?->can('jadwal.view') ?? false;
    }

    public function mount(): void
    {
        $user = auth()->user();
        $this->tipe ??= $user instanceof User && $this->kelas === null ? KonteksRombel::tipeBawaan($user)?->value : null;
        $this->pastikanKelas();
    }

    public function updatedTipe(): void
    {
        $this->pastikanKelas();
    }

    public function updatedKelas(): void
    {
        $this->santri = null;
    }

    public function updatedSantri(): void
    {
        if ($this->santri !== null && $this->tampilan === 'kisi') {
            $this->tampilan = 'gabungan';
        }
    }

    public function pilihTampilan(string $tampilan): void
    {
        $this->tampilan = $tampilan === 'kisi' ? 'kisi' : JadwalGabungan::filter($tampilan);
    }

    private function pastikanKelas(): void
    {
        $pilihan = $this->pilihanKelas();

        if ($this->kelas === null || ! array_key_exists($this->kelas, $pilihan)) {
            $this->kelas = array_key_first($pilihan);
            $this->santri = null;
        }
    }

    /** @return array<int, string> */
    private function pilihanKelas(): array
    {
        return Pilihan::kelas(tipe: TipeRombel::tryFrom((string) $this->tipe));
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

    /** @return array<int, list<array<string, mixed>>> */
    private function linimasa(Kelas $kelas): array
    {
        // Santri hanya dari peserta rombel terpilih, jadi cakupan pengguna tetap berlaku.
        $santri = $this->santri === null ? null : Santri::query()->anggotaRombel($kelas->id)->find($this->santri);
        $jadwal = app(JadwalGabungan::class);
        $filter = JadwalGabungan::filter($this->tampilan);

        return $santri !== null ? $jadwal->santri($santri, $filter) : $jadwal->kelas($kelas, $filter);
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $kelas = $this->kelas === null ? null : Kelas::query()->with(['unit', 'waliKelas.user', 'ruang'])->find($this->kelas);

        if ($kelas === null) {
            return ['pilihan' => $this->pilihanKelas(), 'kelasTerpilih' => null, 'linimasa' => null, 'jam' => collect(), 'hari' => [], 'isi' => []];
        }

        $isi = [];

        foreach (Jadwal::query()->with(['mapelKelas.mapel', 'mapelKelas.pengampu.user', 'ruang'])->where('kelas_id', $kelas->id)->get() as $j) {
            $isi[$j->hari->value][$j->jam_pelajaran_id] = $j;
        }

        // Jam profil kelas + jam profil lain yang dipakai jadwalnya (mis. malam), supaya tidak ada pelajaran yang tersembunyi.
        $dipakai = array_unique(array_merge([], ...array_map(array_keys(...), array_values($isi))));
        $jam = JamPelajaran::query()->where('unit_id', $kelas->unit_id)
            ->where(fn ($q) => $q->where('profil', $kelas->profil_jam)->orWhereIn('id', $dipakai))->orderBy('mulai')->get();
        $hari = array_filter(Hari::cases(), fn (Hari $h): bool => $h !== Hari::Ahad || isset($isi[$h->value]));

        return [
            'pilihan' => $this->pilihanKelas(),
            'kelasTerpilih' => $kelas,
            'pilihanSantri' => Santri::query()->anggotaRombel($kelas->id)->orderBy('nama')->pluck('nama', 'id')->all(),
            'linimasa' => $this->tampilan === 'kisi' ? null : $this->linimasa($kelas),
            'jam' => $jam,
            'hari' => $hari,
            'isi' => $isi,
            'bolehUbah' => auth()->user()?->can('jadwal.update') ?? false,
        ];
    }
}
