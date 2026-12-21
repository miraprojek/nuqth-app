<?php

namespace App\Filament\Resources\Jadwal;

use App\Actions\Akademik\HapusJadwal;
use App\Enums\Hari;
use App\Filament\Resources\Jadwal\Pages\CreateJadwal;
use App\Filament\Resources\Jadwal\Pages\EditJadwal;
use App\Filament\Resources\Jadwal\Pages\ListJadwal;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\Pilihan;
use App\Models\Jadwal;
use App\Models\JamPelajaran;
use App\Models\Kelas;
use App\Models\MapelKelas;
use App\Queries\BentrokJadwal;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Jadwal pelajaran per kelas. Bentrok ustadz/ruang/slot kelas ditolak Action (D-028);
 * form menampilkan peringatan lebih awal lewat query BentrokJadwal yang sama.
 */
class JadwalResource extends Resource
{
    protected static ?string $model = Jadwal::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendar;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Akademik;

    protected static ?string $navigationLabel = 'Jadwal Pelajaran';

    protected static ?string $modelLabel = 'jadwal';

    protected static ?string $pluralModelLabel = 'Jadwal Pelajaran';

    protected static ?string $slug = 'jadwal';

    protected static ?int $navigationSort = 42;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Slot jadwal')->columns(2)->schema([
                Select::make('kelas_id')
                    ->label('Kelas')
                    ->options(fn (): array => Pilihan::kelas())
                    ->default(fn (): ?int => request()->integer('kelas_id') ?: null)
                    ->searchable()
                    ->required()
                    ->live()
                    ->disabledOn('edit'),
                Select::make('mapel_kelas_id')
                    ->label('Mapel & pengampu')
                    ->options(fn (Get $get): array => self::pilihanMapel($get('kelas_id')))
                    ->helperText('Mapel diatur di halaman kelas → Mapel & pengampu.')
                    ->required()
                    ->live(),
                Select::make('hari')->label('Hari')->options(Hari::class)->required()->live(),
                Select::make('jam_pelajaran_id')
                    ->label('Jam')
                    ->options(fn (Get $get): array => self::pilihanJam($get('kelas_id')))
                    ->required()
                    ->live(),
                Select::make('ruang_id')
                    ->label('Ruang')
                    ->helperText('Kosongkan untuk memakai ruang kelas.')
                    ->options(fn (): array => Pilihan::ruang())
                    ->searchable()
                    ->live(),
                Callout::make('Bentrok')
                    ->danger()
                    ->columnSpanFull()
                    ->description(fn (Get $get, ?Jadwal $record): string => implode(' ', array_column(self::periksaBentrok($get, $record), 'pesan')))
                    ->visible(fn (Get $get, ?Jadwal $record): bool => self::periksaBentrok($get, $record) !== []),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->emptyStateIcon(Heroicon::OutlinedCalendarDays)
            ->emptyStateHeading('Belum ada jadwal pelajaran')
            ->emptyStateDescription('Jadwal dipakai layar Absen Saya ustadz. Bentrok ustadz/ruang diperiksa otomatis saat menyimpan.')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['kelas', 'mapelKelas.mapel', 'mapelKelas.pengampu.user', 'jamPelajaran', 'ruang']))
            ->defaultSort(fn (Builder $query) => $query->orderBy('kelas_id')->orderBy('hari')->orderBy('jam_pelajaran_id'))
            ->columns([
                TextColumn::make('kelas.nama')->label('Kelas'),
                TextColumn::make('hari')->label('Hari'),
                TextColumn::make('jamPelajaran')->label('Jam')->formatStateUsing(fn (JamPelajaran $state): string => $state->label()),
                TextColumn::make('mapelKelas.mapel.nama')->label('Mapel'),
                TextColumn::make('mapelKelas.pengampu.user.name')->label(istilah('ustadz'))->placeholder('—'),
                TextColumn::make('ruang.kode')->label('Ruang')->placeholder('—'),
            ])
            ->filters([
                SelectFilter::make('kelas_id')->label('Kelas')->options(fn (): array => Pilihan::kelas())->searchable(),
                SelectFilter::make('hari')->label('Hari')->options(Hari::class),
            ])
            ->recordActions([
                EditAction::make(),
                Action::make('hapus')
                    ->label('Hapus')
                    ->icon(Heroicon::OutlinedTrash)
                    ->color('danger')
                    ->requiresConfirmation()
                    ->visible(fn (Jadwal $record): bool => auth()->user()?->can('delete', $record) ?? false)
                    ->action(fn (Jadwal $record) => Aksi::jalankanAtauBeritahu(app(HapusJadwal::class), ['jadwal_id' => $record->id])),
            ]);
    }

    /** @return array<int, string> */
    public static function pilihanMapel(mixed $kelasId): array
    {
        if (! is_numeric($kelasId)) {
            return [];
        }

        return MapelKelas::query()->with(['mapel', 'pengampu.user'])->where('kelas_id', (int) $kelasId)->get()
            ->mapWithKeys(fn (MapelKelas $mk): array => [$mk->id => $mk->mapel->nama.' — '.($mk->pengampu?->nama() ?? 'tanpa pengampu')])
            ->all();
    }

    /** @return array<int, string> */
    public static function pilihanJam(mixed $kelasId): array
    {
        $kelas = is_numeric($kelasId) ? Kelas::query()->find((int) $kelasId) : null;

        if ($kelas === null) {
            return [];
        }

        return JamPelajaran::query()
            ->where('unit_id', $kelas->unit_id)
            ->where('is_istirahat', false)
            ->orderBy('mulai')
            ->get()
            // Jam profil kelas dulu; profil lain (sore/malam) tetap bisa dipilih.
            ->sortBy(fn (JamPelajaran $j): int => $j->profil === $kelas->profil_jam ? 0 : 1)
            ->mapWithKeys(fn (JamPelajaran $j): array => [$j->id => $j->label()])
            ->all();
    }

    /** @return list<array{jenis: string, jadwal_id: int, pesan: string}> */
    private static function periksaBentrok(Get $get, ?Jadwal $record): array
    {
        $kelasId = $get('kelas_id') ?? $record?->kelas_id;
        $kelas = is_numeric($kelasId) ? Kelas::query()->find((int) $kelasId) : null;
        $jam = is_numeric($get('jam_pelajaran_id')) ? JamPelajaran::query()->find((int) $get('jam_pelajaran_id')) : null;
        $hari = $get('hari');
        $hari = $hari instanceof Hari ? $hari->value : $hari;

        if ($kelas === null || $jam === null || ! is_numeric($hari)) {
            return [];
        }

        $mk = is_numeric($get('mapel_kelas_id')) ? MapelKelas::query()->find((int) $get('mapel_kelas_id')) : null;
        $ruangId = is_numeric($get('ruang_id')) ? (int) $get('ruang_id') : $kelas->ruang_id;

        return app(BentrokJadwal::class)->cari($kelas, (int) $hari, $jam, $mk?->pegawai_id, $ruangId, $record?->id);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListJadwal::route('/'),
            'create' => CreateJadwal::route('/tambah'),
            'edit' => EditJadwal::route('/{record}/ubah'),
        ];
    }
}
