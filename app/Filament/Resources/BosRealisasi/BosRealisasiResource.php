<?php

namespace App\Filament\Resources\BosRealisasi;

use App\Accounting\DanaBos;
use App\Actions\Keuangan\CatatRealisasiBos;
use App\Enums\StatusDokumen;
use App\Filament\Resources\BosRealisasi\Pages\ManageBosRealisasi;
use App\Filament\Support\Aksi;
use App\Filament\Support\AksiKeuangan;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\PilihanKeuangan;
use App\Models\AnggaranBaris;
use App\Models\BosRealisasi;
use App\Support\FeatureFlags;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Realisasi belanja Dana BOS terhadap RKAS yang disahkan (⚙ bos, D-088); batas honor ditegakkan di Action.
 */
class BosRealisasiResource extends Resource
{
    protected static ?string $model = BosRealisasi::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingLibrary;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Keuangan;

    protected static ?string $navigationLabel = 'Dana BOS';

    protected static ?string $modelLabel = 'realisasi BOS';

    protected static ?string $pluralModelLabel = 'Dana BOS';

    protected static ?string $slug = 'keuangan/dana-bos';

    protected static ?int $navigationSort = 56;

    public static function canAccess(): bool
    {
        return app(FeatureFlags::class)->enabled('bos') && parent::canAccess();
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->emptyStateIcon(Heroicon::OutlinedBuildingLibrary)
            ->emptyStateHeading('Belum ada realisasi BOS')
            ->emptyStateDescription('Sahkan RKAS BOS terlebih dahulu, lalu catat setiap belanja di sini.')
            ->columns([
                TextColumn::make('nomor')->label('Nomor')->fontFamily('mono')->searchable(),
                TextColumn::make('tanggal')->label('Tanggal')->date('d/m/Y')->sortable(),
                TextColumn::make('komponen_bos')->label('Komponen')->formatStateUsing(fn (string $state): string => DanaBos::KOMPONEN[$state] ?? $state)->wrap(),
                TextColumn::make('uraian')->label('Uraian')->wrap()->limit(60)->searchable(),
                AksiKeuangan::kolomRupiah('jumlah', 'Jumlah'),
                TextColumn::make('status')->label('Status')->badge(),
            ])
            ->filters([SelectFilter::make('komponen_bos')->label('Komponen')->options(DanaBos::KOMPONEN)])
            ->headerActions([
                Action::make('catat')->label('Catat belanja BOS')->icon(Heroicon::OutlinedPlus)
                    ->visible(fn (): bool => Aksi::bisa('bos.kelola'))
                    ->schema([Grid::make(2)->schema([
                        Select::make('anggaran_baris_id')->label('Baris RKAS')->searchable()->required()->columnSpanFull()
                            ->options(fn (): array => AnggaranBaris::query()->whereHas('anggaran', fn ($q) => $q->withoutGlobalScopes()
                                ->where('jenis', 'rkas_bos')->where('status', StatusDokumen::Disahkan->value))->get()
                                ->mapWithKeys(fn (AnggaranBaris $b): array => [$b->id => (DanaBos::KOMPONEN[$b->komponen_bos] ?? $b->komponen_bos).' — '.$b->uraian])->all()),
                        TextInput::make('uraian')->label('Uraian')->required()->minLength(3)->maxLength(255)->columnSpanFull(),
                        PilihanKeuangan::rupiah('jumlah')->required()->minValue(1),
                        Select::make('akun_kas_id')->label('Dibayar dari')->options(fn (): array => PilihanKeuangan::kasBank()),
                        DatePicker::make('tanggal')->label('Tanggal')->default(now()->toDateString())->maxDate(now())->native(false)->displayFormat('d/m/Y'),
                        TextInput::make('no_bukti')->label('No. bukti')->maxLength(60),
                    ])])
                    ->action(fn (array $data) => Aksi::modal(app(CatatRealisasiBos::class), [...Aksi::polos($data), 'jumlah' => (int) $data['jumlah']])),
            ])
            ->recordActions([
                AksiKeuangan::ajukanVoid('bos_realisasi', fn (BosRealisasi $r): bool => $r->status === 'aktif', 'Batalkan'),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageBosRealisasi::route('/')];
    }
}
