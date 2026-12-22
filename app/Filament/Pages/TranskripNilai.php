<?php

namespace App\Filament\Pages;

use App\Actions\Transkrip\SimpanNilaiUjianSekolah;
use App\Actions\Transkrip\TarikNilaiUjianSekolah;
use App\Actions\Transkrip\TerbitkanTranskrip;
use App\Enums\TipeRombel;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Models\Kelas;
use App\Models\KelasSantri;
use App\Models\MapelKelas;
use App\Models\NilaiUjianSekolah;
use App\Models\Santri;
use App\Models\Transkrip;
use App\Models\UjianEvent;
use App\Queries\Transkrip\DataTranskrip;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Livewire\Attributes\Url;
use UnitEnum;

/** Transkrip Nilai Pondok & Formal per rombel (Tahap 12D-2): ringkasan nilai, terbitkan, cetak, dan isian Nilai Ujian Sekolah. */
class TranskripNilai extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentChartBar;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Akademik;

    protected static ?string $navigationLabel = 'Transkrip Nilai';

    protected static ?string $title = 'Transkrip Nilai';

    protected static ?string $slug = 'transkrip-nilai';

    protected static ?int $navigationSort = 28;

    protected string $view = 'filament.pages.akademik.transkrip-nilai';

    #[Url]
    public string $jalur = 'pondok_tmi';

    #[Url(as: 'kelas')]
    public ?int $kelasId = null;

    #[Url(as: 'santri')]
    public ?int $santriId = null;

    #[Url]
    public string $tab = 'transkrip';

    public ?int $mapelId = null;

    /** @var array<int, string|null> santri_id → nilai */
    public array $us = [];

    public static function canAccess(): bool
    {
        return auth()->user()?->can('transkrip.view') ?? false;
    }

    public function mount(): void
    {
        $this->jalur = (TipeRombel::tryFrom($this->jalur) ?? TipeRombel::PondokTmi)->value;
        $this->kelasId ??= $this->rombel()->first()?->id;
    }

    public function updatedJalur(): void
    {
        $this->reset('santriId', 'mapelId', 'us', 'tab');
        $this->kelasId = $this->rombel()->first()?->id;
    }

    public function updatedKelasId(): void
    {
        $this->reset('santriId', 'mapelId', 'us');
    }

    public function updatedMapelId(): void
    {
        $this->muatUs();
    }

    public function pilihTab(string $tab): void
    {
        $this->tab = $tab === 'us' && $this->jalur === TipeRombel::Formal->value ? 'us' : 'transkrip';
    }

    public function simpanUs(): void
    {
        $entri = collect($this->us)->map(fn (mixed $n, int $id): array => ['santri_id' => $id, 'nilai' => ($n = str_replace(',', '.', trim((string) $n))) === '' ? null : $n])->values()->all();

        if (Aksi::jalankanAtauBeritahu(app(SimpanNilaiUjianSekolah::class), ['kelas_id' => $this->kelasId, 'mapel_id' => $this->mapelId, 'nilai' => $entri]) !== null) {
            $this->muatUs();
        }
    }

    private function muatUs(): void
    {
        $kelas = $this->kelas();

        if ($kelas === null || $this->mapelId === null) {
            $this->us = [];

            return;
        }

        $ada = NilaiUjianSekolah::query()->where('mapel_id', $this->mapelId)->where('tahun_ajaran_id', $kelas->tahun_ajaran_id)->pluck('nilai', 'santri_id');
        $this->us = $this->anggota($kelas)->mapWithKeys(fn (Santri $s): array => [$s->id => isset($ada[$s->id]) ? str_replace('.', ',', (string) $ada[$s->id]) : null])->all();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('tarik')->label('Tarik dari event ujian')->icon(Heroicon::OutlinedArrowDownTray)->color('gray')
                ->visible(fn (): bool => $this->tab === 'us' && Aksi::bisa('transkrip.kelola') && $this->kelas() !== null)
                ->modalDescription('Nilai gabungan event ujian dipakai sebagai isian awal. Nilai yang sudah diketik manual tidak ditimpa.')
                ->schema([Select::make('ujian_event_id')->label('Event ujian')->required()
                    ->options(fn (): array => UjianEvent::query()->where('unit_id', $this->kelas()?->unit_id)->latest('id')->limit(50)->pluck('nama', 'id')->all())])
                ->action(function (array $data): void {
                    Aksi::modal(app(TarikNilaiUjianSekolah::class), ['kelas_id' => $this->kelasId, ...$data]);
                    $this->muatUs();
                }),
        ];
    }

    public function terbitkanAction(): Action
    {
        return Action::make('terbitkan')->label('Terbitkan transkrip')->icon(Heroicon::OutlinedQrCode)
            ->visible(fn (): bool => Aksi::bisa('transkrip.cetak'))
            ->modalDescription('Isi transkrip dibekukan dan diberi nomor serta kode QR. Terbit ulang memakai nomor yang sama; kode lama ditandai diganti bila isinya berubah.')
            ->fillForm(fn (): array => ['tanggal_lulus' => $this->tanggalLulus()])
            ->schema([DatePicker::make('tanggal_lulus')->label('Tanggal lulus')->native(false)->displayFormat('d/m/Y')->required($this->jalur === TipeRombel::Formal->value)])
            ->action(fn (array $data) => Aksi::modal(app(TerbitkanTranskrip::class), Aksi::polos([
                'santri_id' => $this->santriId, 'unit_id' => $this->kelas()?->unit_id, 'jalur' => $this->jalur, 'tanggal_lulus' => $data['tanggal_lulus'] ?? null,
            ])));
    }

    private function tanggalLulus(): ?string
    {
        $kelas = $this->kelas();
        $santri = $this->santri($kelas);

        return $kelas === null || $santri === null ? null : DataTranskrip::tanggalLulus($santri, $kelas->unit, TipeRombel::from($this->jalur))?->toDateString();
    }

    /**
     * Rombel semua tahun ajaran di cakupan unit pengguna; tingkat akhir tahun terbaru lebih dulu.
     *
     * @return Collection<int, Kelas>
     */
    private function rombel(): Collection
    {
        return Kelas::query()->with(['tahunAjaran', 'unit'])->where('tipe_rombel', $this->jalur)
            ->whereIn('id', KelasSantri::query()->select('kelas_id'))->get()
            ->sortBy(fn (Kelas $k): array => [in_array($k->tingkat, [6, 9, 12], true) ? 0 : 1, -(int) substr($k->tahunAjaran->nama, 0, 4), $k->unit_id, $k->tingkat, $k->nama])->values();
    }

    private function kelas(): ?Kelas
    {
        return $this->kelasId === null ? null : Kelas::query()->with(['tahunAjaran', 'unit'])->where('tipe_rombel', $this->jalur)->find($this->kelasId);
    }

    /** @return Collection<int, Santri> */
    private function anggota(Kelas $kelas): Collection
    {
        return Santri::query()->withoutGlobalScopes(['unit', 'kelas'])->whereIn('id', KelasSantri::query()->where('kelas_id', $kelas->id)->select('santri_id'))->orderBy('nama')->get();
    }

    private function santri(?Kelas $kelas): ?Santri
    {
        return $kelas === null || $this->santriId === null ? null : $this->anggota($kelas)->firstWhere('id', $this->santriId);
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $kelas = $this->kelas();
        $anggota = $kelas === null ? collect() : $this->anggota($kelas);
        $santri = $anggota->firstWhere('id', $this->santriId);
        $terbit = $kelas === null ? collect() : Transkrip::query()->with('verifikasi')->where('unit_id', $kelas->unit_id)->where('jalur', $this->jalur)
            ->whereIn('santri_id', $anggota->pluck('id'))->get()->keyBy('santri_id');

        return [
            'pilihanKelas' => $this->rombel()->mapWithKeys(fn (Kelas $k): array => [$k->id => "{$k->unit->kode} · {$k->nama} · {$k->tahunAjaran->nama}"])->all(),
            'kelas' => $kelas,
            'anggota' => $anggota,
            'santri' => $santri,
            'terbit' => $terbit,
            'isi' => $santri === null || $kelas === null || $this->tab === 'us' ? null : app(DataTranskrip::class)->untuk($santri, $kelas->unit, TipeRombel::from($this->jalur)),
            'mapel' => $kelas === null || $this->tab !== 'us' ? [] : MapelKelas::query()->withoutGlobalScopes()->with('mapel')->where('kelas_id', $kelas->id)->get()
                ->reject(fn (MapelKelas $m): bool => $m->mapel->is_kokurikuler)->pluck('mapel.nama', 'mapel_id')->sort()->all(),
            'bolehUs' => Aksi::bisa('transkrip.kelola'),
        ];
    }
}
