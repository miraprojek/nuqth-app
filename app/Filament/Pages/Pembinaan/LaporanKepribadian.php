<?php

namespace App\Filament\Pages\Pembinaan;

use App\Actions\Kepribadian\CetakLaporanKepribadian;
use App\Actions\Kepribadian\SimpanLaporanKepribadian;
use App\Actions\Kepribadian\TarikLaporanKepribadian;
use App\Actions\Kepribadian\TerbitkanLaporanKepribadian;
use App\Enums\Semester;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Models\Kelas;
use App\Models\LaporanKepribadian as Laporan;
use App\Models\LaporanKepribadianCetak;
use App\Models\Santri;
use App\Models\TahunAjaran;
use App\Support\Kepribadian\AksesKepribadian;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Url;
use UnitEnum;

/** Laporan Kepribadian (Tahap 12E-3): pembina mengisi catatan, wali kelas menerbitkan. Angka lain dihitung sistem dan dibekukan saat terbit. */
class LaporanKepribadian extends Page
{
    private const LABEL = ['catatan_musyrif' => 'Catatan musyrif', 'catatan_wali_kelas' => 'Catatan wali kelas', 'amanah' => 'Organisasi dan amanah', 'catatan_talenta' => 'Catatan talenta'];

    private const BATAS = ['catatan_musyrif' => 600, 'catatan_wali_kelas' => 600, 'amanah' => 300, 'catatan_talenta' => 400];

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Pembinaan;

    protected static ?string $navigationLabel = 'Laporan Kepribadian';

    protected static ?string $title = 'Laporan Kepribadian';

    protected static ?string $slug = 'pembinaan/laporan-kepribadian';

    protected static ?int $navigationSort = 68;

    protected string $view = 'filament.pages.pembinaan.laporan-kepribadian';

    #[Url(as: 'kelas')]
    public ?int $kelasId = null;

    #[Url]
    public int $semester = 0;

    public static function canAccess(): bool
    {
        return Aksi::bisa('kepribadian.view');
    }

    public function mount(): void
    {
        $kelas = $this->kelas();
        $this->kelasId = $kelas?->id;
        $this->semester = (Semester::tryFrom($this->semester) ?? $kelas?->tahunAjaran->semester_aktif ?? Semester::Ganjil)->value;
    }

    public function isiAction(): Action
    {
        return Action::make('isi')->label('Isi catatan')->link()->icon(Heroicon::OutlinedPencilSquare)->visible(fn (): bool => Aksi::bisa('kepribadian.kelola'))
            ->modalHeading(fn (array $arguments): string => 'Catatan untuk '.($this->santri()->find($arguments['santri'] ?? 0)->nama ?? istilah('santri')))
            ->modalSubmitActionLabel('Simpan')->modalDescription('Catatan dibaca '.mb_strtolower(istilah('wali')).'. Jangan menulis isi konseling atau hal yang dirahasiakan BK.')
            ->fillForm(fn (array $arguments): array => $this->laporan()->where('santri_id', $arguments['santri'] ?? 0)->first()?->only(Laporan::ISIAN) ?? [])
            ->schema(fn (array $arguments): array => array_map(
                fn (string $k): Textarea => Textarea::make($k)->label($k === 'catatan_musyrif' ? 'Catatan '.mb_strtolower(istilah('musyrif')) : self::LABEL[$k])->rows(3)->maxLength(self::BATAS[$k])
                    ->helperText($k === 'amanah' ? 'Mis. Ketua bagian bahasa. Ekstrakurikuler terisi sendiri.' : null),
                array_values(array_intersect(array_keys(self::LABEL), $this->isianUntuk((int) ($arguments['santri'] ?? 0)))),
            ))
            ->action(fn (array $data, array $arguments) => Aksi::modal(app(SimpanLaporanKepribadian::class), [...$this->kunci(), ...$data, 'santri_id' => $arguments['santri']]));
    }

    public function terbitkanAction(): Action
    {
        return Action::make('terbitkan')->label('Terbitkan')->link()->icon(Heroicon::OutlinedCheckBadge)->visible(fn (): bool => $this->bolehTerbit())
            ->requiresConfirmation()->modalDescription('Isi laporan dibekukan dan '.mb_strtolower(istilah('wali')).' dapat mengunduhnya di Portal. Periksa pratinjaunya dulu.')
            ->action(fn (array $arguments) => Aksi::modal(app(TerbitkanLaporanKepribadian::class), [...$this->kunci(), 'santri_id' => $arguments['santri']]));
    }

    public function tarikAction(): Action
    {
        return Action::make('tarik')->label('Tarik')->link()->color('danger')->icon(Heroicon::OutlinedArrowUturnLeft)->visible(fn (): bool => $this->bolehTerbit())
            ->modalDescription('Laporan kembali menjadi draf, hilang dari Portal, dan QR cetakan lama tidak berlaku lagi.')
            ->schema([Textarea::make('alasan')->required()->minLength(5)->maxLength(200)->rows(2)])
            ->action(fn (array $data, array $arguments) => Aksi::modal(app(TarikLaporanKepribadian::class), ['laporan_id' => $arguments['laporan'], ...$data]));
    }

    public function terbitkanKelasAction(): Action
    {
        return Action::make('terbitkanKelas')->label('Terbitkan sekelas')->icon(Heroicon::OutlinedCheckBadge)->visible(fn (): bool => $this->bolehTerbit())
            ->requiresConfirmation()->modalDescription('Semua draf yang catatan wali kelasnya sudah terisi akan terbit. Sisanya dilewati.')
            ->action(fn () => Aksi::modal(app(TerbitkanLaporanKepribadian::class), $this->kunci()));
    }

    public function cetakKelasAction(): Action
    {
        return Action::make('cetakKelas')->label('Cetak sekelas')->color('gray')->icon(Heroicon::OutlinedPrinter)
            ->visible(fn (): bool => Aksi::bisa('kepribadian.cetak') && AksesKepribadian::seluruhKelas(Aksi::actor(), $this->kelas()))
            ->action(fn () => Aksi::modal(app(CetakLaporanKepribadian::class), $this->kunci()));
    }

    private function bolehTerbit(): bool
    {
        return Aksi::bisa('kepribadian.terbit') && AksesKepribadian::seluruhKelas(Aksi::actor(), $this->kelas());
    }

    /** Kelas terpilih bila dalam cakupan pengguna, selain itu kelas pertamanya. */
    private function kelas(): ?Kelas
    {
        $id = $this->kelasId;

        return once(function () use ($id): ?Kelas {
            $q = AksesKepribadian::kelas(Aksi::actor())->with('tahunAjaran');

            return ($id === null ? null : (clone $q)->find($id)) ?? $this->pilihanKelas($q)->first();
        });
    }

    /**
     * Kelas tahun ajaran aktif, ditambah kelas lama yang sudah punya laporan.
     *
     * @param  Builder<Kelas>  $q
     * @return Builder<Kelas>
     */
    private function pilihanKelas(Builder $q): Builder
    {
        return $q->where(fn (Builder $w) => $w->whereHas('tahunAjaran', fn (Builder $t) => $t->withoutGlobalScopes()->where('is_aktif', true))
            ->orWhereIn('kelas.id', Laporan::query()->withoutGlobalScope('unit')->select('kelas_id')))->orderByDesc(TahunAjaran::query()->withoutGlobalScopes()->select('nama')->whereColumn('tahun_ajaran.id', 'kelas.tahun_ajaran_id'))->orderBy('unit_id')->orderBy('tingkat')->orderBy('nama');
    }

    /** @return array{kelas_id: int|null, semester: int} */
    private function kunci(): array
    {
        return ['kelas_id' => $this->kelas()?->id, 'semester' => $this->semester];
    }

    /** @return Builder<Santri> */
    private function santri(): Builder
    {
        return AksesKepribadian::santri(Aksi::actor(), $this->kelas() ?? new Kelas)->orderBy('santri.nama');
    }

    /** @return Builder<Laporan> laporan kelas ini milik santri dalam cakupan pengguna */
    private function laporan(): Builder
    {
        return Laporan::query()->withoutGlobalScope('unit')->where('kelas_id', $this->kelas()?->id)->where('semester', $this->semester)->whereIn('santri_id', $this->santri()->reorder()->select('santri.id'));
    }

    /** @return list<string> */
    private function isianUntuk(int $santriId): array
    {
        $k = $this->kelas();

        return $k === null ? [] : AksesKepribadian::isian(Aksi::actor(), $k, $santriId);
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $kelas = $this->kelas();

        return [
            'kelas' => $kelas,
            'pilihan' => $this->pilihanKelas(AksesKepribadian::kelas(Aksi::actor()))->with(['tahunAjaran', 'unit'])->get()->mapWithKeys(fn (Kelas $k): array => [$k->id => "{$k->nama} · {$k->unit->kode} · {$k->tahunAjaran->nama}"])->all(),
            'daftar' => $kelas === null ? collect() : $this->santri()->get(),
            'laporan' => $this->laporan()->get(['id', 'santri_id', 'status', 'catatan_musyrif', 'catatan_wali_kelas', 'diterbitkan_at'])->keyBy('santri_id'),
            'cetak' => $kelas === null || ! $this->cetakKelasAction()->isVisible() ? null
                : LaporanKepribadianCetak::query()->withoutGlobalScope('unit')->where('kelas_id', $kelas->id)->where('semester', $this->semester)->latest('id')->first(),
        ];
    }
}
