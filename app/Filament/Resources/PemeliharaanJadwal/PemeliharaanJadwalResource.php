<?php

namespace App\Filament\Resources\PemeliharaanJadwal;

use App\Actions\Sarpras\CatatPemeliharaan;
use App\Actions\Sarpras\SimpanJadwalPemeliharaan;
use App\Filament\Resources\PemeliharaanJadwal\Pages\ManagePemeliharaanJadwal;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\Pilihan;
use App\Filament\Support\PilihanKeuangan;
use App\Models\Inventaris;
use App\Models\PemeliharaanJadwal;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** Pemeliharaan terjadwal (SPEC §6.14): interval hari, PJ diingatkan saat jatuh tempo, log hasil & biaya. */
class PemeliharaanJadwalResource extends Resource
{
    protected static ?string $model = PemeliharaanJadwal::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Sdm;

    protected static ?string $navigationLabel = 'Pemeliharaan';

    protected static ?string $modelLabel = 'jadwal pemeliharaan';

    protected static ?string $pluralModelLabel = 'Pemeliharaan';

    protected static ?string $slug = 'sarpras/pemeliharaan';

    protected static ?int $navigationSort = 85;

    /** @return array<int, Component> */
    private static function isian(): array
    {
        return [Grid::make(2)->schema([
            TextInput::make('nama')->label('Pekerjaan')->required()->maxLength(150)->placeholder('Servis AC, kuras tandon…')->columnSpanFull(),
            Select::make('ruang_id')->label('Ruang')->searchable()->options(fn (): array => Pilihan::ruang()),
            Select::make('inventaris_id')->label('Barang')->searchable()
                ->options(fn (): array => Inventaris::query()->orderBy('nama')->get()->mapWithKeys(fn (Inventaris $i): array => [$i->id => "{$i->kode} · {$i->nama}"])->all()),
            TextInput::make('interval_hari')->label('Setiap (hari)')->numeric()->minValue(1)->maxValue(3650)->required()->default(90),
            DatePicker::make('berikutnya')->label('Jadwal berikutnya')->required()->native(false)->displayFormat('d/m/Y'),
            Pilihan::pengguna('pj_user_id', 'Penanggung jawab'),
            Toggle::make('aktif')->label('Aktif')->default(true)->inline(false),
        ])];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function input(array $data): array
    {
        return [...Aksi::polos($data), 'interval_hari' => (int) $data['interval_hari'], 'aktif' => (bool) ($data['aktif'] ?? false),
            'berikutnya' => substr((string) $data['berikutnya'], 0, 10)];
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('berikutnya')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['ruang', 'inventaris', 'pj'])->withCount('log'))
            ->emptyStateIcon(Heroicon::OutlinedCog6Tooth)
            ->emptyStateHeading('Belum ada jadwal pemeliharaan')
            ->columns([
                TextColumn::make('nama')->label('Pekerjaan')->searchable()->wrap()
                    ->description(fn (PemeliharaanJadwal $r): string => $r->inventaris->nama ?? $r->ruang->nama ?? '—'),
                TextColumn::make('interval_hari')->label('Interval')->suffix(' hari')->extraAttributes(['class' => 'nq-angka'])->alignEnd(),
                TextColumn::make('berikutnya')->label('Berikutnya')->date('d/m/Y')->sortable()
                    ->color(fn (PemeliharaanJadwal $r): ?string => $r->berikutnya->lte(today()) ? 'danger' : null)
                    ->description(fn (PemeliharaanJadwal $r): ?string => $r->aktif && $r->berikutnya->lte(today()) ? '⚠ jatuh tempo' : null),
                TextColumn::make('pj.name')->label('PJ')->placeholder('—'),
                TextColumn::make('log_count')->label('Riwayat')->extraAttributes(['class' => 'nq-angka'])->alignEnd(),
                IconColumn::make('aktif')->label('Aktif')->boolean(),
            ])
            ->filters([Filter::make('jatuh_tempo')->label('Jatuh tempo')->query(fn (Builder $q) => $q->where('aktif', true)->whereDate('berikutnya', '<=', today()))])
            ->headerActions([
                Action::make('tambah')->label('Tambah jadwal')->icon(Heroicon::OutlinedPlus)->visible(fn (): bool => Aksi::bisa('sarpras.kelola'))
                    ->schema(self::isian())->modalWidth('2xl')
                    ->action(fn (array $data) => Aksi::modal(app(SimpanJadwalPemeliharaan::class), self::input($data))),
            ])
            ->recordActions([
                Action::make('catat')->label('Catat dikerjakan')->icon(Heroicon::OutlinedCheckCircle)
                    ->visible(fn (PemeliharaanJadwal $r): bool => Aksi::bisa('sarpras.kelola') || $r->pj_user_id === auth()->id())
                    ->schema([
                        DatePicker::make('tanggal')->label('Tanggal')->default(now()->toDateString())->maxDate(now())->native(false)->displayFormat('d/m/Y'),
                        Textarea::make('hasil')->label('Hasil pekerjaan')->required()->rows(3)->maxLength(500),
                        PilihanKeuangan::rupiah('biaya', 'Biaya'),
                    ])
                    ->action(fn (array $data, PemeliharaanJadwal $r) => Aksi::modal(app(CatatPemeliharaan::class), ['pemeliharaan_jadwal_id' => $r->id,
                        'tanggal' => filled($data['tanggal'] ?? null) ? substr((string) $data['tanggal'], 0, 10) : null, 'hasil' => $data['hasil'],
                        'biaya' => filled($data['biaya'] ?? null) ? (int) $data['biaya'] : null])),
                Action::make('ubah')->label('Ubah')->icon(Heroicon::OutlinedPencilSquare)->color('gray')->visible(fn (): bool => Aksi::bisa('sarpras.kelola'))
                    ->fillForm(fn (PemeliharaanJadwal $r): array => [...$r->only(['nama', 'ruang_id', 'inventaris_id', 'interval_hari', 'pj_user_id', 'aktif']), 'berikutnya' => $r->berikutnya->toDateString()])
                    ->schema(self::isian())->modalWidth('2xl')
                    ->action(fn (array $data, PemeliharaanJadwal $r) => Aksi::modal(app(SimpanJadwalPemeliharaan::class), [...self::input($data), 'pemeliharaan_jadwal_id' => $r->id])),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManagePemeliharaanJadwal::route('/')];
    }
}
