<?php

namespace App\Filament\Resources\Ekskul;

use App\Actions\Santri\Kesiswaan\AturAnggotaEkskul;
use App\Actions\Santri\Kesiswaan\BuatEkskul;
use App\Actions\Santri\Kesiswaan\CatatPresensiEkskul;
use App\Actions\Santri\Kesiswaan\NilaiEkskul;
use App\Actions\Santri\Kesiswaan\UbahEkskul;
use App\Enums\StatusKehadiran;
use App\Filament\Resources\Ekskul\Pages\ManageEkskul;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\Pilihan;
use App\Models\Ekskul;
use App\Models\EkskulAnggota;
use App\Support\Pembinaan\AksesPembinaan;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** Ekstrakurikuler: anggota, presensi, dan nilai per semester (SPEC §6.7 Kesiswaan). */
class EkskulResource extends Resource
{
    protected static ?string $model = Ekskul::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPuzzlePiece;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Pembinaan;

    protected static ?string $navigationParentItem = 'Kesiswaan';

    protected static ?string $navigationLabel = 'Ekstrakurikuler';

    protected static ?string $modelLabel = 'ekskul';

    protected static ?string $pluralModelLabel = 'Ekstrakurikuler';

    protected static ?string $slug = 'ekskul';

    protected static ?int $navigationSort = 91;

    /** @return list<Field> */
    private static function isian(bool $baru): array
    {
        return array_values(array_filter([
            $baru ? Select::make('unit_id')->label('Unit')->options(fn (): array => Pilihan::unit())->placeholder('Semua unit') : null,
            TextInput::make('nama')->label('Nama ekskul')->required()->maxLength(100),
            Select::make('bidang')->label('Bidang')->options(Ekskul::BIDANG)->required(),
            Select::make('pembina_id')->label('Pembina')->options(fn (): array => Pilihan::pegawai(false))->searchable(),
            TextInput::make('jadwal')->label('Jadwal')->placeholder('Kamis 15.30')->maxLength(150),
            TextInput::make('tempat')->label('Tempat')->maxLength(100),
            TextInput::make('kapasitas')->label('Kapasitas')->numeric()->minValue(1)->maxValue(300)->default(40),
            $baru ? null : Toggle::make('is_aktif')->label('Aktif'),
        ]));
    }

    /** @return array<int, string> */
    private static function anggota(Ekskul $e): array
    {
        return EkskulAnggota::query()->with(['santri' => fn ($q) => $q->withoutGlobalScopes(['unit', 'kelas'])])->where('ekskul_id', $e->id)->whereNull('keluar_pada')->get()
            ->sortBy(fn (EkskulAnggota $a): string => $a->santri->nama)->mapWithKeys(fn (EkskulAnggota $a): array => [$a->santri_id => $a->santri->nama])->all();
    }

    public static function table(Table $table): Table
    {
        return $table
            ->emptyStateIcon(Heroicon::OutlinedPuzzlePiece)
            ->emptyStateHeading('Belum ada ekstrakurikuler')
            ->emptyStateDescription('Tambahkan ekskul, pembina, lalu anggotanya.')
            ->defaultSort('nama')
            ->modifyQueryUsing(function (Builder $query): Builder {
                $ids = AksesPembinaan::ekskul(Aksi::actor());

                return $query->with('pembina.user')->withCount('anggotaAktif')->when($ids !== null && ! Aksi::bisa('ekskul.view'), fn (Builder $q) => $q->whereIn('id', $ids));
            })
            ->columns([
                TextColumn::make('nama')->label('Ekskul')->searchable()->description(fn (Ekskul $r): ?string => $r->jadwal),
                TextColumn::make('bidang')->label('Bidang')->formatStateUsing(fn (string $state): string => Ekskul::BIDANG[$state] ?? $state)->badge()->color('info'),
                TextColumn::make('pembina_id')->label('Pembina')->formatStateUsing(fn (Ekskul $r): string => $r->pembina?->nama() ?? '—')->placeholder('—'),
                TextColumn::make('anggota_aktif_count')->label('Anggota')->alignEnd()->formatStateUsing(fn (Ekskul $r): string => $r->anggota_aktif_count.' / '.$r->kapasitas),
                IconColumn::make('is_aktif')->label('Aktif')->boolean(),
            ])
            ->filters([SelectFilter::make('bidang')->label('Bidang')->options(Ekskul::BIDANG)])
            ->headerActions([
                Action::make('tambah')->label('Tambah ekskul')->icon(Heroicon::OutlinedPlus)
                    ->visible(fn (): bool => Aksi::bisa('ekskul.kelola'))
                    ->schema(self::isian(true))
                    ->action(fn (array $data) => Aksi::modal(app(BuatEkskul::class), Aksi::polos($data))),
            ])
            ->recordActions([
                Action::make('presensi')->label('Presensi')->icon(Heroicon::OutlinedCheckBadge)
                    ->visible(fn (Ekskul $r): bool => $r->anggota_aktif_count > 0 && Aksi::bisa('ekskul.presensi'))
                    ->fillForm(fn (Ekskul $r): array => ['tanggal' => now()->toDateString(), 'hadir' => array_keys(self::anggota($r))])
                    ->schema(fn (Ekskul $r): array => [
                        DatePicker::make('tanggal')->label('Tanggal')->maxDate(now())->required(),
                        CheckboxList::make('hadir')->label('Hadir')->options(self::anggota($r))->columns(2)->bulkToggleable(),
                        CheckboxList::make('izin')->label('Izin/sakit (tidak hadir dengan keterangan)')->options(self::anggota($r))->columns(2),
                    ])
                    ->action(function (Ekskul $r, array $data): void {
                        $hadir = array_map('intval', $data['hadir'] ?? []);
                        $izin = array_map('intval', $data['izin'] ?? []);
                        $entri = [];

                        foreach (array_keys(self::anggota($r)) as $id) {
                            $entri[] = ['santri_id' => $id, 'status' => (in_array($id, $hadir, true) ? StatusKehadiran::Hadir : (in_array($id, $izin, true) ? StatusKehadiran::Izin : StatusKehadiran::Alpa))->value];
                        }

                        Aksi::modal(app(CatatPresensiEkskul::class), ['ekskul_id' => $r->id, 'tanggal' => $data['tanggal'], 'entri' => $entri]);
                    }),
                ActionGroup::make([
                    Action::make('anggota')->label('Atur anggota')->icon(Heroicon::OutlinedUsers)
                        ->visible(fn (): bool => Aksi::bisa('ekskul.kelola'))
                        ->fillForm(fn (Ekskul $r): array => ['santri_ids' => array_keys(self::anggota($r))])
                        ->schema([Pilihan::santri('santri_ids', true, 'Anggota')])
                        ->action(fn (Ekskul $r, array $data) => Aksi::modal(app(AturAnggotaEkskul::class), ['ekskul_id' => $r->id, 'santri_ids' => array_map('intval', $data['santri_ids'] ?? [])])),
                    Action::make('nilai')->label('Nilai semester')->icon(Heroicon::OutlinedStar)
                        ->visible(fn (Ekskul $r): bool => $r->anggota_aktif_count > 0 && Aksi::bisa('ekskul.presensi'))
                        ->schema(fn (Ekskul $r): array => [
                            Radio::make('semester')->label('Semester')->options(['ganjil' => 'Ganjil', 'genap' => 'Genap'])->inline()->required(),
                            ...array_map(fn (int $id, string $nama) => Select::make("nilai.{$id}")->label($nama)->options(EkskulAnggota::NILAI), array_keys(self::anggota($r)), self::anggota($r)),
                        ])
                        ->action(function (Ekskul $r, array $data): void {
                            $entri = [];

                            foreach ((array) ($data['nilai'] ?? []) as $id => $nilai) {
                                if (filled($nilai)) {
                                    $entri[] = ['santri_id' => (int) $id, 'nilai' => $nilai];
                                }
                            }

                            Aksi::modal(app(NilaiEkskul::class), ['ekskul_id' => $r->id, 'semester' => $data['semester'] ?? null, 'entri' => $entri]);
                        }),
                    Action::make('ubah')->label('Ubah')->icon(Heroicon::OutlinedPencilSquare)
                        ->visible(fn (): bool => Aksi::bisa('ekskul.kelola'))
                        ->fillForm(fn (Ekskul $r): array => $r->only(['nama', 'bidang', 'pembina_id', 'jadwal', 'tempat', 'kapasitas', 'is_aktif']))
                        ->schema(self::isian(false))
                        ->action(fn (Ekskul $r, array $data) => Aksi::modal(app(UbahEkskul::class), ['id' => $r->id, ...$data])),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageEkskul::route('/')];
    }
}
