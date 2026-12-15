<?php

namespace App\Filament\Resources\KasTransaksi;

use App\Accounting\AntreanPersetujuan;
use App\Accounting\Pembatalan;
use App\Accounting\Rupiah;
use App\Actions\Keuangan\CatatKasTransaksi;
use App\Enums\Dana;
use App\Enums\JenisKas;
use App\Enums\StatusTransaksi;
use App\Filament\Resources\KasTransaksi\Pages\ManageKasTransaksi;
use App\Filament\Support\Aksi;
use App\Filament\Support\AksiKeuangan;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\Pilihan;
use App\Filament\Support\PilihanKeuangan;
use App\Models\KasTransaksi;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Pembukuan harian kas & bank (SPEC §9): kas masuk/keluar, setor/tarik bank (mutasi antar kas).
 * Nominal ≥ ambang (pengaturan, bawaan Rp5.000.000) masuk antrean persetujuan sebelum diposting.
 */
class KasTransaksiResource extends Resource
{
    protected static ?string $model = KasTransaksi::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedWallet;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Keuangan;

    protected static ?string $navigationLabel = 'Kas & Bank';

    protected static ?string $modelLabel = 'transaksi kas';

    protected static ?string $pluralModelLabel = 'Kas & Bank';

    protected static ?string $slug = 'keuangan/kas-bank';

    protected static ?int $navigationSort = 40;

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['akunKas', 'akunLawan', 'vendor']))
            ->emptyStateIcon(Heroicon::OutlinedWallet)
            ->emptyStateHeading('Belum ada transaksi kas')
            ->emptyStateDescription('Catat kas masuk, kas keluar, atau setor/tarik bank dari tombol di atas.')
            ->columns([
                TextColumn::make('nomor')->label('Nomor')->fontFamily('mono')->searchable(),
                TextColumn::make('tanggal')->label('Tanggal')->date('d/m/Y')->sortable(),
                TextColumn::make('jenis')->label('Jenis')->badge()->color('gray'),
                TextColumn::make('keterangan')->label('Keterangan')->wrap()->limit(60)->searchable()
                    ->description(fn (KasTransaksi $r): string => $r->jenis === JenisKas::Mutasi
                        ? "{$r->akunKas->nama} → {$r->akunLawan->nama}"
                        : ($r->jenis === JenisKas::Masuk ? "{$r->akunLawan->nama} → {$r->akunKas->nama}" : "{$r->akunKas->nama} → {$r->akunLawan->nama}").($r->vendor ? " · {$r->vendor->nama}" : '')),
                AksiKeuangan::kolomRupiah('jumlah', 'Jumlah'),
                TextColumn::make('status')->label('Status')->badge(),
            ])
            ->filters([
                SelectFilter::make('jenis')->label('Jenis')->options(JenisKas::class),
                SelectFilter::make('status')->label('Status')->options(StatusTransaksi::class),
                SelectFilter::make('akun_kas_id')->label('Kas/bank')->options(fn (): array => PilihanKeuangan::kasBank()),
            ])
            ->headerActions([
                ActionGroup::make([
                    self::aksiCatat(JenisKas::Masuk, 'Kas masuk', Heroicon::OutlinedArrowDownTray),
                    self::aksiCatat(JenisKas::Keluar, 'Kas keluar', Heroicon::OutlinedArrowUpTray),
                    self::aksiCatat(JenisKas::Mutasi, 'Setor/tarik bank (mutasi)', Heroicon::OutlinedArrowsRightLeft),
                ])->label('Catat transaksi')->icon(Heroicon::OutlinedPlus)->button()
                    ->visible(fn (): bool => Aksi::bisa('kas.catat')),
            ])
            ->recordActions([
                AksiKeuangan::ajukanVoid(Pembatalan::KAS, fn (KasTransaksi $r): bool => $r->status === StatusTransaksi::Posted, 'Batalkan'),
            ]);
    }

    public static function aksiCatat(JenisKas $jenis, string $label, Heroicon $ikon): Action
    {
        $mutasi = $jenis === JenisKas::Mutasi;

        return Action::make('catat_'.$jenis->value)->label($label)->icon($ikon)
            ->modalHeading($label)
            ->modalDescription('Transaksi ≥ '.Rupiah::format(AntreanPersetujuan::ambang()).' menunggu persetujuan sebelum diposting. Transaksi terposting tidak dapat diedit.')
            ->schema([Grid::make(2)->schema([
                DatePicker::make('tanggal')->label('Tanggal')->default(now()->toDateString())->maxDate(now())->native(false)->displayFormat('d/m/Y'),
                Select::make('unit_id')->label('Unit')->options(fn (): array => Pilihan::unit())->placeholder('Yayasan (lintas unit)'),
                Select::make('akun_kas_id')->label($mutasi ? 'Dari kas/bank' : ($jenis === JenisKas::Masuk ? 'Masuk ke kas/bank' : 'Dibayar dari kas/bank'))
                    ->options(fn (): array => PilihanKeuangan::kasBank())->required(),
                Select::make('akun_lawan_id')->label($mutasi ? 'Ke kas/bank' : ($jenis === JenisKas::Masuk ? 'Sumber (akun pendapatan/lainnya)' : 'Untuk (akun beban/aset/utang)'))
                    ->options(fn (): array => $mutasi ? PilihanKeuangan::kasBank() : PilihanKeuangan::akun(denganKas: false))->searchable()->required(),
                PilihanKeuangan::rupiah('jumlah')->required()->minValue(1),
                Select::make('dana')->label('Dana')->options(Dana::class)->placeholder('Tanpa pembatasan')->visible(! $mutasi),
                TextInput::make('keterangan')->label('Keterangan')->required()->minLength(3)->maxLength(255)->columnSpanFull(),
                TextInput::make('no_bukti')->label('No. bukti/nota')->maxLength(60),
                Select::make('vendor_id')->label('Vendor')->options(fn (): array => PilihanKeuangan::vendor())->searchable()->visible($jenis === JenisKas::Keluar),
            ])])
            ->action(fn (array $data) => Aksi::modal(app(CatatKasTransaksi::class), [...Aksi::polos($data), 'jenis' => $jenis->value, 'jumlah' => (int) $data['jumlah']]));
    }

    public static function getPages(): array
    {
        return ['index' => ManageKasTransaksi::route('/')];
    }
}
