<?php

namespace App\Filament\Resources\Tugas;

use App\Actions\Akademik\Tugas\KirimNilaiTugas;
use App\Filament\Pages\InputNilai;
use App\Filament\Resources\Tugas\Pages\CreateTugas;
use App\Filament\Resources\Tugas\Pages\ListTugas;
use App\Filament\Resources\Tugas\Pages\NilaiTugasPage;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Models\KomponenNilai;
use App\Models\MapelKelas;
use App\Models\Tugas;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

/** Tugas & PR per kelas-mapel (SPEC §6.3 LMS ringan): tenggat, pengumpulan, nilai → lembar nilai. */
class TugasResource extends Resource
{
    protected static ?string $model = Tugas::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Akademik;

    protected static ?string $navigationLabel = 'Tugas';

    protected static ?string $modelLabel = 'tugas';

    protected static ?string $pluralModelLabel = 'Tugas';

    protected static ?string $slug = 'tugas';

    protected static ?string $recordTitleAttribute = 'judul';

    protected static ?int $navigationSort = 24;

    /** @return array<int, string> */
    public static function pilihanMapelKelas(): array
    {
        $hasil = [];

        foreach (InputNilai::pilihan() as $kelas => $mapel) {
            foreach ($mapel as $id => $nama) {
                $hasil[$id] = $kelas.' · '.$nama;
            }
        }

        return $hasil;
    }

    /** @return array<int, string> */
    private static function komponen(?int $mapelKelasId): array
    {
        $unit = $mapelKelasId === null ? null : MapelKelas::query()->with('kelas')->find($mapelKelasId)?->kelas?->unit_id;

        return $unit === null ? [] : KomponenNilai::query()->where('unit_id', $unit)->where('is_aktif', true)->orderBy('urutan')->pluck('nama', 'id')->all();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Tugas')->columns(2)->schema([
                Select::make('mapel_kelas_id')->label('Kelas & mapel')->options(fn (): array => self::pilihanMapelKelas())->searchable()->required()->live(),
                TextInput::make('judul')->label('Judul')->required()->maxLength(150),
                DateTimePicker::make('tenggat')->label('Tenggat')->required()->seconds(false)->default(now()->addWeek()->setTime(21, 0)),
                Select::make('komponen_nilai_id')->label('Komponen nilai')->options(fn (Get $get): array => self::komponen((int) $get('mapel_kelas_id') ?: null)),
                Textarea::make('instruksi')->label('Instruksi')->rows(6)->maxLength(5000)->extraInputAttributes(['dir' => 'auto'])->columnSpanFull()
                    ->helperText('Mendukung teks Arab (otomatis kanan-ke-kiri).'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('tenggat', 'desc')
            ->modifyQueryUsing(fn ($query) => $query->with(['mapelKelas.kelas', 'mapelKelas.mapel'])->withCount(['kumpul as dikumpul_count' => fn ($k) => $k->whereNotNull('dikumpulkan_pada')]))
            ->columns([
                TextColumn::make('judul')->label('Judul')->searchable()->weight('semibold'),
                TextColumn::make('mapelKelas.kelas.nama')->label('Kelas'),
                TextColumn::make('mapelKelas.mapel.nama')->label('Mapel'),
                TextColumn::make('tenggat')->label('Tenggat')->dateTime('d/m/Y H.i')->sortable(),
                TextColumn::make('status')->label('Status')->badge(),
                TextColumn::make('dikumpul_count')->label('Terkumpul')->alignEnd()->extraAttributes(['class' => 'nq-angka']),
            ])
            ->recordActions([
                Action::make('nilai')->label('Pengumpulan & nilai')->icon(Heroicon::OutlinedPencilSquare)
                    ->url(fn (Tugas $r): string => self::getUrl('nilai', ['record' => $r])),
                Action::make('kirim')->label('Kirim ke lembar nilai')->icon(Heroicon::OutlinedArrowUpTray)->color('gray')
                    ->visible(fn (): bool => auth()->user()?->can('nilai.input') ?? false)
                    ->modalDescription('Nilai komponen = rata-rata semua tugas di komponen ini untuk kelas-mapel & semester yang sama.')
                    ->fillForm(fn (Tugas $r): array => ['komponen_nilai_id' => $r->komponen_nilai_id, 'kosong_nol' => false])
                    ->schema(fn (Tugas $r): array => [
                        Select::make('komponen_nilai_id')->label('Komponen nilai')->options(self::komponen($r->mapel_kelas_id))->required(),
                        Toggle::make('kosong_nol')->label('Tugas yang tidak dikumpulkan dihitung 0'),
                    ])
                    ->action(fn (Tugas $r, array $data) => Aksi::jalankanAtauBeritahu(app(KirimNilaiTugas::class), [
                        'mapel_kelas_id' => $r->mapel_kelas_id, 'semester' => $r->semester->value,
                        'komponen_nilai_id' => (int) $data['komponen_nilai_id'], 'kosong_nol' => (bool) ($data['kosong_nol'] ?? false),
                    ])),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListTugas::route('/'),
            'create' => CreateTugas::route('/tambah'),
            'nilai' => NilaiTugasPage::route('/{record}/nilai'),
        ];
    }
}
