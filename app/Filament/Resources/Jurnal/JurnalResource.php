<?php

namespace App\Filament\Resources\Jurnal;

use App\Accounting\AntreanPersetujuan;
use App\Accounting\Pembatalan;
use App\Accounting\Rupiah;
use App\Actions\Keuangan\BuatJurnalUmum;
use App\Enums\Dana;
use App\Enums\SumberJurnal;
use App\Filament\Resources\Jurnal\Pages\ManageJurnal;
use App\Filament\Support\Aksi;
use App\Filament\Support\AksiKeuangan;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\Pilihan;
use App\Filament\Support\PilihanKeuangan;
use App\Models\Jurnal;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Buku jurnal double-entry (SPEC §7.6, §9). Hanya baca; jurnal umum manual lewat Action (≥ ambang → persetujuan).
 * Jurnal terposting tidak pernah diedit; koreksi = pembalik bersetujuan.
 */
class JurnalResource extends Resource
{
    protected static ?string $model = Jurnal::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBookOpen;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Keuangan;

    protected static ?string $navigationLabel = 'Jurnal';

    protected static ?string $modelLabel = 'jurnal';

    protected static ?string $pluralModelLabel = 'Buku Jurnal';

    protected static ?string $slug = 'keuangan/jurnal';

    protected static ?int $navigationSort = 50;

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['unit', 'pembalik', 'asal']))
            ->emptyStateIcon(Heroicon::OutlinedBookOpen)
            ->emptyStateHeading('Belum ada jurnal')
            ->emptyStateDescription('Jurnal terbentuk otomatis dari tagihan, pembayaran, dan kas; atau buat jurnal umum.')
            ->columns([
                TextColumn::make('nomor')->label('Nomor')->fontFamily('mono')->searchable(),
                TextColumn::make('tanggal')->label('Tanggal')->date('d/m/Y')->sortable(),
                TextColumn::make('sumber')->label('Sumber')->badge()->color('gray'),
                TextColumn::make('keterangan')->label('Keterangan')->wrap()->limit(70)->searchable()
                    ->description(fn (Jurnal $r): ?string => $r->unit?->nama),
                AksiKeuangan::kolomRupiah('total', 'Total'),
                TextColumn::make('status')->label('Status')->badge()
                    ->formatStateUsing(fn (string $state): string => $state === 'void' ? 'Dibatalkan' : 'Terposting')
                    ->icon(fn (string $state): Heroicon => $state === 'void' ? Heroicon::OutlinedNoSymbol : Heroicon::OutlinedCheckCircle)
                    ->color(fn (string $state): string => $state === 'void' ? 'danger' : 'success')
                    ->description(fn (Jurnal $r): ?string => $r->pembalik?->nomor ? 'dibalik '.$r->pembalik->nomor : ($r->asal?->nomor ? 'membalik '.$r->asal->nomor : null)),
            ])
            ->filters([
                SelectFilter::make('sumber')->label('Sumber')->options(SumberJurnal::class),
                SelectFilter::make('status')->label('Status')->options(['posted' => 'Terposting', 'void' => 'Dibatalkan']),
                SelectFilter::make('unit_id')->label('Unit')->options(fn (): array => Pilihan::unit()),
            ])
            ->headerActions([self::aksiJurnalUmum()])
            ->recordActions([
                Action::make('rincian')->label('Rincian')->icon(Heroicon::OutlinedEye)->color('gray')
                    ->modalHeading(fn (Jurnal $r): string => 'Jurnal '.$r->nomor)
                    ->modalContent(fn (Jurnal $r): View => view('filament.keuangan.jurnal-rincian', ['jurnal' => $r->load(['baris.akun', 'pembuat', 'pembalik', 'asal'])]))
                    ->modalSubmitAction(false)->modalCancelActionLabel('Tutup'),
                AksiKeuangan::ajukanVoid(Pembatalan::JURNAL, fn (Jurnal $r): bool => $r->status === 'posted'
                    && in_array($r->sumber, [SumberJurnal::Manual, SumberJurnal::SaldoAwal, SumberJurnal::Opname, SumberJurnal::Rekonsiliasi], true), 'Batalkan'),
            ]);
    }

    public static function aksiJurnalUmum(): Action
    {
        return Action::make('jurnalUmum')->label('Jurnal umum')->icon(Heroicon::OutlinedPlus)
            ->visible(fn (): bool => Aksi::bisa('keuangan.jurnal'))
            ->modalWidth('5xl')
            ->modalDescription('Untuk penyesuaian/koreksi. Total debit harus sama dengan total kredit (juga per dana). Nominal ≥ '.Rupiah::format(AntreanPersetujuan::ambang()).' menunggu persetujuan.')
            ->schema([
                Grid::make(3)->schema([
                    DatePicker::make('tanggal')->label('Tanggal')->required()->default(now()->toDateString())->native(false)->displayFormat('d/m/Y'),
                    Select::make('unit_id')->label('Unit')->options(fn (): array => Pilihan::unit())->placeholder('Yayasan'),
                    TextInput::make('keterangan')->label('Keterangan')->required()->minLength(3)->maxLength(255),
                ]),
                Repeater::make('baris')->label('Baris jurnal')->minItems(2)->defaultItems(2)->columns(5)->live()->schema([
                    Select::make('akun_id')->label('Akun')->options(fn (): array => PilihanKeuangan::akun())->searchable()->required()->columnSpan(2),
                    PilihanKeuangan::rupiah('debit', 'Debit')->minValue(0)->live(onBlur: true),
                    PilihanKeuangan::rupiah('kredit', 'Kredit')->minValue(0)->live(onBlur: true),
                    Select::make('dana')->label('Dana')->options(Dana::class)->placeholder('Tanpa pembatasan'),
                ]),
                Text::make(fn (Get $get): string => self::teksSelisih((array) $get('baris'))),
            ])
            ->action(fn (array $data) => Aksi::modal(app(BuatJurnalUmum::class), [
                ...Aksi::polos(['tanggal' => $data['tanggal'] ?? null, 'unit_id' => $data['unit_id'] ?? null, 'keterangan' => $data['keterangan'] ?? null]),
                'baris' => array_values(array_map(fn (array $b): array => [
                    'akun_id' => (int) $b['akun_id'], 'debit' => (int) ($b['debit'] ?? 0), 'kredit' => (int) ($b['kredit'] ?? 0),
                    'dana' => ($b['dana'] ?? null) instanceof Dana ? $b['dana']->value : ($b['dana'] ?: null),
                ], $data['baris'] ?? [])),
            ]));
    }

    /** @param  array<int|string, mixed>  $baris */
    public static function teksSelisih(array $baris): string
    {
        $d = array_sum(array_map(fn (mixed $b): int => (int) (is_array($b) ? ($b['debit'] ?? 0) : 0), $baris));
        $k = array_sum(array_map(fn (mixed $b): int => (int) (is_array($b) ? ($b['kredit'] ?? 0) : 0), $baris));

        return 'Total debit '.Rupiah::format($d).' · total kredit '.Rupiah::format($k).' · '.($d === $k && $d > 0 ? '✓ seimbang' : '✕ selisih '.Rupiah::format(abs($d - $k)));
    }

    public static function getPages(): array
    {
        return ['index' => ManageJurnal::route('/')];
    }
}
