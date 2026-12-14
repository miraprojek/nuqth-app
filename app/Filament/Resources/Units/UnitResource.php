<?php

namespace App\Filament\Resources\Units;

use App\Actions\Organisasi\HapusUnit;
use App\Enums\Jenjang;
use App\Filament\Resources\Units\Pages\CreateUnit;
use App\Filament\Resources\Units\Pages\EditUnit;
use App\Filament\Resources\Units\Pages\ListUnits;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Models\Unit;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Unit Pendidikan (SPEC §6.1).
 */
class UnitResource extends Resource
{
    protected static ?string $model = Unit::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingLibrary;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Sistem;

    protected static ?string $navigationLabel = 'Unit Pendidikan';

    protected static ?string $modelLabel = 'unit';

    protected static ?string $pluralModelLabel = 'Unit Pendidikan';

    protected static ?string $slug = 'unit-pendidikan';

    protected static ?string $recordTitleAttribute = 'nama';

    protected static ?int $navigationSort = 30;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Data unit')
                ->columns(2)
                ->schema([
                    TextInput::make('kode')
                        ->label('Kode')
                        ->helperText('Singkat dan unik, mis. TMI, SMP, SMK.')
                        ->required()
                        ->maxLength(20)
                        ->alphaDash(),
                    TextInput::make('nama')
                        ->label('Nama unit')
                        ->required()
                        ->maxLength(150),
                    Select::make('jenjang')
                        ->label('Jenjang')
                        ->options(Jenjang::class)
                        ->required(),
                    TextInput::make('npsn')
                        ->label('NPSN')
                        ->helperText('8 digit, kosongkan bila belum ada.')
                        ->length(8)
                        ->numeric(),
                    Select::make('kepala_user_id')
                        ->label('Kepala unit')
                        ->options(fn (): array => User::query()->where('status', User::STATUS_AKTIF)->orderBy('name')->pluck('name', 'id')->all())
                        ->searchable(),
                    TextInput::make('kurikulum')
                        ->label('Kurikulum')
                        ->placeholder('mis. Kurikulum Merdeka, KMI Gontor')
                        ->maxLength(100),
                    TextInput::make('alamat')
                        ->label('Alamat')
                        ->maxLength(500)
                        ->columnSpanFull(),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('kode')
            ->columns([
                TextColumn::make('kode')->label('Kode')->searchable()->sortable(),
                TextColumn::make('nama')->label('Nama')->searchable()->sortable(),
                TextColumn::make('jenjang')->label('Jenjang')->badge(),
                TextColumn::make('kepala.name')->label('Kepala unit')->placeholder('—'),
                TextColumn::make('tahunAjaranAktif.nama')->label('Tahun ajaran aktif')->placeholder('Belum ada'),
                TextColumn::make('npsn')->label('NPSN')->placeholder('—')->toggleable(),
            ])
            ->filters([
                SelectFilter::make('jenjang')->label('Jenjang')->options(Jenjang::class),
            ])
            ->recordActions([
                EditAction::make(),
                Action::make('hapus')
                    ->label('Hapus')
                    ->icon(Heroicon::OutlinedTrash)
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalDescription('Unit dihapus dari daftar (data tetap tersimpan). Unit dengan tahun ajaran aktif tidak dapat dihapus.')
                    ->visible(fn (): bool => auth()->user()?->can('unit.delete') ?? false)
                    ->action(fn (Unit $record) => Aksi::jalankanAtauBeritahu(app(HapusUnit::class), ['unit_id' => $record->id])),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListUnits::route('/'),
            'create' => CreateUnit::route('/tambah'),
            'edit' => EditUnit::route('/{record}/ubah'),
        ];
    }
}
