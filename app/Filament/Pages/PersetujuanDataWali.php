<?php

namespace App\Filament\Pages;

use App\Actions\Absensi\CatatPersetujuanData;
use App\Actions\Absensi\HapusWajah;
use App\Enums\CaraPersetujuan;
use App\Enums\JenisOrang;
use App\Enums\JenisPersetujuanData;
use App\Enums\StatusPersetujuanData;
use App\Enums\StatusSantri;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\Pilihan;
use App\Models\PersetujuanData;
use App\Models\Santri;
use App\Models\Wali;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use UnitEnum;

/**
 * Persetujuan wali atas pemrosesan GPS & wajah anak (SPEC §14, UU PDP) + pendaftaran/penghapusan wajah santri.
 * Tanpa persetujuan: koordinat santri tidak disimpan dan wajah tidak boleh didaftarkan (D-043).
 */
class PersetujuanDataWali extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldCheck;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Pembinaan;

    protected static ?string $slug = 'persetujuan-data';

    protected static ?int $navigationSort = 40;

    protected string $view = 'filament.pages.persetujuan-data-wali';

    public static function getNavigationLabel(): string
    {
        return 'Persetujuan Data '.istilah('wali');
    }

    public function getTitle(): string
    {
        return 'Persetujuan Data '.istilah('wali');
    }

    public function getSubheading(): string
    {
        return 'Izin '.mb_strtolower(istilah('wali')).' untuk lokasi GPS & data wajah anak (UU Pelindungan Data Pribadi). Mencabut izin wajah langsung menghapus data wajah secara permanen.';
    }

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user !== null && ($user->can('persetujuan_data.view') || $user->can('absensi_wajah.daftar'));
    }

    private static function subStatus(JenisPersetujuanData $jenis): \Illuminate\Database\Query\Builder
    {
        return DB::table('persetujuan_data')->select('status')
            ->whereColumn('santri_id', 'santri.id')->where('jenis', $jenis->value)->whereNull('deleted_at')
            ->orderByDesc('id')->limit(1);
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => Santri::query()->with('kelas')
                ->where('status', StatusSantri::Aktif->value)
                ->select('santri.*')
                ->selectSub(self::subStatus(JenisPersetujuanData::Gps), 'status_gps')
                ->selectSub(self::subStatus(JenisPersetujuanData::Wajah), 'status_wajah')
                ->selectSub(DB::table('face_embeddings')->selectRaw('COUNT(*)')->whereColumn('person_id', 'santri.id')->where('person_type', JenisOrang::Santri->value), 'jumlah_wajah'))
            ->defaultSort('nama')
            ->columns([
                TextColumn::make('nama')->label('Nama')->searchable(['nama', 'nis'])->sortable()
                    ->description(fn (Santri $s): string => $s->nis.' · '.($s->kelas->nama ?? '—')),
                TextColumn::make('status_gps')->label('GPS')->badge()
                    ->formatStateUsing(fn (?string $state): string => StatusPersetujuanData::tryFrom((string) $state)?->getLabel() ?? 'Belum ada')
                    ->color(fn (?string $state): string => StatusPersetujuanData::tryFrom((string) $state)?->getColor() ?? 'gray')
                    ->icon(fn (?string $state): Heroicon => StatusPersetujuanData::tryFrom((string) $state)?->getIcon() ?? Heroicon::OutlinedMinusCircle)
                    ->placeholder('Belum ada'),
                TextColumn::make('status_wajah')->label('Wajah')->badge()
                    ->formatStateUsing(fn (?string $state): string => StatusPersetujuanData::tryFrom((string) $state)?->getLabel() ?? 'Belum ada')
                    ->color(fn (?string $state): string => StatusPersetujuanData::tryFrom((string) $state)?->getColor() ?? 'gray')
                    ->icon(fn (?string $state): Heroicon => StatusPersetujuanData::tryFrom((string) $state)?->getIcon() ?? Heroicon::OutlinedMinusCircle)
                    ->placeholder('Belum ada'),
                IconColumn::make('jumlah_wajah')->label('Wajah terdaftar')->boolean()
                    ->state(fn (Santri $s): bool => (int) $s->getAttribute('jumlah_wajah') > 0),
            ])
            ->filters([
                SelectFilter::make('kelas_id')->label('Kelas')->options(fn (): array => Pilihan::kelas()),
                SelectFilter::make('persetujuan')->label('Persetujuan')
                    ->options(['belum' => 'Belum lengkap', 'lengkap' => 'GPS & wajah diberikan', 'dicabut' => 'Ada yang dicabut'])
                    ->query(function (Builder $q, array $data): Builder {
                        $gps = self::subStatus(JenisPersetujuanData::Gps);
                        $wajah = self::subStatus(JenisPersetujuanData::Wajah);
                        $diberikan = StatusPersetujuanData::Diberikan->value;
                        $dicabut = StatusPersetujuanData::Dicabut->value;

                        return match ($data['value'] ?? null) {
                            'belum' => $q->where(fn ($w) => $w->whereRaw('COALESCE(('.$gps->toSql().'), \'\') <> ?', [...$gps->getBindings(), $diberikan])
                                ->orWhereRaw('COALESCE(('.$wajah->toSql().'), \'\') <> ?', [...$wajah->getBindings(), $diberikan])),
                            'lengkap' => $q->whereRaw('('.$gps->toSql().') = ?', [...$gps->getBindings(), $diberikan])
                                ->whereRaw('('.$wajah->toSql().') = ?', [...$wajah->getBindings(), $diberikan]),
                            'dicabut' => $q->where(fn ($w) => $w->whereRaw('('.$gps->toSql().') = ?', [...$gps->getBindings(), $dicabut])
                                ->orWhereRaw('('.$wajah->toSql().') = ?', [...$wajah->getBindings(), $dicabut])),
                            default => $q,
                        };
                    }),
            ])
            ->recordActions([
                Action::make('catat')->label('Catat persetujuan')->icon(Heroicon::OutlinedPencilSquare)
                    ->visible(fn (): bool => auth()->user()?->can('persetujuan_data.catat') ?? false)
                    ->modalHeading(fn (Santri $s): string => 'Persetujuan data · '.$s->nama)
                    ->schema(fn (Santri $s): array => [
                        Select::make('jenis')->label('Data')->options(JenisPersetujuanData::class)->required()->default(JenisPersetujuanData::Wajah->value),
                        Select::make('status')->label('Status')->options(StatusPersetujuanData::class)->required()->default(StatusPersetujuanData::Diberikan->value)
                            ->helperText('Mencabut izin wajah menghapus data wajah anak ini secara permanen.'),
                        Select::make('cara')->label('Cara')->options(CaraPersetujuan::class)->required()->default(CaraPersetujuan::FormulirKertas->value),
                        Select::make('wali_id')->label(istilah('wali'))
                            ->options(fn (): array => $s->wali()->get()->mapWithKeys(fn (Wali $w): array => [$w->id => $w->nama])->all()),
                        DatePicker::make('berlaku_pada')->label('Tanggal')->default(now())->maxDate(now()),
                        Textarea::make('catatan')->label('Catatan')->maxLength(500),
                    ])
                    ->action(fn (Santri $s, array $data) => Aksi::jalankanAtauBeritahu(app(CatatPersetujuanData::class), ['santri_id' => $s->id, ...Aksi::polos($data)])),
                Action::make('riwayat')->label('Riwayat')->icon(Heroicon::OutlinedClock)->color('gray')
                    ->modalHeading(fn (Santri $s): string => 'Riwayat persetujuan · '.$s->nama)
                    ->modalSubmitAction(false)->modalCancelActionLabel('Tutup')
                    ->modalContent(fn (Santri $s) => view('filament.pages.persetujuan-riwayat', [
                        'riwayat' => PersetujuanData::query()->with(['wali', 'pencatat'])->where('santri_id', $s->id)->latest('id')->get(),
                    ])),
                Action::make('daftarWajah')->label('Daftarkan wajah')->icon(Heroicon::OutlinedFaceSmile)->color('primary')
                    ->visible(fn (Santri $s): bool => (auth()->user()?->can('absensi_wajah.daftar') ?? false) && $s->getAttribute('status_wajah') === StatusPersetujuanData::Diberikan->value)
                    ->url(fn (Santri $s): string => DaftarWajah::getUrl(['jenis' => JenisOrang::Santri->value, 'id' => $s->id])),
                Action::make('hapusWajah')->label('Hapus wajah')->icon(Heroicon::OutlinedTrash)->color('danger')
                    ->visible(fn (Santri $s): bool => (auth()->user()?->can('absensi_wajah.daftar') ?? false) && (int) $s->getAttribute('jumlah_wajah') > 0)
                    ->requiresConfirmation()
                    ->modalDescription('Data wajah dihapus permanen dan tidak bisa dikembalikan. Riwayat absen tetap ada.')
                    ->action(fn (Santri $s) => Aksi::jalankanAtauBeritahu(app(HapusWajah::class), ['person_type' => JenisOrang::Santri->value, 'person_id' => $s->id])),
            ]);
    }
}
