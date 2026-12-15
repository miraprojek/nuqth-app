<?php

namespace App\Filament\Resources\Ruang;

use App\Actions\Akademik\HapusRuang;
use App\Filament\Resources\Ruang\Pages\CreateRuang;
use App\Filament\Resources\Ruang\Pages\EditRuang;
use App\Filament\Resources\Ruang\Pages\ListRuang;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\Pilihan;
use App\Models\Ruang;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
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
use Illuminate\Database\Eloquent\Collection;
use UnitEnum;

/** Ruang kelas (minimal, diperluas modul Sarpras — D-027). */
class RuangResource extends Resource
{
    protected static ?string $model = Ruang::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingOffice;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Sdm;

    protected static ?string $navigationLabel = 'Ruang';

    protected static ?string $modelLabel = 'ruang';

    protected static ?string $pluralModelLabel = 'Ruang';

    protected static ?string $slug = 'ruang';

    protected static ?string $recordTitleAttribute = 'nama';

    protected static ?int $navigationSort = 50;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Ruang')->columns(2)->schema([
                Select::make('unit_id')->label('Unit')->options(fn (): array => Pilihan::unit())->placeholder('Bersama (semua unit)'),
                TextInput::make('kode')->label('Kode')->required()->maxLength(20)->alphaDash(),
                TextInput::make('nama')->label('Nama')->required()->maxLength(100),
                TextInput::make('kapasitas')->label('Kapasitas')->numeric()->minValue(1)->maxValue(1000),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('kode')
            ->columns([
                TextColumn::make('kode')->label('Kode')->searchable()->sortable(),
                TextColumn::make('nama')->label('Nama')->searchable(),
                TextColumn::make('unit.nama')->label('Unit')->placeholder('Bersama'),
                TextColumn::make('kapasitas')->label('Kapasitas')->placeholder('—'),
                TextColumn::make('kode_lapor')->label('Kode lapor (QR)')->fontFamily('mono')->copyable()->toggleable(isToggledHiddenByDefault: true)
                    ->visible(fn (): bool => Aksi::bisa('sarpras.kelola')),
            ])
            ->filters([
                SelectFilter::make('unit_id')->label('Unit')->options(fn (): array => Pilihan::unit()),
            ])
            ->headerActions([
                Action::make('labelQr')->label('Cetak label QR lapor')->icon(Heroicon::OutlinedQrCode)->color('gray')
                    ->visible(fn (): bool => Aksi::bisa('sarpras.kelola'))
                    ->url(fn (): string => route('filament.admin.layanan.label-ruang'), shouldOpenInNewTab: true),
            ])
            ->toolbarActions([
                BulkAction::make('labelTerpilih')->label('Label QR ruang terpilih')->icon(Heroicon::OutlinedQrCode)
                    ->visible(fn (): bool => Aksi::bisa('sarpras.kelola'))
                    ->action(fn (Collection $records) => redirect()->away(route('filament.admin.layanan.label-ruang', ['ruang' => implode(',', $records->modelKeys())]))),
            ])
            ->recordActions([
                EditAction::make(),
                Action::make('hapus')
                    ->label('Hapus')
                    ->icon(Heroicon::OutlinedTrash)
                    ->color('danger')
                    ->requiresConfirmation()
                    ->visible(fn (Ruang $record): bool => auth()->user()?->can('delete', $record) ?? false)
                    ->action(fn (Ruang $record) => Aksi::jalankanAtauBeritahu(app(HapusRuang::class), ['ruang_id' => $record->id])),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListRuang::route('/'),
            'create' => CreateRuang::route('/tambah'),
            'edit' => EditRuang::route('/{record}/ubah'),
        ];
    }
}
