<?php

namespace App\Filament\Resources\Penjualan;

use App\Enums\StatusDokumen;
use App\Filament\Pages\Keuangan\KasirKoperasi;
use App\Filament\Resources\Penjualan\Pages\ManagePenjualan;
use App\Filament\Support\Aksi;
use App\Filament\Support\AksiKeuangan;
use App\Filament\Support\GrupNavigasi;
use App\Models\Outlet;
use App\Models\Penjualan;
use App\Support\FeatureFlags;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Riwayat transaksi kasir koperasi & laundry per outlet (laporan harian), dengan ringkasan total di kaki tabel.
 */
class PenjualanResource extends Resource
{
    protected static ?string $model = Penjualan::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedReceiptRefund;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Keuangan;

    protected static ?string $navigationLabel = 'Transaksi Koperasi';

    protected static ?string $modelLabel = 'transaksi koperasi';

    protected static ?string $pluralModelLabel = 'Transaksi Koperasi';

    protected static ?string $slug = 'keuangan/koperasi-transaksi';

    protected static ?int $navigationSort = 63;

    public static function canAccess(): bool
    {
        return app(FeatureFlags::class)->enabled('koperasi') && parent::canAccess();
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['outlet', 'santri', 'pegawai.user', 'kasir']))
            ->emptyStateIcon(Heroicon::OutlinedReceiptRefund)
            ->emptyStateHeading('Belum ada transaksi')
            ->columns([
                TextColumn::make('nomor')->label('Nomor')->fontFamily('mono')->searchable(),
                TextColumn::make('tanggal')->label('Tanggal')->date('d/m/Y')->sortable(),
                TextColumn::make('outlet.nama')->label('Outlet'),
                TextColumn::make('pembeli')->label('Pembeli')->state(fn (Penjualan $r): ?string => $r->santri->nama ?? $r->pegawai?->nama())->placeholder('Umum'),
                TextColumn::make('metode')->label('Bayar')->badge()->color('gray')->formatStateUsing(fn (string $state): string => Penjualan::labelMetode($state)),
                AksiKeuangan::kolomRupiah('total', 'Total'),
                TextColumn::make('kasir.name')->label('Kasir')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('status')->label('Status')->badge(),
            ])
            ->filters([
                SelectFilter::make('outlet_id')->label('Outlet')->options(fn (): array => Outlet::query()->pluck('nama', 'id')->all()),
                SelectFilter::make('metode')->label('Bayar')->options(fn (): array => array_map(Penjualan::labelMetode(...), array_combine(array_keys(Penjualan::METODE), array_keys(Penjualan::METODE)))),
                Filter::make('hari_ini')->label('Hari ini')->query(fn (Builder $query) => $query->whereDate('tanggal', today()))->default(),
            ])
            ->headerActions([
                Action::make('kasir')->label('Buka kasir')->icon(Heroicon::OutlinedShoppingCart)
                    ->visible(fn (): bool => Aksi::bisa('koperasi.kasir'))->url(fn (): string => KasirKoperasi::getUrl()),
            ])
            ->recordActions([
                Action::make('struk')->label('Struk')->icon(Heroicon::OutlinedPrinter)->color('gray')
                    ->url(fn (Penjualan $r): string => route('filament.admin.koperasi.struk', ['penjualan' => $r->id]), shouldOpenInNewTab: true),
                AksiKeuangan::ajukanVoid('penjualan', fn (Penjualan $r): bool => $r->status === StatusDokumen::Selesai, 'Batalkan'),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManagePenjualan::route('/')];
    }
}
