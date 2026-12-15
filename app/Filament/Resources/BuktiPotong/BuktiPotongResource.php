<?php

namespace App\Filament\Resources\BuktiPotong;

use App\Actions\Keuangan\SetorPajak;
use App\Enums\StatusDokumen;
use App\Filament\Resources\BuktiPotong\Pages\ManageBuktiPotong;
use App\Filament\Support\Aksi;
use App\Filament\Support\AksiKeuangan;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\PilihanKeuangan;
use App\Models\BuktiPotong;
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
use Illuminate\Support\Carbon;
use UnitEnum;

/**
 * Pusat Pajak (D-089): bukti potong PPh 21 (dari penggajian) & PPh 23 (dari pembayaran utang jasa), setor per masa.
 */
class BuktiPotongResource extends Resource
{
    protected static ?string $model = BuktiPotong::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedReceiptPercent;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Keuangan;

    protected static ?string $navigationLabel = 'Pusat Pajak';

    protected static ?string $modelLabel = 'bukti potong';

    protected static ?string $pluralModelLabel = 'Pusat Pajak';

    protected static ?string $slug = 'keuangan/pajak';

    protected static ?int $navigationSort = 57;

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->emptyStateIcon(Heroicon::OutlinedReceiptPercent)
            ->emptyStateHeading('Belum ada bukti potong')
            ->emptyStateDescription('Bukti potong terbentuk otomatis dari penggajian (PPh 21) dan pembayaran utang jasa (PPh 23).')
            ->columns([
                TextColumn::make('nomor')->label('Nomor')->fontFamily('mono')->searchable(),
                TextColumn::make('jenis')->label('Jenis')->badge()->color('gray')->formatStateUsing(fn (string $state): string => $state === 'pph21' ? 'PPh 21' : 'PPh 23'),
                TextColumn::make('masa')->label('Masa')->state(fn (BuktiPotong $r): string => sprintf('%02d/%04d', $r->bulan, $r->tahun)),
                TextColumn::make('nama_penerima')->label('Penerima')->searchable(),
                AksiKeuangan::kolomRupiah('bruto', 'Bruto'),
                TextColumn::make('tarif_bp')->label('Tarif')->alignEnd()->formatStateUsing(fn (int $state): string => rtrim(rtrim(number_format($state / 100, 2, ',', '.'), '0'), ',').'%'),
                AksiKeuangan::kolomRupiah('pph', 'PPh'),
                TextColumn::make('status')->label('Status')->badge(),
            ])
            ->filters([
                SelectFilter::make('jenis')->label('Jenis')->options(['pph21' => 'PPh 21', 'pph23' => 'PPh 23']),
                SelectFilter::make('status')->label('Status')->options(['terutang' => 'Terutang', 'disetor' => 'Disetor']),
            ])
            ->headerActions([
                Action::make('setor')->label('Setor pajak')->icon(Heroicon::OutlinedBuildingLibrary)
                    ->visible(fn (): bool => Aksi::bisa('pajak.kelola'))
                    ->modalDescription(fn (): string => 'Semua bukti potong terutang pada masa yang dipilih disetor sekaligus. Terutang saat ini: '
                        .AksiKeuangan::rp(BuktiPotong::query()->where('status', StatusDokumen::Terutang->value)->sum('pph')).'.')
                    ->schema([Grid::make(2)->schema([
                        Select::make('jenis')->label('Jenis')->options(['pph21' => 'PPh 21', 'pph23' => 'PPh 23'])->required(),
                        TextInput::make('ntpn')->label('NTPN')->maxLength(40),
                        TextInput::make('tahun')->label('Tahun masa')->integer()->default(now()->subMonthNoOverflow()->year)->required(),
                        Select::make('bulan')->label('Bulan masa')->options(fn (): array => collect(range(1, 12))->mapWithKeys(fn (int $b): array => [$b => Carbon::create(2000, $b, 1)->translatedFormat('F')])->all())->default(now()->subMonthNoOverflow()->month)->required(),
                        Select::make('akun_kas_id')->label('Dibayar dari')->options(fn (): array => PilihanKeuangan::kasBank()),
                        DatePicker::make('tanggal')->label('Tanggal setor')->default(now()->toDateString())->maxDate(now())->native(false)->displayFormat('d/m/Y'),
                    ])])
                    ->action(fn (array $data) => Aksi::modal(app(SetorPajak::class), [...Aksi::polos($data), 'tahun' => (int) $data['tahun'], 'bulan' => (int) $data['bulan']])),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageBuktiPotong::route('/')];
    }
}
