<?php

namespace App\Filament\Resources\StockOpname;

use App\Accounting\Rupiah;
use App\Actions\Koperasi\MulaiOpname;
use App\Enums\StatusKoperasi;
use App\Filament\Resources\StockOpname\Pages\HitungOpname;
use App\Filament\Resources\StockOpname\Pages\ManageStockOpname;
use App\Filament\Support\Aksi;
use App\Filament\Support\AksiKoperasi;
use App\Filament\Support\GrupNavigasi;
use App\Models\KoperasiOpname;
use App\Models\Outlet;
use App\Support\FeatureFlags;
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

/** Sesi stock opname koperasi: hitung, ajukan, sahkan oleh orang lain (D-208). */
class StockOpnameResource extends Resource
{
    protected static ?string $model = KoperasiOpname::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentCheck;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Keuangan;

    protected static ?string $navigationLabel = 'Stock Opname';

    protected static ?string $modelLabel = 'stock opname';

    protected static ?string $pluralModelLabel = 'Stock Opname';

    protected static ?string $slug = 'keuangan/koperasi-opname';

    protected static ?int $navigationSort = 66;

    public static function canAccess(): bool
    {
        return app(FeatureFlags::class)->enabled('koperasi') && parent::canAccess();
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['outlet', 'pengesah'])->withCount('item'))
            ->recordUrl(fn (KoperasiOpname $r): string => self::getUrl('hitung', ['record' => $r]))
            ->emptyStateIcon(Heroicon::OutlinedClipboardDocumentCheck)
            ->emptyStateHeading('Belum ada stock opname')
            ->emptyStateDescription('Mulai opname saat kasir tutup supaya stok tidak berubah selama dihitung.')
            ->columns([
                TextColumn::make('nomor')->label('Nomor')->fontFamily('mono')->searchable()->description(fn (KoperasiOpname $r): string => $r->outlet->nama),
                TextColumn::make('tanggal')->label('Tanggal')->date('d/m/Y')->sortable(),
                TextColumn::make('item_count')->label('Dihitung')->alignEnd()->suffix(' barang')->extraAttributes(['class' => 'nq-ku-uang']),
                TextColumn::make('nilai_selisih')->label('Nilai selisih')->placeholder('—')->alignEnd()->extraAttributes(['class' => 'nq-ku-uang'])
                    ->formatStateUsing(fn (int $state): string => $state === 0 ? 'Cocok' : ($state < 0 ? 'Kurang ' : 'Lebih ').Rupiah::format(abs($state))),
                TextColumn::make('status')->label('Status')->badge()->description(fn (KoperasiOpname $r): ?string => $r->pengesah?->name),
            ])
            ->filters([SelectFilter::make('outlet_id')->label('Outlet')->options(fn (): array => self::outlet())])
            ->headerActions([
                AksiKoperasi::ekspor('opname'),
                Action::make('mulai')->label('Mulai opname')->icon(Heroicon::OutlinedPlus)
                    ->visible(fn (): bool => Aksi::bisa('koperasi.opname'))
                    ->schema([Select::make('outlet_id')->label('Outlet')->options(fn (): array => self::outlet())->required(), TextInput::make('catatan')->label('Catatan')->maxLength(255)])
                    ->action(function (array $data, ManageStockOpname $livewire): void {
                        $hasil = Aksi::modal(app(MulaiOpname::class), Aksi::polos($data));
                        $livewire->redirect(self::getUrl('hitung', ['record' => $hasil->data['id']]));
                    }),
            ])
            ->recordActions([
                AksiKoperasi::cetak('opname'),
                Action::make('buka')->label(fn (KoperasiOpname $r): string => $r->status === StatusKoperasi::Hitung ? 'Hitung' : 'Lihat')->icon(Heroicon::OutlinedClipboardDocumentList)
                    ->url(fn (KoperasiOpname $r): string => self::getUrl('hitung', ['record' => $r])),
            ]);
    }

    /** @return array<int, string> */
    private static function outlet(): array
    {
        return Outlet::query()->where('is_aktif', true)->where('tipe', 'barang')->orderBy('nama')->pluck('nama', 'id')->all();
    }

    public static function getPages(): array
    {
        return ['index' => ManageStockOpname::route('/'), 'hitung' => HitungOpname::route('/{record}')];
    }
}
