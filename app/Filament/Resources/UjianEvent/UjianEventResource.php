<?php

namespace App\Filament\Resources\UjianEvent;

use App\Enums\JalurEvent;
use App\Enums\ModaUjian;
use App\Enums\Semester;
use App\Enums\StatusEvent;
use App\Filament\Resources\UjianEvent\Pages\CetakEvent;
use App\Filament\Resources\UjianEvent\Pages\CreateUjianEvent;
use App\Filament\Resources\UjianEvent\Pages\EditUjianEvent;
use App\Filament\Resources\UjianEvent\Pages\HariHEvent;
use App\Filament\Resources\UjianEvent\Pages\JadwalTulisEvent;
use App\Filament\Resources\UjianEvent\Pages\KelolaUjianEvent;
use App\Filament\Resources\UjianEvent\Pages\KursiEvent;
use App\Filament\Resources\UjianEvent\Pages\ListUjianEvent;
use App\Filament\Resources\UjianEvent\Pages\NaskahEvent;
use App\Filament\Resources\UjianEvent\Pages\NilaiEvent;
use App\Filament\Resources\UjianEvent\Pages\NilaiGabunganEvent;
use App\Filament\Resources\UjianEvent\Pages\PelaksanaanLisanEvent;
use App\Filament\Resources\UjianEvent\Pages\PengawasEvent;
use App\Filament\Resources\UjianEvent\Pages\PersiapanLisanEvent;
use App\Filament\Resources\UjianEvent\Pages\TugasHonorEvent;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Models\Kelas;
use App\Models\TahunAjaran;
use App\Models\UjianEvent;
use App\Models\UjianJenis;
use App\Models\Unit;
use App\Support\Akademik\Periode;
use App\Support\AksesUnit;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Pages\Enums\SubNavigationPosition;
use Filament\Resources\Pages\Page;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** Event ujian: induk jadwal CBT, ujian tulis, dan ujian lisan dengan satu kartu peserta ber-QR (Tahap 12C-1, D-144). */
class UjianEventResource extends Resource
{
    protected static ?string $model = UjianEvent::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDateRange;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Akademik;

    protected static ?string $navigationLabel = 'Event Ujian';

    protected static ?string $modelLabel = 'event ujian';

    protected static ?string $pluralModelLabel = 'Event Ujian';

    protected static ?string $slug = 'event-ujian';

    protected static ?string $recordTitleAttribute = 'nama';

    protected static ?int $navigationSort = 21;

    protected static ?SubNavigationPosition $subNavigationPosition = SubNavigationPosition::Top;

    /** Sub-navigasi record mengikuti moda event lewat canAccess tiap halaman (Tahap 12C-2). */
    public static function getRecordSubNavigation(Page $page): array
    {
        return $page->generateNavigationItems([KelolaUjianEvent::class, JadwalTulisEvent::class, KursiEvent::class, PengawasEvent::class, NaskahEvent::class, HariHEvent::class, NilaiEvent::class, PersiapanLisanEvent::class, PelaksanaanLisanEvent::class, NilaiGabunganEvent::class, TugasHonorEvent::class, CetakEvent::class]);
    }

    /** @return array<int, string> rombel yang cocok dengan jalur & periode event */
    private static function pilihanKelas(Get $get): array
    {
        $taId = (int) $get('tahun_ajaran_id');
        $jalur = $get('jalur');
        $tipe = ($jalur instanceof JalurEvent ? $jalur : JalurEvent::tryFrom((string) $jalur))?->tipe();

        return $taId === 0 ? [] : Kelas::query()->with('unit')->whereIn('tahun_ajaran_id', Periode::setara($taId))
            ->when($tipe !== null, fn (Builder $q) => $q->where('tipe_rombel', $tipe))
            ->orderBy('tingkat')->orderBy('nama')->get()
            ->mapWithKeys(fn (Kelas $k): array => [$k->id => $k->nama.' · '.$k->unit->kode])->all();
    }

    /** @return array<int, string> */
    private static function pilihanUnit(): array
    {
        $ids = AksesUnit::ids(Aksi::actor());

        return Unit::query()->when($ids !== null, fn (Builder $q) => $q->whereIn('id', $ids))->orderBy('nama')->pluck('nama', 'id')->all();
    }

    public static function form(Schema $schema): Schema
    {
        $kosongkan = fn (Set $set) => $set('kelas_ids', []);

        return $schema->columns(1)->components([
            Section::make('Event')->columns(3)->schema([
                Select::make('unit_id')->label('Unit penyelenggara')->options(fn (): array => self::pilihanUnit())
                    ->required()->live()->afterStateUpdated(function (Set $set, mixed $state): void {
                        $ta = TahunAjaran::query()->where('unit_id', (int) $state)->where('is_aktif', true)->first();
                        $set('tahun_ajaran_id', $ta?->id);
                        $set('semester', $ta?->semester_aktif->value);
                        $set('kelas_ids', []);
                    }),
                Select::make('tahun_ajaran_id')->label('Tahun ajaran')->required()->live()->afterStateUpdated($kosongkan)
                    ->options(fn (Get $get): array => TahunAjaran::query()->where('unit_id', (int) $get('unit_id'))->orderByDesc('mulai')->pluck('nama', 'id')->all()),
                Select::make('semester')->label('Semester')->options(Semester::class)->required(),
                Select::make('jenis_ujian')->label('Jenis ujian')->required()->live()
                    ->options(fn (): array => UjianJenis::query()->where('is_aktif', true)->orderBy('urutan')->get()->mapWithKeys(fn (UjianJenis $j): array => [$j->kode => "{$j->kode} · {$j->nama}"])->all())
                    ->afterStateUpdated(fn (Set $set, mixed $state) => $set('moda_utama', UjianJenis::query()->where('kode', (string) $state)->first()?->moda->value)),
                TextInput::make('nama')->label('Nama event')->required()->maxLength(150)->placeholder('Mis. PAS Ganjil 2026/2027')->columnSpan(2),
                Select::make('moda_utama')->label('Moda utama')->options(ModaUjian::class)->required(),
                DatePicker::make('tanggal_mulai')->label('Mulai')->required(),
                DatePicker::make('tanggal_selesai')->label('Selesai')->required()->afterOrEqual('tanggal_mulai'),
            ]),
            Section::make('Aturan peserta')->columns(3)->schema([
                Select::make('jalur')->label('Jalur rombel')->options(JalurEvent::class)->required()->default(JalurEvent::Keduanya->value)->live()->afterStateUpdated($kosongkan),
                TextInput::make('pola_no_peserta')->label('Pola nomor peserta')->required()->maxLength(60)->default(UjianEvent::POLA_BAWAAN)
                    ->extraInputAttributes(['class' => 'nq-kode'])->helperText('Penanda: {JENIS} {TA} {SMT} {UNIT} {TINGKAT} {URUT:4}. {URUT} wajib ada.')->columnSpan(2),
                Toggle::make('pisah_jk')->label('Pisahkan ruang putra & putri'),
                Toggle::make('termasuk_minggu')->label('Hari Minggu dipakai ujian'),
                CheckboxList::make('kelas_ids')->label('Rombel peserta')->required()->bulkToggleable()->searchable()->columns(['default' => 2, 'lg' => 4])->columnSpanFull()
                    ->options(fn (Get $get): array => self::pilihanKelas($get))
                    ->helperText(istilah('santri').' yang punya rombel pondok dan formal tetap mendapat satu nomor dan satu kartu.'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('tanggal_mulai', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['unit'])->withCount(['peserta', 'kelas']))
            ->emptyStateIcon(Heroicon::OutlinedCalendarDateRange)
            ->emptyStateHeading('Belum ada event ujian')
            ->emptyStateDescription('Buat event untuk PTS, PAS, Tahriri, atau Syafahi. Peserta, ruang, dan kartu QR disusun di dalamnya.')
            ->recordUrl(fn (UjianEvent $record): string => self::getUrl('kelola', ['record' => $record]))
            ->columns([
                TextColumn::make('nama')->label('Event')->searchable()->weight('semibold')->wrap()->description(fn (UjianEvent $r): string => "{$r->jenis_ujian} · {$r->unit->nama}"),
                TextColumn::make('tanggal_mulai')->label('Tanggal')->state(fn (UjianEvent $r): string => $r->tanggal_mulai->translatedFormat('d M').' – '.$r->tanggal_selesai->translatedFormat('d M Y'))->sortable(),
                TextColumn::make('moda_utama')->label('Moda')->badge()->color('gray'),
                TextColumn::make('jalur')->label('Jalur')->toggleable(),
                TextColumn::make('kelas_count')->label('Rombel')->alignEnd()->extraAttributes(['class' => 'nq-angka']),
                TextColumn::make('peserta_count')->label('Peserta')->alignEnd()->extraAttributes(['class' => 'nq-angka']),
                TextColumn::make('status')->label('Tahap')->badge(),
            ])
            ->filters([SelectFilter::make('status')->label('Tahap')->options(StatusEvent::class)])
            ->recordActions([
                EditAction::make()->visible(fn (UjianEvent $r): bool => $r->status->bisaDisusun() && Aksi::bisa('ujian_event.kelola')),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListUjianEvent::route('/'),
            'create' => CreateUjianEvent::route('/tambah'),
            'edit' => EditUjianEvent::route('/{record}/ubah'),
            'kelola' => KelolaUjianEvent::route('/{record}'),
            'jadwal-tulis' => JadwalTulisEvent::route('/{record}/jadwal-tulis'),
            'kursi' => KursiEvent::route('/{record}/kursi'),
            'pengawas' => PengawasEvent::route('/{record}/pengawas'),
            'naskah' => NaskahEvent::route('/{record}/naskah'),
            'hari-h' => HariHEvent::route('/{record}/hari-h'),
            'nilai' => NilaiEvent::route('/{record}/nilai'),
            'persiapan-lisan' => PersiapanLisanEvent::route('/{record}/persiapan-lisan'),
            'pelaksanaan-lisan' => PelaksanaanLisanEvent::route('/{record}/pelaksanaan-lisan'),
            'nilai-gabungan' => NilaiGabunganEvent::route('/{record}/nilai-gabungan'),
            'tugas-honor' => TugasHonorEvent::route('/{record}/tugas-honor'),
            'cetak' => CetakEvent::route('/{record}/cetak'),
        ];
    }
}
