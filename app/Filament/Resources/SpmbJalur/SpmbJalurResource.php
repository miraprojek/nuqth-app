<?php

namespace App\Filament\Resources\SpmbJalur;

use App\Actions\Spmb\SimpanJalur;
use App\Filament\Resources\SpmbJalur\Pages\ManageSpmbJalur;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Models\SpmbJalur;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Component;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

/** Jalur SPMB (reguler, tahfidz, prestasi, …) beserta berkas wajibnya (SPEC §6.2). */
class SpmbJalurResource extends Resource
{
    protected static ?string $model = SpmbJalur::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMap;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Akademik;

    protected static ?string $navigationLabel = 'Jalur SPMB';

    protected static ?string $modelLabel = 'jalur SPMB';

    protected static ?string $pluralModelLabel = 'Jalur SPMB';

    protected static ?string $slug = 'spmb/jalur';

    protected static ?int $navigationSort = 92;

    /** @return array<int, Component> */
    private static function isian(): array
    {
        return [
            TextInput::make('kode')->label('Kode')->required()->maxLength(30)->regex('/^[A-Z0-9_\-]+$/')->helperText('Huruf besar/angka, mis. REG, TAHFIDZ.'),
            TextInput::make('nama')->label('Nama jalur')->required()->maxLength(100),
            Textarea::make('deskripsi')->label('Deskripsi singkat (tampil di formulir publik)')->rows(2)->maxLength(2000),
            CheckboxList::make('dokumen_wajib')->label('Berkas wajib')->options(SpmbJalur::DOKUMEN)->columns(2),
            Toggle::make('is_aktif')->label('Aktif')->default(true),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function input(array $data): array
    {
        return [...Aksi::polos($data), 'dokumen_wajib' => array_values((array) ($data['dokumen_wajib'] ?? [])), 'is_aktif' => (bool) ($data['is_aktif'] ?? false)];
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('nama')
            ->emptyStateIcon(Heroicon::OutlinedMap)
            ->emptyStateHeading('Belum ada jalur')
            ->emptyStateDescription('Buat minimal satu jalur (mis. Reguler) sebelum membuka gelombang.')
            ->columns([
                TextColumn::make('kode')->label('Kode')->fontFamily('mono')->weight('bold'),
                TextColumn::make('nama')->label('Nama')->searchable()->description(fn (SpmbJalur $record): ?string => $record->deskripsi),
                TextColumn::make('berkas')->label('Berkas wajib')
                    ->state(fn (SpmbJalur $record): string => implode(', ', $record->dokumen()) ?: '—')->wrap(),
                IconColumn::make('is_aktif')->label('Aktif')->boolean(),
            ])
            ->headerActions([
                Action::make('tambah')->label('Tambah jalur')->icon(Heroicon::OutlinedPlus)->visible(fn (): bool => Aksi::bisa('spmb.kelola'))
                    ->schema(self::isian())
                    ->action(fn (array $data) => Aksi::modal(app(SimpanJalur::class), self::input($data))),
            ])
            ->recordActions([
                Action::make('ubah')->label('Ubah')->icon(Heroicon::OutlinedPencilSquare)->visible(fn (): bool => Aksi::bisa('spmb.kelola'))
                    ->fillForm(fn (SpmbJalur $record): array => $record->only(['kode', 'nama', 'deskripsi', 'dokumen_wajib', 'is_aktif']))
                    ->schema(self::isian())
                    ->action(fn (array $data, SpmbJalur $record) => Aksi::modal(app(SimpanJalur::class), [...self::input($data), 'spmb_jalur_id' => $record->id])),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageSpmbJalur::route('/')];
    }
}
