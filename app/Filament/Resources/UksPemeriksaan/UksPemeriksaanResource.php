<?php

namespace App\Filament\Resources\UksPemeriksaan;

use App\Actions\Uks\CatatPemeriksaanUks;
use App\Filament\Resources\UksPemeriksaan\Pages\ManageUksPemeriksaan;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\Pilihan;
use App\Models\UksPemeriksaan;
use App\Support\Pembinaan\Imt;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** Pemeriksaan kesehatan berkala: TB/BB/IMT, gigi, mata (SPEC §6.7 UKS). */
class UksPemeriksaanResource extends Resource
{
    protected static ?string $model = UksPemeriksaan::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Pembinaan;

    protected static ?string $navigationParentItem = 'UKS';

    protected static ?string $navigationLabel = 'Pemeriksaan Berkala';

    protected static ?string $modelLabel = 'pemeriksaan';

    protected static ?string $pluralModelLabel = 'Pemeriksaan Berkala';

    protected static ?string $slug = 'pemeriksaan-uks';

    protected static ?int $navigationSort = 81;

    public static function table(Table $table): Table
    {
        return $table
            ->emptyStateIcon(Heroicon::OutlinedClipboardDocumentList)
            ->emptyStateHeading('Belum ada pemeriksaan berkala')
            ->emptyStateDescription('Catat tinggi, berat, gigi, dan mata santri; IMT dihitung otomatis.')
            ->defaultSort('tanggal', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with('santri.kelas'))
            ->columns([
                TextColumn::make('santri.nama')->label(istilah('santri'))->searchable()->description(fn (UksPemeriksaan $r): string => $r->santri->kelas->nama ?? ''),
                TextColumn::make('tanggal')->label('Tanggal')->date('d/m/Y')->sortable(),
                TextColumn::make('tinggi_cm')->label('TB (cm)')->alignEnd()->numeric(1)->placeholder('—'),
                TextColumn::make('berat_kg')->label('BB (kg)')->alignEnd()->numeric(1)->placeholder('—'),
                TextColumn::make('imt')->label('IMT')->alignEnd()->numeric(1)->placeholder('—'),
                TextColumn::make('kategori_imt')->label('Status gizi')->badge()
                    ->formatStateUsing(fn (?string $state): string => Imt::label($state))
                    ->color(fn (?string $state): string => ['ok' => 'success', 'warn' => 'warning', 'danger' => 'danger'][Imt::lampu($state)] ?? 'gray')
                    ->icon(fn (?string $state): Heroicon => match (Imt::lampu($state)) {
                        'ok' => Heroicon::OutlinedCheckCircle, 'warn' => Heroicon::OutlinedExclamationCircle, 'danger' => Heroicon::OutlinedExclamationTriangle, default => Heroicon::OutlinedMinusCircle
                    })
                    ->placeholder('—'),
                TextColumn::make('gigi')->label('Gigi')->formatStateUsing(fn (?string $state): string => $state === 'perlu_perawatan' ? 'Perlu perawatan' : 'Baik')->placeholder('—'),
                TextColumn::make('mata')->label('Mata')->formatStateUsing(fn (?string $state): string => $state === 'perlu_rujukan' ? 'Perlu rujukan' : 'Normal')->placeholder('—')
                    ->description(fn (UksPemeriksaan $r): ?string => $r->visus),
            ])
            ->headerActions([
                Action::make('catat')->label('Catat pemeriksaan')->icon(Heroicon::OutlinedPlus)
                    ->visible(fn (): bool => Aksi::bisa('uks.catat'))
                    ->schema([
                        Pilihan::santri()->required(),
                        DatePicker::make('tanggal')->label('Tanggal')->default(now())->maxDate(now())->required(),
                        Grid::make(2)->schema([
                            TextInput::make('tinggi_cm')->label('Tinggi badan (cm)')->numeric()->minValue(80)->maxValue(220)->step(0.1),
                            TextInput::make('berat_kg')->label('Berat badan (kg)')->numeric()->minValue(15)->maxValue(200)->step(0.1),
                            Select::make('gigi')->label('Gigi')->options(['baik' => 'Baik', 'perlu_perawatan' => 'Perlu perawatan']),
                            Select::make('mata')->label('Mata')->options(['normal' => 'Normal', 'perlu_rujukan' => 'Perlu rujukan']),
                        ]),
                        TextInput::make('visus')->label('Visus')->placeholder('6/6')->maxLength(30),
                        Textarea::make('catatan_medis')->label('Catatan')->rows(2)->maxLength(1000),
                    ])
                    ->action(fn (array $data) => Aksi::modal(app(CatatPemeriksaanUks::class), Aksi::polos($data))),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageUksPemeriksaan::route('/')];
    }
}
