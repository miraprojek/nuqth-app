<?php

namespace App\Filament\Resources\RencanaAjar;

use App\Actions\Kurikulum\AjukanRencanaAjar;
use App\Actions\Kurikulum\PutuskanRencanaAjar;
use App\Enums\JenisRencanaAjar;
use App\Enums\Semester;
use App\Enums\StatusRencanaAjar;
use App\Filament\Resources\RencanaAjar\Pages\CreateRencanaAjar;
use App\Filament\Resources\RencanaAjar\Pages\EditRencanaAjar;
use App\Filament\Resources\RencanaAjar\Pages\ListRencanaAjar;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Models\MapelKelas;
use App\Models\RencanaAjar;
use App\Queries\Kurikulum\PetaSilabus;
use App\Support\AksesKelas;
use App\Support\TeksArab;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\View\ComponentAttributeBag;
use UnitEnum;

/**
 * RPP (umum/kejuruan) & I'dad Tadris (TMI) dengan alur draf → diajukan → disetujui (Tahap 12B, D-141).
 * Guru hanya melihat miliknya; penyetuju dan pengelola kurikulum melihat semua di cakupan unitnya.
 */
class RencanaAjarResource extends Resource
{
    protected static ?string $model = RencanaAjar::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Akademik;

    protected static ?string $navigationLabel = "RPP & I'dad Tadris";

    protected static ?string $modelLabel = "RPP / I'dad Tadris";

    protected static ?string $pluralModelLabel = "RPP & I'dad Tadris";

    protected static ?string $slug = 'kurikulum/rencana-ajar';

    protected static ?string $recordTitleAttribute = 'judul';

    protected static ?int $navigationSort = 14;

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();

        if (Aksi::bisa('rencana_ajar.setujui') || Aksi::bisa('silabus.kelola')) {
            return $query;
        }

        return $query->where('pegawai_id', AksesKelas::pegawaiId((int) auth()->id()) ?? 0);
    }

    /** @return array<string, array<int, string>> mapel-kelas yang diampu (atau semua di cakupan bagi pengelola), per kelas */
    public static function pilihanMapelKelas(): array
    {
        $q = MapelKelas::query()->with(['kelas', 'mapel'])->whereHas('kelas.tahunAjaran', fn ($t) => $t->where('is_aktif', true));

        if (! Aksi::bisa('silabus.kelola')) {
            $q->where('pegawai_id', AksesKelas::pegawaiId((int) auth()->id()) ?? 0);
        }

        $hasil = [];

        foreach ($q->get()->sortBy(fn (MapelKelas $m): string => $m->kelas->nama.'|'.$m->mapel->nama) as $m) {
            $hasil[$m->kelas->nama][$m->id] = $m->mapel->nama;
        }

        return $hasil;
    }

    private static function mapelKelas(Get $get): ?MapelKelas
    {
        return MapelKelas::query()->with(['kelas', 'mapel'])->find((int) $get('mapel_kelas_id'));
    }

    private static function semester(Get $get): Semester
    {
        $nilai = $get('semester');

        return $nilai instanceof Semester ? $nilai : (Semester::tryFrom((int) $nilai) ?? Semester::Ganjil);
    }

    /** @return array{0: array<int, string>, 1: array<int, string>} label butir (HTML aman) & keterangan sumbernya */
    private static function butir(Get $get): array
    {
        $mk = self::mapelKelas($get);
        $label = $ket = [];

        if ($mk === null) {
            return [[], []];
        }

        foreach (app(PetaSilabus::class)->untukKelas($mk->kelas, $mk->mapel_id, self::semester($get))['butir']->load('silabus') as $b) {
            $arab = TeksArab::adaArab($b->materi);
            $label[$b->id] = '<span class="nq-pilih-butir'.($arab ? ' nq-arab" dir="rtl" lang="ar"' : '"').'>'.e($b->materi).'</span>';
            $ket[$b->id] = $b->silabus->labelTingkat().($b->semester === null ? '' : ' · semester '.$b->semester).($b->cabang_ilmu === null ? '' : " · {$b->cabang_ilmu}");
        }

        return [$label, $ket];
    }

    /** @return list<Component> isian sesuai jenis; I'dad memakai editor kanan-ke-kiri */
    private static function isian(?JenisRencanaAjar $jenis): array
    {
        $isian = [];

        foreach ($jenis?->bagian() ?? [] as $kunci => [$label, $arab, $wajib]) {
            $isian[] = Textarea::make("isi.{$kunci}")->label($arab === null ? $label : "{$label} · {$arab}")->rows(4)->autosize()->maxLength(5000)
                ->extraInputAttributes($jenis === JenisRencanaAjar::Idad ? ['dir' => 'rtl', 'lang' => 'ar', 'class' => 'nq-input-arab'] : ['dir' => 'auto', 'class' => 'nq-input-campuran'])
                ->helperText($wajib ? 'Wajib terisi sebelum diajukan.' : null);
        }

        return $isian;
    }

    public static function form(Schema $schema): Schema
    {
        $jenis = function (Get $get): ?JenisRencanaAjar {
            $mk = self::mapelKelas($get);

            return $mk === null ? null : JenisRencanaAjar::untukRumpun($mk->mapel->rumpun);
        };

        return $schema->columns(1)->components([
            Section::make('Kelas & materi')->columns(4)->schema([
                Select::make('mapel_kelas_id')->label('Kelas & mapel')->options(fn (): array => self::pilihanMapelKelas())->searchable()->required()->live()
                    ->disabledOn('edit')->afterStateUpdated(fn (Set $set) => $set('butir_ids', []))->columnSpan(2),
                Select::make('semester')->label('Semester')->options(Semester::class)->default(1)->required()->live()->afterStateUpdated(fn (Set $set) => $set('butir_ids', [])),
                TextInput::make('jumlah_pertemuan')->label('Jumlah pertemuan')->numeric()->minValue(1)->maxValue(60)->default(1)->required()->extraInputAttributes(['class' => 'nq-angka']),
                TextInput::make('judul')->label('Judul / topik')->required()->maxLength(200)->extraInputAttributes(['dir' => 'auto'])->columnSpanFull(),
                CheckboxList::make('butir_ids')->label('Butir silabus yang diajarkan')->allowHtml()->bulkToggleable()->columns(2)->columnSpanFull()
                    ->options(fn (Get $get): array => self::butir($get)[0])
                    ->descriptions(fn (Get $get): array => self::butir($get)[1])
                    ->helperText(fn (Get $get): ?string => $get('mapel_kelas_id') !== null && self::butir($get)[0] === [] ? 'Silabus mapel ini untuk semester tersebut belum diisi.' : null),
            ]),
            Section::make(fn (Get $get): string => $jenis($get)?->getLabel() ?? 'Isi rencana')
                ->description(fn (Get $get): string => $jenis($get) === JenisRencanaAjar::Idad ? "Mapel kepesantrenan memakai format I'dad Tadris berbahasa Arab." : 'Mapel umum & kejuruan memakai format RPP.')
                ->visible(fn (Get $get): bool => $jenis($get) !== null)
                ->columns(2)
                ->schema(fn (Get $get): array => self::isian($jenis($get))),
        ]);
    }

    public static function table(Table $table): Table
    {
        $tunggu = fn (RencanaAjar $record): bool => $record->status === StatusRencanaAjar::Diajukan && Aksi::bisa('rencana_ajar.setujui');

        return $table
            ->defaultSort('updated_at', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['kelas', 'mapelKelas.mapel' => fn ($q) => $q->withoutGlobalScopes(), 'penyusun.user'])->withCount('butir'))
            ->emptyStateIcon(Heroicon::OutlinedDocumentText)
            ->emptyStateHeading("Belum ada RPP / I'dad")
            ->emptyStateDescription('Susun rencana ajar dari butir silabus, lalu ajukan untuk disetujui.')
            ->columns([
                TextColumn::make('judul')->label('Judul')->searchable()->weight('semibold')->wrap()->description(fn (RencanaAjar $r): string => $r->jenis->getLabel()),
                TextColumn::make('mapelKelas.mapel.nama')->label('Mapel')->description(fn (RencanaAjar $r): string => $r->kelas->nama),
                TextColumn::make('rumpun')->label('Jalur')->state(fn (RencanaAjar $r) => view('components.nq.rumpun', ['nilai' => $r->mapelKelas->mapel->rumpun, 'attributes' => new ComponentAttributeBag])->render())->html()->toggleable(),
                TextColumn::make('penyusun.user.name')->label(istilah('ustadz'))->placeholder('—')->visible(fn (): bool => Aksi::bisa('rencana_ajar.setujui')),
                TextColumn::make('semester')->label('Semester')->toggleable(),
                TextColumn::make('butir_count')->label('Butir')->alignEnd()->extraAttributes(['class' => 'nq-angka']),
                TextColumn::make('status')->label('Status')->badge()->description(fn (RencanaAjar $r): ?string => $r->status === StatusRencanaAjar::Dikembalikan ? $r->catatan_keputusan : null)->wrap(),
            ])
            ->filters([
                SelectFilter::make('status')->label('Status')->options(StatusRencanaAjar::class),
                SelectFilter::make('jenis')->label('Jenis')->options(JenisRencanaAjar::class),
                SelectFilter::make('semester')->label('Semester')->options(Semester::class),
            ])
            ->recordUrl(fn (RencanaAjar $r): ?string => $r->status->bisaDiubah() && Aksi::bisa('rencana_ajar.buat') ? self::getUrl('edit', ['record' => $r]) : null)
            ->recordActions([
                Action::make('ajukan')->label('Ajukan')->icon(Heroicon::OutlinedPaperAirplane)
                    ->visible(fn (RencanaAjar $record): bool => $record->status->bisaDiubah() && Aksi::bisa('rencana_ajar.buat'))
                    ->requiresConfirmation()->modalDescription('Setelah diajukan, isi tidak dapat diubah sampai diputuskan.')
                    ->action(fn (RencanaAjar $record) => Aksi::jalankanAtauBeritahu(app(AjukanRencanaAjar::class), ['rencana_ajar_id' => $record->id])),
                Action::make('setujui')->label('Setujui')->icon(Heroicon::OutlinedCheckBadge)->color('success')->visible($tunggu)
                    ->requiresConfirmation()
                    ->action(fn (RencanaAjar $record) => Aksi::jalankanAtauBeritahu(app(PutuskanRencanaAjar::class), ['rencana_ajar_id' => $record->id, 'keputusan' => 'disetujui'])),
                ActionGroup::make([
                    Action::make('kembalikan')->label('Kembalikan')->icon(Heroicon::OutlinedArrowUturnLeft)->color('danger')->visible($tunggu)
                        ->schema([Textarea::make('catatan')->label('Yang perlu diperbaiki')->required()->maxLength(500)])
                        ->action(fn (array $data, RencanaAjar $record) => Aksi::modal(app(PutuskanRencanaAjar::class), ['rencana_ajar_id' => $record->id, 'keputusan' => 'dikembalikan', 'catatan' => $data['catatan']])),
                    Action::make('cetak')->label('Lihat / cetak PDF')->icon(Heroicon::OutlinedPrinter)
                        ->url(fn (RencanaAjar $record): string => route('filament.admin.akademik.rencana-ajar', $record), true),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListRencanaAjar::route('/'), 'create' => CreateRencanaAjar::route('/create'), 'edit' => EditRencanaAjar::route('/{record}/edit')];
    }
}
