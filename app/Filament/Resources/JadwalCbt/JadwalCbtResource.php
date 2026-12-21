<?php

namespace App\Filament\Resources\JadwalCbt;

use App\Enums\JenisUjian;
use App\Enums\KeadaanJadwal;
use App\Enums\ModaUjian;
use App\Enums\StatusEvent;
use App\Enums\StatusUjian;
use App\Filament\Resources\JadwalCbt\Pages\CreateJadwalCbt;
use App\Filament\Resources\JadwalCbt\Pages\EditJadwalCbt;
use App\Filament\Resources\JadwalCbt\Pages\HasilJadwalCbt;
use App\Filament\Resources\JadwalCbt\Pages\KelolaJadwalCbt;
use App\Filament\Resources\JadwalCbt\Pages\ListJadwalCbt;
use App\Filament\Resources\JadwalCbt\Pages\PantauJadwalCbt;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Models\BankSoal;
use App\Models\KomponenNilai;
use App\Models\MapelKelas;
use App\Models\Ujian;
use App\Models\UjianEvent;
use App\Support\Akademik\AksesNilai;
use App\Support\AksesKelas;
use App\Support\Cbt\JendelaSesi;
use BackedEnum;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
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
use Illuminate\Support\Facades\DB;
use UnitEnum;

/** Jadwal CBT mesin baru: bank soal, sesi bergiliran, pengawas, dan pemantauan (Tahap 12C-1, D-146). */
class JadwalCbtResource extends Resource
{
    protected static ?string $model = Ujian::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedComputerDesktop;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Akademik;

    protected static ?string $navigationLabel = 'Jadwal CBT';

    protected static ?string $modelLabel = 'jadwal CBT';

    protected static ?string $pluralModelLabel = 'Jadwal CBT';

    protected static ?string $slug = 'cbt/jadwal';

    protected static ?string $recordTitleAttribute = 'judul';

    protected static ?int $navigationSort = 23;

    /** Kurikulum/admin melihat semua jadwal unitnya; guru hanya yang dibuat, diampu, atau diawasinya. */
    public static function getEloquentQuery(): Builder
    {
        $actor = Aksi::actor();
        $kueri = parent::getEloquentQuery()->whereNotNull('ujian.bank_soal_id');

        if (AksesNilai::kurikulum($actor)) {
            return $kueri;
        }

        $pegawaiId = AksesKelas::pegawaiId((int) $actor->userId) ?? 0;

        return $kueri->where(fn (Builder $q) => $q->where('ujian.pegawai_id', $pegawaiId)
            ->orWhereIn('ujian.id', DB::table('ujian_pengawas')->select('ujian_id')->where('pegawai_id', $pegawaiId))
            ->orWhereIn('ujian.id', DB::table('ujian_kelas')->join('mapel_kelas', 'mapel_kelas.id', '=', 'ujian_kelas.mapel_kelas_id')->where('mapel_kelas.pegawai_id', $pegawaiId)->select('ujian_kelas.ujian_id')));
    }

    private static function bank(Get $get): ?BankSoal
    {
        return ($id = (int) $get('bank_soal_id')) === 0 ? null : BankSoal::query()->with('mapel')->withCount('soal')->find($id);
    }

    /** @return array<int, string> */
    private static function pilihanKelas(Get $get): array
    {
        $bank = self::bank($get);

        if ($bank === null) {
            return [];
        }

        $eventId = (int) $get('ujian_event_id');
        $actor = Aksi::actor();

        return MapelKelas::query()->withoutGlobalScopes()->where('mapel_id', $bank->mapel_id)
            ->when(! AksesNilai::kurikulum($actor), fn (Builder $q) => $q->where('pegawai_id', AksesKelas::pegawaiId((int) $actor->userId) ?? 0))
            ->whereHas('kelas', fn ($k) => $k->withoutGlobalScopes()->whereNull('deleted_at')->where('tipe_rombel', $bank->mapel->rumpun->tipeRombel()->value)
                ->whereHas('tahunAjaran', fn ($t) => $t->withoutGlobalScopes()->where('is_aktif', true)))
            ->when($eventId > 0, fn (Builder $q) => $q->whereIn('kelas_id', DB::table('ujian_event_kelas')->where('ujian_event_id', $eventId)->select('kelas_id')))
            ->with(['kelas' => fn ($q) => $q->withoutGlobalScopes()])->get()->sortBy('kelas.nama')
            ->mapWithKeys(fn (MapelKelas $mk): array => [$mk->kelas_id => $mk->kelas->nama])->all();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make('Ujian')->columns(3)->schema([
                Select::make('ujian_event_id')->label('Event ujian')->placeholder('Mandiri (latihan / ulangan harian)')->live()->searchable()
                    ->options(fn (): array => UjianEvent::query()->whereIn('moda_utama', [ModaUjian::Cbt->value, ModaUjian::Campuran->value])
                        ->whereNotIn('status', [StatusEvent::Selesai->value, StatusEvent::Arsip->value])->latest('tanggal_mulai')->pluck('nama', 'id')->all())
                    ->afterStateUpdated(fn (Set $set) => $set('kelas_ids', [])),
                Select::make('bank_soal_id')->label('Bank soal')->required()->live()->searchable()
                    ->options(fn (): array => BankSoal::query()->where('is_aktif', true)->with('mapel')->latest('updated_at')->limit(300)->get()->mapWithKeys(fn (BankSoal $b): array => [$b->id => "{$b->nama} · {$b->mapel->nama}"])->all())
                    ->helperText(fn (Get $get): ?string => ($b = self::bank($get)) === null ? null : "{$b->soal_count} soal di bank ini.")
                    ->afterStateUpdated(fn (Set $set) => $set('kelas_ids', [])),
                Select::make('jenis')->label('Jenis')->options(JenisUjian::class)->default(JenisUjian::Uh->value)
                    ->visible(fn (Get $get): bool => ! $get('ujian_event_id'))->required(fn (Get $get): bool => ! $get('ujian_event_id')),
                TextInput::make('judul')->label('Judul')->required()->maxLength(150)->placeholder('Mis. PAS Fikih Kelas 4')->columnSpan(2),
                Select::make('komponen_nilai_id')->label('Masuk ke komponen nilai')->placeholder('Tidak dikirim')
                    ->options(fn (Get $get): array => ($b = self::bank($get)) === null ? [] : KomponenNilai::query()->withoutGlobalScopes()->whereNull('deleted_at')->where('unit_id', $b->unit_id)->where('is_aktif', true)->orderBy('urutan')->pluck('nama', 'id')->all()),
                CheckboxList::make('kelas_ids')->label('Rombel peserta')->required()->bulkToggleable()->columns(['default' => 2, 'lg' => 5])->columnSpanFull()
                    ->options(fn (Get $get): array => self::pilihanKelas($get))
                    ->helperText('Hanya rombel jalur yang cocok dan mempelajari mapel bank ini.'),
            ]),
            Section::make('Waktu dan sesi')->columns(3)->schema([
                TextInput::make('durasi_menit')->label('Durasi (menit)')->numeric()->minValue(5)->maxValue(300)->default(60)->required(),
                TextInput::make('batas_telat_menit')->label('Batas telat (menit)')->numeric()->minValue(0)->maxValue(120)->default(15)->required(),
                Repeater::make('sesi')->label('Mulai tiap sesi')->simple(DateTimePicker::make('mulai')->seconds(false)->required())->columnSpanFull()
                    ->minItems(1)->maxItems(JendelaSesi::MAKS)->defaultItems(1)->reorderable(false)->addActionLabel('Tambah sesi')
                    ->helperText('Sesi berikutnya paling cepat = mulai + durasi + batas telat. Peserta dibagi rata per ruang.'),
            ]),
            Section::make('Aturan pengerjaan')->columns(3)->schema([
                TextInput::make('jumlah_soal_tampil')->label('Soal ditampilkan')->numeric()->minValue(0)->maxValue(500)->default(0)->helperText('0 = semua soal di bank.'),
                TextInput::make('max_pelanggaran')->label('Batas pelanggaran')->numeric()->minValue(0)->maxValue(50)->default(3)->helperText('Lewat batas ini jawaban dikumpulkan paksa.'),
                TextInput::make('token_interval_menit')->label('Token berganti tiap (menit)')->numeric()->minValue(5)->maxValue(120)->default(15)->visible(fn (Get $get): bool => (bool) $get('pakai_token')),
                Toggle::make('acak_soal')->label('Acak soal')->helperText('Objektif di depan, esai di belakang.')->default(true),
                Toggle::make('acak_opsi')->label('Acak opsi')->default(true),
                Toggle::make('pakai_token')->label('Wajib token pengawas')->default(true)->live(),
                Toggle::make('tampilkan_nilai')->label('Tampilkan nilai setelah selesai')->default(false),
                Toggle::make('izinkan_cetak')->label('Boleh cetak bukti selesai')->default(false),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('mulai', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['mapel', 'event', 'unit'])->withCount('peserta'))
            ->emptyStateIcon(Heroicon::OutlinedComputerDesktop)
            ->emptyStateHeading('Belum ada jadwal CBT')
            ->emptyStateDescription('Siapkan bank soal dulu, lalu buat jadwal dan aktifkan.')
            ->recordUrl(fn (Ujian $record): string => self::getUrl('kelola', ['record' => $record]))
            ->columns([
                TextColumn::make('judul')->label('Jadwal')->searchable()->weight('semibold')->wrap()->description(fn (Ujian $r): string => $r->mapel->nama.' · '.($r->event->nama ?? 'Mandiri')),
                TextColumn::make('mulai')->label('Mulai')->dateTime('d M Y H.i')->sortable()->description(fn (Ujian $r): string => count($r->sesi_json ?? []).' sesi · '.$r->durasi_menit.' menit')->extraAttributes(['class' => 'nq-angka']),
                TextColumn::make('peserta_count')->label('Peserta')->alignEnd()->extraAttributes(['class' => 'nq-angka']),
                TextColumn::make('keadaan')->label('Keadaan')->badge()->state(fn (Ujian $r): KeadaanJadwal => JendelaSesi::keadaan($r)),
            ])
            ->filters([
                SelectFilter::make('status')->label('Status')->options([StatusUjian::Draft->value => 'Draf', StatusUjian::Terbit->value => 'Aktif']),
                SelectFilter::make('ujian_event_id')->label('Event')->options(fn (): array => UjianEvent::query()->latest('tanggal_mulai')->pluck('nama', 'id')->all()),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListJadwalCbt::route('/'),
            'create' => CreateJadwalCbt::route('/tambah'),
            'kelola' => KelolaJadwalCbt::route('/{record}'),
            'edit' => EditJadwalCbt::route('/{record}/ubah'),
            'pantau' => PantauJadwalCbt::route('/{record}/pantau'),
            'hasil' => HasilJadwalCbt::route('/{record}/hasil'),
        ];
    }
}
