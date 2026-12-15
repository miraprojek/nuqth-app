<?php

namespace App\Filament\Resources\PerangkatAbsen;

use App\Actions\Absensi\PutarTokenPerangkat;
use App\Actions\Absensi\UbahStatusPerangkat;
use App\Enums\JenisPerangkat;
use App\Enums\ModePerangkat;
use App\Filament\Resources\PerangkatAbsen\Pages\ListPerangkatAbsen;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Models\PerangkatAbsen;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Perangkat absen: tablet kiosk wajah & pembaca kartu RFID (SPEC §6.4). Token/tautan aktivasi tampil sekali (D-042).
 */
class PerangkatAbsenResource extends Resource
{
    protected static ?string $model = PerangkatAbsen::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDeviceTablet;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Sdm;

    protected static ?string $navigationLabel = 'Perangkat Absen';

    protected static ?string $modelLabel = 'perangkat absen';

    protected static ?string $pluralModelLabel = 'Perangkat Absen';

    protected static ?string $slug = 'perangkat-absen';

    protected static ?int $navigationSort = 40;

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with('unit');
    }

    public static function bolehKelola(): bool
    {
        return auth()->user()?->can('perangkat.kelola') ?? false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->emptyStateIcon(Heroicon::OutlinedDeviceTablet)
            ->emptyStateHeading('Belum ada perangkat absen')
            ->emptyStateDescription('Tambahkan tablet kiosk gerbang atau pembaca RFID, lalu aktifkan dengan tautan sekali pakai.')
            ->defaultSort('nama')
            ->columns([
                TextColumn::make('nama')->label('Nama')->searchable()->description(fn (PerangkatAbsen $p): ?string => $p->keterangan),
                TextColumn::make('jenis')->label('Jenis')->badge(),
                TextColumn::make('mode')->label('Mode')->badge()->color('gray'),
                TextColumn::make('unit.nama')->label('Unit')->placeholder('Semua unit'),
                IconColumn::make('aktif')->label('Aktif')->boolean(),
                TextColumn::make('terakhir_aktif')->label('Terakhir terhubung')->since()->placeholder(fn (PerangkatAbsen $p): string => $p->kode_aktivasi_kedaluwarsa?->isFuture() ? 'Menunggu aktivasi' : 'Belum pernah'),
            ])
            ->filters([
                SelectFilter::make('jenis')->label('Jenis')->options(JenisPerangkat::class),
                SelectFilter::make('mode')->label('Mode')->options(ModePerangkat::class),
            ])
            ->recordActions([
                Action::make('putar')->label(fn (PerangkatAbsen $p): string => $p->jenis === JenisPerangkat::Kiosk ? 'Tautan aktivasi baru' : 'Ganti token')
                    ->icon(Heroicon::OutlinedKey)->color('warning')
                    ->visible(fn (): bool => self::bolehKelola())
                    ->requiresConfirmation()
                    ->modalDescription('Kredensial lama langsung tidak berlaku. Perangkat harus disetel ulang.')
                    ->action(function (PerangkatAbsen $p, ListPerangkatAbsen $livewire): void {
                        $hasil = Aksi::jalankanAtauBeritahu(app(PutarTokenPerangkat::class), ['perangkat_id' => $p->id]);
                        if ($hasil !== null && is_array($hasil->data)) {
                            $livewire->tampilkanRahasia($p->nama, $hasil->data);
                        }
                    }),
                Action::make('status')->label(fn (PerangkatAbsen $p): string => $p->aktif ? 'Nonaktifkan' : 'Aktifkan')
                    ->icon(fn (PerangkatAbsen $p): Heroicon => $p->aktif ? Heroicon::OutlinedPause : Heroicon::OutlinedPlay)
                    ->color(fn (PerangkatAbsen $p): string => $p->aktif ? 'danger' : 'success')
                    ->visible(fn (): bool => self::bolehKelola())
                    ->requiresConfirmation()
                    ->action(fn (PerangkatAbsen $p) => Aksi::jalankanAtauBeritahu(app(UbahStatusPerangkat::class), ['perangkat_id' => $p->id, 'aktif' => ! $p->aktif])),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListPerangkatAbsen::route('/')];
    }
}
