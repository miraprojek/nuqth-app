<?php

namespace App\Filament\Resources\AsramaGedung;

use App\Actions\Asrama\BuatGedungAsrama;
use App\Actions\Asrama\UbahGedungAsrama;
use App\Enums\JenisKelamin;
use App\Filament\Resources\AsramaGedung\Pages\ManageAsramaGedung;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\Pilihan;
use App\Models\AsramaGedung;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** Gedung asrama (putra/putri; boleh lintas unit bila unit kosong). */
class AsramaGedungResource extends Resource
{
    protected static ?string $model = AsramaGedung::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingOffice2;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Pembinaan;

    protected static ?string $navigationParentItem = 'Asrama';

    protected static ?string $navigationLabel = 'Gedung Asrama';

    protected static ?string $modelLabel = 'gedung asrama';

    protected static ?string $pluralModelLabel = 'Gedung Asrama';

    protected static ?string $slug = 'gedung-asrama';

    protected static ?int $navigationSort = 62;

    /** @return list<Field> */
    private static function isian(bool $baru): array
    {
        return array_values(array_filter([
            $baru ? Select::make('unit_id')->label('Unit')->options(fn (): array => Pilihan::unit())->placeholder('Bersama (semua unit)') : null,
            TextInput::make('nama')->label('Nama gedung')->required()->maxLength(100),
            Select::make('jk')->label('Khusus')->options([JenisKelamin::L->value => 'Putra', JenisKelamin::P->value => 'Putri'])->placeholder('Campuran'),
            TextInput::make('keterangan')->label('Keterangan')->maxLength(255),
            $baru ? null : Toggle::make('is_aktif')->label('Aktif'),
        ]));
    }

    public static function table(Table $table): Table
    {
        return $table
            ->emptyStateIcon(Heroicon::OutlinedBuildingOffice2)
            ->emptyStateHeading('Belum ada gedung asrama')
            ->emptyStateDescription('Tambahkan gedung asrama putra/putri sebelum membuat kamar.')
            ->defaultSort('nama')
            ->modifyQueryUsing(fn (Builder $query) => $query->with('unit')->withCount('kamar'))
            ->columns([
                TextColumn::make('nama')->label('Gedung')->searchable()->description(fn (AsramaGedung $r): ?string => $r->keterangan),
                TextColumn::make('jk')->label('Khusus')->formatStateUsing(fn (AsramaGedung $r): string => match ($r->jk) {
                    JenisKelamin::L => 'Putra', JenisKelamin::P => 'Putri', default => 'Campuran'
                })->placeholder('Campuran'),
                TextColumn::make('unit.nama')->label('Unit')->placeholder('Bersama'),
                TextColumn::make('kamar_count')->label('Kamar')->alignEnd(),
                IconColumn::make('is_aktif')->label('Aktif')->boolean(),
            ])
            ->headerActions([
                Action::make('tambah')->label('Tambah gedung')->icon(Heroicon::OutlinedPlus)
                    ->visible(fn (): bool => Aksi::bisa('asrama.kelola'))
                    ->schema(self::isian(true))
                    ->action(fn (array $data) => Aksi::modal(app(BuatGedungAsrama::class), Aksi::polos($data))),
            ])
            ->recordActions([
                Action::make('ubah')->label('Ubah')->icon(Heroicon::OutlinedPencilSquare)->color('gray')
                    ->visible(fn (): bool => Aksi::bisa('asrama.kelola'))
                    ->fillForm(fn (AsramaGedung $r): array => ['nama' => $r->nama, 'jk' => $r->jk?->value, 'keterangan' => $r->keterangan, 'is_aktif' => $r->is_aktif])
                    ->schema(self::isian(false))
                    ->action(fn (AsramaGedung $r, array $data) => Aksi::modal(app(UbahGedungAsrama::class), ['id' => $r->id, ...$data])),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageAsramaGedung::route('/')];
    }
}
