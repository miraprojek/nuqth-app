<?php

namespace App\Filament\Resources\Donasi;

use App\Actions\Keuangan\CatatDonasi;
use App\Actions\Keuangan\SimpanKampanyeDonasi;
use App\Enums\Dana;
use App\Enums\StatusDokumen;
use App\Filament\Resources\Donasi\Pages\ManageDonasi;
use App\Filament\Support\Aksi;
use App\Filament\Support\AksiKeuangan;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\Pilihan;
use App\Filament\Support\PilihanKeuangan;
use App\Models\Donasi;
use App\Models\KampanyeDonasi;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Donasi, infak, wakaf & kampanye (D-090): dana tanpa/dengan pembatasan (ISAK 35), kwitansi donasi PDF teraudit.
 */
class DonasiResource extends Resource
{
    protected static ?string $model = Donasi::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedGift;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Keuangan;

    protected static ?string $navigationLabel = 'Donasi & Infak';

    protected static ?string $modelLabel = 'donasi';

    protected static ?string $pluralModelLabel = 'Donasi & Infak';

    protected static ?string $slug = 'keuangan/donasi';

    protected static ?int $navigationSort = 59;

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with('kampanye'))
            ->emptyStateIcon(Heroicon::OutlinedGift)
            ->emptyStateHeading('Belum ada donasi')
            ->columns([
                TextColumn::make('nomor')->label('Nomor')->fontFamily('mono')->searchable(),
                TextColumn::make('tanggal')->label('Tanggal')->date('d/m/Y')->sortable(),
                TextColumn::make('nama_donatur')->label('Donatur')->searchable()
                    ->formatStateUsing(fn (string $state, Donasi $r): string => $r->anonim ? 'Hamba Allah' : $state),
                TextColumn::make('jenis')->label('Jenis')->badge()->color('gray'),
                TextColumn::make('kampanye.nama')->label('Kampanye')->placeholder('—'),
                TextColumn::make('dana')->label('Dana')->badge(),
                AksiKeuangan::kolomRupiah('jumlah', 'Jumlah'),
                TextColumn::make('status')->label('Status')->badge(),
            ])
            ->filters([
                SelectFilter::make('kampanye_donasi_id')->label('Kampanye')->options(fn (): array => KampanyeDonasi::query()->pluck('nama', 'id')->all()),
                SelectFilter::make('dana')->label('Dana')->options(Dana::class),
            ])
            ->headerActions([
                Action::make('kampanye')->label('Kampanye')->icon(Heroicon::OutlinedMegaphone)->color('gray')
                    ->visible(fn (): bool => Aksi::bisa('donasi.kelola'))
                    ->schema([Grid::make(2)->schema([
                        TextInput::make('kode')->label('Kode')->required()->maxLength(20),
                        TextInput::make('nama')->label('Nama kampanye')->required()->maxLength(150),
                        PilihanKeuangan::rupiah('target', 'Target'),
                        Select::make('dana')->label('Dana')->options(Dana::class)->default(Dana::DenganPembatasan->value)->required(),
                        DatePicker::make('mulai')->label('Mulai')->default(now()->toDateString())->native(false)->displayFormat('d/m/Y')->required(),
                        DatePicker::make('selesai')->label('Selesai')->native(false)->displayFormat('d/m/Y'),
                        Textarea::make('deskripsi')->label('Deskripsi')->maxLength(2000)->columnSpanFull(),
                    ])])
                    ->action(fn (array $data) => Aksi::modal(app(SimpanKampanyeDonasi::class), [...Aksi::polos($data), 'target' => (int) ($data['target'] ?? 0)])),
                Action::make('catat')->label('Catat donasi')->icon(Heroicon::OutlinedPlus)
                    ->visible(fn (): bool => Aksi::bisa('donasi.kelola'))
                    ->modalDescription('Zakat & wakaf otomatis dana dengan pembatasan; donasi kampanye mengikuti dana kampanye.')
                    ->schema([Grid::make(2)->schema([
                        TextInput::make('nama_donatur')->label('Nama donatur')->required()->maxLength(150),
                        TextInput::make('kontak')->label('Kontak')->maxLength(60),
                        PilihanKeuangan::rupiah('jumlah')->required()->minValue(1),
                        Select::make('jenis')->label('Jenis')->options(['infak' => 'Infak', 'sedekah' => 'Sedekah', 'wakaf' => 'Wakaf', 'zakat' => 'Zakat', 'hibah' => 'Hibah'])->default('infak'),
                        Select::make('kampanye_donasi_id')->label('Kampanye')->placeholder('Tanpa kampanye')
                            ->options(fn (): array => KampanyeDonasi::query()->where('status', StatusDokumen::Aktif->value)->pluck('nama', 'id')->all()),
                        Select::make('dana')->label('Dana (bila tanpa kampanye)')->options(Dana::class)->placeholder('Tanpa pembatasan'),
                        Select::make('akun_kas_id')->label('Diterima di')->options(fn (): array => PilihanKeuangan::kasBank()),
                        Select::make('unit_id')->label('Unit')->options(fn (): array => Pilihan::unit())->placeholder('Yayasan'),
                        DatePicker::make('tanggal')->label('Tanggal')->default(now()->toDateString())->maxDate(now())->native(false)->displayFormat('d/m/Y'),
                        Toggle::make('anonim')->label('Sembunyikan nama (Hamba Allah)'),
                        TextInput::make('keterangan')->label('Keterangan')->maxLength(255)->columnSpanFull(),
                    ])])
                    ->action(fn (array $data) => Aksi::modal(app(CatatDonasi::class), [...Aksi::polos($data), 'jumlah' => (int) $data['jumlah'], 'anonim' => (bool) ($data['anonim'] ?? false)])),
            ])
            ->recordActions([
                Action::make('kwitansi')->label('Kwitansi')->icon(Heroicon::OutlinedPrinter)->color('gray')
                    ->visible(fn (Donasi $r): bool => $r->status === StatusDokumen::Diterima)
                    ->url(fn (Donasi $r): string => route('filament.admin.keuangan.kwitansi-donasi', $r->id), shouldOpenInNewTab: true),
                AksiKeuangan::ajukanVoid('donasi', fn (Donasi $r): bool => $r->status === StatusDokumen::Diterima, 'Batalkan'),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageDonasi::route('/')];
    }
}
