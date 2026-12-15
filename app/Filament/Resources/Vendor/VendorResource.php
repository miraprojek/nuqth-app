<?php

namespace App\Filament\Resources\Vendor;

use App\Actions\Keuangan\SimpanVendor;
use App\Filament\Resources\Vendor\Pages\ManageVendor;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Models\Vendor;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

/** Data vendor/pemasok untuk kas keluar (SPEC §6.11). */
class VendorResource extends Resource
{
    protected static ?string $model = Vendor::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingStorefront;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Keuangan;

    protected static ?string $navigationLabel = 'Vendor';

    protected static ?string $modelLabel = 'vendor';

    protected static ?string $pluralModelLabel = 'Vendor & Pemasok';

    protected static ?string $slug = 'keuangan/vendor';

    protected static ?int $navigationSort = 95;

    /** @return list<Grid> */
    private static function isian(): array
    {
        return [Grid::make(2)->schema([
            TextInput::make('kode')->label('Kode')->required()->maxLength(20),
            TextInput::make('nama')->label('Nama')->required()->maxLength(150),
            TextInput::make('kategori')->label('Kategori')->maxLength(50)->placeholder('Sembako, ATK, listrik…'),
            TextInput::make('kontak')->label('Kontak')->maxLength(100),
            TextInput::make('telepon')->label('Telepon')->tel()->maxLength(20),
            TextInput::make('npwp')->label('NPWP')->maxLength(30),
            TextInput::make('alamat')->label('Alamat')->maxLength(255)->columnSpanFull(),
            Toggle::make('is_aktif')->label('Aktif')->default(true),
        ])];
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('nama')
            ->emptyStateIcon(Heroicon::OutlinedBuildingStorefront)
            ->emptyStateHeading('Belum ada vendor')
            ->emptyStateDescription('Catat pemasok tetap agar kas keluar mudah dilacak.')
            ->columns([
                TextColumn::make('kode')->label('Kode')->fontFamily('mono')->searchable(),
                TextColumn::make('nama')->label('Nama')->searchable()->description(fn (Vendor $r): ?string => $r->kategori),
                TextColumn::make('kontak')->label('Kontak')->placeholder('—'),
                TextColumn::make('telepon')->label('Telepon')->placeholder('—'),
                IconColumn::make('is_aktif')->label('Aktif')->boolean(),
            ])
            ->headerActions([
                Action::make('tambah')->label('Tambah vendor')->icon(Heroicon::OutlinedPlus)
                    ->visible(fn (): bool => Aksi::bisa('keuangan.akun'))
                    ->schema(self::isian())
                    ->action(fn (array $data) => Aksi::modal(app(SimpanVendor::class), Aksi::polos($data) + ['is_aktif' => (bool) ($data['is_aktif'] ?? true)])),
            ])
            ->recordActions([
                Action::make('ubah')->label('Ubah')->icon(Heroicon::OutlinedPencilSquare)
                    ->visible(fn (): bool => Aksi::bisa('keuangan.akun'))
                    ->fillForm(fn (Vendor $r): array => $r->only(['kode', 'nama', 'kategori', 'kontak', 'telepon', 'npwp', 'alamat', 'is_aktif']))
                    ->schema(self::isian())
                    ->action(fn (Vendor $r, array $data) => Aksi::modal(app(SimpanVendor::class), ['id' => $r->id, ...Aksi::polos($data), 'is_aktif' => (bool) ($data['is_aktif'] ?? false)])),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageVendor::route('/')];
    }
}
