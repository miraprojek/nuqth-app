<?php

namespace App\Filament\Pages\Pembinaan;

use App\Actions\Potensi\Iq\BukaIqEksternal;
use App\Actions\Potensi\Iq\ImporIqEksternal;
use App\Actions\Potensi\Iq\InputIqEksternal;
use App\Actions\Potensi\Iq\VerifikasiIqEksternal;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\Pilihan;
use App\Models\PotensiIqEksternal;
use App\Support\AksesUnit;
use App\Support\Impor\BerkasIq;
use App\Support\Potensi\AksesPotensi;
use App\Support\Potensi\PersetujuanPotensi;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Pages\Page;
use Filament\Schemas\Components\Grid;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;
use Livewire\WithPagination;
use UnitEnum;

/**
 * Hasil IQ dari psikolog (Tahap 12E-2): input, impor, verifikasi BK. Halaman ini tidak pernah memuat angkanya; angka hanya muncul di modal
 * "Lihat hasil" lewat `BukaIqEksternal`, yang mencatat setiap pembukaan (§B8).
 */
class IqEksternal extends Page
{
    use WithPagination;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedLockClosed;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Pembinaan;

    protected static ?string $navigationParentItem = 'Analisis Potensi';

    protected static ?string $navigationLabel = 'IQ Psikolog';

    protected static ?string $title = 'Hasil IQ dari Psikolog';

    protected static ?string $slug = 'pembinaan/potensi-iq';

    protected static ?int $navigationSort = 66;

    protected string $view = 'filament.pages.potensi.iq';

    #[Url]
    public string $cari = '';

    /** @var list<array{baris: int, nis: string, status: string, pesan: string}> */
    public array $laporanImpor = [];

    public static function canAccess(): bool
    {
        return auth()->check() && AksesPotensi::bolehIq(Aksi::actor());
    }

    public function updatedCari(): void
    {
        $this->resetPage();
    }

    protected function getHeaderActions(): array
    {
        $pdf = fn (string $nama): FileUpload => FileUpload::make($nama)->disk('local')->directory(InputIqEksternal::UNGGAHAN)->visibility('private')->acceptedFileTypes(['application/pdf'])->maxSize(5120)->required();

        return [
            Action::make('input')->label('Input hasil')->icon(Heroicon::OutlinedPlus)->visible(fn (): bool => Aksi::bisa('potensi_bk.iq_input'))
                ->modalDescription('Salin apa adanya dari laporan psikolog. Aplikasi tidak menghitung atau menafsirkan ulang angkanya.')
                ->schema([
                    Pilihan::santri()->required(),
                    Grid::make(2)->schema([
                        DatePicker::make('tanggal_tes')->label('Tanggal tes')->required()->maxDate(today()),
                        TextInput::make('alat_tes')->label('Alat tes')->placeholder('mis. CFIT 3A, WISC')->required()->maxLength(120),
                        TextInput::make('skor_iq')->label('Skor IQ')->integer()->minValue(40)->maxValue(160)->required()->autocomplete(false),
                        TextInput::make('klasifikasi_iq')->label('Klasifikasi menurut psikolog')->required()->maxLength(100),
                        TextInput::make('skala_skor')->label('Skala')->placeholder('mis. Wechsler (SD 15)')->maxLength(60),
                        TextInput::make('lembaga')->label('Biro atau lembaga')->maxLength(150),
                        TextInput::make('psikolog_nama')->label('Nama psikolog')->required()->maxLength(150),
                        TextInput::make('psikolog_sipp')->label('Nomor SIPP')->maxLength(60),
                    ]),
                    Repeater::make('aspek_iq')->label('Aspek (opsional)')->defaultItems(0)->maxItems(30)->columns(2)->addActionLabel('Tambah aspek')
                        ->schema([TextInput::make('nama')->label('Aspek')->required()->maxLength(100), TextInput::make('nilai')->label('Hasil')->required()->maxLength(100)]),
                    Textarea::make('rekomendasi_psikolog')->label('Rekomendasi psikolog')->rows(3)->maxLength(3000),
                    $pdf('lampiran_path')->label('PDF laporan asli')->helperText('Disimpan terenkripsi. Hanya BK, psikolog, dan pimpinan yang bisa membukanya.'),
                ])
                ->action(fn (array $data) => Aksi::modal(app(InputIqEksternal::class), Aksi::polos($data))),
            Action::make('impor')->label('Impor dari biro')->icon(Heroicon::OutlinedArrowUpTray)->color('gray')->visible(fn (): bool => Aksi::bisa('potensi_bk.iq_input'))
                ->modalDescription('Judul kolom baris pertama: '.implode(', ', array_keys(BerkasIq::KOLOM)).'. Kolom BERKAS berisi nama PDF laporan, dan PDF-nya diunggah bersamaan.')
                ->schema([
                    Select::make('unit_id')->label('Unit')->options(fn (): array => Pilihan::unit())->required(),
                    FileUpload::make('berkas')->label('Daftar (.xlsx atau .csv)')->disk('local')->directory(InputIqEksternal::UNGGAHAN)->visibility('private')->storeFileNamesIn('nama_asli')->required()->maxSize(5120)
                        ->acceptedFileTypes(['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'text/csv', 'text/plain', 'application/csv']),
                    $pdf('lampiran')->label('PDF laporan asli')->multiple()->maxFiles(ImporIqEksternal::MAKS_BARIS)->storeFileNamesIn('nama_lampiran'),
                    Toggle::make('periksa')->label('Periksa dulu, jangan disimpan'),
                ])
                ->action(fn (array $data) => $this->impor($data)),
        ];
    }

    /** @param  array<string, mixed>  $data */
    private function impor(array $data): void
    {
        $disk = Storage::disk('local');
        $lampiran = array_flip((array) $data['nama_lampiran']);

        try {
            $baris = BerkasIq::baca($disk->path($data['berkas']), (string) $data['nama_asli']);
            $r = Aksi::jalankan(app(ImporIqEksternal::class), ['unit_id' => $data['unit_id'], 'baris_iq' => $baris, 'lampiran' => $lampiran], statePrefix: 'mountedActions.0.data', dryRun: (bool) ($data['periksa'] ?? false));
            $this->laporanImpor = $r->data['laporan'] ?? [];
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(['mountedActions.0.data.berkas' => $e->getMessage()]);
        } finally {
            $disk->delete([$data['berkas'], ...array_values($lampiran)]); // berisi angka IQ dan belum terenkripsi
        }
    }

    public function verifikasiAction(): Action
    {
        return Action::make('verifikasi')->label(fn (array $arguments): string => ($arguments['ulang'] ?? false) ? 'Ubah ringkasan' : 'Verifikasi')
            ->color(fn (array $arguments): string => ($arguments['ulang'] ?? false) ? 'gray' : 'primary')->size('sm')->icon(Heroicon::OutlinedCheckBadge)
            ->visible(fn (): bool => Aksi::bisa('potensi_bk.iq_verifikasi') && AksesPotensi::berperan(Aksi::actor(), 'konselor'))
            ->modalHeading('Verifikasi hasil psikolog')->modalDescription('Cocokkan dulu dengan PDF aslinya. Ringkasan ini dibaca wali kelas, jadi tulis dengan kalimat tanpa angka IQ.')
            ->fillForm(fn (array $arguments): array => ['ringkasan_untuk_wali_kelas' => $this->milik((int) ($arguments['iq'] ?? 0))?->ringkasan_untuk_wali_kelas])
            ->schema([Textarea::make('ringkasan_untuk_wali_kelas')->label('Ringkasan untuk wali kelas')->required()->rows(4)->minLength(10)->maxLength(500)
                ->placeholder('mis. Ananda cepat memahami pola dan lebih nyaman belajar dengan contoh nyata. Beri tantangan bertahap.')])
            ->action(fn (array $data, array $arguments) => Aksi::modal(app(VerifikasiIqEksternal::class), ['iq_id' => (int) ($arguments['iq'] ?? 0), ...$data]));
    }

    public function lihatAction(): Action
    {
        return Action::make('lihat')->label('Lihat hasil')->size('sm')->color('gray')->icon(Heroicon::OutlinedEye)
            ->modalHeading('Hasil psikolog (rahasia)')->modalDescription('Pembukaan ini tercatat di audit.')->modalSubmitAction(false)->modalCancelActionLabel('Tutup')
            // Isinya dirender sekali di modal dan tidak pernah disimpan sebagai properti Livewire.
            ->modalContent(fn (array $arguments): View => view('filament.pages.potensi.iq-hasil', ['d' => Aksi::modal(app(BukaIqEksternal::class), ['iq_id' => (int) ($arguments['iq'] ?? 0), 'keperluan' => 'lihat di panel'], 'Pembukaan tercatat di audit')->data]));
    }

    private function milik(int $id): ?PotensiIqEksternal
    {
        return $this->daftar()->find($id);
    }

    /** @return Builder<PotensiIqEksternal> tanpa kolom rahasia, supaya angkanya tidak pernah ikut ke tampilan daftar */
    private function daftar(): Builder
    {
        $unit = AksesUnit::ids(Aksi::actor());

        return PersetujuanPotensi::saring(PotensiIqEksternal::query()->withoutGlobalScope('unit'), 'IQ')
            ->select(['id', 'unit_id', 'santri_id', 'tanggal_tes', 'alat_tes', 'psikolog_nama', 'lembaga', 'ringkasan_untuk_wali_kelas', 'diverifikasi_at'])
            ->when($unit !== null, fn (Builder $q) => $q->whereIn('unit_id', (array) $unit));
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        return ['daftar' => $this->daftar()->with('santri.kelas')
            ->when(trim($this->cari) !== '', fn (Builder $q) => $q->whereHas('santri', fn (Builder $s) => $s->where(fn (Builder $w) => $w->where('nama', 'like', '%'.trim($this->cari).'%')->orWhere('nis', 'like', trim($this->cari).'%'))))
            ->orderByRaw('diverifikasi_at is not null')->orderByDesc('tanggal_tes')->orderByDesc('id')->paginate(25)];
    }
}
