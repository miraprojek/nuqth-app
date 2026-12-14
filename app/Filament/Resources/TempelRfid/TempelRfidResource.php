<?php

namespace App\Filament\Resources\TempelRfid;

use App\Enums\HasilPerangkat;
use App\Filament\Resources\TempelRfid\Pages\ListTempelRfid;
use App\Filament\Support\GrupNavigasi;
use App\Models\PerangkatAbsen;
use App\Models\TempelRfid;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** Riwayat tempel kartu RFID (log perangkat, hanya baca). */
class TempelRfidResource extends Resource
{
    protected static ?string $model = TempelRfid::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSignal;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Sdm;

    protected static ?string $navigationLabel = 'Riwayat Tempel';

    protected static ?string $modelLabel = 'tempel kartu';

    protected static ?string $pluralModelLabel = 'Riwayat Tempel Kartu';

    protected static ?string $slug = 'riwayat-tempel';

    protected static ?int $navigationSort = 42;

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['santri', 'pegawai', 'perangkat' => fn ($q) => $q->withoutGlobalScopes()]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('waktu', 'desc')
            ->columns([
                TextColumn::make('waktu')->label('Waktu')->dateTime('d/m H.i.s')->sortable(),
                TextColumn::make('uid')->label('UID')->fontFamily('mono')->searchable(),
                TextColumn::make('pemilik_id')->label('Pemilik')
                    ->formatStateUsing(fn (TempelRfid $t): string => $t->namaOrang())
                    ->placeholder('Tidak dikenal'),
                TextColumn::make('perangkat.nama')->label('Perangkat'),
                TextColumn::make('hasil')->label('Hasil')->badge()
                    ->color(fn (TempelRfid $t): string => $t->hasil->berhasil() ? 'success' : ($t->hasil === HasilPerangkat::SudahTercatat ? 'gray' : 'danger'))
                    ->description(fn (TempelRfid $t): ?string => $t->alasan),
            ])
            ->filters([
                SelectFilter::make('hasil')->label('Hasil')->options(HasilPerangkat::class),
                SelectFilter::make('perangkat_id')->label('Perangkat')->options(fn (): array => PerangkatAbsen::query()->orderBy('nama')->pluck('nama', 'id')->all()),
                Filter::make('hari_ini')->label('Hari ini')->query(fn (Builder $q): Builder => $q->whereDate('waktu', today())),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListTempelRfid::route('/')];
    }
}
