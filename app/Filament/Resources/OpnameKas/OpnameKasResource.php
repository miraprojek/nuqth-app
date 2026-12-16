<?php

namespace App\Filament\Resources\OpnameKas;

use App\Accounting\Rupiah;
use App\Actions\Keuangan\CatatOpnameKas;
use App\Filament\Resources\OpnameKas\Pages\ManageOpnameKas;
use App\Filament\Support\Aksi;
use App\Filament\Support\AksiKeuangan;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\PenandaMenu;
use App\Filament\Support\PilihanKeuangan;
use App\Models\Akun;
use App\Models\OpnameKas;
use App\Queries\Keuangan\SaldoAkun;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Opname kas fisik bulanan (SPEC §9): hitung lembar per pecahan, bandingkan dengan saldo buku,
 * selisih otomatis dijurnal (kurang → beban selisih kas; lebih → pendapatan lain).
 */
class OpnameKasResource extends Resource
{
    use PenandaMenu;

    protected static function kunciPenanda(): array
    {
        return ['opname_kas'];
    }

    protected static ?string $model = OpnameKas::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalculator;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Keuangan;

    protected static ?string $navigationParentItem = 'Kas & Bank';

    protected static ?string $navigationLabel = 'Opname Kas';

    protected static ?string $modelLabel = 'opname kas';

    protected static ?string $pluralModelLabel = 'Opname Kas Fisik';

    protected static ?string $slug = 'keuangan/opname-kas';

    protected static ?int $navigationSort = 41;

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('tanggal', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with('akunKas'))
            ->emptyStateIcon(Heroicon::OutlinedCalculator)
            ->emptyStateHeading('Belum ada opname kas')
            ->emptyStateDescription('Hitung uang fisik minimal sebulan sekali dan catat di sini.')
            ->columns([
                TextColumn::make('tanggal')->label('Tanggal')->date('d/m/Y')->sortable(),
                TextColumn::make('akunKas.nama')->label('Kas'),
                AksiKeuangan::kolomRupiah('saldo_buku', 'Saldo buku'),
                AksiKeuangan::kolomRupiah('saldo_fisik', 'Uang fisik'),
                AksiKeuangan::kolomRupiah('selisih', 'Selisih')
                    ->color(fn (OpnameKas $r): string => $r->selisih !== 0 ? 'warning' : 'success')
                    ->icon(fn (OpnameKas $r): Heroicon => $r->selisih !== 0 ? Heroicon::OutlinedExclamationTriangle : Heroicon::OutlinedCheckCircle)
                    ->description(fn (OpnameKas $r): string => $r->selisih === 0 ? 'Cocok' : ($r->selisih < 0 ? 'Kurang' : 'Lebih')),
                TextColumn::make('keterangan')->label('Keterangan')->placeholder('—')->wrap(),
            ])
            ->headerActions([
                Action::make('opname')->label('Catat opname')->icon(Heroicon::OutlinedPlus)
                    ->visible(fn (): bool => Aksi::bisa('kas.opname'))
                    ->modalWidth('3xl')
                    ->schema([
                        Grid::make(2)->schema([
                            Select::make('akun_kas_id')->label('Akun kas tunai')->options(fn (): array => PilihanKeuangan::kasBank('tunai'))->required()->live(),
                            DatePicker::make('tanggal')->label('Tanggal hitung')->default(now()->toDateString())->maxDate(now())->native(false)->displayFormat('d/m/Y'),
                        ]),
                        Grid::make(5)->schema(array_map(
                            fn (int $p): TextInput => TextInput::make('rincian.'.$p)->label(Rupiah::format($p))->integer()->minValue(0)->default(0)
                                ->extraInputAttributes(['class' => 'nq-angka', 'style' => 'text-align:right'])->suffix('lbr')->live(onBlur: true),
                            CatatOpnameKas::PECAHAN,
                        )),
                        Text::make(fn (Get $get): string => self::teksRingkas($get('akun_kas_id'), (array) $get('rincian'))),
                        TextInput::make('keterangan')->label('Keterangan')->maxLength(255),
                    ])
                    ->modalSubmitActionLabel('Simpan & jurnal selisih')
                    ->action(fn (array $data) => Aksi::modal(app(CatatOpnameKas::class), [
                        ...Aksi::polos(['akun_kas_id' => $data['akun_kas_id'] ?? null, 'tanggal' => $data['tanggal'] ?? null, 'keterangan' => $data['keterangan'] ?? null]),
                        'rincian' => array_map('intval', array_filter((array) ($data['rincian'] ?? []), fn (mixed $v): bool => (int) $v > 0)),
                    ])),
            ]);
    }

    /** @param  array<int|string, mixed>  $rincian */
    public static function teksRingkas(mixed $akunId, array $rincian): string
    {
        $fisik = 0;

        foreach ($rincian as $p => $n) {
            $fisik += (int) $p * (int) $n;
        }

        $akun = $akunId ? Akun::query()->find($akunId) : null;

        if ($akun === null) {
            return 'Uang fisik '.Rupiah::format($fisik).'.';
        }

        $buku = SaldoAkun::saldo($akun);
        $selisih = $fisik - $buku;

        return 'Uang fisik '.Rupiah::format($fisik).' · saldo buku '.Rupiah::format($buku).' · '.($selisih === 0 ? '✓ cocok' : ($selisih < 0 ? '! kurang ' : '! lebih ').Rupiah::format(abs($selisih)));
    }

    public static function getPages(): array
    {
        return ['index' => ManageOpnameKas::route('/')];
    }
}
