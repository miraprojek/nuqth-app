<?php

namespace App\Filament\Resources\Ujian;

use App\Actions\Akademik\Ujian\AnalisisButirSoal;
use App\Actions\Akademik\Ujian\KirimNilaiUjian;
use App\Actions\Akademik\Ujian\TerbitkanUjian;
use App\Actions\Akademik\Ujian\TutupUjian;
use App\Enums\JenisUjian;
use App\Enums\ModeUjian;
use App\Enums\StatusUjian;
use App\Filament\Resources\Soal\SoalResource;
use App\Filament\Resources\Ujian\Pages\AwasiUjian;
use App\Filament\Resources\Ujian\Pages\CreateUjian;
use App\Filament\Resources\Ujian\Pages\EditUjian;
use App\Filament\Resources\Ujian\Pages\ListUjian;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Models\KomponenNilai;
use App\Models\Mapel;
use App\Models\MapelKelas;
use App\Models\Soal;
use App\Models\Ujian;
use App\Support\Akademik\TeksSoal;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use UnitEnum;

/** Ujian, kuis & CBT (SPEC §6.3): susun soal dari bank, terbitkan, awasi, koreksi, analisis butir. */
class UjianResource extends Resource
{
    protected static ?string $model = Ujian::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedComputerDesktop;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Akademik;

    protected static ?string $navigationLabel = 'Ujian Kertas & Lisan';

    protected static ?string $modelLabel = 'ujian';

    protected static ?string $pluralModelLabel = 'Ujian Kertas & Lisan';

    protected static ?string $slug = 'ujian';

    protected static ?string $recordTitleAttribute = 'judul';

    protected static ?int $navigationSort = 27;

    /** Jadwal CBT baru (bank soal) punya layarnya sendiri; daftar ini memuat ujian kertas, lisan, dan CBT lama. */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->whereNull('bank_soal_id');
    }

    private static function mapel(Get $get): ?Mapel
    {
        $id = (int) $get('mapel_id');

        return $id === 0 ? null : Mapel::query()->find($id);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Ujian')->columns(3)->schema([
                Select::make('mapel_id')->label('Mata pelajaran')->options(fn (): array => SoalResource::pilihanMapel())->searchable()->required()->live(),
                TextInput::make('judul')->label('Judul')->required()->maxLength(150)->columnSpan(2),
                Select::make('jenis')->label('Jenis')->options(JenisUjian::class)->required()->default(JenisUjian::Uh->value),
                Select::make('mode')->label('Mode')->required()->default(ModeUjian::Kertas->value)->live()
                    ->options(fn (?Ujian $record): array => array_filter([ModeUjian::Kertas->value => ModeUjian::Kertas->getLabel(), ModeUjian::Lisan->value => ModeUjian::Lisan->getLabel(), ModeUjian::Cbt->value => $record?->mode === ModeUjian::Cbt ? ModeUjian::Cbt->getLabel().' (lama)' : null]))
                    ->helperText('Ujian CBT dibuat di menu Jadwal CBT.'),
                TextInput::make('durasi_menit')->label('Durasi (menit)')->numeric()->minValue(5)->maxValue(300)->default(60)->required(),
                DateTimePicker::make('mulai')->label('Dibuka')->seconds(false),
                DateTimePicker::make('selesai')->label('Ditutup')->seconds(false)->after('mulai'),
                Select::make('komponen_nilai_id')->label('Masuk ke komponen nilai')
                    ->options(fn (Get $get): array => ($m = self::mapel($get)) === null ? [] : KomponenNilai::query()->where('unit_id', $m->unit_id)->where('is_aktif', true)->orderBy('urutan')->pluck('nama', 'id')->all())
                    ->helperText('Nilai ujian dikirim ke lembar nilai komponen ini.'),
                Toggle::make('acak_soal')->label('Acak urutan soal')->default(true),
                Toggle::make('acak_opsi')->label('Acak urutan opsi')->default(true),
                Toggle::make('tampilkan_nilai')->label('Tampilkan nilai setelah selesai')->default(false),
            ]),
            Section::make('Kelas peserta')->schema([
                CheckboxList::make('kelas_ids')->label('')->required()->columns(4)
                    ->options(fn (Get $get): array => self::mapel($get) === null ? [] : MapelKelas::query()
                        ->where('mapel_id', (int) $get('mapel_id'))
                        ->whereHas('kelas', fn ($k) => $k->whereHas('tahunAjaran', fn ($t) => $t->where('is_aktif', true)))
                        ->with('kelas')->get()->sortBy('kelas.nama')
                        ->mapWithKeys(fn (MapelKelas $mk): array => [$mk->kelas_id => $mk->kelas->nama])->all())
                    ->helperText('Hanya kelas tahun ajaran aktif yang mempelajari mapel ini.'),
            ]),
            Section::make('Soal')->visible(fn (Get $get): bool => $get('mode') === ModeUjian::Cbt->value || $get('mode') === ModeUjian::Cbt)->schema([
                Repeater::make('soal')->label('')
                    ->schema([
                        Select::make('soal_id')->label('Soal dari bank')->required()->searchable()->distinct()
                            ->options(fn (Get $get): array => Soal::query()->whereNull('bank_soal_id')->where('mapel_id', (int) $get('../../mapel_id'))->where('is_aktif', true)->latest('id')->limit(500)->get()
                                ->mapWithKeys(fn (Soal $s): array => [$s->id => '['.$s->jenis->getLabel().'] '.Str::limit(strip_tags((string) TeksSoal::html($s->pertanyaan)), 90)])->all())
                            ->columnSpan(3),
                        TextInput::make('bobot')->label('Bobot')->numeric()->minValue(1)->maxValue(100)->default(1)->required(),
                    ])
                    ->columns(4)->maxItems(200)->addActionLabel('Tambah soal')->reorderable()->defaultItems(0),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        $boleh = fn (string $izin): bool => auth()->user()?->can($izin) ?? false;

        return $table
            ->defaultSort('id', 'desc')
            ->modifyQueryUsing(fn ($query) => $query->withCount(['peserta', 'butir']))
            ->columns([
                TextColumn::make('judul')->label('Judul')->searchable()->weight('semibold'),
                TextColumn::make('mapel.nama')->label('Mapel'),
                TextColumn::make('jenis')->label('Jenis')->badge()->color('gray'),
                TextColumn::make('mode')->label('Mode')->badge()->color('gray'),
                TextColumn::make('status')->label('Status')->badge(),
                TextColumn::make('mulai')->label('Dibuka')->dateTime('d/m/Y H.i')->placeholder('—'),
                TextColumn::make('butir_count')->label('Soal')->alignEnd()->extraAttributes(['class' => 'nq-angka']),
                TextColumn::make('peserta_count')->label('Peserta')->alignEnd()->extraAttributes(['class' => 'nq-angka']),
            ])
            ->filters([
                SelectFilter::make('status')->label('Status')->options(StatusUjian::class),
                SelectFilter::make('jenis')->label('Jenis')->options(JenisUjian::class),
            ])
            ->recordActions([
                Action::make('awasi')->label('Pengawasan')->icon(Heroicon::OutlinedEye)
                    ->visible(fn (Ujian $r): bool => $r->status !== StatusUjian::Draft)
                    ->url(fn (Ujian $r): string => self::getUrl('awasi', ['record' => $r])),
                EditAction::make()->visible(fn (Ujian $r): bool => $r->status === StatusUjian::Draft),
                ActionGroup::make([
                    Action::make('terbitkan')->label('Terbitkan')->icon(Heroicon::OutlinedPaperAirplane)
                        ->visible(fn (Ujian $r): bool => $r->status === StatusUjian::Draft && $boleh('ujian.kelola'))
                        ->requiresConfirmation()
                        ->modalDescription('Peserta dibuat dari anggota kelas, masing-masing mendapat kode akses; token ujian dibagikan pengawas saat ujian dimulai. Soal terkunci setelah terbit.')
                        ->action(fn (Ujian $r) => Aksi::jalankanAtauBeritahu(app(TerbitkanUjian::class), ['ujian_id' => $r->id])),
                    Action::make('kartu')->label('Kartu peserta (PDF)')->icon(Heroicon::OutlinedIdentification)
                        ->visible(fn (Ujian $r): bool => $r->status !== StatusUjian::Draft)
                        ->url(fn (Ujian $r): string => route('filament.admin.akademik.kartu-ujian', ['ujian' => $r->id]), shouldOpenInNewTab: true),
                    Action::make('tutup')->label('Tutup ujian')->icon(Heroicon::OutlinedStopCircle)->color('danger')
                        ->visible(fn (Ujian $r): bool => $r->status === StatusUjian::Terbit && $boleh('ujian.kelola'))
                        ->requiresConfirmation()
                        ->modalDescription('Peserta yang masih mengerjakan dikumpulkan otomatis dan dinilai.')
                        ->action(fn (Ujian $r) => Aksi::jalankanAtauBeritahu(app(TutupUjian::class), ['ujian_id' => $r->id])),
                    Action::make('analisis')->label('Analisis butir')->icon(Heroicon::OutlinedChartBar)
                        ->visible(fn (Ujian $r): bool => $r->status !== StatusUjian::Draft && $boleh('ujian.kelola'))
                        ->action(fn (Ujian $r) => Aksi::jalankanAtauBeritahu(app(AnalisisButirSoal::class), ['ujian_id' => $r->id])),
                    Action::make('kirim')->label('Kirim ke lembar nilai')->icon(Heroicon::OutlinedArrowUpTray)
                        ->visible(fn (Ujian $r): bool => $r->status !== StatusUjian::Draft && $r->komponen_nilai_id !== null && $boleh('ujian.koreksi'))
                        ->requiresConfirmation()
                        ->modalDescription('Nilai peserta yang selesai ditulis ke komponen nilai mapel-kelas. Jawaban uraian harus sudah dikoreksi.')
                        ->action(fn (Ujian $r) => Aksi::jalankanAtauBeritahu(app(KirimNilaiUjian::class), ['ujian_id' => $r->id])),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListUjian::route('/'),
            'create' => CreateUjian::route('/tambah'),
            'edit' => EditUjian::route('/{record}/ubah'),
            'awasi' => AwasiUjian::route('/{record}/awasi'),
        ];
    }
}
