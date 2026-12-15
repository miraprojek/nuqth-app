<?php

namespace App\Filament\Resources\KategoriPoin;

use App\Actions\Bk\BuatKategoriPoin;
use App\Actions\Bk\UbahKategoriPoin;
use App\Enums\JenisPoin;
use App\Enums\TingkatPelanggaran;
use App\Filament\Resources\KategoriPoin\Pages\ManageKategoriPoin;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\Pilihan;
use App\Models\KategoriPoin;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

/** Daftar kategori pelanggaran (poin +) dan prestasi (poin pengurang) — SPEC §6.7 BK. */
class KategoriPoinResource extends Resource
{
    protected static ?string $model = KategoriPoin::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedListBullet;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Pembinaan;

    protected static ?string $navigationParentItem = 'BK & Disiplin';

    protected static ?string $navigationLabel = 'Kategori Poin';

    protected static ?string $modelLabel = 'kategori poin';

    protected static ?string $pluralModelLabel = 'Kategori Poin';

    protected static ?string $slug = 'kategori-poin';

    protected static ?int $navigationSort = 76;

    public static function table(Table $table): Table
    {
        return $table
            ->emptyStateIcon(Heroicon::OutlinedListBullet)
            ->emptyStateHeading('Belum ada kategori poin')
            ->emptyStateDescription('Kategori bawaan dibuat saat instalasi; sesuaikan dengan tata tertib pondok.')
            ->defaultSort('kode')
            ->columns([
                TextColumn::make('kode')->label('Kode')->fontFamily('mono')->searchable(),
                TextColumn::make('nama')->label('Kategori')->searchable()->wrap(),
                TextColumn::make('jenis')->label('Jenis')->badge(),
                TextColumn::make('tingkat')->label('Tingkat')->badge()->placeholder('—'),
                TextColumn::make('poin')->label('Poin')->alignEnd()->sortable(),
                TextColumn::make('unit_id')->label('Berlaku')->formatStateUsing(fn (?int $state): string => $state === null ? 'Semua unit' : (Pilihan::unit()[$state] ?? '—'))->placeholder('Semua unit'),
                IconColumn::make('is_aktif')->label('Aktif')->boolean(),
            ])
            ->filters([
                SelectFilter::make('jenis')->label('Jenis')->options(JenisPoin::class),
                SelectFilter::make('tingkat')->label('Tingkat')->options(TingkatPelanggaran::class),
            ])
            ->headerActions([
                Action::make('tambah')->label('Tambah kategori')->icon(Heroicon::OutlinedPlus)
                    ->visible(fn (): bool => Aksi::bisa('bk.kategori'))
                    ->schema([
                        Select::make('unit_id')->label('Berlaku untuk unit')->options(fn (): array => Pilihan::unit())->placeholder('Semua unit'),
                        TextInput::make('kode')->label('Kode')->required()->maxLength(20),
                        TextInput::make('nama')->label('Nama')->required()->maxLength(150),
                        Select::make('jenis')->label('Jenis')->options(JenisPoin::class)->default(JenisPoin::Pelanggaran->value)->required(),
                        Select::make('tingkat')->label('Tingkat')->options(TingkatPelanggaran::class),
                        TextInput::make('poin')->label('Poin')->numeric()->minValue(1)->maxValue(500)->required(),
                    ])
                    ->action(fn (array $data) => Aksi::modal(app(BuatKategoriPoin::class), Aksi::polos($data))),
            ])
            ->recordActions([
                Action::make('ubah')->label('Ubah')->icon(Heroicon::OutlinedPencilSquare)->color('gray')
                    ->visible(fn (): bool => Aksi::bisa('bk.kategori'))
                    ->fillForm(fn (KategoriPoin $r): array => ['nama' => $r->nama, 'tingkat' => $r->tingkat?->value, 'poin' => $r->poin, 'is_aktif' => $r->is_aktif])
                    ->schema([
                        TextInput::make('nama')->label('Nama')->required()->maxLength(150),
                        Select::make('tingkat')->label('Tingkat')->options(TingkatPelanggaran::class),
                        TextInput::make('poin')->label('Poin')->numeric()->minValue(1)->maxValue(500)->required()->helperText('Perubahan poin hanya berlaku untuk catatan baru.'),
                        Toggle::make('is_aktif')->label('Aktif'),
                    ])
                    ->action(fn (KategoriPoin $r, array $data) => Aksi::modal(app(UbahKategoriPoin::class), ['id' => $r->id, ...$data])),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageKategoriPoin::route('/')];
    }
}
