<?php

namespace App\Filament\Resources\Inventaris;

use App\Actions\Sarpras\SimpanInventaris;
use App\Enums\KondisiBarang;
use App\Filament\Resources\Inventaris\Pages\ManageInventaris;
use App\Filament\Support\Aksi;
use App\Filament\Support\AksiKeuangan;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\Pilihan;
use App\Filament\Support\PilihanKeuangan;
use App\Models\Inventaris;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** Inventaris per ruang (SPEC §6.14): kondisi barang, nilai perolehan, tautan opsional ke aset tetap (Fase 7). */
class InventarisResource extends Resource
{
    protected static ?string $model = Inventaris::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArchiveBox;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Sdm;

    protected static ?string $navigationLabel = 'Inventaris';

    protected static ?string $modelLabel = 'inventaris';

    protected static ?string $pluralModelLabel = 'Inventaris';

    protected static ?string $slug = 'sarpras/inventaris';

    protected static ?int $navigationSort = 82;

    /** @return array<int, Component> */
    private static function isian(): array
    {
        return [Grid::make(2)->schema([
            TextInput::make('kode')->label('Kode')->required()->maxLength(30),
            TextInput::make('nama')->label('Nama barang')->required()->maxLength(150),
            Select::make('ruang_id')->label('Ruang')->searchable()->options(fn (): array => Pilihan::ruang()),
            TextInput::make('kategori')->label('Kategori')->maxLength(40)->placeholder('Elektronik, mebel…'),
            TextInput::make('merek')->label('Merek')->maxLength(80),
            TextInput::make('jumlah')->label('Jumlah')->numeric()->minValue(1)->default(1)->required(),
            Select::make('kondisi')->label('Kondisi')->options(KondisiBarang::class)->default(KondisiBarang::Baik->value)->required(),
            DatePicker::make('tanggal_perolehan')->label('Tanggal perolehan')->maxDate(now())->native(false)->displayFormat('d/m/Y'),
            PilihanKeuangan::rupiah('nilai_perolehan', 'Nilai perolehan'),
            Select::make('unit_id')->label('Unit')->options(fn (): array => Pilihan::unit())->placeholder('Bersama'),
            Toggle::make('bisa_dipinjam')->label('Bisa dipinjam'),
            TextInput::make('catatan')->label('Catatan')->maxLength(255)->columnSpanFull(),
        ])];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function input(array $data): array
    {
        return [...Aksi::polos($data), 'jumlah' => (int) $data['jumlah'], 'bisa_dipinjam' => (bool) ($data['bisa_dipinjam'] ?? false),
            'nilai_perolehan' => filled($data['nilai_perolehan'] ?? null) ? (int) $data['nilai_perolehan'] : null];
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('kode')
            ->modifyQueryUsing(fn (Builder $query) => $query->with('ruang'))
            ->emptyStateIcon(Heroicon::OutlinedArchiveBox)
            ->emptyStateHeading('Belum ada inventaris')
            ->columns([
                TextColumn::make('kode')->label('Kode')->fontFamily('mono')->searchable(),
                TextColumn::make('nama')->label('Barang')->searchable()->description(fn (Inventaris $r): ?string => $r->merek),
                TextColumn::make('ruang.nama')->label('Ruang')->placeholder('—'),
                TextColumn::make('jumlah')->label('Jumlah')->extraAttributes(['class' => 'nq-angka'])->alignEnd(),
                TextColumn::make('kondisi')->label('Kondisi')->badge(),
                AksiKeuangan::kolomRupiah('nilai_perolehan', 'Nilai')->toggleable(isToggledHiddenByDefault: true),
                IconColumn::make('bisa_dipinjam')->label('Dipinjamkan')->boolean(),
            ])
            ->filters([
                SelectFilter::make('ruang_id')->label('Ruang')->options(fn (): array => Pilihan::ruang())->searchable(),
                SelectFilter::make('kondisi')->label('Kondisi')->options(KondisiBarang::class),
            ])
            ->headerActions([
                Action::make('tambah')->label('Tambah barang')->icon(Heroicon::OutlinedPlus)->visible(fn (): bool => Aksi::bisa('sarpras.kelola'))
                    ->schema(self::isian())->modalWidth('3xl')
                    ->action(fn (array $data) => Aksi::modal(app(SimpanInventaris::class), self::input($data))),
            ])
            ->recordActions([
                Action::make('ubah')->label('Ubah')->icon(Heroicon::OutlinedPencilSquare)->visible(fn (): bool => Aksi::bisa('sarpras.kelola'))
                    ->fillForm(fn (Inventaris $r): array => $r->only(['kode', 'nama', 'ruang_id', 'kategori', 'merek', 'jumlah', 'kondisi', 'tanggal_perolehan', 'nilai_perolehan', 'unit_id', 'bisa_dipinjam', 'catatan']))
                    ->schema(self::isian())->modalWidth('3xl')
                    ->action(fn (array $data, Inventaris $r) => Aksi::modal(app(SimpanInventaris::class), [...self::input($data), 'inventaris_id' => $r->id])),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageInventaris::route('/')];
    }
}
