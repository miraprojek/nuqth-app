<?php

namespace App\Filament\Resources\PaymentInvoice;

use App\Actions\Keuangan\BuatInvoiceGateway;
use App\Enums\StatusDokumen;
use App\Filament\Resources\PaymentInvoice\Pages\ManagePaymentInvoice;
use App\Filament\Support\Aksi;
use App\Filament\Support\AksiKeuangan;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\Pilihan;
use App\Filament\Support\PilihanKeuangan;
use App\Integrations\Payment\PaymentGateways;
use App\Models\PaymentInvoice;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Invoice pembayaran daring (D-083): VA/QRIS/tautan lewat gateway sandbox; lunas otomatis via webhook bertanda tangan.
 * Kunci gateway hanya di .env — tidak pernah tampil di layar.
 */
class PaymentInvoiceResource extends Resource
{
    protected static ?string $model = PaymentInvoice::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedQrCode;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Keuangan;

    protected static ?string $navigationLabel = 'Pembayaran Daring';

    protected static ?string $modelLabel = 'invoice daring';

    protected static ?string $pluralModelLabel = 'Pembayaran Daring';

    protected static ?string $slug = 'keuangan/pembayaran-daring';

    protected static ?int $navigationSort = 31;

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['santri', 'pembayaran']))
            ->emptyStateIcon(Heroicon::OutlinedQrCode)
            ->emptyStateHeading('Belum ada invoice daring')
            ->emptyStateDescription(fn (): string => app(PaymentGateways::class)->aktif() === null
                ? 'Gateway pembayaran belum diaktifkan di Pengaturan Pondok → Keuangan.'
                : 'Buat VA, QRIS, atau tautan pembayaran untuk tagihan terbuka.')
            ->columns([
                TextColumn::make('nomor')->label('Nomor')->fontFamily('mono')->searchable(),
                TextColumn::make('santri.nama')->label(istilah('santri'))->searchable(),
                TextColumn::make('gateway')->label('Gateway')->badge()->color('gray'),
                TextColumn::make('metode')->label('Metode')->formatStateUsing(fn (string $state, PaymentInvoice $r): string => strtoupper($state).($r->bank ? ' '.strtoupper($r->bank) : ''))
                    ->description(fn (PaymentInvoice $r): ?string => $r->va_number),
                AksiKeuangan::kolomRupiah('jumlah', 'Jumlah'),
                TextColumn::make('kedaluwarsa_pada')->label('Kedaluwarsa')->dateTime('d/m/Y H:i'),
                TextColumn::make('pembayaran.nomor')->label('Kwitansi')->fontFamily('mono')->placeholder('—'),
                TextColumn::make('status')->label('Status')->badge()->description(fn (PaymentInvoice $r): ?string => $r->galat),
            ])
            ->filters([SelectFilter::make('status')->label('Status')->options(StatusDokumen::class)])
            ->headerActions([
                Action::make('buat')->label('Buat invoice')->icon(Heroicon::OutlinedPlus)
                    ->visible(fn (): bool => Aksi::bisa('pembayaran.terima') && app(PaymentGateways::class)->aktif() !== null)
                    ->modalDescription('Kosongkan jumlah untuk menagih seluruh tagihan terbuka. Kelebihan bayar otomatis menjadi titipan.')
                    ->schema([
                        Pilihan::santri()->required(),
                        Select::make('metode')->label('Metode')->options(['va' => 'Virtual Account', 'qris' => 'QRIS', 'tautan' => 'Tautan pembayaran'])->default('va')->required()->live(),
                        Select::make('bank')->label('Bank VA')->options(['bca' => 'BCA', 'bni' => 'BNI', 'bri' => 'BRI', 'permata' => 'Permata', 'bsi' => 'BSI'])
                            ->visible(fn (Get $get): bool => $get('metode') === 'va')->required(fn (Get $get): bool => $get('metode') === 'va'),
                        PilihanKeuangan::rupiah('jumlah')->minValue(10000),
                    ])
                    ->action(function (array $data) {
                        $input = Aksi::polos($data);

                        if (isset($input['jumlah'])) {
                            $input['jumlah'] = (int) $input['jumlah'];
                        }

                        return Aksi::modal(app(BuatInvoiceGateway::class), $input);
                    }),
            ])
            ->recordActions([
                Action::make('buka')->label('Buka tautan')->icon(Heroicon::OutlinedArrowTopRightOnSquare)->color('gray')
                    ->visible(fn (PaymentInvoice $r): bool => $r->url !== null && $r->status === StatusDokumen::Menunggu)
                    ->url(fn (PaymentInvoice $r): ?string => $r->url, shouldOpenInNewTab: true),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManagePaymentInvoice::route('/')];
    }
}
