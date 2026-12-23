<?php

namespace App\Filament\Pages\Pembinaan;

use App\Actions\Potensi\Data\HapusDataPotensiSantri;
use App\Actions\Potensi\Persetujuan\CabutPersetujuanPotensi;
use App\Actions\Potensi\Persetujuan\SimpanPersetujuanPotensi;
use App\Enums\CaraPersetujuanPotensi;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\Pilihan;
use App\Models\Santri;
use App\Support\Akademik\AnggotaRombel;
use App\Support\Potensi\PersetujuanPotensi as Gerbang;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Url;
use Livewire\WithPagination;
use UnitEnum;

/** Persetujuan wali untuk EQ, SQ, IQ, dan penalaran: formulir kertas, pencabutan, serta ekspor dan hapus data per santri (Tahap 12E-2). */
class PersetujuanPotensi extends Page
{
    use WithPagination;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldCheck;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Pembinaan;

    protected static ?string $navigationParentItem = 'Analisis Potensi';

    protected static ?string $navigationLabel = 'Persetujuan Wali';

    protected static ?string $title = 'Persetujuan Wali';

    protected static ?string $slug = 'pembinaan/potensi-persetujuan';

    protected static ?int $navigationSort = 65;

    protected string $view = 'filament.pages.potensi.persetujuan';

    #[Url]
    public string $cari = '';

    #[Url]
    public string $kelas = '';

    #[Url]
    public string $saring = '';

    public static function canAccess(): bool
    {
        return Aksi::bisa('potensi.persetujuan');
    }

    public function updated(): void
    {
        $this->resetPage();
    }

    public function catatAction(): Action
    {
        return Action::make('catat')->label('Catat formulir')->size('sm')->icon(Heroicon::OutlinedDocumentCheck)
            ->modalHeading('Catat persetujuan dari formulir kertas')
            ->modalDescription(fn (array $arguments): string => (Santri::query()->find($arguments['santri'] ?? 0)->nama ?? '').'. Unggah scan formulir yang sudah ditandatangani '.mb_strtolower(istilah('wali')).'.')
            ->schema([
                CheckboxList::make('cakupan')->label('Yang disetujui')->options(Gerbang::CAKUPAN)->required(),
                DatePicker::make('tanggal')->label('Tanggal tanda tangan')->maxDate(today()),
                FileUpload::make('bukti_path')->label('Scan formulir (PDF atau foto)')->disk('local')->directory(SimpanPersetujuanPotensi::FOLDER)->visibility('private')->required()->maxSize(5120)
                    ->acceptedFileTypes(['application/pdf', 'image/jpeg', 'image/png', 'image/webp']),
            ])
            ->action(fn (array $data, array $arguments) => Aksi::modal(app(SimpanPersetujuanPotensi::class), ['santri_id' => (int) ($arguments['santri'] ?? 0), 'cara' => CaraPersetujuanPotensi::FormulirKertas->value, ...$data]));
    }

    public function cabutAction(): Action
    {
        return Action::make('cabut')->label('Cabut')->size('sm')->color('danger')->link()
            ->modalHeading('Cabut persetujuan')->modalDescription('Hasil terkait disembunyikan (tidak dihapus), QR laporannya tidak berlaku, dan profil yang memuatnya kembali menjadi draf.')
            ->schema([
                CheckboxList::make('cakupan')->label('Yang dicabut')->required()->options(fn (array $arguments): array => array_intersect_key(Gerbang::CAKUPAN, array_flip(Gerbang::berlaku((int) ($arguments['santri'] ?? 0))->cakupan ?? []))),
                Textarea::make('alasan')->label('Alasan')->required()->minLength(5)->maxLength(200)->rows(2),
            ])
            ->action(fn (array $data, array $arguments) => Aksi::modal(app(CabutPersetujuanPotensi::class), ['santri_id' => (int) ($arguments['santri'] ?? 0), ...$data]));
    }

    public function hapusAction(): Action
    {
        return Action::make('hapus')->label('Hapus data')->size('sm')->color('danger')->link()->visible(fn (): bool => Aksi::bisa('potensi_bk.data_hapus'))
            ->modalHeading('Hapus seluruh data potensi')->modalSubmitActionLabel('Hapus data potensi')
            ->modalDescription('Semua angket, hasil, profil, dan hasil psikolog '.mb_strtolower(istilah('santri')).' ini hilang dari aplikasi, dan QR-nya dicabut. Tidak ada tombol untuk mengembalikannya. Isinya masih tersimpan di basis data dan bisa dipulihkan pengelola server, jadi data belum benar-benar musnah.')
            ->schema([Textarea::make('alasan')->label('Alasan')->required()->minLength(10)->maxLength(200)->rows(2)])
            ->action(fn (array $data, array $arguments) => Aksi::modal(app(HapusDataPotensiSantri::class), ['santri_id' => (int) ($arguments['santri'] ?? 0), 'alasan' => $data['alasan']]));
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $berlaku = fn ($q) => $q->selectRaw('1')->from('potensi_persetujuan as pp')->whereColumn('pp.santri_id', 'santri.id')->where('pp.disetujui', true)->whereNull('pp.dicabut_at')->whereNull('pp.deleted_at');
        $santri = Santri::query()->with('kelas')->where('status', 'aktif')
            ->when(isset(Pilihan::kelas()[(int) $this->kelas]), fn (Builder $q) => $q->whereIn('santri.id', AnggotaRombel::saring(DB::table('santri'), [(int) $this->kelas])->select('santri.id')))
            ->when(trim($this->cari) !== '', fn (Builder $q) => $q->where(fn (Builder $w) => $w->where('nama', 'like', '%'.trim($this->cari).'%')->orWhere('nis', 'like', trim($this->cari).'%')))
            ->when($this->saring === 'sudah', fn (Builder $q) => $q->whereExists($berlaku))->when($this->saring === 'belum', fn (Builder $q) => $q->whereNotExists($berlaku))
            ->orderBy('nama')->paginate(25);

        return ['santri' => $santri, 'izin' => $santri->getCollection()->mapWithKeys(fn (Santri $s): array => [$s->id => Gerbang::berlaku($s->id)])->all(), 'pilihanKelas' => Pilihan::kelas()];
    }
}
