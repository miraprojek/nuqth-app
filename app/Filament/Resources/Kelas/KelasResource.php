<?php

namespace App\Filament\Resources\Kelas;

use App\Actions\Akademik\HapusKelas;
use App\Enums\ProfilJam;
use App\Enums\ProgramTmi;
use App\Enums\TipeRombel;
use App\Filament\Pages\JadwalKelas;
use App\Filament\Resources\Kelas\Pages\CreateKelas;
use App\Filament\Resources\Kelas\Pages\EditKelas;
use App\Filament\Resources\Kelas\Pages\ListKelas;
use App\Filament\Resources\Kelas\RelationManagers\AnggotaRelationManager;
use App\Filament\Resources\Kelas\RelationManagers\PengampuRelationManager;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\Pilihan;
use App\Models\Kelas;
use App\Models\Mapel;
use App\Models\Unit;
use App\Models\User;
use App\Support\Akademik\KonteksRombel;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** Kelas per tahun ajaran + anggota (riwayat kelas) + pengampu mapel (SPEC §6.1). */
class KelasResource extends Resource
{
    protected static ?string $model = Kelas::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleGroup;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Akademik;

    protected static ?string $navigationLabel = 'Kelas';

    protected static ?string $modelLabel = 'kelas';

    protected static ?string $pluralModelLabel = 'Kelas';

    protected static ?string $slug = 'kelas';

    protected static ?string $recordTitleAttribute = 'nama';

    protected static ?int $navigationSort = 40;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Kelas')->columns(2)->schema([
                Select::make('unit_id')
                    ->label('Unit')
                    ->options(fn (): array => Pilihan::unit())
                    ->required()
                    ->live()
                    ->afterStateUpdated(fn (Set $set, mixed $state) => $set('tipe_rombel', TipeRombel::bawaan(Unit::query()->find($state)?->jenjang)->value))
                    ->disabledOn('edit'),
                Select::make('tahun_ajaran_id')
                    ->label('Tahun ajaran')
                    ->options(fn (Get $get): array => filled($get('unit_id')) ? Pilihan::tahunAjaran((int) $get('unit_id')) : [])
                    ->required()
                    ->disabledOn('edit'),
                Select::make('tipe_rombel')->label('Jalur rombel')->options(TipeRombel::class)->required()->live()
                    ->helperText('Rombel Pondok / TMI hanya memuat mapel kepesantrenan; rombel Formal hanya mapel umum, kejuruan, dan P5.'),
                Select::make('program')->label('Program')->options(ProgramTmi::class)->default(ProgramTmi::Biasa->value)
                    ->helperText('Intensif: tingkat 1, 3, atau 6 (1 Int, 3 Int, 6 Int).')
                    ->visible(fn (Get $get): bool => ($t = $get('tipe_rombel')) === TipeRombel::PondokTmi || $t === TipeRombel::PondokTmi->value),
                TextInput::make('tingkat')->label('Tingkat')->numeric()->minValue(1)->maxValue(12)->required(),
                TextInput::make('nama')->label('Nama kelas')->placeholder('7A')->required()->maxLength(30),
                Select::make('wali_kelas_id')
                    ->label('Wali kelas')
                    ->options(fn (): array => Pilihan::pegawai())
                    ->searchable(),
                Select::make('ruang_id')
                    ->label('Ruang')
                    ->options(fn (Get $get): array => Pilihan::ruang(filled($get('unit_id')) ? (int) $get('unit_id') : null))
                    ->searchable(),
                Select::make('profil_jam')->label('Profil jam')->options(ProfilJam::class)->default(ProfilJam::Pagi->value)->required(),
                TextInput::make('kapasitas')->label('Kapasitas')->numeric()->minValue(1)->maxValue(100)->default(32)->required(),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->emptyStateIcon(Heroicon::OutlinedRectangleGroup)
            ->emptyStateHeading('Belum ada kelas')
            ->emptyStateDescription('Buat kelas per unit & tahun ajaran, lalu tempatkan santri dan wali kelasnya.')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['unit', 'tahunAjaran', 'waliKelas.user', 'ruang'])->withCount('anggotaAktif'))
            ->defaultSort(fn (Builder $query) => $query->orderBy('unit_id')->orderBy('tingkat')->orderBy('nama'))
            ->columns([
                TextColumn::make('unit.nama')->label('Unit'),
                TextColumn::make('tahunAjaran.nama')->label('Tahun ajaran'),
                TextColumn::make('nama')->label('Kelas')->searchable(),
                TextColumn::make('tipe_rombel')->label('Jalur')->badge(),
                TextColumn::make('tingkat')->label('Tingkat')->formatStateUsing(fn (Kelas $record): string => $record->labelTingkat()),
                TextColumn::make('waliKelas.user.name')->label('Wali kelas')->placeholder('—'),
                TextColumn::make('ruang.kode')->label('Ruang')->placeholder('—'),
                TextColumn::make('anggota_aktif_count')
                    ->label(istilah('santri'))
                    ->formatStateUsing(fn (int $state, Kelas $record): string => "{$state}/{$record->kapasitas}"),
            ])
            ->filters([
                SelectFilter::make('unit_id')->label('Unit')->options(fn (): array => Pilihan::unit()),
                SelectFilter::make('mapel')->label('Mapel')->searchable()
                    ->options(fn (): array => Mapel::query()->with('unit')->orderBy('nama')->get()->mapWithKeys(fn (Mapel $m): array => [$m->id => "{$m->nama} ({$m->unit->kode})"])->all())
                    ->query(fn (Builder $query, array $data): Builder => $query->when($data['value'] ?? null, fn (Builder $q, mixed $id) => $q->whereHas('mapelKelas', fn (Builder $m) => $m->where('mapel_id', $id)))),
                SelectFilter::make('tipe_rombel')->label('Jalur rombel')->options(TipeRombel::class)
                    ->default(fn (): ?string => ($u = auth()->user()) instanceof User ? KonteksRombel::tipeBawaan($u)?->value : null),
                TernaryFilter::make('ta_aktif')
                    ->label('Tahun ajaran aktif')
                    ->default(true)
                    ->queries(
                        true: fn (Builder $query) => $query->whereHas('tahunAjaran', fn ($t) => $t->where('is_aktif', true)),
                        false: fn (Builder $query) => $query->whereHas('tahunAjaran', fn ($t) => $t->where('is_aktif', false)),
                    ),
            ])
            ->recordActions([
                EditAction::make()->label('Kelola'),
                ActionGroup::make([
                    Action::make('jadwal')
                        ->label('Jadwal kelas')
                        ->icon(Heroicon::OutlinedTableCells)
                        ->url(fn (Kelas $record): string => JadwalKelas::getUrl(['kelas' => $record->id])),
                    Action::make('kartu')
                        ->label('Cetak kartu '.mb_strtolower(istilah('santri')))
                        ->icon(Heroicon::OutlinedIdentification)
                        ->visible(fn (): bool => auth()->user()?->can('santri.cetak') ?? false)
                        ->url(fn (Kelas $record): string => route('filament.admin.cetak.kartu-santri', ['kelas' => $record->id]), shouldOpenInNewTab: true),
                    Action::make('kartuA4')
                        ->label('Kartu lembar A4')
                        ->icon(Heroicon::OutlinedIdentification)
                        ->visible(fn (): bool => auth()->user()?->can('santri.cetak') ?? false)
                        ->url(fn (Kelas $record): string => route('filament.admin.cetak.kartu-santri', ['kelas' => $record->id, 'lembar' => 'a4']), shouldOpenInNewTab: true),
                    Action::make('hapus')
                        ->label('Hapus')
                        ->icon(Heroicon::OutlinedTrash)
                        ->color('danger')
                        ->requiresConfirmation()
                        ->modalDescription('Kelas yang sudah punya anggota atau jadwal tidak dapat dihapus.')
                        ->visible(fn (Kelas $record): bool => auth()->user()?->can('delete', $record) ?? false)
                        ->action(fn (Kelas $record) => Aksi::jalankanAtauBeritahu(app(HapusKelas::class), ['kelas_id' => $record->id])),
                ]),
            ]);
    }

    public static function getRelations(): array
    {
        return [
            AnggotaRelationManager::class,
            PengampuRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListKelas::route('/'),
            'create' => CreateKelas::route('/tambah'),
            'edit' => EditKelas::route('/{record}/ubah'),
        ];
    }
}
