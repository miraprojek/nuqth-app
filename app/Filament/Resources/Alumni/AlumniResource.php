<?php

namespace App\Filament\Resources\Alumni;

use App\Actions\Alumni\AktifkanAkunAlumni;
use App\Actions\Alumni\ArsipkanBerkasAlumni;
use App\Actions\Alumni\EksporAlumni;
use App\Actions\Alumni\SimpanBerkasAlumni;
use App\Actions\Alumni\SimpanRiwayatTracer;
use App\Actions\Komunikasi\Alumni\KirimTautanTracer;
use App\Actions\Komunikasi\Alumni\SimpanAlumni;
use App\Enums\JenisBerkasAlumni;
use App\Enums\JenisKelamin;
use App\Enums\KegiatanAlumni;
use App\Filament\Resources\Alumni\Pages\ManageAlumni;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\Pilihan;
use App\Models\Alumni;
use App\Models\TracerRespon;
use App\Queries\Alumni\RingkasanAlumni;
use App\Support\Dokumen\BerkasPrivat;
use App\Support\FeatureFlags;
use App\Support\Masker;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use UnitEnum;

/**
 * Direktori alumni (SPEC §6.12): tampil di direktori hanya jika alumni setuju (opt-in), tracer study bertoken
 * (/tracer/{token}, D-102). Pengguna tanpa izin kelola hanya melihat alumni yang opt-in, tanpa kontak.
 */
class AlumniResource extends Resource
{
    protected static ?string $model = Alumni::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedAcademicCap;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Sdm;

    protected static ?string $navigationLabel = 'Alumni';

    protected static ?string $modelLabel = 'alumni';

    protected static ?string $pluralModelLabel = 'Alumni';

    protected static ?string $slug = 'layanan/alumni';

    protected static ?int $navigationSort = 88;

    public static function canAccess(): bool
    {
        return app(FeatureFlags::class)->enabled('alumni') && parent::canAccess();
    }

    /** @return array<int, Component> */
    private static function isian(): array
    {
        return [Grid::make(2)->schema([
            TextInput::make('nama')->label('Nama')->required()->maxLength(150),
            TextInput::make('angkatan')->label('Tahun lulus')->numeric()->required()->minValue(1950)->maxValue((int) date('Y') + 1),
            TextInput::make('angkatan_ke')->label('Angkatan ke-')->numeric()->minValue(1)->maxValue(200),
            TextInput::make('nama_angkatan')->label('Nama angkatan')->maxLength(100),
            TextInput::make('no_induk')->label('NIS lama')->maxLength(30),
            Select::make('jenis_kelamin')->label('Jenis kelamin')->options(JenisKelamin::class),
            TextInput::make('tahun_masuk')->label('Tahun masuk')->numeric()->minValue(1950)->maxValue((int) date('Y')),
            Pilihan::santri('santri_id', label: 'Data '.istilah('santri').' (kosongkan untuk alumni lama)'),
            Select::make('unit_id')->label('Unit')->options(fn (): array => Pilihan::unit()),
            TextInput::make('phone')->label('No. WhatsApp')->tel()->placeholder('62812…'),
            TextInput::make('email')->label('Email')->email()->maxLength(191),
            TextInput::make('kota')->label('Kota domisili')->maxLength(100),
            TextInput::make('alamat')->label('Alamat domisili')->maxLength(255),
            Select::make('kegiatan')->label('Kegiatan sekarang')->options(KegiatanAlumni::class),
            TextInput::make('instansi')->label('Instansi/kampus/usaha')->maxLength(191),
            Toggle::make('tampil_direktori')->label('Setuju tampil di direktori')->inline(false),
        ])];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function input(array $data): array
    {
        return [...Aksi::polos($data), 'angkatan' => (int) $data['angkatan'], 'tampil_direktori' => (bool) ($data['tampil_direktori'] ?? false)];
    }

    public static function table(Table $table): Table
    {
        $kelola = fn (): bool => Aksi::bisa('alumni.kelola');

        return $table
            ->defaultSort('angkatan', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['unit', 'user'])->withCount('respon')
                ->when(! Aksi::bisa('alumni.kelola'), fn (Builder $w) => $w->where('tampil_direktori', true)))
            ->emptyStateIcon(Heroicon::OutlinedAcademicCap)
            ->emptyStateHeading('Belum ada data alumni')
            ->columns([
                TextColumn::make('nama')->label('Nama')->searchable()->description(fn (Alumni $r): ?string => $r->instansi),
                TextColumn::make('angkatan_ke')->label('Angkatan')->sortable()->placeholder('—')->formatStateUsing(fn (int $state): string => "Ke-{$state}")->description(fn (Alumni $r): ?string => $r->nama_angkatan),
                TextColumn::make('angkatan')->label('Lulus')->sortable()->extraAttributes(['class' => 'nq-angka']),
                TextColumn::make('unit.kode')->label('Unit')->placeholder('—')->toggleable(),
                TextColumn::make('akun')->label('Akun')->badge()->visible($kelola)
                    ->state(fn (Alumni $r): string => $r->user === null ? 'Belum ada' : ($r->user->isActive() ? 'Aktif' : 'Nonaktif'))
                    ->color(fn (string $state): string => $state === 'Aktif' ? 'success' : 'gray'),
                TextColumn::make('kegiatan')->label('Kegiatan')->badge()->placeholder('—'),
                TextColumn::make('kota')->label('Kota')->placeholder('—')->searchable(),
                TextColumn::make('phone')->label('HP')->fontFamily('mono')->visible($kelola)
                    ->formatStateUsing(fn (?string $state): string => $state ? (string) Masker::phone($state) : '—'),
                IconColumn::make('tampil_direktori')->label('Direktori')->boolean()->visible($kelola),
                TextColumn::make('tracer')->label('Tracer')->visible($kelola)
                    ->state(fn (Alumni $r): string => $r->getAttribute('respon_count') > 0 ? '✓ Mengisi' : ($r->tracer_dikirim_pada ? 'Terkirim '.$r->tracer_dikirim_pada->format('d/m') : '—')),
            ])
            ->filters([
                SelectFilter::make('angkatan_ke')->label('Angkatan ke-')
                    ->options(fn (): array => Alumni::query()->whereNotNull('angkatan_ke')->distinct()->orderBy('angkatan_ke')->pluck('angkatan_ke', 'angkatan_ke')->all()),
                SelectFilter::make('unit_id')->label('Unit')->options(fn (): array => Pilihan::unit()),
                SelectFilter::make('jalur')->label('Jalur')->options(['pondok_tmi' => 'Pondok', 'formal' => 'Formal'])
                    ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null, fn (Builder $q, string $v) => $q->whereJsonContains('jalur', [['jalur' => $v]]))),
                SelectFilter::make('angkatan')->label('Tahun lulus')
                    ->options(fn (): array => Alumni::query()->distinct()->orderByDesc('angkatan')->pluck('angkatan', 'angkatan')->all()),
                SelectFilter::make('kegiatan')->label('Kegiatan')->options(KegiatanAlumni::class),
                TernaryFilter::make('tracer_terisi')->label('Tracer terisi')->queries(
                    true: fn (Builder $q) => $q->has('respon'), false: fn (Builder $q) => $q->doesntHave('respon')),
            ])
            ->headerActions([
                Action::make('rekap')->label('Rekap tracer')->icon(Heroicon::OutlinedChartBar)->color('gray')->visible(fn (): bool => Aksi::bisa('alumni.tracer'))
                    ->modalContent(fn () => view('filament.layanan.tracer-rekap', ['respon' => TracerRespon::query()->get()]))
                    ->modalSubmitAction(false)->modalCancelActionLabel('Tutup')->modalWidth('2xl'),
                Action::make('tracerAngkatan')->label('Kirim tracer per angkatan')->icon(Heroicon::OutlinedPaperAirplane)->color('gray')
                    ->visible(fn (): bool => Aksi::bisa('alumni.tracer'))
                    ->modalDescription('Tautan bertoken dikirim lewat WhatsApp/email. Mengirim ulang mematikan tautan lama.')
                    ->schema([TextInput::make('angkatan')->label('Tahun lulus')->numeric()->required()])
                    ->action(fn (array $data) => Aksi::modal(app(KirimTautanTracer::class), ['angkatan' => (int) $data['angkatan']])),
                Action::make('ekspor')->label('Ekspor Excel')->icon(Heroicon::OutlinedArrowDownTray)->color('gray')->visible(fn (): bool => Aksi::bisa('alumni.ekspor'))
                    ->action(function (HasTable $livewire): BinaryFileResponse {
                        /** @var Builder<Alumni> $q */
                        $q = $livewire->getFilteredTableQuery();
                        Aksi::modal(app(EksporAlumni::class), ['jumlah' => (clone $q)->count(), 'saringan' => (array) ($livewire->tableFilters ?? [])]);
                        $path = (string) tempnam(sys_get_temp_dir(), 'alumni');
                        app(RingkasanAlumni::class)->tulisExcel($q, $path);

                        return response()->download($path, 'alumni-'.now()->format('Ymd-His').'.xlsx', ['Cache-Control' => 'private, no-store'])->deleteFileAfterSend();
                    }),
                Action::make('tambah')->label('Tambah alumni')->icon(Heroicon::OutlinedPlus)->visible($kelola)
                    ->schema(self::isian())->modalWidth('3xl')
                    ->action(fn (array $data) => Aksi::modal(app(SimpanAlumni::class), self::input($data))),
            ])
            ->recordActions([
                Action::make('ubah')->label('Ubah')->icon(Heroicon::OutlinedPencilSquare)->visible($kelola)
                    ->fillForm(fn (Alumni $r): array => $r->only(['nama', 'angkatan', 'santri_id', 'unit_id', 'phone', 'email', 'kota', 'kegiatan', 'instansi', 'tampil_direktori', 'no_induk', 'jenis_kelamin', 'angkatan_ke', 'nama_angkatan', 'tahun_masuk', 'alamat']))
                    ->schema(self::isian())->modalWidth('3xl')
                    ->action(fn (array $data, Alumni $r) => Aksi::modal(app(SimpanAlumni::class), [...self::input($data), 'alumni_id' => $r->id])),
                ActionGroup::make([
                    Action::make('rincian')->label('Berkas & riwayat')->icon(Heroicon::OutlinedFolderOpen)->visible(fn (): bool => Aksi::bisa('alumni.berkas') || Aksi::bisa('alumni.kelola'))
                        ->modalContent(fn (Alumni $r) => view('filament.pages.alumni.rincian', ['berkas' => $r->berkas()->latest('id')->get(), 'riwayat' => $r->riwayat()->get()]))
                        ->modalSubmitAction(false)->modalCancelActionLabel('Tutup'),
                    Action::make('unggahBerkas')->label('Unggah berkas')->icon(Heroicon::OutlinedArrowUpTray)->visible(fn (): bool => Aksi::bisa('alumni.berkas'))
                        ->modalDescription('Scan ijazah, transkrip, atau SKL lama. Tersimpan privat dan tampil di Portal pemiliknya.')
                        ->schema([
                            Select::make('jenis')->label('Jenis')->options(JenisBerkasAlumni::class)->required(),
                            TextInput::make('judul')->label('Judul')->required()->maxLength(150)->placeholder('Ijazah TMI 1998'),
                            FileUpload::make('berkas_path')->label('Berkas (PDF/JPG/PNG, maks. 8 MB)')->required()->disk('local')->directory(BerkasPrivat::FOLDER)->visibility('private')
                                ->storeFileNamesIn('nama_asli')->acceptedFileTypes(BerkasPrivat::MIME)->maxSize(BerkasPrivat::MAKS_KB),
                        ])
                        ->action(fn (array $data, Alumni $r) => Aksi::modal(app(SimpanBerkasAlumni::class), [...Aksi::polos($data), 'alumni_id' => $r->id])),
                    Action::make('arsipkanBerkas')->label('Arsipkan berkas')->icon(Heroicon::OutlinedArchiveBox)->visible(fn (Alumni $r): bool => Aksi::bisa('alumni.berkas') && $r->berkas()->exists())
                        ->schema(fn (Alumni $r): array => [Select::make('berkas_id')->label('Berkas')->options($r->berkas()->pluck('judul', 'id')->all())->required()])
                        ->action(fn (array $data) => Aksi::modal(app(ArsipkanBerkasAlumni::class), ['berkas_id' => (int) $data['berkas_id']])),
                    Action::make('riwayat')->label('Tambah riwayat')->icon(Heroicon::OutlinedBriefcase)->visible($kelola)
                        ->schema([Grid::make(2)->schema([
                            Select::make('kegiatan')->label('Kegiatan')->options(KegiatanAlumni::class)->required(),
                            TextInput::make('instansi')->label('Kampus/instansi/usaha')->required()->maxLength(191),
                            TextInput::make('bidang')->label('Jurusan/jabatan')->maxLength(150),
                            TextInput::make('kota')->label('Kota')->maxLength(100),
                            DatePicker::make('mulai')->label('Mulai')->required()->maxDate(now()),
                            DatePicker::make('selesai')->label('Selesai (kosong = masih berjalan)')->afterOrEqual('mulai'),
                        ])])
                        ->action(fn (array $data, Alumni $r) => Aksi::modal(app(SimpanRiwayatTracer::class), [...Aksi::polos($data), 'alumni_id' => $r->id])),
                    Action::make('akun')->label('Aktifkan akun')->icon(Heroicon::OutlinedKey)->visible(fn (Alumni $r): bool => $r->user_id === null && Aksi::bisa('alumni.akun'))
                        ->requiresConfirmation()->modalDescription('Alumni menerima email berisi tautan untuk menyetel sandinya sendiri.')
                        ->action(fn (Alumni $r) => Aksi::modal(app(AktifkanAkunAlumni::class), ['alumni_ids' => [$r->id]])),
                ]),
            ])
            ->toolbarActions([
                BulkAction::make('akunMassal')->label('Aktifkan akun')->icon(Heroicon::OutlinedKey)->visible(fn (): bool => Aksi::bisa('alumni.akun'))
                    ->requiresConfirmation()->modalDescription('Tautan setel sandi dikirim ke email masing-masing. Alumni tanpa email atau dengan kontak yang bentrok dilaporkan.')
                    ->action(fn (Collection $records) => Aksi::modal(app(AktifkanAkunAlumni::class), ['alumni_ids' => $records->modelKeys()]))
                    ->deselectRecordsAfterCompletion(),
                BulkAction::make('tracer')->label('Kirim tautan tracer')->icon(Heroicon::OutlinedPaperAirplane)->visible(fn (): bool => Aksi::bisa('alumni.tracer'))
                    ->requiresConfirmation()
                    ->action(fn (Collection $records) => Aksi::modal(app(KirimTautanTracer::class), ['alumni_ids' => $records->modelKeys()]))
                    ->deselectRecordsAfterCompletion(),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageAlumni::route('/')];
    }
}
