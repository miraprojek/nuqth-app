<?php

namespace App\Filament\Resources\Pegawai;

use App\Actions\Kepegawaian\UbahStatusPegawai;
use App\Enums\JenisKelamin;
use App\Enums\JenisPegawai;
use App\Enums\StatusKepegawaian;
use App\Filament\Pages\DaftarWajah;
use App\Filament\Pages\PusatImpor;
use App\Filament\Resources\Pegawai\Pages\CreatePegawai;
use App\Filament\Resources\Pegawai\Pages\EditPegawai;
use App\Filament\Resources\Pegawai\Pages\ListPegawai;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\Pilihan;
use App\Models\Pegawai;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Ustadz & tendik (SPEC §6.1). Membuat pegawai sekaligus membuat akun (peran ustadz/tendik).
 * NIK & rekening hanya untuk pemegang `pegawai.lihat_rekening`.
 */
class PegawaiResource extends Resource
{
    protected static ?string $model = Pegawai::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBriefcase;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Sdm;

    protected static ?string $slug = 'pegawai';

    protected static ?int $navigationSort = 10;

    public static function getNavigationLabel(): string
    {
        return istilah('ustadz').' & Tendik';
    }

    public static function getModelLabel(): string
    {
        return 'pegawai';
    }

    public static function getPluralModelLabel(): string
    {
        return istilah('ustadz').' & Tendik';
    }

    public static function bolehRahasia(): bool
    {
        return auth()->user()?->can('pegawai.lihat_rekening') ?? false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Akun')
                ->description('Akun masuk dibuat otomatis dan wajib mengganti sandi saat pertama masuk.')
                ->columns(3)
                ->schema([
                    TextInput::make('name')->label('Nama lengkap')->required()->maxLength(150),
                    TextInput::make('email')->label('Email')->email()->required()->maxLength(150)->disabledOn('edit'),
                    TextInput::make('phone')->label('No. HP')->tel()->maxLength(20),
                ]),
            Section::make('Kepegawaian')->columns(3)->schema([
                Select::make('jenis')->label('Jenis')->options(JenisPegawai::class)->required()->disabledOn('edit'),
                Select::make('status_kepegawaian')->label('Status')->options(StatusKepegawaian::class)->required(),
                Select::make('unit_id')->label('Unit utama')->options(fn (): array => Pilihan::unit()),
                TextInput::make('niy')->label('NIY/NIP')->maxLength(30),
                TextInput::make('nuptk')->label('NUPTK')->length(16)->numeric(),
                DatePicker::make('tmt')->label('TMT'),
                Select::make('jk')->label('Jenis kelamin')->options(JenisKelamin::class),
                TextInput::make('tempat_lahir')->label('Tempat lahir')->maxLength(100),
                DatePicker::make('tanggal_lahir')->label('Tanggal lahir')->maxDate(now()),
                TextInput::make('pendidikan_terakhir')->label('Pendidikan terakhir')->maxLength(20),
                Textarea::make('alamat')->label('Alamat')->rows(2)->maxLength(500)->columnSpan(2),
                TextInput::make('asal_daerah')->label('Konsulat/asal daerah')->maxLength(100)->helperText('Dicetak di SPA, mis. Madiun. Bukan alamat rumah.'),
            ]),
            Section::make('Data sensitif')
                ->description('Disimpan terenkripsi; hanya terlihat oleh pemegang izin rekening.')
                ->columns(3)
                ->visible(fn (): bool => self::bolehRahasia())
                ->schema([
                    TextInput::make('nik')->label('NIK')->length(16),
                    TextInput::make('rekening.bank')->label('Bank')->maxLength(50),
                    TextInput::make('rekening.nomor')->label('Nomor rekening')->maxLength(20),
                    TextInput::make('rekening.atas_nama')->label('Atas nama')->maxLength(150),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->emptyStateIcon(Heroicon::OutlinedIdentification)
            ->emptyStateHeading('Belum ada data ustadz & tendik')
            ->emptyStateDescription('Impor dari Excel agar akun ustadz langsung dibuatkan, atau tambah satu per satu.')
            ->emptyStateActions([
                Action::make('imporKosong')->label('Impor Data Pegawai')->icon(Heroicon::OutlinedArrowUpTray)
                    ->visible(fn (): bool => PusatImpor::canAccess())->url(fn (): string => PusatImpor::getUrl()),
            ])
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['user', 'unit']))
            ->columns([
                TextColumn::make('user.name')->label('Nama')->searchable()->sortable(),
                TextColumn::make('niy')->label('NIY')->searchable()->placeholder('—'),
                TextColumn::make('jenis')->label('Jenis')->badge(),
                TextColumn::make('status_kepegawaian')->label('Status')->badge()->color('gray'),
                TextColumn::make('unit.kode')->label('Unit')->placeholder('—'),
                TextColumn::make('user.email')->label('Email')->toggleable(isToggledHiddenByDefault: true),
                IconColumn::make('is_aktif')->label('Aktif')->boolean(),
            ])
            ->filters([
                SelectFilter::make('jenis')->label('Jenis')->options(JenisPegawai::class),
                SelectFilter::make('unit_id')->label('Unit')->options(fn (): array => Pilihan::unit()),
                TernaryFilter::make('is_aktif')->label('Aktif')->default(true),
            ])
            ->recordActions([
                EditAction::make(),
                Action::make('wajah')
                    ->label('Daftarkan wajah')
                    ->icon(Heroicon::OutlinedFaceSmile)
                    ->color('gray')
                    ->visible(fn (Pegawai $record): bool => $record->is_aktif && (auth()->user()?->can('absensi_wajah.daftar') ?? false))
                    ->url(fn (Pegawai $record): string => DaftarWajah::getUrl(['jenis' => 'pegawai', 'id' => $record->id])),
                Action::make('status')
                    ->label(fn (Pegawai $record): string => $record->is_aktif ? 'Nonaktifkan' : 'Aktifkan')
                    ->icon(fn (Pegawai $record) => $record->is_aktif ? Heroicon::OutlinedNoSymbol : Heroicon::OutlinedCheckCircle)
                    ->color(fn (Pegawai $record): string => $record->is_aktif ? 'danger' : 'success')
                    ->requiresConfirmation()
                    ->modalDescription(fn (Pegawai $record): string => $record->is_aktif
                        ? 'Akun pegawai ikut dinonaktifkan dan semua sesinya diakhiri.'
                        : 'Pegawai dan akunnya diaktifkan kembali.')
                    ->visible(fn (): bool => auth()->user()?->can('pegawai.nonaktifkan') ?? false)
                    ->action(fn (Pegawai $record) => Aksi::jalankanAtauBeritahu(app(UbahStatusPegawai::class), [
                        'pegawai_id' => $record->id,
                        'is_aktif' => ! $record->is_aktif,
                    ])),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPegawai::route('/'),
            'create' => CreatePegawai::route('/tambah'),
            'edit' => EditPegawai::route('/{record}/ubah'),
        ];
    }
}
