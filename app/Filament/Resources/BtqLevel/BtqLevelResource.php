<?php

namespace App\Filament\Resources\BtqLevel;

use App\Actions\Tahfidz\NaikkanLevelBtq;
use App\Actions\Tahfidz\SimpanLevelBtq;
use App\Filament\Resources\BtqLevel\Pages\ManageBtqLevel;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\Pilihan;
use App\Models\BtqLevel;
use App\Models\BtqSantri;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

/** Jenjang Baca Tulis Al-Qur'an (BTQ) dan kenaikan level santri. */
class BtqLevelResource extends Resource
{
    protected static ?string $model = BtqLevel::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBookOpen;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Pembinaan;

    protected static ?string $navigationParentItem = 'Tahfidz';

    protected static ?string $navigationLabel = 'Level BTQ';

    protected static ?string $modelLabel = 'level BTQ';

    protected static ?string $pluralModelLabel = 'Level BTQ';

    protected static ?string $slug = 'level-btq';

    protected static ?int $navigationSort = 55;

    /** @return list<Field> */
    private static function isian(): array
    {
        return [
            TextInput::make('kode')->label('Kode')->required()->maxLength(10),
            TextInput::make('nama')->label('Nama level')->required()->maxLength(60),
            TextInput::make('urutan')->label('Urutan')->numeric()->minValue(1)->maxValue(99)->required(),
            TextInput::make('keterangan')->label('Keterangan')->maxLength(255),
            Toggle::make('is_aktif')->label('Aktif')->default(true),
        ];
    }

    public static function table(Table $table): Table
    {
        return $table
            ->emptyStateIcon(Heroicon::OutlinedBookOpen)
            ->emptyStateHeading('Belum ada level BTQ')
            ->emptyStateDescription('Level bawaan (Iqro 1–6, Al-Qur\'an, Tahsin) dibuat saat instalasi.')
            ->defaultSort('urutan')
            ->columns([
                TextColumn::make('urutan')->label('#')->alignEnd(),
                TextColumn::make('kode')->label('Kode')->fontFamily('mono'),
                TextColumn::make('nama')->label('Level')->description(fn (BtqLevel $r): ?string => $r->keterangan),
                TextColumn::make('jumlah')->label(istilah('santri').' aktif')->alignEnd()
                    ->state(fn (BtqLevel $r): int => BtqSantri::query()->where('btq_level_id', $r->id)->whereNull('selesai')->whereHas('santri')->count()),
                IconColumn::make('is_aktif')->label('Aktif')->boolean(),
            ])
            ->headerActions([
                Action::make('tambah')->label('Tambah level')->icon(Heroicon::OutlinedPlus)
                    ->visible(fn (): bool => Aksi::bisa('tahfidz.btq'))
                    ->schema(self::isian())
                    ->action(fn (array $data) => Aksi::modal(app(SimpanLevelBtq::class), $data)),
            ])
            ->recordActions([
                Action::make('naikkan')->label('Tetapkan santri')->icon(Heroicon::OutlinedArrowTrendingUp)
                    ->visible(fn (BtqLevel $r): bool => $r->is_aktif && Aksi::bisa('tahfidz.btq'))
                    ->modalDescription('Santri terpilih ditetapkan pada level ini; level sebelumnya ditutup.')
                    ->schema([
                        Pilihan::santri('santri_ids', true)->required(),
                        DatePicker::make('tanggal')->label('Tanggal')->default(now())->maxDate(now())->required(),
                        TextInput::make('nilai_kenaikan')->label('Nilai kenaikan')->numeric()->minValue(0)->maxValue(100),
                        TextInput::make('catatan')->label('Catatan')->maxLength(255),
                    ])
                    ->action(fn (BtqLevel $r, array $data) => Aksi::modal(app(NaikkanLevelBtq::class), Aksi::polos([
                        ...$data, 'btq_level_id' => $r->id, 'santri_ids' => array_map('intval', $data['santri_ids'] ?? []),
                    ]))),
                Action::make('ubah')->label('Ubah')->icon(Heroicon::OutlinedPencilSquare)->color('gray')
                    ->visible(fn (): bool => Aksi::bisa('tahfidz.btq'))
                    ->fillForm(fn (BtqLevel $r): array => $r->only(['kode', 'nama', 'urutan', 'keterangan', 'is_aktif']))
                    ->schema(self::isian())
                    ->action(fn (BtqLevel $r, array $data) => Aksi::modal(app(SimpanLevelBtq::class), ['id' => $r->id, 'unit_id' => $r->unit_id, ...$data])),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageBtqLevel::route('/')];
    }
}
