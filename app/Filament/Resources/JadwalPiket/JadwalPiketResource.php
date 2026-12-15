<?php

namespace App\Filament\Resources\JadwalPiket;

use App\Actions\Absensi\HapusJadwalPiket;
use App\Enums\Hari;
use App\Filament\Resources\JadwalPiket\Pages\CreateJadwalPiket;
use App\Filament\Resources\JadwalPiket\Pages\ListJadwalPiket;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\Pilihan;
use App\Models\JadwalPiket;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** Jadwal piket ustadz per hari per unit (SPEC §6.4). */
class JadwalPiketResource extends Resource
{
    protected static ?string $model = JadwalPiket::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldCheck;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Akademik;

    protected static ?string $navigationLabel = 'Jadwal Piket';

    protected static ?string $modelLabel = 'jadwal piket';

    protected static ?string $pluralModelLabel = 'Jadwal Piket';

    protected static ?string $slug = 'jadwal-piket';

    protected static ?int $navigationSort = 14;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Piket')->columns(2)->schema([
                Select::make('unit_id')->label('Unit')->options(fn (): array => Pilihan::unit())->required(),
                Select::make('hari')->label('Hari')->options(Hari::class)->required(),
                Select::make('pegawai_id')->label('Petugas')->options(fn (): array => Pilihan::pegawai(false))->searchable()->required(),
                TextInput::make('tugas')->label('Tugas')->default('Piket harian')->maxLength(100),
                TextInput::make('keterangan')->label('Keterangan')->maxLength(255)->columnSpanFull(),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['unit', 'pegawai.user'])->orderBy('unit_id')->orderBy('hari'))
            ->defaultGroup('hari')
            ->columns([
                TextColumn::make('hari')->label('Hari')->badge(),
                TextColumn::make('unit.kode')->label('Unit'),
                TextColumn::make('pegawai.user.name')->label('Petugas')->searchable(),
                TextColumn::make('tugas')->label('Tugas'),
                TextColumn::make('keterangan')->label('Keterangan')->placeholder('—'),
            ])
            ->filters([
                SelectFilter::make('unit_id')->label('Unit')->options(fn (): array => Pilihan::unit()),
                SelectFilter::make('hari')->label('Hari')->options(Hari::class),
            ])
            ->recordActions([
                Action::make('hapus')->label('Hapus')->icon(Heroicon::OutlinedTrash)->color('danger')->requiresConfirmation()
                    ->visible(fn (JadwalPiket $record): bool => auth()->user()?->can('delete', $record) ?? false)
                    ->action(fn (JadwalPiket $record) => Aksi::jalankanAtauBeritahu(app(HapusJadwalPiket::class), ['jadwal_piket_id' => $record->id])),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListJadwalPiket::route('/'),
            'create' => CreateJadwalPiket::route('/tambah'),
        ];
    }
}
