<?php

namespace App\Filament\Resources\GajiKomponen;

use App\Actions\Kepegawaian\AturGajiPegawai;
use App\Actions\Kepegawaian\SimpanGajiKomponen;
use App\Actions\Kepegawaian\SimpanHonorTarif;
use App\Enums\StatusKepegawaian;
use App\Enums\TipeAkun;
use App\Filament\Resources\GajiKomponen\Pages\ManageGajiKomponen;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\Pilihan;
use App\Filament\Support\PilihanKeuangan;
use App\Models\GajiKomponen;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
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
 * Master komponen gaji (pendapatan/potongan), tarif honor per jam, dan komponen gaji tiap pegawai (D-084).
 */
class GajiKomponenResource extends Resource
{
    protected static ?string $model = GajiKomponen::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedAdjustmentsHorizontal;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Sdm;

    protected static ?string $navigationLabel = 'Komponen Gaji & Honor';

    protected static ?string $modelLabel = 'komponen gaji';

    protected static ?string $pluralModelLabel = 'Komponen Gaji & Honor';

    protected static ?string $slug = 'sdm/komponen-gaji';

    protected static ?int $navigationSort = 31;

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('urutan')
            ->emptyStateHeading('Belum ada komponen gaji')
            ->emptyStateDescription('Tambahkan gaji pokok, tunjangan, dan potongan. Honor mengajar dihitung otomatis dari tarif per jam.')
            ->columns([
                TextColumn::make('kode')->label('Kode')->fontFamily('mono'),
                TextColumn::make('nama')->label('Nama'),
                TextColumn::make('jenis')->label('Jenis')->badge()->color(fn (string $state): string => $state === 'pendapatan' ? 'success' : 'warning')
                    ->formatStateUsing(fn (string $state): string => $state === 'pendapatan' ? '+ Pendapatan' : '− Potongan'),
                TextColumn::make('hitung')->label('Cara hitung')->formatStateUsing(fn (string $state): string => ['tetap' => 'Nominal tetap', 'per_hadir' => 'Per hari hadir', 'persen' => 'Persen'][$state] ?? $state),
                TextColumn::make('akun.nama')->label('Akun')->placeholder('Bawaan'),
                IconColumn::make('is_aktif')->label('Aktif')->boolean(),
            ])
            ->headerActions([
                Action::make('tarif')->label('Tarif honor per jam')->icon(Heroicon::OutlinedClock)->color('gray')
                    ->visible(fn (): bool => Aksi::bisa('gaji.kelola'))
                    ->modalDescription('Prioritas: tarif pegawai > status kepegawaian > unit > umum; berlaku sejak tanggal yang dipilih.')
                    ->schema([Grid::make(2)->schema([
                        PilihanKeuangan::rupiah('tarif_per_jam', 'Tarif per jam')->required()->minValue(0),
                        DatePicker::make('berlaku_mulai')->label('Berlaku mulai')->default(now()->startOfMonth()->toDateString())->native(false)->displayFormat('d/m/Y')->required(),
                        Select::make('unit_id')->label('Unit')->options(fn (): array => Pilihan::unit())->placeholder('Semua unit'),
                        Select::make('status_kepegawaian')->label('Status kepegawaian')->options(StatusKepegawaian::class)->placeholder('Semua status'),
                        Select::make('pegawai_id')->label('Khusus pegawai')->options(fn (): array => Pilihan::pegawai(false))->searchable()->placeholder('—'),
                        TextInput::make('keterangan')->label('Keterangan')->maxLength(255),
                    ])])
                    ->action(fn (array $data) => Aksi::modal(app(SimpanHonorTarif::class), [...Aksi::polos($data), 'tarif_per_jam' => (int) $data['tarif_per_jam']])),
                Action::make('atur')->label('Atur gaji pegawai')->icon(Heroicon::OutlinedUserCircle)->color('gray')
                    ->visible(fn (): bool => Aksi::bisa('gaji.kelola'))
                    ->schema([
                        Select::make('pegawai_id')->label('Pegawai')->options(fn (): array => Pilihan::pegawai(false))->searchable()->required(),
                        Repeater::make('komponen')->label('Komponen')->minItems(1)->defaultItems(1)->columns(2)->schema([
                            Select::make('gaji_komponen_id')->label('Komponen')->options(fn (): array => GajiKomponen::query()->where('is_aktif', true)->orderBy('urutan')->pluck('nama', 'id')->all())->required(),
                            TextInput::make('nominal')->label('Nominal / basis poin')->integer()->minValue(0)->required()
                                ->helperText('Rupiah; untuk persen isi basis poin (500 = 5%).'),
                        ]),
                    ])
                    ->action(fn (array $data) => Aksi::modal(app(AturGajiPegawai::class), [
                        'pegawai_id' => (int) $data['pegawai_id'],
                        'komponen' => array_map(fn (array $k): array => ['gaji_komponen_id' => (int) $k['gaji_komponen_id'], 'nominal' => (int) $k['nominal']], array_values($data['komponen'])),
                    ])),
                Action::make('baru')->label('Tambah komponen')->icon(Heroicon::OutlinedPlus)
                    ->visible(fn (): bool => Aksi::bisa('gaji.kelola'))
                    ->schema(self::formulir())
                    ->action(fn (array $data) => Aksi::modal(app(SimpanGajiKomponen::class), Aksi::polos($data))),
            ])
            ->recordActions([
                Action::make('ubah')->label('Ubah')->icon(Heroicon::OutlinedPencilSquare)
                    ->visible(fn (): bool => Aksi::bisa('gaji.kelola'))
                    ->fillForm(fn (GajiKomponen $r): array => $r->only(['kode', 'nama', 'jenis', 'hitung', 'akun_id', 'kena_pajak', 'is_aktif', 'urutan']))
                    ->schema(self::formulir())
                    ->action(fn (GajiKomponen $r, array $data) => Aksi::modal(app(SimpanGajiKomponen::class), [...Aksi::polos($data), 'id' => $r->id, 'is_aktif' => (bool) ($data['is_aktif'] ?? false)])),
            ]);
    }

    /** @return list<Grid> */
    private static function formulir(): array
    {
        return [Grid::make(2)->schema([
            TextInput::make('kode')->label('Kode')->required()->maxLength(20)->helperText('Huruf besar, mis. GAPOK, TUNJ_KEL, PPH21.'),
            TextInput::make('nama')->label('Nama')->required()->maxLength(100),
            Select::make('jenis')->label('Jenis')->options(['pendapatan' => 'Pendapatan', 'potongan' => 'Potongan'])->required(),
            Select::make('hitung')->label('Cara hitung')->options(['tetap' => 'Nominal tetap', 'per_hadir' => 'Per hari hadir', 'persen' => 'Persen (basis poin)'])->required(),
            Select::make('akun_id')->label('Akun')->options(fn (): array => PilihanKeuangan::akun([TipeAkun::Beban, TipeAkun::Liabilitas, TipeAkun::Aset], denganKas: false))->searchable()
                ->helperText('Wajib untuk potongan selain PPH21.'),
            TextInput::make('urutan')->label('Urutan')->integer()->default(10),
            Toggle::make('kena_pajak')->label('Objek PPh 21'),
            Toggle::make('is_aktif')->label('Aktif')->default(true),
        ])];
    }

    public static function getPages(): array
    {
        return ['index' => ManageGajiKomponen::route('/')];
    }
}
