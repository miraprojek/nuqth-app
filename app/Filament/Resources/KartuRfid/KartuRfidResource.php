<?php

namespace App\Filament\Resources\KartuRfid;

use App\Actions\Absensi\UbahStatusKartuRfid;
use App\Enums\JenisOrang;
use App\Enums\StatusKartuRfid;
use App\Filament\Resources\KartuRfid\Pages\ListKartuRfid;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Models\KartuRfid;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** Kartu RFID santri & pegawai (SPEC §6.4). Satu kartu aktif per orang. */
class KartuRfidResource extends Resource
{
    protected static ?string $model = KartuRfid::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCreditCard;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Sdm;

    protected static ?string $navigationLabel = 'Kartu RFID';

    protected static ?string $modelLabel = 'kartu RFID';

    protected static ?string $pluralModelLabel = 'Kartu RFID';

    protected static ?string $slug = 'kartu-rfid';

    protected static ?int $navigationSort = 41;

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['santri', 'pegawai']);
    }

    public static function bolehKelola(): bool
    {
        return auth()->user()?->can('rfid.kelola') ?? false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->emptyStateIcon(Heroicon::OutlinedCreditCard)
            ->emptyStateHeading('Belum ada kartu RFID')
            ->emptyStateDescription('Daftarkan kartu agar santri/pegawai bisa absen cukup dengan menempelkan kartu.')
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('uid')->label('UID kartu')->searchable()->fontFamily('mono')->copyable(),
                TextColumn::make('pemilik_id')->label('Pemilik')
                    ->formatStateUsing(fn (KartuRfid $k): string => $k->namaOrang())
                    ->description(fn (KartuRfid $k): string => $k->pemilik_type->getLabel()),
                TextColumn::make('status')->label('Status')->badge()->description(fn (KartuRfid $k): ?string => $k->keterangan),
                TextColumn::make('diberikan_pada')->label('Diberikan')->date('d/m/Y')->placeholder('—'),
            ])
            ->filters([
                SelectFilter::make('status')->label('Status')->options(StatusKartuRfid::class),
                SelectFilter::make('pemilik_type')->label('Jenis pemilik')->options(JenisOrang::class),
            ])
            ->recordActions([
                Action::make('status')->label('Ubah status')->icon(Heroicon::OutlinedNoSymbol)->color('warning')
                    ->visible(fn (): bool => self::bolehKelola())
                    ->fillForm(fn (KartuRfid $k): array => ['status' => $k->status->value])
                    ->schema([
                        Select::make('status')->label('Status')->options(StatusKartuRfid::class)->required()
                            ->helperText('Kartu hilang/nonaktif ditolak saat ditempel dan tercatat di riwayat.'),
                        TextInput::make('keterangan')->label('Keterangan')->maxLength(255),
                    ])
                    ->action(fn (KartuRfid $k, array $data) => Aksi::jalankanAtauBeritahu(app(UbahStatusKartuRfid::class), ['rfid_card_id' => $k->id, ...Aksi::polos($data)])),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListKartuRfid::route('/')];
    }
}
