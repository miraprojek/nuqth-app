<?php

namespace App\Filament\Resources\PinjamanPegawai;

use App\Actions\Keuangan\AngsurPinjaman;
use App\Actions\Keuangan\CairkanPinjaman;
use App\Enums\StatusDokumen;
use App\Filament\Resources\PinjamanPegawai\Pages\ManagePinjamanPegawai;
use App\Filament\Support\Aksi;
use App\Filament\Support\AksiKeuangan;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\Pilihan;
use App\Filament\Support\PilihanKeuangan;
use App\Models\PinjamanPegawai;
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
use UnitEnum;

/**
 * Pinjaman/kasbon pegawai (D-085): dicairkan dari kas, dicicil otomatis lewat potongan gaji atau angsuran tunai.
 */
class PinjamanPegawaiResource extends Resource
{
    protected static ?string $model = PinjamanPegawai::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedHandRaised;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Sdm;

    protected static ?string $navigationLabel = 'Pinjaman Pegawai';

    protected static ?string $modelLabel = 'pinjaman';

    protected static ?string $pluralModelLabel = 'Pinjaman Pegawai';

    protected static ?string $slug = 'sdm/pinjaman';

    protected static ?int $navigationSort = 33;

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->emptyStateIcon(Heroicon::OutlinedHandRaised)
            ->emptyStateHeading('Belum ada pinjaman pegawai')
            ->columns([
                TextColumn::make('nomor')->label('Nomor')->fontFamily('mono'),
                TextColumn::make('pegawai')->label('Pegawai')->state(fn (PinjamanPegawai $r): string => (string) $r->pegawai?->nama()),
                TextColumn::make('tanggal')->label('Tanggal')->date('d/m/Y'),
                AksiKeuangan::kolomRupiah('jumlah', 'Pinjaman'),
                AksiKeuangan::kolomRupiah('cicilan', 'Cicilan/bulan'),
                AksiKeuangan::kolomRupiah('terbayar', 'Terbayar'),
                TextColumn::make('status')->label('Status')->badge(),
            ])
            ->filters([SelectFilter::make('status')->label('Status')->options(StatusDokumen::class)])
            ->headerActions([
                Action::make('cairkan')->label('Cairkan pinjaman')->icon(Heroicon::OutlinedPlus)
                    ->visible(fn (): bool => Aksi::bisa('gaji.pinjaman'))
                    ->schema([Grid::make(2)->schema([
                        Select::make('pegawai_id')->label('Pegawai')->options(fn (): array => Pilihan::pegawai(false))->searchable()->required(),
                        PilihanKeuangan::rupiah('jumlah')->required()->minValue(1),
                        TextInput::make('tenor_bulan')->label('Tenor (bulan)')->integer()->minValue(1)->maxValue(60)->required(),
                        Select::make('akun_kas_id')->label('Dicairkan dari')->options(fn (): array => PilihanKeuangan::kasBank())->required(),
                        DatePicker::make('tanggal')->label('Tanggal')->default(now()->toDateString())->maxDate(now())->native(false)->displayFormat('d/m/Y'),
                        TextInput::make('keterangan')->label('Keperluan')->maxLength(255),
                    ])])
                    ->action(fn (array $data) => Aksi::modal(app(CairkanPinjaman::class), [...Aksi::polos($data), 'jumlah' => (int) $data['jumlah'], 'tenor_bulan' => (int) $data['tenor_bulan']])),
            ])
            ->recordActions([
                Action::make('angsur')->label('Angsuran tunai')->icon(Heroicon::OutlinedBanknotes)
                    ->visible(fn (PinjamanPegawai $r): bool => Aksi::bisa('gaji.pinjaman') && $r->status === StatusDokumen::Aktif)
                    ->fillForm(fn (PinjamanPegawai $r): array => ['jumlah' => min($r->cicilan, $r->sisa())])
                    ->schema([
                        PilihanKeuangan::rupiah('jumlah')->required()->minValue(1),
                        Select::make('akun_kas_id')->label('Diterima di')->options(fn (): array => PilihanKeuangan::kasBank())->required(),
                    ])
                    ->action(fn (PinjamanPegawai $r, array $data) => Aksi::modal(app(AngsurPinjaman::class), [...Aksi::polos($data), 'pinjaman_pegawai_id' => $r->id, 'jumlah' => (int) $data['jumlah']])),
                AksiKeuangan::ajukanVoid('pinjaman_pegawai', fn (PinjamanPegawai $r): bool => $r->jurnal_id !== null && $r->status !== StatusDokumen::Batal, 'Batalkan'),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManagePinjamanPegawai::route('/')];
    }
}
