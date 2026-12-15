<?php

namespace App\Filament\Resources\TitipanMutasi;

use App\Accounting\Titipan;
use App\Actions\Keuangan\KembalikanTitipan;
use App\Actions\Keuangan\PakaiTitipan;
use App\Filament\Resources\TitipanMutasi\Pages\ManageTitipanMutasi;
use App\Filament\Support\Aksi;
use App\Filament\Support\AksiKeuangan;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\Pilihan;
use App\Filament\Support\PilihanKeuangan;
use App\Models\TitipanMutasi;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Titipan lebih bayar wali (D-082): masuk dari kelebihan pembayaran, dipakai melunasi tagihan berikutnya, atau dikembalikan.
 */
class TitipanMutasiResource extends Resource
{
    protected static ?string $model = TitipanMutasi::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedInboxStack;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Keuangan;

    protected static ?string $navigationLabel = 'Titipan Lebih Bayar';

    protected static ?string $modelLabel = 'mutasi titipan';

    protected static ?string $pluralModelLabel = 'Titipan Lebih Bayar';

    protected static ?string $slug = 'keuangan/titipan';

    protected static ?int $navigationSort = 32;

    public static function table(Table $table): Table
    {
        $label = [Titipan::MASUK => '+ Masuk', Titipan::PAKAI => '− Dipakai', Titipan::KEMBALI => '− Dikembalikan'];

        return $table
            ->defaultSort('id', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['santri', 'pembayaran']))
            ->emptyStateIcon(Heroicon::OutlinedInboxStack)
            ->emptyStateHeading('Belum ada titipan')
            ->emptyStateDescription('Titipan muncul saat pembayaran melebihi tagihan dan dicentang "jadikan titipan".')
            ->columns([
                TextColumn::make('tanggal')->label('Tanggal')->date('d/m/Y')->sortable(),
                TextColumn::make('santri.nama')->label(istilah('santri'))->searchable(),
                TextColumn::make('jenis')->label('Jenis')->badge()->color(fn (string $state): string => $state === Titipan::MASUK ? 'success' : 'warning')
                    ->formatStateUsing(fn (string $state): string => $label[$state] ?? $state),
                AksiKeuangan::kolomRupiah('jumlah', 'Jumlah'),
                TextColumn::make('pembayaran.nomor')->label('Kwitansi')->fontFamily('mono')->placeholder('—'),
                TextColumn::make('keterangan')->label('Keterangan')->limit(40)->wrap(),
                TextColumn::make('status')->label('Status')->badge()->color(fn (string $state): string => $state === 'aktif' ? 'success' : 'gray'),
            ])
            ->filters([SelectFilter::make('jenis')->label('Jenis')->options([Titipan::MASUK => 'Masuk', Titipan::PAKAI => 'Dipakai', Titipan::KEMBALI => 'Dikembalikan'])])
            ->headerActions([
                Action::make('pakai')->label('Pakai untuk tagihan')->icon(Heroicon::OutlinedArrowPath)->color('gray')
                    ->visible(fn (): bool => Aksi::bisa('pembayaran.terima'))
                    ->modalDescription('Saldo titipan melunasi tagihan terbuka tertua lebih dulu. Kosongkan jumlah untuk memakai seluruh saldo.')
                    ->schema([Pilihan::santri()->required(), PilihanKeuangan::rupiah('jumlah')->minValue(1)])
                    ->action(fn (array $data) => Aksi::modal(app(PakaiTitipan::class), self::angka(Aksi::polos($data)))),
                Action::make('kembalikan')->label('Kembalikan ke wali')->icon(Heroicon::OutlinedArrowUturnLeft)
                    ->visible(fn (): bool => Aksi::bisa('pembayaran.terima'))
                    ->schema([
                        Pilihan::santri()->required(),
                        PilihanKeuangan::rupiah('jumlah')->required()->minValue(1),
                        Select::make('akun_kas_id')->label('Dibayar dari')->options(fn (): array => PilihanKeuangan::kasBank()),
                        TextInput::make('keterangan')->label('Keterangan')->required()->maxLength(255),
                    ])
                    ->action(fn (array $data) => Aksi::modal(app(KembalikanTitipan::class), self::angka(Aksi::polos($data)))),
            ])
            ->recordActions([
                AksiKeuangan::ajukanVoid('titipan_mutasi', fn (TitipanMutasi $r): bool => $r->jenis === Titipan::KEMBALI && $r->status === 'aktif', 'Batalkan'),
            ]);
    }

    /**
     * @param  array<string, mixed>  $d
     * @return array<string, mixed>
     */
    private static function angka(array $d): array
    {
        if (isset($d['jumlah'])) {
            $d['jumlah'] = (int) $d['jumlah'];
        }

        return $d;
    }

    public static function getPages(): array
    {
        return ['index' => ManageTitipanMutasi::route('/')];
    }
}
