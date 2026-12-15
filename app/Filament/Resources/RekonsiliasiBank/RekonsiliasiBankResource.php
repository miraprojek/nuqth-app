<?php

namespace App\Filament\Resources\RekonsiliasiBank;

use App\Actions\Keuangan\SimpanRekonsiliasiBank;
use App\Filament\Resources\RekonsiliasiBank\Pages\ManageRekonsiliasiBank;
use App\Filament\Support\Aksi;
use App\Filament\Support\AksiKeuangan;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\PilihanKeuangan;
use App\Models\RekonsiliasiBank;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use UnitEnum;

/**
 * Rekonsiliasi bank bulanan (SPEC §9): saldo rekening koran ± setoran dalam perjalanan/cek beredar
 * dibandingkan saldo buku. Biaya admin & jasa giro dari rekening koran otomatis dijurnal.
 */
class RekonsiliasiBankResource extends Resource
{
    protected static ?string $model = RekonsiliasiBank::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedScale;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Keuangan;

    protected static ?string $navigationParentItem = 'Kas & Bank';

    protected static ?string $navigationLabel = 'Rekonsiliasi Bank';

    protected static ?string $modelLabel = 'rekonsiliasi bank';

    protected static ?string $pluralModelLabel = 'Rekonsiliasi Bank';

    protected static ?string $slug = 'keuangan/rekonsiliasi-bank';

    protected static ?int $navigationSort = 42;

    public static function table(Table $table): Table
    {
        $lalu = now()->subMonthNoOverflow();

        return $table
            ->defaultSort('tanggal', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with('akunKas'))
            ->emptyStateIcon(Heroicon::OutlinedScale)
            ->emptyStateHeading('Belum ada rekonsiliasi')
            ->emptyStateDescription('Cocokkan saldo rekening koran dengan saldo buku setiap awal bulan.')
            ->columns([
                TextColumn::make('periode')->label('Periode')->state(fn (RekonsiliasiBank $r): string => Carbon::create($r->tahun, $r->bulan, 1)->translatedFormat('F Y')),
                TextColumn::make('akunKas.nama')->label('Rekening'),
                AksiKeuangan::kolomRupiah('saldo_rekening_koran', 'Rekening koran'),
                AksiKeuangan::kolomRupiah('saldo_buku', 'Saldo buku'),
                AksiKeuangan::kolomRupiah('selisih', 'Selisih')
                    ->color(fn (RekonsiliasiBank $r): string => $r->selisih !== 0 ? 'warning' : 'success')
                    ->icon(fn (RekonsiliasiBank $r): Heroicon => $r->selisih !== 0 ? Heroicon::OutlinedExclamationTriangle : Heroicon::OutlinedCheckCircle)
                    ->description(fn (RekonsiliasiBank $r): string => $r->selisih === 0 ? 'Cocok' : 'Belum terjelaskan'),
                TextColumn::make('catatan')->label('Catatan')->placeholder('—')->wrap(),
            ])
            ->headerActions([
                Action::make('rekonsiliasi')->label('Rekonsiliasi')->icon(Heroicon::OutlinedPlus)
                    ->visible(fn (): bool => Aksi::bisa('kas.opname'))
                    ->modalWidth('2xl')
                    ->modalDescription('Isi dari rekening koran akhir bulan. Biaya admin & jasa giro yang belum dicatat akan dijurnal otomatis.')
                    ->schema([Grid::make(2)->schema([
                        Select::make('akun_kas_id')->label('Rekening bank')->options(fn (): array => PilihanKeuangan::kasBank('bank'))->required(),
                        Grid::make(2)->schema([
                            TextInput::make('tahun')->label('Tahun')->integer()->required()->default($lalu->year),
                            Select::make('bulan')->label('Bulan')->required()->default($lalu->month)
                                ->options(collect(range(1, 12))->mapWithKeys(fn (int $b): array => [$b => Carbon::create(2000, $b, 1)->translatedFormat('F')])->all()),
                        ])->columnSpan(1),
                        PilihanKeuangan::rupiah('saldo_rekening_koran', 'Saldo rekening koran')->required(),
                        PilihanKeuangan::rupiah('setoran_dalam_perjalanan', 'Setoran dalam perjalanan')->minValue(0)->default(0),
                        PilihanKeuangan::rupiah('cek_beredar', 'Cek/transfer beredar')->minValue(0)->default(0),
                        PilihanKeuangan::rupiah('biaya_bank', 'Biaya admin bank')->minValue(0)->default(0),
                        PilihanKeuangan::rupiah('pendapatan_bunga', 'Jasa giro/bunga')->minValue(0)->default(0),
                        TextInput::make('catatan')->label('Catatan')->maxLength(255),
                    ])])
                    ->action(fn (array $data) => Aksi::modal(app(SimpanRekonsiliasiBank::class), [
                        'akun_kas_id' => (int) $data['akun_kas_id'], 'tahun' => (int) $data['tahun'], 'bulan' => (int) $data['bulan'],
                        'saldo_rekening_koran' => (int) $data['saldo_rekening_koran'],
                        'setoran_dalam_perjalanan' => (int) ($data['setoran_dalam_perjalanan'] ?? 0), 'cek_beredar' => (int) ($data['cek_beredar'] ?? 0),
                        'biaya_bank' => (int) ($data['biaya_bank'] ?? 0), 'pendapatan_bunga' => (int) ($data['pendapatan_bunga'] ?? 0),
                        ...Aksi::polos(['catatan' => $data['catatan'] ?? null]),
                    ])),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageRekonsiliasiBank::route('/')];
    }
}
