<?php

namespace App\Filament\Pages;

use App\Actions\Impor\ImporAlumni;
use App\Actions\Impor\ImporPegawai;
use App\Actions\Impor\ImporSantri;
use App\Actions\Impor\ImporWali;
use App\Enums\JenisImpor;
use App\Filament\Concerns\RunsActions;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\Pilihan;
use App\Models\ImporBatch;
use App\Support\Impor\BerkasImpor;
use App\Support\Impor\TemplateImpor;
use BackedEnum;
use Filament\Actions\Action as FilamentAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use UnitEnum;

/**
 * Pusat Impor Data (SPEC §6.1): unduh template → unggah → "Periksa dulu" (dry-run) → Simpan.
 * Maks. 500 baris per berkas; semua penulisan lewat Action Impor*.
 *
 * @property-read Schema $form
 */
class PusatImpor extends Page
{
    use RunsActions;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowUpTray;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Akademik;

    protected static ?string $navigationLabel = 'Pusat Impor Data';

    protected static ?string $title = 'Pusat Impor Data';

    protected static ?string $slug = 'pusat-impor';

    protected static ?int $navigationSort = 50;

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    /**
     * Laporan "Periksa dulu"/simpan terakhir.
     *
     * @var array<string, mixed>|null
     */
    public ?array $laporan = null;

    public bool $sudahDiperiksa = false;

    public static function canAccess(): bool
    {
        return auth()->user()?->can('impor.view') ?? false;
    }

    public static function bolehJalankan(): bool
    {
        return auth()->user()?->can('impor.run') ?? false;
    }

    public function mount(): void
    {
        $this->form->fill([
            'jenis' => JenisImpor::Santri->value,
            'unit_id' => array_key_first(Pilihan::unit()),
            'simpan_sebagian' => false,
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Section::make('Berkas impor')
                    ->description('Maksimal '.TemplateImpor::MAKS_BARIS.' baris per berkas. Gunakan template agar judul kolom sesuai; lembar "Petunjuk" menjelaskan setiap kolom.')
                    ->columns(2)
                    ->schema([
                        Select::make('jenis')
                            ->label('Jenis data')
                            ->options(JenisImpor::class)
                            ->required()
                            ->live()
                            ->afterStateUpdated(fn () => $this->aturUlangLaporan()),
                        Select::make('unit_id')
                            ->label('Unit')
                            ->options(fn (): array => Pilihan::unit())
                            ->required()
                            ->live()
                            ->afterStateUpdated(fn () => $this->aturUlangLaporan()),
                        FileUpload::make('berkas')
                            ->label('Berkas (.xlsx / .csv)')
                            ->disk('local')
                            ->directory('impor')
                            ->visibility('private')
                            ->storeFileNamesIn('nama_berkas')
                            ->acceptedFileTypes([
                                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                                'text/csv',
                                'text/plain',
                                'application/vnd.ms-excel',
                            ])
                            ->maxSize(5120)
                            ->required()
                            ->live()
                            ->afterStateUpdated(fn () => $this->aturUlangLaporan())
                            ->columnSpanFull(),
                        Toggle::make('simpan_sebagian')
                            ->label('Simpan baris yang valid saja bila ada baris galat')
                            ->columnSpanFull(),
                    ]),
            ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('periksa')
                ->footer([
                    Actions::make([
                        FilamentAction::make('template')
                            ->label('Unduh template')
                            ->icon(Heroicon::OutlinedArrowDownTray)
                            ->color('gray')
                            ->action('unduhTemplate'),
                        FilamentAction::make('periksa')
                            ->label('Periksa dulu')
                            ->icon(Heroicon::OutlinedMagnifyingGlass)
                            ->visible(self::bolehJalankan())
                            ->submit('periksa'),
                        FilamentAction::make('simpan')
                            ->label('Simpan')
                            ->icon(Heroicon::OutlinedCheck)
                            ->color('success')
                            ->visible(fn (): bool => self::bolehJalankan() && $this->sudahDiperiksa)
                            ->requiresConfirmation()
                            ->modalDescription('Data yang valid akan disimpan. Lanjutkan?')
                            ->action('simpan'),
                    ]),
                ]),
            View::make('filament.pages.pusat-impor-laporan')
                ->viewData(fn (): array => [
                    'laporan' => $this->laporan,
                    'riwayat' => ImporBatch::query()->with(['pembuat', 'unit'])->latest()->limit(10)->get(),
                ]),
        ]);
    }

    public function unduhTemplate(): BinaryFileResponse
    {
        $jenis = self::jenis($this->data['jenis'] ?? null);
        $path = storage_path('app/private/template-'.$jenis->value.'-'.uniqid().'.xlsx');
        BerkasImpor::tulisTemplate($jenis, $path);

        return response()->download($path, TemplateImpor::namaBerkas($jenis))->deleteFileAfterSend();
    }

    public function periksa(): void
    {
        $this->jalankan(dryRun: true);
    }

    public function simpan(): void
    {
        $this->jalankan(dryRun: false);
    }

    private function jalankan(bool $dryRun): void
    {
        abort_unless(self::bolehJalankan(), 403);

        $state = $this->form->getState();
        $jenis = self::jenis($state['jenis']);
        $path = (string) $state['berkas'];
        $namaAsli = (string) ($state['nama_berkas'] ?? basename($path));

        $baris = BerkasImpor::baca($jenis, Storage::disk('local')->path($path), $namaAsli);

        $action = match ($jenis) {
            JenisImpor::Santri => app(ImporSantri::class),
            JenisImpor::Wali => app(ImporWali::class),
            JenisImpor::Pegawai => app(ImporPegawai::class),
            JenisImpor::Alumni => app(ImporAlumni::class),
        };

        $hasil = $this->runAction($action, [
            'unit_id' => $state['unit_id'],
            'nama_berkas' => $namaAsli,
            'baris' => $baris,
            'simpan_sebagian' => (bool) ($state['simpan_sebagian'] ?? false),
        ], dryRun: $dryRun);

        if (! $hasil->isOk()) {
            return;
        }

        /** @var array<string, mixed> $data */
        $data = $hasil->data;
        $this->laporan = [...$data, 'dry_run' => $dryRun, 'pesan' => $hasil->message, 'peringatan' => $hasil->warnings];

        if ($dryRun) {
            $this->sudahDiperiksa = true;
            Notification::make()->title('Pemeriksaan selesai — belum ada yang disimpan.')->info()->send();

            return;
        }

        if (($data['disimpan'] ?? 0) > 0) {
            Storage::disk('local')->delete($path);
            $this->form->fill([...$this->data ?? [], 'berkas' => null, 'nama_berkas' => null]);
            $this->sudahDiperiksa = false;
        }

        Notification::make()
            ->title($hasil->warnings !== [] ? $hasil->warnings[0] : (string) $hasil->message)
            ->{($data['disimpan'] ?? 0) > 0 ? 'success' : 'warning'}()
            ->send();
    }

    private static function jenis(mixed $nilai): JenisImpor
    {
        return $nilai instanceof JenisImpor ? $nilai : (JenisImpor::tryFrom(is_string($nilai) ? $nilai : '') ?? JenisImpor::Santri);
    }

    private function aturUlangLaporan(): void
    {
        $this->laporan = null;
        $this->sudahDiperiksa = false;
    }
}
