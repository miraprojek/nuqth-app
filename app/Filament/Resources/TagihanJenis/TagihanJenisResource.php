<?php

namespace App\Filament\Resources\TagihanJenis;

use App\Actions\Keuangan\SimpanJenisTagihan;
use App\Enums\Dana;
use App\Enums\KategoriTagihan;
use App\Enums\TipeAkun;
use App\Filament\Resources\TagihanJenis\Pages\ManageTagihanJenis;
use App\Filament\Support\Aksi;
use App\Filament\Support\AksiKeuangan;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\Pilihan;
use App\Filament\Support\PilihanKeuangan;
use App\Models\TagihanJenis;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Jenis tagihan (SPP/syahriah, makan, asrama, daftar ulang, kitab, seragam, kegiatan): nominal bawaan,
 * akun pendapatan & dana (ISAK 35), periodik bulanan atau sekali.
 */
class TagihanJenisResource extends Resource
{
    protected static ?string $model = TagihanJenis::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTag;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Keuangan;

    protected static ?string $navigationParentItem = 'Tagihan';

    protected static ?string $navigationLabel = 'Jenis Tagihan';

    protected static ?string $modelLabel = 'jenis tagihan';

    protected static ?string $pluralModelLabel = 'Jenis Tagihan';

    protected static ?string $slug = 'keuangan/jenis-tagihan';

    protected static ?int $navigationSort = 21;

    /** @return list<Grid> */
    private static function isian(): array
    {
        return [Grid::make(2)->schema([
            TextInput::make('kode')->label('Kode')->required()->maxLength(20)->alphaDash(),
            TextInput::make('nama')->label('Nama')->required()->maxLength(120),
            Select::make('kategori')->label('Kategori')->options(KategoriTagihan::class)->required(),
            Select::make('unit_id')->label('Unit')->options(fn (): array => Pilihan::unit())->placeholder('Semua unit'),
            Select::make('akun_pendapatan_id')->label('Akun pendapatan')->options(fn (): array => PilihanKeuangan::akun([TipeAkun::Pendapatan]))->searchable()->required(),
            Select::make('dana')->label('Dana')->options(Dana::class)->default(Dana::TanpaPembatasan->value)->required()
                ->helperText('Dengan pembatasan: dana yang peruntukannya ditentukan pemberi (mis. infak pembangunan).'),
            PilihanKeuangan::rupiah('nominal_bawaan', 'Nominal bawaan')->required()->minValue(0),
            Select::make('periodik')->label('Periode')->options(['bulanan' => 'Bulanan', 'sekali' => 'Sekali'])->default('bulanan')->required(),
            TextInput::make('jatuh_tempo_hari')->label('Jatuh tempo (tanggal)')->integer()->minValue(1)->maxValue(28)->default(10)->required()
                ->helperText('Tanggal jatuh tempo dalam bulan tagihan (1–28).'),
            Toggle::make('is_aktif')->label('Aktif')->default(true),
        ])];
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('kode')
            ->emptyStateIcon(Heroicon::OutlinedTag)
            ->emptyStateHeading('Belum ada jenis tagihan')
            ->emptyStateDescription('Buat jenis tagihan dulu (mis. SPP), lalu terbitkan tagihan massal.')
            ->columns([
                TextColumn::make('kode')->label('Kode')->fontFamily('mono')->searchable(),
                TextColumn::make('nama')->label('Nama')->searchable()->description(fn (TagihanJenis $r): string => $r->kategori->getLabel()),
                TextColumn::make('unit.nama')->label('Unit')->placeholder('Semua unit'),
                AksiKeuangan::kolomRupiah('nominal_bawaan', 'Nominal'),
                TextColumn::make('periodik')->label('Periode')->formatStateUsing(fn (string $state): string => ucfirst($state)),
                TextColumn::make('dana')->label('Dana')->badge()->color('gray'),
                IconColumn::make('is_aktif')->label('Aktif')->boolean(),
            ])
            ->headerActions([
                Action::make('tambah')->label('Tambah jenis tagihan')->icon(Heroicon::OutlinedPlus)
                    ->visible(fn (): bool => Aksi::bisa('tagihan.kelola'))
                    ->schema(self::isian())
                    ->action(fn (array $data) => Aksi::modal(app(SimpanJenisTagihan::class), Aksi::polos($data) + ['is_aktif' => (bool) ($data['is_aktif'] ?? true), 'nominal_bawaan' => (int) ($data['nominal_bawaan'] ?? 0)])),
            ])
            ->recordActions([
                Action::make('ubah')->label('Ubah')->icon(Heroicon::OutlinedPencilSquare)
                    ->visible(fn (): bool => Aksi::bisa('tagihan.kelola'))
                    ->fillForm(fn (TagihanJenis $r): array => $r->only(['kode', 'nama', 'kategori', 'unit_id', 'akun_pendapatan_id', 'dana', 'nominal_bawaan', 'periodik', 'jatuh_tempo_hari', 'is_aktif']))
                    ->schema(self::isian())
                    ->action(fn (TagihanJenis $r, array $data) => Aksi::modal(app(SimpanJenisTagihan::class), ['id' => $r->id, ...Aksi::polos($data), 'is_aktif' => (bool) ($data['is_aktif'] ?? false), 'nominal_bawaan' => (int) ($data['nominal_bawaan'] ?? 0)])),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageTagihanJenis::route('/')];
    }
}
