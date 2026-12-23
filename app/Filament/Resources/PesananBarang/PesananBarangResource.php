<?php

namespace App\Filament\Resources\PesananBarang;

use App\Accounting\Rupiah;
use App\Actions\Keuangan\AjukanPembatalan;
use App\Actions\Koperasi\AjukanPo;
use App\Actions\Koperasi\BatalkanPo;
use App\Actions\Koperasi\SetujuiPo;
use App\Actions\Koperasi\SimpanPo;
use App\Actions\Koperasi\TerimaBarang;
use App\Enums\StatusKoperasi;
use App\Filament\Resources\PesananBarang\Pages\ManagePesananBarang;
use App\Filament\Support\Aksi;
use App\Filament\Support\AksiKeuangan;
use App\Filament\Support\AksiKoperasi;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\PilihanKeuangan;
use App\Models\KoperasiPo;
use App\Models\KoperasiPoItem;
use App\Models\KoperasiTerima;
use App\Models\Outlet;
use App\Models\Produk;
use App\Support\FeatureFlags;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use UnitEnum;

/** Pesanan barang (PO) koperasi: draf, persetujuan, penerimaan bertahap, dan pembatalan penerimaan (D-207). */
class PesananBarangResource extends Resource
{
    protected static ?string $model = KoperasiPo::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTruck;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Keuangan;

    protected static ?string $navigationLabel = 'Pesanan Barang';

    protected static ?string $modelLabel = 'pesanan barang';

    protected static ?string $pluralModelLabel = 'Pesanan Barang';

    protected static ?string $slug = 'keuangan/koperasi-pesanan';

    protected static ?int $navigationSort = 65;

    public static function canAccess(): bool
    {
        return app(FeatureFlags::class)->enabled('koperasi') && parent::canAccess();
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['outlet', 'vendor', 'item', 'terima'])->withSum('item', 'qty_pesan')->withSum('item', 'qty_terima'))
            ->emptyStateIcon(Heroicon::OutlinedTruck)
            ->emptyStateHeading('Belum ada pesanan barang')
            ->emptyStateDescription('Buat pesanan ke vendor, lalu catat barang yang datang di sini.')
            ->columns([
                TextColumn::make('nomor')->label('Nomor')->fontFamily('mono')->searchable()->description(fn (KoperasiPo $r): string => $r->tanggal->format('d/m/Y')),
                TextColumn::make('vendor.nama')->label('Vendor')->searchable()->description(fn (KoperasiPo $r): string => $r->outlet->nama),
                TextColumn::make('item_sum_qty_terima')->label('Diterima')->alignEnd()->extraAttributes(['class' => 'nq-ku-uang'])
                    ->state(fn (KoperasiPo $r): string => (int) $r->getAttribute('item_sum_qty_terima').' / '.(int) $r->getAttribute('item_sum_qty_pesan')),
                AksiKeuangan::kolomRupiah('total', 'Total'),
                TextColumn::make('perkiraan_datang')->label('Perkiraan datang')->date('d/m/Y')->placeholder('—')->toggleable(),
                TextColumn::make('status')->label('Status')->badge()->description(fn (KoperasiPo $r): ?string => $r->alasan === null ? null : Str::limit($r->alasan, 40)),
            ])
            ->filters([
                SelectFilter::make('status')->label('Status')->options(collect([StatusKoperasi::Draf, StatusKoperasi::Menunggu, StatusKoperasi::Dipesan, StatusKoperasi::Sebagian, StatusKoperasi::Diterima, StatusKoperasi::Ditutup, StatusKoperasi::Batal])
                    ->mapWithKeys(fn (StatusKoperasi $s): array => [$s->value => $s->getLabel()])->all()),
                SelectFilter::make('outlet_id')->label('Outlet')->options(fn (): array => self::outlet()),
            ])
            ->headerActions([
                AksiKoperasi::ekspor('po'),
                Action::make('buat')->label('Buat pesanan')->icon(Heroicon::OutlinedPlus)->modalWidth('4xl')
                    ->visible(fn (): bool => Aksi::bisa('koperasi.po'))
                    ->schema(self::formulir())
                    ->action(fn (array $data) => Aksi::modal(app(SimpanPo::class), self::polosPo($data))),
            ])
            ->recordActions([
                Action::make('ajukan')->label('Ajukan')->icon(Heroicon::OutlinedPaperAirplane)
                    ->visible(fn (KoperasiPo $r): bool => $r->status === StatusKoperasi::Draf && Aksi::bisa('koperasi.po'))
                    ->requiresConfirmation()->modalDescription('Setelah diajukan, isi pesanan tidak bisa diubah. Pesanan bernilai besar menunggu persetujuan orang lain.')
                    ->action(fn (KoperasiPo $r) => Aksi::modal(app(AjukanPo::class), ['id' => $r->id])),
                Action::make('setujui')->label('Setujui')->icon(Heroicon::OutlinedCheckBadge)->modalWidth('3xl')
                    ->visible(fn (KoperasiPo $r): bool => self::bolehPutuskan($r))
                    ->modalContent(fn (KoperasiPo $r): View => self::rincian($r))
                    ->action(fn (KoperasiPo $r) => Aksi::modal(app(SetujuiPo::class), ['id' => $r->id, 'setujui' => true])),
                Action::make('terima')->label('Terima barang')->icon(Heroicon::OutlinedInboxArrowDown)->modalWidth('3xl')
                    ->visible(fn (KoperasiPo $r): bool => in_array($r->status, [StatusKoperasi::Dipesan, StatusKoperasi::Sebagian], true) && Aksi::bisa('koperasi.po'))
                    ->fillForm(fn (KoperasiPo $r): array => ['kunci' => (string) Str::uuid(), 'tanggal' => now()->toDateString(), 'cara_bayar' => 'kas',
                        'item' => $r->item->filter(fn (KoperasiPoItem $i): bool => $i->qty_terima < $i->qty_pesan)
                            ->map(fn (KoperasiPoItem $i): array => ['id' => $i->id, 'nama' => $i->nama.' @ '.Rupiah::format($i->harga), 'sisa' => $i->qty_pesan - $i->qty_terima, 'qty' => $i->qty_pesan - $i->qty_terima])->values()->all()])
                    ->schema(self::formTerima())
                    ->modalSubmitActionLabel('Terima dan jurnal')
                    ->action(fn (KoperasiPo $r, array $data) => Aksi::modal(app(TerimaBarang::class), [...Aksi::polos([...$data, 'item' => null]), 'po_id' => $r->id,
                        'item' => array_values(array_map(fn (array $i): array => ['id' => (int) $i['id'], 'qty' => (int) $i['qty']], $data['item']))])),
                ActionGroup::make([
                    AksiKoperasi::cetak('po'),
                    Action::make('rincian')->label('Rincian')->icon(Heroicon::OutlinedEye)->modalWidth('3xl')->modalHeading(fn (KoperasiPo $r): string => 'Pesanan '.$r->nomor)
                        ->modalContent(fn (KoperasiPo $r): View => self::rincian($r))->modalSubmitAction(false)->modalCancelActionLabel('Tutup'),
                    Action::make('ubah')->label('Ubah')->icon(Heroicon::OutlinedPencilSquare)->modalWidth('4xl')
                        ->visible(fn (KoperasiPo $r): bool => $r->status === StatusKoperasi::Draf && Aksi::bisa('koperasi.po'))
                        ->fillForm(fn (KoperasiPo $r): array => [...$r->only(['outlet_id', 'vendor_id', 'catatan']), 'perkiraan_datang' => $r->perkiraan_datang?->toDateString(),
                            'item' => $r->item->map(fn (KoperasiPoItem $i): array => ['produk_id' => $i->produk_id, 'qty' => $i->qty_pesan, 'harga' => $i->harga])->all()])
                        ->schema(self::formulir())
                        ->action(fn (KoperasiPo $r, array $data) => Aksi::modal(app(SimpanPo::class), [...self::polosPo($data), 'id' => $r->id])),
                    Action::make('kembalikan')->label('Kembalikan ke draf')->icon(Heroicon::OutlinedArrowUturnLeft)
                        ->visible(fn (KoperasiPo $r): bool => self::bolehPutuskan($r))
                        ->schema([Textarea::make('alasan')->label('Yang perlu diperbaiki')->required()->minLength(5)->maxLength(255)])
                        ->action(fn (KoperasiPo $r, array $data) => Aksi::modal(app(SetujuiPo::class), ['id' => $r->id, 'setujui' => false, 'alasan' => $data['alasan']])),
                    Action::make('batalTerima')->label('Batalkan penerimaan')->icon(Heroicon::OutlinedArrowUturnLeft)->color('danger')
                        ->visible(fn (KoperasiPo $r): bool => Aksi::bisa('pembatalan.ajukan') && $r->terima->contains('status', StatusKoperasi::Diterima))
                        ->modalDescription('Stok, utang, dan jurnal dibalik setelah disetujui pejabat lain.')
                        ->schema([
                            Select::make('terima_id')->label('Penerimaan')->required()->options(fn (KoperasiPo $r): array => $r->terima->where('status', StatusKoperasi::Diterima)
                                ->mapWithKeys(fn (KoperasiTerima $t): array => [$t->id => "{$t->nomor} · {$t->tanggal->format('d/m/Y')} · ".Rupiah::format($t->total)])->all()),
                            Textarea::make('alasan')->label('Alasan pembatalan')->required()->minLength(10)->maxLength(500),
                        ])
                        ->action(fn (array $data) => Aksi::modal(app(AjukanPembatalan::class), ['subjek_type' => 'koperasi_terima', 'subjek_id' => (int) $data['terima_id'], 'alasan' => $data['alasan']])),
                    Action::make('batalkan')->label(fn (KoperasiPo $r): string => $r->status === StatusKoperasi::Sebagian ? 'Tutup sisa pesanan' : 'Batalkan pesanan')->icon(Heroicon::OutlinedXCircle)->color('danger')
                        ->visible(fn (KoperasiPo $r): bool => Aksi::bisa('koperasi.po') && in_array($r->status, [StatusKoperasi::Draf, StatusKoperasi::Menunggu, StatusKoperasi::Dipesan, StatusKoperasi::Sebagian], true))
                        ->schema([Textarea::make('alasan')->label('Alasan')->required()->minLength(5)->maxLength(255)])
                        ->action(fn (KoperasiPo $r, array $data) => Aksi::modal(app(BatalkanPo::class), ['id' => $r->id, 'alasan' => $data['alasan']])),
                ]),
            ]);
    }

    private static function bolehPutuskan(KoperasiPo $r): bool
    {
        return $r->status === StatusKoperasi::Menunggu && Aksi::bisa('koperasi.po_setujui') && ! in_array(auth()->id(), [$r->created_by, $r->updated_by, $r->diajukan_oleh], true);
    }

    /** @return array<int, string> */
    private static function outlet(): array
    {
        return Outlet::query()->where('is_aktif', true)->where('tipe', 'barang')->orderBy('nama')->pluck('nama', 'id')->all();
    }

    /** @return list<Component> */
    private static function formulir(): array
    {
        return [
            Grid::make(2)->schema([
                Select::make('outlet_id')->label('Outlet')->options(fn (): array => self::outlet())->required()->live()->disabledOn('ubah')->dehydrated(),
                Select::make('vendor_id')->label('Vendor')->options(fn (): array => PilihanKeuangan::vendor())->searchable()->required(),
                DatePicker::make('perkiraan_datang')->label('Perkiraan datang')->native(false)->displayFormat('d/m/Y')->minDate(today()),
                TextInput::make('catatan')->label('Catatan')->maxLength(255),
            ]),
            Repeater::make('item')->label('Barang')->minItems(1)->maxItems(100)->defaultItems(1)->columns(['default' => 1, 'sm' => 4])->addActionLabel('Tambah barang')->reorderable(false)->schema([
                Select::make('produk_id')->label('Produk')->required()->searchable()->distinct()->columnSpan(['sm' => 2])
                    ->options(fn (Get $get): array => Produk::query()->where('outlet_id', $get('../../outlet_id'))->where('is_aktif', true)->orderBy('nama')->get()
                        ->mapWithKeys(fn (Produk $p): array => [$p->id => "{$p->nama} (stok {$p->stok}".($p->stok <= $p->stok_minimum ? ', menipis' : '').')'])->all()),
                TextInput::make('qty')->label('Jumlah')->integer()->minValue(1)->required(),
                PilihanKeuangan::rupiah('harga', 'Harga beli')->minValue(1)->required(),
            ]),
        ];
    }

    /** @return list<Component> */
    private static function formTerima(): array
    {
        return [
            Hidden::make('kunci'),
            Repeater::make('item')->label('Barang datang')->addable(false)->deletable(false)->reorderable(false)->columns(['default' => 2, 'sm' => 4])->schema([
                Hidden::make('id'),
                TextInput::make('nama')->label('Barang')->disabled()->columnSpan(2),
                TextInput::make('sisa')->label('Sisa pesanan')->disabled(),
                TextInput::make('qty')->label('Diterima')->integer()->minValue(0)->maxValue(fn (Get $get): int => (int) $get('sisa'))->required(),
            ]),
            Grid::make(2)->schema([
                DatePicker::make('tanggal')->label('Tanggal datang')->native(false)->displayFormat('d/m/Y')->maxDate(now())->required(),
                TextInput::make('no_faktur')->label('Nomor faktur')->maxLength(60),
                Select::make('cara_bayar')->label('Pembayaran')->options(['kas' => 'Dibayar sekarang', 'utang' => 'Tempo (utang usaha)'])->required()->live(),
                Select::make('akun_kas_id')->label('Dibayar dari')->options(fn (): array => PilihanKeuangan::kasBank())->placeholder('Kas outlet')->visible(fn (Get $get): bool => $get('cara_bayar') === 'kas'),
                DatePicker::make('jatuh_tempo')->label('Jatuh tempo')->native(false)->displayFormat('d/m/Y')->required()->visible(fn (Get $get): bool => $get('cara_bayar') === 'utang'),
            ]),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function polosPo(array $data): array
    {
        return [...Aksi::polos([...$data, 'item' => null]), 'item' => array_values(array_map(fn (array $i): array => ['produk_id' => (int) $i['produk_id'], 'qty' => (int) $i['qty'], 'harga' => (int) $i['harga']], $data['item'] ?? []))];
    }

    private static function rincian(KoperasiPo $r): View
    {
        return view('filament.keuangan.pesanan-rincian', ['po' => $r->loadMissing(['item', 'terima.utang', 'pengaju', 'penyetuju', 'vendor', 'outlet'])]);
    }

    public static function getPages(): array
    {
        return ['index' => ManagePesananBarang::route('/')];
    }
}
