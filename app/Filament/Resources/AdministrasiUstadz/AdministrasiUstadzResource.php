<?php

namespace App\Filament\Resources\AdministrasiUstadz;

use App\Actions\Kinerja\IsiAdministrasiUstadz;
use App\Actions\Kinerja\VerifikasiAdministrasiUstadz;
use App\Enums\StatusAdministrasi;
use App\Filament\Resources\AdministrasiUstadz\Pages\ManageAdministrasiUstadz;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Kinerja\ButirAdministrasi;
use App\Kinerja\PegawaiAktor;
use App\Models\AdministrasiUstadz;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Checklist administrasi ustadz per semester (perangkat ajar): ustadz mengunggah tautan/berkas, verifikator
 * memeriksa (SPEC §6.8). Ustadz hanya melihat miliknya sendiri.
 */
class AdministrasiUstadzResource extends Resource
{
    protected static ?string $model = AdministrasiUstadz::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentCheck;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Sdm;

    protected static ?string $navigationLabel = 'Checklist Administrasi';

    protected static ?string $modelLabel = 'checklist administrasi';

    protected static ?string $pluralModelLabel = 'Checklist Administrasi';

    protected static ?string $slug = 'kinerja/administrasi';

    protected static ?int $navigationSort = 43;

    private static function semuaPegawai(): bool
    {
        return Aksi::bisa('kinerja.verifikasi') || Aksi::bisa('kinerja.view');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('updated_at', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['pegawai.user', 'tahunAjaran', 'verifikator'])
                ->when(! self::semuaPegawai(), fn (Builder $q) => $q->where('pegawai_id', PegawaiAktor::id(Aksi::actor()) ?? 0)))
            ->emptyStateIcon(Heroicon::OutlinedClipboardDocumentCheck)
            ->emptyStateHeading('Checklist masih kosong')
            ->emptyStateDescription('Unggah perangkat ajar semester ini lewat tombol "Isi checklist".')
            ->columns([
                TextColumn::make('pegawai.user.name')->label(istilah('ustadz'))->searchable()->visible(fn (): bool => self::semuaPegawai()),
                TextColumn::make('butir')->label('Perangkat')->formatStateUsing(fn (string $state): string => ButirAdministrasi::DAFTAR[$state] ?? $state),
                TextColumn::make('tahunAjaran.nama')->label('Tahun ajaran')->description(fn (AdministrasiUstadz $record): string => 'Semester '.$record->semester),
                TextColumn::make('status')->label('Status')->badge(),
                TextColumn::make('tautan')->label('Tautan')->url(fn (AdministrasiUstadz $record): ?string => $record->tautan, true)->limit(30)->placeholder('—'),
                TextColumn::make('catatan')->label('Catatan')->limit(40)->placeholder('—')->toggleable(),
                TextColumn::make('verifikator.name')->label('Diverifikasi oleh')->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')->label('Status')->options(StatusAdministrasi::class),
                SelectFilter::make('butir')->label('Perangkat')->options(ButirAdministrasi::DAFTAR),
            ])
            ->headerActions([
                Action::make('isi')->label('Isi checklist')->icon(Heroicon::OutlinedArrowUpTray)
                    ->visible(fn (): bool => Aksi::bisa('kinerja.mandiri') && PegawaiAktor::id(Aksi::actor()) !== null)
                    ->modalDescription('Kirim tautan dokumen (Drive, dsb.) atau unggah berkasnya. Mengirim ulang butir yang sama menggantikan kiriman lama.')
                    ->schema([
                        Select::make('butir')->label('Perangkat')->options(ButirAdministrasi::DAFTAR)->required(),
                        TextInput::make('tautan')->label('Tautan dokumen')->url()->maxLength(255),
                        FileUpload::make('berkas')->label('atau Berkas (PDF/DOCX, maks. 10 MB)')->disk('local')->directory('kinerja/administrasi')->visibility('private')
                            ->acceptedFileTypes(['application/pdf', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'])->maxSize(10240),
                        TextInput::make('catatan')->label('Catatan')->maxLength(255),
                    ])
                    ->action(fn (array $data) => Aksi::modal(app(IsiAdministrasiUstadz::class), Aksi::polos($data))),
            ])
            ->recordActions([
                Action::make('verifikasi')->label('Verifikasi')->icon(Heroicon::OutlinedCheckBadge)->color('success')
                    ->visible(fn (AdministrasiUstadz $record): bool => $record->status === StatusAdministrasi::Diunggah && Aksi::bisa('kinerja.verifikasi'))
                    ->requiresConfirmation()
                    ->action(fn (AdministrasiUstadz $record) => Aksi::jalankanAtauBeritahu(app(VerifikasiAdministrasiUstadz::class), ['administrasi_ustadz_id' => $record->id, 'keputusan' => 'diverifikasi'])),
                Action::make('tolak')->label('Tolak')->icon(Heroicon::OutlinedXCircle)->color('danger')
                    ->visible(fn (AdministrasiUstadz $record): bool => $record->status === StatusAdministrasi::Diunggah && Aksi::bisa('kinerja.verifikasi'))
                    ->schema([TextInput::make('catatan')->label('Alasan / yang perlu diperbaiki')->required()->maxLength(255)])
                    ->action(fn (array $data, AdministrasiUstadz $record) => Aksi::modal(app(VerifikasiAdministrasiUstadz::class), ['administrasi_ustadz_id' => $record->id, 'keputusan' => 'ditolak', 'catatan' => $data['catatan']])),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageAdministrasiUstadz::route('/')];
    }
}
