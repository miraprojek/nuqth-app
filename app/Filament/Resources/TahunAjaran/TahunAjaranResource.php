<?php

namespace App\Filament\Resources\TahunAjaran;

use App\Actions\Akademik\AktifkanTahunAjaran;
use App\Actions\Akademik\GantiSemesterAktif;
use App\Actions\Akademik\TutupTahunAjaran;
use App\Enums\Semester;
use App\Filament\Resources\TahunAjaran\Pages\CreateTahunAjaran;
use App\Filament\Resources\TahunAjaran\Pages\EditTahunAjaran;
use App\Filament\Resources\TahunAjaran\Pages\ListTahunAjaran;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Models\TahunAjaran;
use App\Models\Unit;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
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
use UnitEnum;

/**
 * Tahun Ajaran & Semester (SPEC §6.1): buka/tutup tahun ajaran, semester aktif, satu aktif per unit.
 */
class TahunAjaranResource extends Resource
{
    protected static ?string $model = TahunAjaran::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Akademik;

    protected static ?string $navigationLabel = 'Tahun Ajaran & Semester';

    protected static ?string $modelLabel = 'tahun ajaran';

    protected static ?string $pluralModelLabel = 'Tahun Ajaran & Semester';

    protected static ?string $slug = 'tahun-ajaran';

    protected static ?string $recordTitleAttribute = 'nama';

    protected static ?int $navigationSort = 60;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Tahun ajaran')
                ->description('Tahun ajaran baru dibuat belum aktif. Aktifkan dari daftar bila sudah siap dipakai.')
                ->columns(2)
                ->schema([
                    Select::make('unit_id')
                        ->label('Unit')
                        ->options(fn (): array => Unit::query()->orderBy('kode')->pluck('nama', 'id')->all())
                        ->required()
                        ->disabledOn('edit'),
                    TextInput::make('nama')
                        ->label('Nama')
                        ->placeholder('2026/2027')
                        ->required()
                        ->regex('/^\d{4}\/\d{4}$/'),
                    DatePicker::make('mulai')
                        ->label('Tanggal mulai')
                        ->required(),
                    DatePicker::make('selesai')
                        ->label('Tanggal selesai')
                        ->required()
                        ->after('mulai'),
                    Select::make('semester_aktif')
                        ->label('Semester awal')
                        ->options(Semester::class)
                        ->default(Semester::Ganjil->value)
                        ->required()
                        ->visibleOn('create'),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('mulai', 'desc')
            ->columns([
                TextColumn::make('unit.nama')->label('Unit')->sortable(),
                TextColumn::make('nama')->label('Tahun ajaran')->searchable()->sortable(),
                TextColumn::make('semester_aktif')->label('Semester')->badge(),
                TextColumn::make('mulai')->label('Mulai')->date('d M Y'),
                TextColumn::make('selesai')->label('Selesai')->date('d M Y'),
                IconColumn::make('is_aktif')->label('Aktif')->boolean(),
                TextColumn::make('ditutup_pada')->label('Ditutup')->dateTime('d M Y')->placeholder('—'),
            ])
            ->filters([
                SelectFilter::make('unit_id')
                    ->label('Unit')
                    ->options(fn (): array => Unit::query()->orderBy('kode')->pluck('nama', 'id')->all()),
                TernaryFilter::make('is_aktif')->label('Aktif'),
            ])
            ->recordActions([
                EditAction::make()->visible(fn (TahunAjaran $record): bool => ! $record->isDitutup()),
                Action::make('aktifkan')
                    ->label('Aktifkan')
                    ->icon(Heroicon::OutlinedCheckCircle)
                    ->color('success')
                    ->requiresConfirmation()
                    ->modalDescription('Tahun ajaran aktif lain di unit ini akan dinonaktifkan.')
                    ->visible(fn (TahunAjaran $record): bool => self::bolehAktifkan() && ! $record->is_aktif && ! $record->isDitutup())
                    ->action(fn (TahunAjaran $record) => Aksi::jalankanAtauBeritahu(app(AktifkanTahunAjaran::class), ['tahun_ajaran_id' => $record->id])),
                Action::make('gantiSemester')
                    ->label('Ganti semester')
                    ->icon(Heroicon::OutlinedArrowsRightLeft)
                    ->visible(fn (TahunAjaran $record): bool => self::bolehAktifkan() && ! $record->isDitutup())
                    ->fillForm(fn (TahunAjaran $record): array => ['semester_aktif' => $record->semester_aktif->value])
                    ->schema([
                        Select::make('semester_aktif')->label('Semester aktif')->options(Semester::class)->required(),
                    ])
                    ->action(fn (TahunAjaran $record, array $data) => Aksi::jalankanAtauBeritahu(app(GantiSemesterAktif::class), [
                        'tahun_ajaran_id' => $record->id,
                        'semester_aktif' => $data['semester_aktif'],
                    ])),
                Action::make('tutup')
                    ->label('Tutup')
                    ->icon(Heroicon::OutlinedLockClosed)
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalDescription('Tahun ajaran yang ditutup tidak aktif lagi dan tidak dapat diubah.')
                    ->visible(fn (TahunAjaran $record): bool => self::bolehAktifkan() && ! $record->isDitutup())
                    ->action(fn (TahunAjaran $record) => Aksi::jalankanAtauBeritahu(app(TutupTahunAjaran::class), ['tahun_ajaran_id' => $record->id])),
            ]);
    }

    private static function bolehAktifkan(): bool
    {
        return auth()->user()?->can('tahun_ajaran.aktifkan') ?? false;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListTahunAjaran::route('/'),
            'create' => CreateTahunAjaran::route('/tambah'),
            'edit' => EditTahunAjaran::route('/{record}/ubah'),
        ];
    }
}
