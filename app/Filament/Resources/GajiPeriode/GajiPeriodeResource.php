<?php

namespace App\Filament\Resources\GajiPeriode;

use App\Accounting\Rupiah;
use App\Actions\Kepegawaian\BayarGaji;
use App\Actions\Kepegawaian\HitungGaji;
use App\Actions\Kepegawaian\PostingGaji;
use App\Enums\StatusDokumen;
use App\Filament\Resources\GajiPeriode\Pages\ManageGajiPeriode;
use App\Filament\Support\Aksi;
use App\Filament\Support\AksiKeuangan;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\Pilihan;
use App\Filament\Support\PilihanKeuangan;
use App\Models\GajiPeriode;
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
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use UnitEnum;

/**
 * Penggajian bulanan (D-084): hitung (honor otomatis dari jurnal mengajar × tarif) → posting → bayar; slip PDF teraudit.
 */
class GajiPeriodeResource extends Resource
{
    protected static ?string $model = GajiPeriode::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Sdm;

    protected static ?string $navigationLabel = 'Penggajian';

    protected static ?string $modelLabel = 'periode gaji';

    protected static ?string $pluralModelLabel = 'Penggajian';

    protected static ?string $slug = 'sdm/penggajian';

    protected static ?int $navigationSort = 30;

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->emptyStateIcon(Heroicon::OutlinedBanknotes)
            ->emptyStateHeading('Belum ada penggajian')
            ->emptyStateDescription('Mulai dengan "Hitung gaji" untuk satu bulan; draf dapat dihitung ulang sebelum diposting.')
            ->columns([
                TextColumn::make('nomor')->label('Nomor')->fontFamily('mono'),
                TextColumn::make('periode')->label('Periode')->state(fn (GajiPeriode $r): string => sprintf('%02d/%04d', $r->bulan, $r->tahun)),
                TextColumn::make('unit.nama')->label('Unit')->placeholder('Yayasan'),
                TextColumn::make('jumlah_pegawai')->label('Pegawai')->alignEnd(),
                AksiKeuangan::kolomRupiah('total_bruto', 'Bruto'),
                AksiKeuangan::kolomRupiah('total_potongan', 'Potongan'),
                AksiKeuangan::kolomRupiah('total_neto', 'Neto'),
                TextColumn::make('status')->label('Status')->badge(),
            ])
            ->filters([SelectFilter::make('status')->label('Status')->options(StatusDokumen::class)])
            ->headerActions([
                Action::make('hitung')->label('Hitung gaji')->icon(Heroicon::OutlinedCalculator)
                    ->visible(fn (): bool => Aksi::bisa('gaji.kelola'))
                    ->modalDescription('Honor per jam diambil otomatis dari jurnal mengajar bulan itu; cicilan pinjaman & potongan ikut dihitung.')
                    ->schema([Grid::make(3)->schema([
                        TextInput::make('tahun')->label('Tahun')->integer()->default(now()->subMonthNoOverflow()->year)->required(),
                        Select::make('bulan')->label('Bulan')->options(fn (): array => collect(range(1, 12))->mapWithKeys(fn (int $b): array => [$b => Carbon::create(2000, $b, 1)->translatedFormat('F')])->all())->default(now()->subMonthNoOverflow()->month)->required(),
                        Select::make('unit_id')->label('Unit')->options(fn (): array => Pilihan::unit())->placeholder('Yayasan'),
                    ])])
                    ->action(fn (array $data) => Aksi::modal(app(HitungGaji::class), [...Aksi::polos($data), 'tahun' => (int) $data['tahun'], 'bulan' => (int) $data['bulan']])),
            ])
            ->recordActions([
                Action::make('slip')->label('Slip')->icon(Heroicon::OutlinedDocumentText)->color('gray')
                    ->modalHeading(fn (GajiPeriode $r): string => "Slip gaji {$r->nomor}")
                    ->modalSubmitAction(false)->modalCancelActionLabel('Tutup')
                    ->modalContent(fn (GajiPeriode $r): View => view('filament.keuangan.slip-daftar', [
                        'slip' => $r->slip()->with('pegawai.user')->get(), 'bisaUnduh' => $r->status !== StatusDokumen::Draf,
                    ])),
                Action::make('posting')->label('Posting')->icon(Heroicon::OutlinedCheckCircle)
                    ->visible(fn (GajiPeriode $r): bool => Aksi::bisa('gaji.posting') && $r->status === StatusDokumen::Draf)
                    ->requiresConfirmation()
                    ->modalDescription(fn (GajiPeriode $r): string => 'Jurnal beban gaji '.Rupiah::format($r->total_bruto).' diposting; slip terkunci. Nominal besar menunggu persetujuan.')
                    ->action(fn (GajiPeriode $r) => Aksi::modal(app(PostingGaji::class), ['id' => $r->id])),
                Action::make('bayar')->label('Bayar')->icon(Heroicon::OutlinedBanknotes)
                    ->visible(fn (GajiPeriode $r): bool => Aksi::bisa('gaji.posting') && $r->status === StatusDokumen::Diposting)
                    ->schema([
                        Select::make('akun_kas_id')->label('Dibayar dari')->options(fn (): array => PilihanKeuangan::kasBank())->required(),
                        DatePicker::make('tanggal')->label('Tanggal')->default(now()->toDateString())->maxDate(now())->native(false)->displayFormat('d/m/Y'),
                    ])
                    ->action(fn (GajiPeriode $r, array $data) => Aksi::modal(app(BayarGaji::class), [...Aksi::polos($data), 'id' => $r->id])),
                AksiKeuangan::ajukanVoid('gaji_periode', fn (GajiPeriode $r): bool => $r->status === StatusDokumen::Diposting, 'Batalkan'),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageGajiPeriode::route('/')];
    }
}
