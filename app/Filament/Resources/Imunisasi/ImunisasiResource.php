<?php

namespace App\Filament\Resources\Imunisasi;

use App\Actions\Uks\CatatImunisasi;
use App\Filament\Resources\Imunisasi\Pages\ManageImunisasi;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\Pilihan;
use App\Models\Imunisasi;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** Riwayat imunisasi santri (BIAS, HPV, dsb.); pencatatan massal per kegiatan. */
class ImunisasiResource extends Resource
{
    protected static ?string $model = Imunisasi::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBeaker;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Pembinaan;

    protected static ?string $navigationParentItem = 'UKS';

    protected static ?string $navigationLabel = 'Imunisasi';

    protected static ?string $modelLabel = 'imunisasi';

    protected static ?string $pluralModelLabel = 'Imunisasi';

    protected static ?string $slug = 'imunisasi';

    protected static ?int $navigationSort = 82;

    public static function table(Table $table): Table
    {
        $jenis = array_combine(Imunisasi::JENIS, Imunisasi::JENIS);

        return $table
            ->emptyStateIcon(Heroicon::OutlinedBeaker)
            ->emptyStateHeading('Belum ada riwayat imunisasi')
            ->emptyStateDescription('Catat imunisasi per kegiatan untuk banyak santri sekaligus.')
            ->defaultSort('tanggal', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with('santri.kelas'))
            ->columns([
                TextColumn::make('santri.nama')->label(istilah('santri'))->searchable()->description(fn (Imunisasi $r): string => $r->santri->kelas->nama ?? ''),
                TextColumn::make('jenis')->label('Jenis')->badge()->color('info'),
                TextColumn::make('dosis')->label('Dosis ke-')->alignEnd(),
                TextColumn::make('tanggal')->label('Tanggal')->date('d/m/Y')->sortable(),
                TextColumn::make('pelaksana')->label('Pelaksana')->placeholder('—'),
            ])
            ->filters([SelectFilter::make('jenis')->label('Jenis')->options($jenis)])
            ->headerActions([
                Action::make('catat')->label('Catat imunisasi')->icon(Heroicon::OutlinedPlus)
                    ->visible(fn (): bool => Aksi::bisa('uks.catat'))
                    ->schema([
                        Pilihan::santri('santri_ids', true)->required(),
                        Select::make('jenis')->label('Jenis imunisasi')->options($jenis)->required(),
                        TextInput::make('dosis')->label('Dosis ke-')->numeric()->minValue(1)->maxValue(5)->default(1),
                        DatePicker::make('tanggal')->label('Tanggal')->default(now())->maxDate(now())->required(),
                        TextInput::make('pelaksana')->label('Pelaksana')->placeholder('Puskesmas …')->maxLength(150),
                        TextInput::make('catatan')->label('Catatan')->maxLength(255),
                    ])
                    ->action(fn (array $data) => Aksi::modal(app(CatatImunisasi::class), Aksi::polos([...$data, 'santri_ids' => array_map('intval', $data['santri_ids'] ?? [])]))),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageImunisasi::route('/')];
    }
}
