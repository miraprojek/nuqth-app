<?php

namespace App\Filament\Resources\Produk;

use App\Actions\Koperasi\BeliStok;
use App\Actions\Koperasi\OpnameStok;
use App\Actions\Koperasi\SimpanOutlet;
use App\Actions\Koperasi\SimpanProduk;
use App\Enums\TipeAkun;
use App\Filament\Resources\Produk\Pages\ManageProduk;
use App\Filament\Support\Aksi;
use App\Filament\Support\AksiKeuangan;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\Pilihan;
use App\Filament\Support\PilihanKeuangan;
use App\Models\Outlet;
use App\Models\Produk;
use App\Support\FeatureFlags;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Outlet & produk koperasi/laundry (⚙ koperasi, D-091): barang berstok (HPP rata-rata, opname), jasa tanpa stok.
 */
class ProdukResource extends Resource
{
    protected static ?string $model = Produk::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCube;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Keuangan;

    protected static ?string $navigationLabel = 'Produk & Outlet Koperasi';

    protected static ?string $modelLabel = 'produk';

    protected static ?string $pluralModelLabel = 'Produk & Outlet Koperasi';

    protected static ?string $slug = 'keuangan/koperasi-produk';

    protected static ?int $navigationSort = 61;

    public static function canAccess(): bool
    {
        return app(FeatureFlags::class)->enabled('koperasi') && parent::canAccess();
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('nama')
            ->modifyQueryUsing(fn (Builder $query) => $query->with('outlet'))
            ->emptyStateIcon(Heroicon::OutlinedCube)
            ->emptyStateHeading('Belum ada produk')
            ->emptyStateDescription('Buat outlet (koperasi barang atau laundry jasa), lalu tambahkan produknya.')
            ->columns([
                TextColumn::make('outlet.nama')->label('Outlet')->description(fn (Produk $r): string => $r->outlet?->tipe === 'barang' ? 'Barang' : 'Jasa'),
                TextColumn::make('kode')->label('Kode')->fontFamily('mono')->searchable(),
                TextColumn::make('nama')->label('Nama')->searchable(),
                AksiKeuangan::kolomRupiah('harga_jual', 'Harga jual'),
                AksiKeuangan::kolomRupiah('harga_pokok', 'HPP'),
                TextColumn::make('stok')->label('Stok')->alignEnd()->extraAttributes(['class' => 'nq-ku-uang'])
                    ->formatStateUsing(fn (int $state, Produk $r): string => $r->outlet?->tipe === 'barang' ? ($state === 0 ? '✕ Habis' : $state.' '.$r->satuan) : '—'),
                IconColumn::make('is_aktif')->label('Aktif')->boolean(),
            ])
            ->filters([SelectFilter::make('outlet_id')->label('Outlet')->options(fn (): array => Outlet::query()->pluck('nama', 'id')->all())])
            ->headerActions([
                Action::make('outlet')->label('Tambah outlet')->icon(Heroicon::OutlinedBuildingStorefront)->color('gray')
                    ->visible(fn (): bool => Aksi::bisa('koperasi.kelola'))
                    ->schema([Grid::make(2)->schema([
                        TextInput::make('kode')->label('Kode')->required()->maxLength(20)->helperText('Awalan nomor transaksi, mis. KOP, LDR.'),
                        TextInput::make('nama')->label('Nama outlet')->required()->maxLength(120),
                        Select::make('tipe')->label('Tipe')->options(['barang' => 'Barang (berstok)', 'jasa' => 'Jasa (laundry, dll.)'])->required(),
                        Select::make('unit_id')->label('Unit')->options(fn (): array => Pilihan::unit())->placeholder('Lintas unit'),
                        Select::make('akun_kas_id')->label('Kas outlet')->options(fn (): array => PilihanKeuangan::kasBank())->required(),
                    ])])
                    ->action(fn (array $data) => Aksi::modal(app(SimpanOutlet::class), Aksi::polos($data))),
                Action::make('produk')->label('Tambah produk')->icon(Heroicon::OutlinedPlus)
                    ->visible(fn (): bool => Aksi::bisa('koperasi.kelola'))
                    ->schema(self::formulir())
                    ->action(fn (array $data) => Aksi::modal(app(SimpanProduk::class), [...Aksi::polos($data), 'harga_jual' => (int) $data['harga_jual']])),
            ])
            ->recordActions([
                Action::make('beli')->label('Beli stok')->icon(Heroicon::OutlinedTruck)
                    ->visible(fn (Produk $r): bool => Aksi::bisa('koperasi.kelola') && $r->outlet?->tipe === 'barang')
                    ->schema([Grid::make(2)->schema([
                        TextInput::make('qty')->label('Jumlah')->integer()->minValue(1)->required(),
                        PilihanKeuangan::rupiah('harga_satuan', 'Harga beli satuan')->required()->minValue(1),
                        Select::make('akun_kredit_id')->label('Dibayar dari / utang')->options(fn (): array => PilihanKeuangan::kasBank() + PilihanKeuangan::akun([TipeAkun::Liabilitas]))
                            ->placeholder('Kas outlet')->columnSpanFull(),
                        TextInput::make('keterangan')->label('Keterangan')->maxLength(255)->columnSpanFull(),
                    ])])
                    ->action(fn (Produk $r, array $data) => Aksi::modal(app(BeliStok::class), [...Aksi::polos($data), 'produk_id' => $r->id, 'qty' => (int) $data['qty'], 'harga_satuan' => (int) $data['harga_satuan']])),
                Action::make('opname')->label('Opname')->icon(Heroicon::OutlinedClipboardDocumentCheck)->color('gray')
                    ->visible(fn (Produk $r): bool => Aksi::bisa('koperasi.kelola') && $r->outlet?->tipe === 'barang')
                    ->fillForm(fn (Produk $r): array => ['stok_fisik' => $r->stok])
                    ->modalDescription(fn (Produk $r): string => "Stok buku: {$r->stok} {$r->satuan}. Selisih dinilai dengan HPP dan dijurnal ke Beban Selisih Persediaan.")
                    ->schema([TextInput::make('stok_fisik')->label('Hitung fisik')->integer()->minValue(0)->required(), TextInput::make('keterangan')->label('Keterangan')->maxLength(255)])
                    ->action(fn (Produk $r, array $data) => Aksi::modal(app(OpnameStok::class), [...Aksi::polos($data), 'produk_id' => $r->id, 'stok_fisik' => (int) $data['stok_fisik']])),
                Action::make('ubah')->label('Ubah')->icon(Heroicon::OutlinedPencilSquare)->color('gray')
                    ->visible(fn (): bool => Aksi::bisa('koperasi.kelola'))
                    ->fillForm(fn (Produk $r): array => $r->only(['outlet_id', 'kode', 'nama', 'satuan', 'harga_jual', 'is_aktif']))
                    ->schema(self::formulir())
                    ->action(fn (Produk $r, array $data) => Aksi::modal(app(SimpanProduk::class), [...Aksi::polos($data), 'id' => $r->id, 'harga_jual' => (int) $data['harga_jual'], 'is_aktif' => (bool) ($data['is_aktif'] ?? false)])),
            ]);
    }

    /** @return list<Grid> */
    private static function formulir(): array
    {
        return [Grid::make(2)->schema([
            Select::make('outlet_id')->label('Outlet')->options(fn (): array => Outlet::query()->where('is_aktif', true)->pluck('nama', 'id')->all())->required(),
            TextInput::make('kode')->label('Kode/barcode')->required()->maxLength(40),
            TextInput::make('nama')->label('Nama')->required()->maxLength(150),
            TextInput::make('satuan')->label('Satuan')->default('pcs')->maxLength(20),
            PilihanKeuangan::rupiah('harga_jual', 'Harga jual')->required()->minValue(0),
            Toggle::make('is_aktif')->label('Aktif')->default(true),
        ])];
    }

    public static function getPages(): array
    {
        return ['index' => ManageProduk::route('/')];
    }
}
