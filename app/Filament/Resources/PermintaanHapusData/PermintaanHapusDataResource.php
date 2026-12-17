<?php

namespace App\Filament\Resources\PermintaanHapusData;

use App\Actions\Cms\TanganiHapusData;
use App\Enums\StatusHapusData;
use App\Filament\Resources\PermintaanHapusData\Pages\ManagePermintaanHapusData;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Models\PermintaanHapusData;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

/** Permintaan hapus data dari halaman publik /hapus-data (SPEC §11, §14). Kontak ditampilkan bermasker. */
class PermintaanHapusDataResource extends Resource
{
    protected static ?string $model = PermintaanHapusData::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldExclamation;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Sistem;

    protected static ?string $navigationLabel = 'Permintaan Hapus Data';

    protected static ?string $modelLabel = 'permintaan hapus data';

    protected static ?string $pluralModelLabel = 'Permintaan Hapus Data';

    protected static ?string $slug = 'publik/hapus-data';

    protected static ?int $navigationSort = 92;

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->emptyStateIcon(Heroicon::OutlinedShieldCheck)
            ->emptyStateHeading('Tidak ada permintaan')
            ->emptyStateDescription('Permintaan dari halaman publik /hapus-data muncul di sini.')
            ->columns([
                TextColumn::make('nomor')->label('Nomor')->searchable()->fontFamily('mono'),
                TextColumn::make('nama')->label('Nama')->searchable(),
                TextColumn::make('kontak')->label('Kontak')->formatStateUsing(fn (PermintaanHapusData $record): string => $record->kontakMasker()),
                TextColumn::make('hubungan')->label('Hubungan')->formatStateUsing(fn (string $state): string => PermintaanHapusData::HUBUNGAN[$state] ?? $state),
                TextColumn::make('status')->label('Status')->badge(),
                TextColumn::make('created_at')->label('Masuk')->dateTime('d/m/Y H:i')->extraAttributes(['class' => 'nq-angka']),
            ])
            ->filters([SelectFilter::make('status')->label('Status')->options(StatusHapusData::class)])
            ->recordActions([
                Action::make('tangani')->label('Tangani')->icon(Heroicon::OutlinedClipboardDocumentCheck)->visible(fn (): bool => Aksi::bisa('cms.privasi'))
                    ->modalDescription(fn (PermintaanHapusData $record): string => 'Alasan: '.$record->alasan)
                    ->fillForm(fn (PermintaanHapusData $record): array => ['catatan' => $record->catatan])
                    ->schema([
                        Select::make('status')->label('Status')->required()->options(collect(StatusHapusData::cases())->reject(fn (StatusHapusData $s): bool => $s === StatusHapusData::Baru)
                            ->mapWithKeys(fn (StatusHapusData $s): array => [$s->value => $s->getLabel()])->all()),
                        Textarea::make('catatan')->label('Catatan tindak lanjut (wajib bila ditolak)')->rows(3)->maxLength(1000),
                    ])
                    ->action(fn (array $data, PermintaanHapusData $record) => Aksi::modal(app(TanganiHapusData::class), [...Aksi::polos($data), 'permintaan_hapus_data_id' => $record->id])),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManagePermintaanHapusData::route('/')];
    }
}
