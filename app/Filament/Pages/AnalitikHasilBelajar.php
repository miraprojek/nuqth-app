<?php

namespace App\Filament\Pages;

use App\Enums\Semester;
use App\Enums\TipeRombel;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Models\Kelas;
use App\Queries\Analitik\AnalitikHasilBelajar as DataAnalitik;
use App\Queries\Analitik\ProfilPerkembangan;
use App\Queries\Analitik\RekapSemester;
use App\Support\Akademik\AksesNilai;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Livewire\Attributes\Url;
use UnitEnum;

/**
 * Analitik Hasil Belajar & Profil Perkembangan (Tahap 12D-1), jalur Pondok TMI & Formal: KPI, tren, sebaran,
 * radar rumpun, tabel mapel, EWS, 5 besar; lalu profil per santri. Cetak PDF ber-QR ANL./PRF. lewat Action.
 */
class AnalitikHasilBelajar extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPresentationChartLine;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Akademik;

    protected static ?string $navigationLabel = 'Analitik Hasil Belajar';

    protected static ?string $title = 'Analitik Hasil Belajar';

    protected static ?string $slug = 'analitik-hasil-belajar';

    protected static ?int $navigationSort = 27;

    protected string $view = 'filament.pages.akademik.analitik-hasil-belajar';

    #[Url]
    public string $jalur = 'pondok_tmi';

    #[Url(as: 'kelas')]
    public ?int $kelasId = null;

    #[Url(as: 'smt')]
    public ?int $semester = null;

    #[Url(as: 'santri')]
    public ?int $santriId = null;

    public static function canAccess(): bool
    {
        return auth()->user()?->can('analitik.view') ?? false;
    }

    public function mount(): void
    {
        $this->jalur = (TipeRombel::tryFrom($this->jalur) ?? TipeRombel::PondokTmi)->value;

        if (AksesNilai::kelasRaporIds(Aksi::actor()) !== null) {
            $this->kelasId ??= array_key_first($this->pilihanKelas());
        }

        $this->semester ??= $this->rombel()->first()?->tahunAjaran?->semester_aktif->value ?? Semester::Ganjil->value;
    }

    public function updatedJalur(): void
    {
        $this->kelasId = AksesNilai::kelasRaporIds(Aksi::actor()) !== null ? array_key_first($this->pilihanKelas()) : null;
        $this->santriId = null;
    }

    public function updatedKelasId(): void
    {
        $this->santriId = null;
    }

    /**
     * Rombel tahun ajaran aktif pada jalur terpilih yang boleh dilihat pengguna.
     *
     * @return Collection<int, Kelas>
     */
    private function rombel(): Collection
    {
        $ids = AksesNilai::kelasRaporIds(Aksi::actor());

        return Kelas::query()->with(['tahunAjaran', 'unit'])->where('tipe_rombel', $this->jalur)
            ->whereHas('tahunAjaran', fn ($t) => $t->where('is_aktif', true))
            ->when($ids !== null, fn ($q) => $q->whereIn('id', $ids === [] ? [0] : $ids))
            ->orderBy('unit_id')->orderBy('tingkat')->orderBy('nama')->get();
    }

    /** @return array<int, string> */
    private function pilihanKelas(): array
    {
        return $this->rombel()->pluck('nama', 'id')->all();
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $jalur = TipeRombel::from($this->jalur);
        $smt = Semester::tryFrom((int) $this->semester) ?? Semester::Ganjil;
        $rombel = $this->rombel();
        $kelas = $this->kelasId === null ? null : $rombel->firstWhere('id', $this->kelasId);
        $acuan = $kelas ?? $rombel->first();
        $bolehLembaga = AksesNilai::kelasRaporIds(Aksi::actor()) === null;
        $rekap = app(RekapSemester::class); // satu cache untuk analitik, profil & daftar santri
        $laporan = $acuan === null || ($kelas === null && ! $bolehLembaga)
            ? null
            : ($kelas === null
                ? (new DataAnalitik($rekap))->lembaga($jalur, $acuan->unit_id, $acuan->tahun_ajaran_id, $smt)
                : (new DataAnalitik($rekap))->hitung($jalur, $acuan->unit_id, $acuan->tahun_ajaran_id, $smt, $kelas->id));
        $profil = null;

        if ($kelas !== null && $this->santriId !== null) {
            $profil = (new ProfilPerkembangan($rekap))->kelas($kelas, $smt, [$this->santriId])[0] ?? null;
        }

        $cetak = auth()->user()?->can('analitik.cetak') ?? false;

        return [
            'pilihanKelas' => $rombel->pluck('nama', 'id')->all(),
            'bolehLembaga' => $bolehLembaga,
            'laporan' => $laporan,
            'kelas' => $kelas,
            'profil' => $profil,
            'pilihanSantri' => $kelas === null ? [] : collect($rekap->untuk($kelas, $smt))->map(fn (array $b): string => $b['nama'])->sort()->all(),
            'urlLaporan' => $cetak && $acuan !== null && $laporan !== null ? route('filament.admin.akademik.analitik', array_filter([
                'jalur' => $this->jalur, 'unit' => $acuan->unit_id, 'ta' => $acuan->tahun_ajaran_id, 'semester' => $smt->value, 'kelas' => $kelas?->id,
            ])) : null,
            'urlProfil' => $cetak && $kelas !== null ? route('filament.admin.akademik.profil', array_filter(['kelas' => $kelas->id, 'semester' => $smt->value, 'santri' => $this->santriId])) : null,
            'urlProfilKelas' => $cetak && $kelas !== null ? route('filament.admin.akademik.profil', ['kelas' => $kelas->id, 'semester' => $smt->value]) : null,
        ];
    }
}
