<?php

namespace App\Filament\Resources\Pembayaran;

use App\Accounting\Pembatalan;
use App\Actions\Keuangan\TerimaPembayaran;
use App\Enums\MetodeBayar;
use App\Enums\StatusTagihan;
use App\Filament\Resources\Pembayaran\Pages\ManagePembayaran;
use App\Filament\Support\Aksi;
use App\Filament\Support\AksiKeuangan;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\Pilihan;
use App\Filament\Support\PilihanKeuangan;
use App\Models\Pembayaran;
use App\Models\Santri;
use App\Models\Tagihan;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use UnitEnum;

/**
 * Penerimaan pembayaran tunai/transfer manual + kwitansi PDF (SPEC §6.11). Kode unik 2 digit per santri
 * dipakai untuk transfer agar mutasi rekening mudah dicocokkan. Pembatalan lewat persetujuan.
 */
class PembayaranResource extends Resource
{
    protected static ?string $model = Pembayaran::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Keuangan;

    protected static ?string $navigationLabel = 'Pembayaran';

    protected static ?string $modelLabel = 'pembayaran';

    protected static ?string $pluralModelLabel = 'Pembayaran';

    protected static ?string $slug = 'keuangan/pembayaran';

    protected static ?int $navigationSort = 30;

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['santri.kelas', 'akunKas']))
            ->emptyStateIcon(Heroicon::OutlinedBanknotes)
            ->emptyStateHeading('Belum ada pembayaran')
            ->emptyStateDescription('Catat pembayaran tunai di loket atau transfer yang sudah dicek di mutasi rekening.')
            ->columns([
                TextColumn::make('nomor')->label('Kwitansi')->fontFamily('mono')->searchable(),
                TextColumn::make('tanggal')->label('Tanggal')->date('d/m/Y')->sortable(),
                TextColumn::make('santri.nama')->label(istilah('santri'))->searchable()->description(fn (Pembayaran $r): string => $r->santri->kelas->nama ?? ''),
                TextColumn::make('metode')->label('Metode')->badge()->color('gray')
                    ->description(fn (Pembayaran $r): string => $r->akunKas->nama),
                AksiKeuangan::kolomRupiah('jumlah_diterima', 'Diterima')
                    ->description(fn (Pembayaran $r): ?string => $r->kode_unik > 0 ? 'termasuk kode unik '.str_pad((string) $r->kode_unik, 2, '0', STR_PAD_LEFT) : null),
                TextColumn::make('status')->label('Status')->badge()
                    ->formatStateUsing(fn (string $state): string => $state === Pembayaran::BATAL ? 'Dibatalkan' : 'Diterima')
                    ->icon(fn (string $state): Heroicon => $state === Pembayaran::BATAL ? Heroicon::OutlinedNoSymbol : Heroicon::OutlinedCheckCircle)
                    ->color(fn (string $state): string => $state === Pembayaran::BATAL ? 'danger' : 'success'),
            ])
            ->filters([
                SelectFilter::make('metode')->label('Metode')->options(MetodeBayar::class),
                SelectFilter::make('status')->label('Status')->options([Pembayaran::DITERIMA => 'Diterima', Pembayaran::BATAL => 'Dibatalkan']),
                SelectFilter::make('unit_id')->label('Unit')->options(fn (): array => Pilihan::unit()),
            ])
            ->headerActions([self::aksiTerima()])
            ->recordActions([
                Action::make('kwitansi')->label('Kwitansi')->icon(Heroicon::OutlinedPrinter)->color('gray')
                    ->url(fn (Pembayaran $r): string => route('filament.admin.keuangan.kwitansi', $r->id), shouldOpenInNewTab: true),
                AksiKeuangan::ajukanVoid(Pembatalan::PEMBAYARAN, fn (Pembayaran $r): bool => $r->status === Pembayaran::DITERIMA, 'Batalkan'),
            ]);
    }

    public static function aksiTerima(): Action
    {
        return Action::make('terima')->label('Terima pembayaran')->icon(Heroicon::OutlinedPlus)
            ->visible(fn (): bool => Aksi::bisa('pembayaran.terima'))
            ->modalWidth('3xl')
            ->schema([
                Grid::make(2)->schema([
                    Pilihan::santri()->required()->live()->columnSpanFull(),
                    View::make('filament.keuangan.tagihan-terbuka')->columnSpanFull()
                        ->viewData(fn (Get $get): array => self::dataTagihanTerbuka($get('santri_id'))),
                    PilihanKeuangan::rupiah('jumlah', 'Jumlah dibayar')->required()->minValue(1),
                    DatePicker::make('tanggal')->label('Tanggal')->default(now()->toDateString())->maxDate(now())->native(false)->displayFormat('d/m/Y'),
                    Radio::make('metode')->label('Metode')->options([MetodeBayar::Tunai->value => 'Tunai', MetodeBayar::Transfer->value => 'Transfer manual'])
                        ->default(MetodeBayar::Tunai->value)->inline()->required()->live(),
                    Select::make('akun_kas_id')->label('Masuk ke')->placeholder('Akun bawaan')
                        ->options(fn (Get $get): array => PilihanKeuangan::kasBank($get('metode') === MetodeBayar::Transfer->value ? 'bank' : 'tunai')),
                    Toggle::make('pakai_kode_unik')->label('Transfer memakai kode unik santri')->default(true)
                        ->helperText('Nominal transfer = jumlah + kode unik (mis. Rp500.037). Kode unik dicatat sebagai pendapatan lain.')
                        ->visible(fn (Get $get): bool => $get('metode') === MetodeBayar::Transfer->value),
                    TextInput::make('penyetor')->label('Nama penyetor')->maxLength(120)->placeholder(istilah('wali')),
                    TextInput::make('catatan')->label('Catatan')->maxLength(255)->columnSpanFull(),
                ]),
            ])
            ->modalSubmitActionLabel('Simpan & posting')
            ->action(function (array $data): void {
                $hasil = Aksi::modal(app(TerimaPembayaran::class), [
                    ...Aksi::polos($data),
                    'santri_id' => (int) $data['santri_id'], 'jumlah' => (int) $data['jumlah'],
                    'pakai_kode_unik' => ($data['metode'] ?? null) === MetodeBayar::Transfer->value && (bool) ($data['pakai_kode_unik'] ?? false),
                ]);
                Notification::make()->title('Kwitansi '.$hasil->data['nomor'].' siap dicetak')
                    ->actions([Action::make('cetak')->label('Cetak kwitansi')->url(route('filament.admin.keuangan.kwitansi', $hasil->data['id']), shouldOpenInNewTab: true)])
                    ->success()->send();
            });
    }

    /** @return array{santri: Santri|null, tagihan: Collection<int, Tagihan>, info: list<string>} */
    public static function dataTagihanTerbuka(mixed $santriId): array
    {
        $santri = $santriId ? Santri::query()->find($santriId) : null;
        $tagihan = $santri === null ? collect() : Tagihan::query()->with('jenis')->where('santri_id', $santri->id)
            ->whereIn('status', [StatusTagihan::Belum->value, StatusTagihan::Sebagian->value])
            ->orderBy('jatuh_tempo')->orderBy('id')->get();

        return [
            'santri' => $santri,
            'tagihan' => $tagihan,
            'info' => $santri !== null ? ['Kode unik transfer '.$santri->nama.': '.str_pad((string) $santri->kode_unik_bayar, 2, '0', STR_PAD_LEFT)] : [],
        ];
    }

    public static function getPages(): array
    {
        return ['index' => ManagePembayaran::route('/')];
    }
}
