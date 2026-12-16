<?php

namespace App\Filament\Resources\TugasTambahan;

use App\Actions\Kinerja\SimpanTugasTambahan;
use App\Filament\Resources\TugasTambahan\Pages\ManageTugasTambahan;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\Pilihan;
use App\Models\TugasTambahan;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** Tugas tambahan pegawai beserta nomor SK, masa tugas & jam ekuivalen (SPEC §6.8). */
class TugasTambahanResource extends Resource
{
    protected static ?string $model = TugasTambahan::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBriefcase;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Sdm;

    protected static ?string $navigationLabel = 'Tugas Tambahan';

    protected static ?string $modelLabel = 'tugas tambahan';

    protected static ?string $pluralModelLabel = 'Tugas Tambahan';

    protected static ?string $slug = 'kinerja/tugas-tambahan';

    protected static ?int $navigationSort = 47;

    /** @return array<int, Component> */
    private static function isian(): array
    {
        return [Grid::make(2)->schema([
            Select::make('pegawai_id')->label('Pegawai')->options(fn (): array => Pilihan::pegawai(false))->searchable()->required(),
            TextInput::make('tugas')->label('Tugas')->required()->maxLength(150)->placeholder('mis. Pembina OSIS'),
            TextInput::make('nomor_sk')->label('Nomor SK')->maxLength(100),
            Select::make('unit_id')->label('Unit')->options(fn (): array => Pilihan::unit())->placeholder('Lintas unit'),
            DatePicker::make('mulai')->label('Mulai')->native(false)->displayFormat('d/m/Y')->required(),
            DatePicker::make('selesai')->label('Selesai')->native(false)->displayFormat('d/m/Y'),
            TextInput::make('jam_ekuivalen')->label('Jam ekuivalen / minggu')->numeric()->integer()->minValue(0)->maxValue(40)->default(0),
            TextInput::make('keterangan')->label('Keterangan')->maxLength(255),
        ])];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function input(array $data): array
    {
        $d = Aksi::polos($data);
        foreach (['mulai', 'selesai'] as $k) {
            if (isset($d[$k])) {
                $d[$k] = substr((string) $d[$k], 0, 10);
            }
        }

        return $d;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('mulai', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['pegawai.user', 'unit']))
            ->emptyStateIcon(Heroicon::OutlinedBriefcase)
            ->emptyStateHeading('Belum ada tugas tambahan')
            ->columns([
                TextColumn::make('pegawai.user.name')->label('Pegawai')->searchable(),
                TextColumn::make('tugas')->label('Tugas')->searchable(),
                TextColumn::make('nomor_sk')->label('SK')->placeholder('—'),
                TextColumn::make('masa')->label('Masa tugas')
                    ->state(fn (TugasTambahan $record): string => $record->mulai->format('d/m/Y').' – '.($record->selesai?->format('d/m/Y') ?? 'sekarang')),
                TextColumn::make('jam_ekuivalen')->label('Jam/minggu')->alignEnd()->extraAttributes(['class' => 'nq-angka']),
            ])
            ->headerActions([
                Action::make('tambah')->label('Tugas baru')->icon(Heroicon::OutlinedPlus)->visible(fn (): bool => Aksi::bisa('kinerja.tugas'))
                    ->schema(self::isian())->modalWidth('3xl')
                    ->action(fn (array $data) => Aksi::modal(app(SimpanTugasTambahan::class), self::input($data))),
            ])
            ->recordActions([
                Action::make('ubah')->label('Ubah')->icon(Heroicon::OutlinedPencilSquare)->color('gray')->visible(fn (): bool => Aksi::bisa('kinerja.tugas'))
                    ->fillForm(fn (TugasTambahan $record): array => ['pegawai_id' => $record->pegawai_id, 'tugas' => $record->tugas, 'nomor_sk' => $record->nomor_sk,
                        'unit_id' => $record->unit_id, 'mulai' => $record->mulai->toDateString(), 'selesai' => $record->selesai?->toDateString(),
                        'jam_ekuivalen' => $record->jam_ekuivalen, 'keterangan' => $record->keterangan])
                    ->schema(self::isian())->modalWidth('3xl')
                    ->action(fn (array $data, TugasTambahan $record) => Aksi::modal(app(SimpanTugasTambahan::class), [...self::input($data), 'tugas_tambahan_id' => $record->id])),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageTugasTambahan::route('/')];
    }
}
