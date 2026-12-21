<?php

namespace App\Filament\Resources\Silabus;

use App\Enums\JalurKurikulum;
use App\Enums\TipeRombel;
use App\Filament\Pages\SilabusTingkat;
use App\Filament\Resources\Silabus\Pages\CreateSilabus;
use App\Filament\Resources\Silabus\Pages\EditSilabus;
use App\Filament\Resources\Silabus\Pages\ListSilabus;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Models\BidangStudi;
use App\Models\Mapel;
use App\Models\Silabus;
use BackedEnum;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** Master silabus per mapel, jalur, dan tingkat (Tahap 12B, D-140). Pembaca biasa memakai halaman Silabus per Tingkat. */
class SilabusResource extends Resource
{
    protected static ?string $model = Silabus::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Akademik;

    protected static ?string $navigationLabel = 'Kelola Silabus';

    protected static ?string $modelLabel = 'silabus';

    protected static ?string $pluralModelLabel = 'Kelola Silabus';

    protected static ?string $slug = 'kurikulum/silabus';

    protected static ?int $navigationSort = 45;

    public static function canViewAny(): bool
    {
        return Aksi::bisa('silabus.kelola');
    }

    private static function butir(string $nama): Repeater
    {
        return Repeater::make($nama)->hiddenLabel()->addActionLabel('Tambah butir materi')->defaultItems(0)->reorderable()->columns(4)
            ->schema([
                Hidden::make('id'),
                TextInput::make('cabang_ilmu')->label('Cabang ilmu (opsional)')->maxLength(100)->placeholder("mis. Ilmu Ma'ani"),
                Textarea::make('materi')->label('Materi pokok / CP')->required()->maxLength(2000)->rows(2)->autosize()
                    ->extraInputAttributes(['dir' => 'auto', 'class' => 'nq-input-campuran'])->columnSpan(3),
            ]);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make('Identitas')->columns(3)->schema([
                Select::make('mapel_id')->label('Mata pelajaran')->searchable()->required()->disabledOn('edit')->live()
                    ->options(fn (): array => Mapel::query()->with('unit')->orderBy('nama')->get()->mapWithKeys(fn (Mapel $m): array => [$m->id => "{$m->nama} ({$m->unit->kode})"])->all()),
                Select::make('tahun_ajaran')->label('Tahun ajaran')->options(fn (): array => SilabusTingkat::pilihanTahun())->default(fn (): ?string => SilabusTingkat::tahunAktif())->required()->disabledOn('edit'),
                Select::make('jalur')->label('Jalur')->options(JalurKurikulum::class)->required()->live()->disabledOn('edit'),
                TextInput::make('tingkat')->label('Tingkat')->numeric()->minValue(1)->maxValue(12)->required()->disabledOn('edit')
                    ->helperText('TMI Biasa 1–6 · Intensif 1, 3, 6 · Formal 7–12'),
                TextInput::make('tingkat_akhir')->label('Sampai tingkat')->numeric()->minValue(1)->maxValue(12)
                    ->visible(fn (Get $get): bool => in_array($get('jalur'), [JalurKurikulum::Formal, JalurKurikulum::Formal->value], true))
                    ->helperText('Isi bila satu CP berlaku satu fase, mis. 7 sampai 9.'),
            ]),
            Section::make('Beban & rujukan')->columns(4)->schema([
                TextInput::make('bobot_sks')->label('Bobot SKS')->numeric()->minValue(0)->maxValue(60)->placeholder('Belum diisi')->extraInputAttributes(['class' => 'nq-angka']),
                TextInput::make('hishoh_per_pekan')->label('Hishoh/pekan')->numeric()->minValue(0)->maxValue(24)->placeholder('Mengikuti jadwal')->extraInputAttributes(['class' => 'nq-angka']),
                TextInput::make('target_pertemuan_ganjil')->label('Target pertemuan ganjil')->numeric()->minValue(0)->maxValue(300)->placeholder('Dihitung otomatis')->extraInputAttributes(['class' => 'nq-angka']),
                TextInput::make('target_pertemuan_genap')->label('Target pertemuan genap')->numeric()->minValue(0)->maxValue(300)->placeholder('Dihitung otomatis')->extraInputAttributes(['class' => 'nq-angka']),
                Textarea::make('tujuan_pembelajaran')->label('Tujuan pembelajaran')->rows(3)->maxLength(5000)->extraInputAttributes(['dir' => 'auto', 'class' => 'nq-input-campuran'])->columnSpan(2),
                Textarea::make('kitab_pegangan')->label('Kitab / buku pegangan')->rows(3)->maxLength(2000)->extraInputAttributes(['dir' => 'auto', 'class' => 'nq-input-campuran'])->columnSpan(2),
            ]),
            Tabs::make('Butir materi')->tabs([
                Tab::make('Semester 1 (Ganjil)')->schema([self::butir('butir_1')]),
                Tab::make('Semester 2 (Genap)')->schema([self::butir('butir_2')]),
                Tab::make('Sepanjang fase')->schema([self::butir('butir_0')]),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['mapel.bidangStudi', 'unit'])->withCount('butir'))
            ->defaultSort('mapel_id')
            ->emptyStateIcon(Heroicon::OutlinedBookOpen)
            ->emptyStateHeading('Silabus belum diisi')
            ->emptyStateDescription('Tambahkan silabus per mapel dan tingkat.')
            ->columns([
                TextColumn::make('mapel.nama')->label('Mapel')->searchable()->weight('semibold')->description(fn (Silabus $r): string => $r->unit->kode),
                TextColumn::make('mapel.bidangStudi.nama')->label('Bidang studi')->placeholder('—')->toggleable(),
                TextColumn::make('jalur')->label('Jalur')->badge()->color('gray'),
                TextColumn::make('tingkat')->label('Tingkat')->state(fn (Silabus $r): string => $r->labelTingkat())->sortable(),
                TextColumn::make('butir_count')->label('Butir')->alignEnd()->extraAttributes(['class' => 'nq-angka']),
                TextColumn::make('bobot_sks')->label('SKS')->placeholder('Belum diisi')->alignEnd()->extraAttributes(['class' => 'nq-angka']),
                TextColumn::make('tahun_ajaran')->label('Tahun ajaran')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('jalur')->label('Jalur')->options(JalurKurikulum::class),
                SelectFilter::make('tahun_ajaran')->label('Tahun ajaran')->options(fn (): array => SilabusTingkat::pilihanTahun()),
                SelectFilter::make('bidang')->label('Bidang studi')->options(fn (): array => BidangStudi::query()->orderBy('urutan')->pluck('nama', 'id')->all())
                    ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null, fn (Builder $q, mixed $id) => $q->whereHas('mapel', fn ($m) => $m->where('bidang_studi_id', $id)))),
                SelectFilter::make('tipe')->label('Rombel')->options(TipeRombel::class)
                    ->query(fn (Builder $query, array $data) => match ($data['value'] ?? null) {
                        TipeRombel::Formal->value => $query->where('jalur', JalurKurikulum::Formal->value),
                        TipeRombel::PondokTmi->value => $query->where('jalur', '!=', JalurKurikulum::Formal->value),
                        default => $query,
                    }),
            ])
            ->recordUrl(fn (Silabus $r): string => self::getUrl('edit', ['record' => $r]));
    }

    /**
     * Gabungkan tab Semester 1/2/sepanjang fase menjadi daftar butir untuk SimpanSilabus.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function untukAction(array $data): array
    {
        $butir = [];

        foreach ([1 => 1, 2 => 2, 0 => null] as $kunci => $semester) {
            foreach ($data["butir_{$kunci}"] ?? [] as $b) {
                $butir[] = Aksi::polos(['id' => $b['id'] ?? null, 'semester' => $semester, 'cabang_ilmu' => $b['cabang_ilmu'] ?? null, 'materi' => $b['materi'] ?? '']);
            }
        }

        unset($data['butir_0'], $data['butir_1'], $data['butir_2']);

        return [...array_map(fn (mixed $v): mixed => $v instanceof BackedEnum ? $v->value : $v, $data), 'butir' => $butir];
    }

    public static function getPages(): array
    {
        return ['index' => ListSilabus::route('/'), 'create' => CreateSilabus::route('/create'), 'edit' => EditSilabus::route('/{record}/edit')];
    }
}
