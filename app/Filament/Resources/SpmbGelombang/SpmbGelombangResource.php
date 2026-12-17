<?php

namespace App\Filament\Resources\SpmbGelombang;

use App\Actions\Spmb\SimpanGelombang;
use App\Actions\Spmb\TetapkanKelulusanSpmb;
use App\Enums\StatusPendaftar;
use App\Filament\Resources\SpmbGelombang\Pages\ManageSpmbGelombang;
use App\Filament\Resources\SpmbPendaftar\SpmbPendaftarResource;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\Pilihan;
use App\Models\SpmbGelombang;
use App\Models\SpmbJalur;
use App\Models\TagihanJenis;
use App\Support\AksesUnit;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Gelombang SPMB (SPEC §6.2): jadwal buka–tutup, kuota gelombang & per jalur, biaya, komponen tes berbobot,
 * dan penetapan kelulusan otomatis sesuai kuota (R2).
 */
class SpmbGelombangResource extends Resource
{
    protected static ?string $model = SpmbGelombang::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDateRange;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Akademik;

    protected static ?string $navigationLabel = 'Gelombang SPMB';

    protected static ?string $modelLabel = 'gelombang SPMB';

    protected static ?string $pluralModelLabel = 'Gelombang SPMB';

    protected static ?string $slug = 'spmb/gelombang';

    protected static ?int $navigationSort = 91;

    public static function getEloquentQuery(): Builder
    {
        $unit = AksesUnit::idsTerbatasSaatIni();

        return parent::getEloquentQuery()->with(['unit', 'jalur', 'komponen'])->withCount('pendaftar')
            ->when($unit !== null, fn (Builder $q) => $q->whereIn('unit_id', $unit));
    }

    /** @return array<int, Component> */
    private static function isian(): array
    {
        return [
            Section::make('Jadwal & kuota')->schema([Grid::make(3)->schema([
                Select::make('unit_id')->label('Unit / jenjang')->options(fn (): array => Pilihan::unit())->required()->live(),
                TextInput::make('nama')->label('Nama gelombang')->required()->maxLength(100)->placeholder('Gelombang 1 2027/2028'),
                Select::make('tahun_ajaran_id')->label('Tahun ajaran masuk')->options(fn ($get): array => Pilihan::tahunAjaran($get('unit_id') ? (int) $get('unit_id') : null, false)),
                DatePicker::make('buka')->label('Dibuka')->required()->native(false),
                DatePicker::make('tutup')->label('Ditutup')->required()->native(false)->afterOrEqual('buka'),
                DatePicker::make('pengumuman_pada')->label('Pengumuman')->native(false),
                TextInput::make('kuota')->label('Kuota gelombang')->numeric()->integer()->minValue(1),
                TextInput::make('biaya_daftar')->label('Biaya pendaftaran (Rp)')->numeric()->integer()->minValue(0)->extraInputAttributes(['class' => 'nq-angka']),
                TextInput::make('biaya_daftar_ulang')->label('Biaya daftar ulang (Rp)')->numeric()->integer()->minValue(1)->extraInputAttributes(['class' => 'nq-angka']),
                Select::make('tagihan_jenis_id')->label('Jenis tagihan daftar ulang')->helperText('Bila diisi, tagihan terbit otomatis saat daftar ulang.')
                    ->options(fn (): array => TagihanJenis::query()->where('is_aktif', true)->orderBy('nama')->pluck('nama', 'id')->all())->searchable(),
                Toggle::make('is_aktif')->label('Aktif (tampil di publik saat dalam jadwal)')->default(true)->columnSpan(2),
                Textarea::make('keterangan')->label('Keterangan')->rows(2)->maxLength(2000)->columnSpanFull(),
            ])]),
            Section::make('Jalur & kuota per jalur')->schema([
                Repeater::make('jalur')->hiddenLabel()->minItems(1)->defaultItems(1)->grid(2)->schema([
                    Select::make('spmb_jalur_id')->label('Jalur')->required()->distinct()
                        ->options(fn (): array => SpmbJalur::query()->where('is_aktif', true)->orderBy('nama')->pluck('nama', 'id')->all()),
                    TextInput::make('kuota')->label('Kuota jalur')->numeric()->integer()->minValue(1)->placeholder('tanpa batas'),
                ]),
            ]),
            Section::make('Komponen tes (total bobot 100)')->collapsed()->schema([
                Repeater::make('komponen')->hiddenLabel()->defaultItems(0)->maxItems(10)->columns(4)->schema([
                    TextInput::make('kode')->label('Kode')->required()->maxLength(30)->regex('/^[a-z0-9_]+$/')->placeholder('quran'),
                    TextInput::make('nama')->label('Nama')->required()->maxLength(100),
                    TextInput::make('bobot')->label('Bobot %')->required()->numeric()->integer()->minValue(1)->maxValue(100),
                    TextInput::make('nilai_minimal')->label('Nilai minimal')->numeric()->integer()->minValue(0)->maxValue(100),
                ]),
            ]),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function input(array $data): array
    {
        $d = Aksi::polos($data);
        $d['is_aktif'] = (bool) ($data['is_aktif'] ?? false);
        $d['jalur'] = array_values(array_map(fn (array $j): array => array_filter(['spmb_jalur_id' => (int) $j['spmb_jalur_id'], 'kuota' => filled($j['kuota'] ?? null) ? (int) $j['kuota'] : null], fn ($v) => $v !== null), (array) ($data['jalur'] ?? [])));
        $d['komponen'] = array_values(array_map(fn (array $k): array => array_filter([
            'kode' => $k['kode'], 'nama' => $k['nama'], 'bobot' => (int) $k['bobot'], 'nilai_minimal' => filled($k['nilai_minimal'] ?? null) ? (int) $k['nilai_minimal'] : null,
        ], fn ($v) => $v !== null), (array) ($data['komponen'] ?? [])));
        foreach (['kuota', 'biaya_daftar', 'biaya_daftar_ulang', 'unit_id', 'tahun_ajaran_id', 'tagihan_jenis_id'] as $k) {
            if (isset($d[$k])) {
                $d[$k] = (int) $d[$k];
            }
        }

        return $d;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('buka', 'desc')
            ->emptyStateIcon(Heroicon::OutlinedCalendarDateRange)
            ->emptyStateHeading('Belum ada gelombang SPMB')
            ->emptyStateDescription('Buat jalur dulu, lalu buka gelombang. Gelombang aktif dalam jadwal otomatis muncul di beranda publik & formulir /daftar.')
            ->columns([
                TextColumn::make('nama')->label('Gelombang')->weight('bold')->searchable()->description(fn (SpmbGelombang $record): string => $record->unit->nama),
                TextColumn::make('jadwal')->label('Jadwal')->state(fn (SpmbGelombang $record): string => $record->buka->translatedFormat('j M').' – '.$record->tutup->translatedFormat('j M Y')),
                TextColumn::make('status')->label('Status')->badge()
                    ->state(fn (SpmbGelombang $record): string => $record->isTerbuka() ? 'Dibuka' : ($record->tutup->isPast() ? 'Ditutup' : ($record->is_aktif ? 'Belum dibuka' : 'Nonaktif')))
                    ->color(fn (string $state): string => $state === 'Dibuka' ? 'success' : 'gray')
                    ->icon(fn (string $state): Heroicon => $state === 'Dibuka' ? Heroicon::OutlinedLockOpen : Heroicon::OutlinedLockClosed),
                TextColumn::make('jalur.nama')->label('Jalur')->badge()->color('gray'),
                TextColumn::make('pendaftar_count')->label('Pendaftar')->alignEnd()->extraAttributes(['class' => 'nq-angka'])
                    ->url(fn (SpmbGelombang $record): string => SpmbPendaftarResource::getUrl('index', ['filters' => ['spmb_gelombang_id' => ['value' => $record->id]]])),
                TextColumn::make('kuota')->label('Kuota')->alignEnd()->extraAttributes(['class' => 'nq-angka'])->placeholder('—'),
            ])
            ->headerActions([
                Action::make('tambah')->label('Buka gelombang')->icon(Heroicon::OutlinedPlus)->visible(fn (): bool => Aksi::bisa('spmb.kelola'))
                    ->schema(self::isian())->modalWidth('5xl')
                    ->action(fn (array $data) => Aksi::modal(app(SimpanGelombang::class), self::input($data))),
            ])
            ->recordActions([
                Action::make('tetapkan')->label('Tetapkan kelulusan')->icon(Heroicon::OutlinedTrophy)->color('primary')
                    ->visible(fn (SpmbGelombang $record): bool => Aksi::bisa('spmb.tetapkan') && $record->pendaftar()->where('status', StatusPendaftar::Terverifikasi->value)->exists())
                    ->modalDescription('Pendaftar terverifikasi diurutkan per jalur menurut nilai akhir; teratas sesuai kuota diterima, berikutnya cadangan, sisanya tidak diterima. Pendaftar diterima mendapat notifikasi WhatsApp.')
                    ->schema([TextInput::make('cadangan')->label('Jumlah cadangan per jalur')->numeric()->integer()->minValue(0)->default(0)])
                    ->action(fn (array $data, SpmbGelombang $record) => Aksi::modal(app(TetapkanKelulusanSpmb::class), ['spmb_gelombang_id' => $record->id, 'cadangan' => (int) ($data['cadangan'] ?? 0)])),
                Action::make('ubah')->label('Ubah')->icon(Heroicon::OutlinedPencilSquare)->color('gray')->visible(fn (): bool => Aksi::bisa('spmb.kelola'))
                    ->fillForm(fn (SpmbGelombang $record): array => [
                        ...$record->only(['unit_id', 'tahun_ajaran_id', 'nama', 'kuota', 'biaya_daftar', 'biaya_daftar_ulang', 'tagihan_jenis_id', 'keterangan', 'is_aktif']),
                        'buka' => $record->buka->toDateString(), 'tutup' => $record->tutup->toDateString(), 'pengumuman_pada' => $record->pengumuman_pada?->toDateString(),
                        'jalur' => $record->jalur->map(fn (SpmbJalur $j): array => ['spmb_jalur_id' => $j->id, 'kuota' => $j->getAttribute('pivot')?->kuota])->all(),
                        'komponen' => $record->komponen->map(fn ($k): array => $k->only(['kode', 'nama', 'bobot', 'nilai_minimal']))->all(),
                    ])
                    ->schema(self::isian())->modalWidth('5xl')
                    ->action(fn (array $data, SpmbGelombang $record) => Aksi::modal(app(SimpanGelombang::class), [...self::input($data), 'spmb_gelombang_id' => $record->id])),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageSpmbGelombang::route('/')];
    }
}
