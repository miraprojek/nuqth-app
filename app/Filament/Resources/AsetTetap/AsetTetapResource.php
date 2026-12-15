<?php

namespace App\Filament\Resources\AsetTetap;

use App\Accounting\Rupiah;
use App\Actions\Keuangan\CatatAsetTetap;
use App\Actions\Keuangan\SusutkanAsetBulanan;
use App\Enums\Dana;
use App\Enums\StatusDokumen;
use App\Filament\Resources\AsetTetap\Pages\ManageAsetTetap;
use App\Filament\Support\Aksi;
use App\Filament\Support\AksiKeuangan;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\Pilihan;
use App\Filament\Support\PilihanKeuangan;
use App\Models\AsetTetap;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Carbon;
use UnitEnum;

/**
 * Aset tetap & penyusutan garis lurus otomatis tiap tanggal 1 (D-086). Tombol "Susutkan" untuk menyusul manual.
 */
class AsetTetapResource extends Resource
{
    protected static ?string $model = AsetTetap::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingOffice2;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Keuangan;

    protected static ?string $navigationLabel = 'Aset Tetap';

    protected static ?string $modelLabel = 'aset tetap';

    protected static ?string $pluralModelLabel = 'Aset Tetap';

    protected static ?string $slug = 'keuangan/aset-tetap';

    protected static ?int $navigationSort = 50;

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->emptyStateIcon(Heroicon::OutlinedBuildingOffice2)
            ->emptyStateHeading('Belum ada aset tetap')
            ->emptyStateDescription('Catat tanah, bangunan, kendaraan, atau peralatan; penyusutan berjalan otomatis tiap bulan.')
            ->columns([
                TextColumn::make('kode')->label('Kode')->fontFamily('mono')->searchable(),
                TextColumn::make('nama')->label('Nama')->searchable()->description(fn (AsetTetap $r): ?string => $r->lokasi),
                TextColumn::make('kategori')->label('Kategori')->badge()->color('gray'),
                TextColumn::make('tanggal_perolehan')->label('Perolehan')->date('d/m/Y')->sortable(),
                AksiKeuangan::kolomRupiah('harga_perolehan', 'Harga perolehan'),
                AksiKeuangan::kolomRupiah('akumulasi', 'Akumulasi'),
                TextColumn::make('nilai_buku')->label('Nilai buku')->alignEnd()->extraAttributes(['class' => 'nq-ku-uang'])
                    ->state(fn (AsetTetap $r): string => Rupiah::format($r->nilaiBuku())),
                TextColumn::make('status')->label('Status')->badge(),
            ])
            ->filters([
                SelectFilter::make('kategori')->label('Kategori')->options(array_combine(array_keys(CatatAsetTetap::KATEGORI), array_map('ucfirst', array_keys(CatatAsetTetap::KATEGORI)))),
            ])
            ->headerActions([
                Action::make('susutkan')->label('Susutkan bulan lalu')->icon(Heroicon::OutlinedArrowTrendingDown)->color('gray')
                    ->visible(fn (): bool => Aksi::bisa('aset.kelola'))
                    ->requiresConfirmation()
                    ->modalDescription('Penyusutan berjalan otomatis tiap tanggal 1. Jalankan manual hanya untuk menyusul; aset yang sudah disusutkan bulan itu dilewati.')
                    ->action(function (): void {
                        $lalu = Carbon::today()->subMonthNoOverflow();
                        Aksi::modal(app(SusutkanAsetBulanan::class), ['tahun' => $lalu->year, 'bulan' => $lalu->month]);
                    }),
                Action::make('catat')->label('Catat aset')->icon(Heroicon::OutlinedPlus)
                    ->visible(fn (): bool => Aksi::bisa('aset.kelola'))
                    ->schema([Grid::make(2)->schema([
                        TextInput::make('nama')->label('Nama aset')->required()->maxLength(150),
                        Select::make('kategori')->label('Kategori')->required()->live()
                            ->options(['tanah' => 'Tanah (tidak disusutkan)', 'bangunan' => 'Bangunan (20 th)', 'kendaraan' => 'Kendaraan (8 th)', 'peralatan' => 'Peralatan & inventaris (4 th)']),
                        DatePicker::make('tanggal_perolehan')->label('Tanggal perolehan')->maxDate(now())->native(false)->displayFormat('d/m/Y')->required(),
                        PilihanKeuangan::rupiah('harga_perolehan', 'Harga perolehan')->required()->minValue(1),
                        Select::make('cara_perolehan')->label('Cara perolehan')->required()->live()
                            ->options(['kas' => 'Dibeli tunai/transfer', 'utang' => 'Dibeli kredit (utang vendor)', 'hibah' => 'Hibah/wakaf', 'saldo_awal' => 'Saldo awal (sudah ada)']),
                        Select::make('akun_kas_id')->label('Dibayar dari')->options(fn (): array => PilihanKeuangan::kasBank())
                            ->visible(fn (Get $get): bool => $get('cara_perolehan') === 'kas')->required(fn (Get $get): bool => $get('cara_perolehan') === 'kas'),
                        Select::make('vendor_id')->label('Vendor')->options(fn (): array => PilihanKeuangan::vendor())->searchable()
                            ->visible(fn (Get $get): bool => $get('cara_perolehan') === 'utang')->required(fn (Get $get): bool => $get('cara_perolehan') === 'utang'),
                        PilihanKeuangan::rupiah('akumulasi_awal', 'Akumulasi penyusutan awal')->visible(fn (Get $get): bool => $get('cara_perolehan') === 'saldo_awal'),
                        TextInput::make('umur_bulan')->label('Umur manfaat (bulan)')->integer()->minValue(0)->helperText('Kosongkan untuk bawaan kategori.'),
                        PilihanKeuangan::rupiah('nilai_residu', 'Nilai residu'),
                        Select::make('unit_id')->label('Unit')->options(fn (): array => Pilihan::unit())->placeholder('Yayasan (lintas unit)'),
                        TextInput::make('lokasi')->label('Lokasi')->maxLength(150),
                        Select::make('dana')->label('Dana')->options(Dana::class)->placeholder('Tanpa pembatasan'),
                    ])])
                    ->action(fn (array $data) => Aksi::modal(app(CatatAsetTetap::class), self::angka(Aksi::polos($data)))),
            ])
            ->recordActions([
                AksiKeuangan::ajukanVoid('aset_tetap', fn (AsetTetap $r): bool => $r->jurnal_id !== null && $r->status !== StatusDokumen::Batal, 'Batalkan'),
            ]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function angka(array $data): array
    {
        foreach (['harga_perolehan', 'akumulasi_awal', 'umur_bulan', 'nilai_residu'] as $k) {
            if (isset($data[$k])) {
                $data[$k] = (int) $data[$k];
            }
        }

        return $data;
    }

    public static function getPages(): array
    {
        return ['index' => ManageAsetTetap::route('/')];
    }
}
