<?php

namespace App\Filament\Resources\Utang;

use App\Accounting\AntreanPersetujuan;
use App\Accounting\Rupiah;
use App\Actions\Keuangan\BayarUtang;
use App\Actions\Keuangan\CatatUtang;
use App\Enums\Dana;
use App\Enums\StatusDokumen;
use App\Enums\TipeAkun;
use App\Filament\Resources\Utang\Pages\ManageUtang;
use App\Filament\Support\Aksi;
use App\Filament\Support\AksiKeuangan;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\Pilihan;
use App\Filament\Support\PilihanKeuangan;
use App\Models\Utang;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Utang usaha ke vendor (D-085): dicatat saat faktur diterima, dibayar bertahap, PPh 23 jasa dipotong saat bayar.
 */
class UtangResource extends Resource
{
    protected static ?string $model = Utang::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentMinus;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Keuangan;

    protected static ?string $navigationLabel = 'Utang Usaha';

    protected static ?string $modelLabel = 'utang';

    protected static ?string $pluralModelLabel = 'Utang Usaha';

    protected static ?string $slug = 'keuangan/utang';

    protected static ?int $navigationSort = 45;

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with('vendor'))
            ->emptyStateIcon(Heroicon::OutlinedDocumentMinus)
            ->emptyStateHeading('Belum ada utang usaha')
            ->emptyStateDescription('Catat faktur vendor yang belum dibayar dari tombol di atas.')
            ->columns([
                TextColumn::make('nomor')->label('Nomor')->fontFamily('mono')->searchable(),
                TextColumn::make('tanggal')->label('Tanggal')->date('d/m/Y')->sortable(),
                TextColumn::make('vendor.nama')->label('Vendor')->searchable(),
                TextColumn::make('keterangan')->label('Keterangan')->wrap()->limit(50)
                    ->description(fn (Utang $r): ?string => $r->kena_pph23 ? 'Kena PPh 23' : null),
                AksiKeuangan::kolomRupiah('jumlah', 'Jumlah'),
                AksiKeuangan::kolomRupiah('terbayar', 'Terbayar'),
                TextColumn::make('jatuh_tempo')->label('Jatuh tempo')->date('d/m/Y')->sortable(),
                TextColumn::make('status')->label('Status')->badge(),
            ])
            ->filters([
                SelectFilter::make('status')->label('Status')->options(StatusDokumen::class),
                SelectFilter::make('vendor_id')->label('Vendor')->options(fn (): array => PilihanKeuangan::vendor()),
            ])
            ->headerActions([
                Action::make('catat')->label('Catat utang')->icon(Heroicon::OutlinedPlus)
                    ->visible(fn (): bool => Aksi::bisa('utang.kelola'))
                    ->modalDescription('Utang ≥ '.Rupiah::format(AntreanPersetujuan::ambang()).' menunggu persetujuan sebelum diposting.')
                    ->schema([Grid::make(2)->schema([
                        Select::make('vendor_id')->label('Vendor')->options(fn (): array => PilihanKeuangan::vendor())->searchable()->required(),
                        Select::make('unit_id')->label('Unit')->options(fn (): array => Pilihan::unit())->placeholder('Yayasan (lintas unit)'),
                        DatePicker::make('tanggal')->label('Tanggal faktur')->default(now()->toDateString())->maxDate(now())->native(false)->displayFormat('d/m/Y')->required(),
                        DatePicker::make('jatuh_tempo')->label('Jatuh tempo')->native(false)->displayFormat('d/m/Y')->required(),
                        TextInput::make('no_faktur')->label('No. faktur')->maxLength(60),
                        Select::make('akun_debit_id')->label('Untuk (beban/aset)')->options(fn (): array => PilihanKeuangan::akun([TipeAkun::Beban, TipeAkun::Aset], denganKas: false))->searchable()->required(),
                        PilihanKeuangan::rupiah('jumlah')->required()->minValue(1),
                        Select::make('dana')->label('Dana')->options(Dana::class)->placeholder('Tanpa pembatasan'),
                        TextInput::make('keterangan')->label('Keterangan')->required()->minLength(3)->maxLength(255)->columnSpanFull(),
                        Toggle::make('kena_pph23')->label('Jasa kena PPh 23 (2%)')->helperText('PPh 23 dipotong saat pembayaran dan bukti potong dibuat otomatis.'),
                    ])])
                    ->action(fn (array $data) => Aksi::modal(app(CatatUtang::class), [...Aksi::polos($data), 'jumlah' => (int) $data['jumlah'], 'kena_pph23' => (bool) ($data['kena_pph23'] ?? false)])),
            ])
            ->recordActions([
                Action::make('bayar')->label('Bayar')->icon(Heroicon::OutlinedBanknotes)
                    ->visible(fn (Utang $r): bool => Aksi::bisa('utang.bayar') && in_array($r->status, [StatusDokumen::Belum, StatusDokumen::Sebagian], true))
                    ->fillForm(fn (Utang $r): array => ['jumlah' => $r->jumlah - $r->terbayar])
                    ->schema([
                        PilihanKeuangan::rupiah('jumlah', 'Jumlah dibayar')->required()->minValue(1),
                        Select::make('akun_kas_id')->label('Dibayar dari')->options(fn (): array => PilihanKeuangan::kasBank())->required(),
                        DatePicker::make('tanggal')->label('Tanggal')->default(now()->toDateString())->maxDate(now())->native(false)->displayFormat('d/m/Y'),
                    ])
                    ->action(fn (Utang $r, array $data) => Aksi::modal(app(BayarUtang::class), [...Aksi::polos($data), 'utang_id' => $r->id, 'jumlah' => (int) $data['jumlah']])),
                AksiKeuangan::ajukanVoid('utang', fn (Utang $r): bool => $r->jurnal_id !== null && $r->status !== StatusDokumen::Batal, 'Batalkan'),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageUtang::route('/')];
    }
}
