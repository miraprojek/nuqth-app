<?php

namespace App\Filament\Resources\StrukturOrganisasi;

use App\Actions\Mutu\SimpanStrukturOrganisasi;
use App\Actions\Organisasi\ArsipkanOrganisasi;
use App\Enums\CakupanJabatan;
use App\Filament\Resources\StrukturOrganisasi\Pages\ManageStrukturOrganisasi;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\Pilihan;
use App\Models\Divisi;
use App\Models\PenugasanPengurus;
use App\Models\StrukturOrganisasi;
use App\Models\Unit;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** Master jabatan pondok & unit: divisi, atasan, formasi, tupoksi (SPEC §6.9, D-219). Pejabatnya diatur di Penugasan Pengurus. */
class StrukturOrganisasiResource extends Resource
{
    protected static ?string $model = StrukturOrganisasi::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Sdm;

    protected static ?string $navigationLabel = 'Jabatan & Tupoksi';

    protected static ?string $modelLabel = 'jabatan';

    protected static ?string $pluralModelLabel = 'Jabatan & Tupoksi';

    protected static ?string $slug = 'mutu/struktur';

    protected static ?int $navigationSort = 54;

    /** @return array<int, Component> */
    private static function isian(?StrukturOrganisasi $s = null): array
    {
        $unit = fn (Get $get): ?int => $s === null ? (filled($get('unit_id')) ? (int) $get('unit_id') : null) : $s->unit_id;

        return [
            Grid::make(2)->schema([
                TextInput::make('jabatan')->label('Jabatan')->required()->maxLength(150),
                ...($s === null ? [Pilihan::penerbit()->live()->afterStateUpdated(function (Set $set): void {
                    $set('divisi_id', null);
                    $set('atasan_id', null);
                })] : []),
                Select::make('divisi_id')->label('Divisi')->placeholder('Tanpa divisi')->searchable()
                    ->options(fn (Get $get): array => Divisi::query()->where('unit_id', $unit($get))->orderBy('urutan')->pluck('nama', 'id')->all()),
                Select::make('atasan_id')->label('Atasan langsung')->placeholder('Tidak ada')->searchable()
                    ->options(fn (Get $get): array => StrukturOrganisasi::query()->when($s !== null, fn (Builder $q) => $q->whereKeyNot($s->id))
                        ->where(fn (Builder $q) => $q->whereNull('unit_id')->orWhere('unit_id', $unit($get)))->orderBy('urutan')->pluck('jabatan', 'id')->all()),
                Select::make('cakupan')->label('Cakupan')->options(CakupanJabatan::class)->default(CakupanJabatan::Umum->value)->required(),
                TextInput::make('formasi')->label('Formasi (jumlah orang)')->numeric()->integer()->minValue(1)->maxValue(99)->default(1)->required(),
                TextInput::make('urutan')->label('Urutan tampil')->numeric()->integer()->minValue(0)->maxValue(999)->default(0),
            ]),
            Section::make('Tupoksi')->description('Tulis satu butir per baris.')->collapsible()->schema([
                Textarea::make('tugas_pokok')->label('Tugas pokok')->rows(2)->maxLength(2000),
                ...collect(StrukturOrganisasi::DAFTAR_TUPOKSI)->map(fn (string $label, string $kunci): Textarea => Textarea::make($kunci)->label($label)->rows(3)->maxLength(15000))->values()->all(),
            ]),
        ];
    }

    /** @return array<string, mixed> */
    private static function terisi(StrukturOrganisasi $s): array
    {
        return [
            ...$s->only(['jabatan', 'divisi_id', 'atasan_id', 'formasi', 'urutan']), 'cakupan' => $s->cakupan->value, 'tugas_pokok' => $s->tupoksi['tugas_pokok'] ?? null,
            ...collect(StrukturOrganisasi::DAFTAR_TUPOKSI)->map(fn (string $label, string $k): string => implode("\n", $s->tupoksi[$k] ?? []))->all(),
        ];
    }

    /**
     * Divisi, atasan, dan tupoksi dikirim eksplisit supaya bisa dikosongkan.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function input(array $data): array
    {
        $baris = fn (string $k): array => array_values(array_filter(array_map('trim', preg_split('/\R/', (string) ($data[$k] ?? '')) ?: [])));
        $tupoksi = array_filter(['tugas_pokok' => trim((string) ($data['tugas_pokok'] ?? '')), ...collect(StrukturOrganisasi::DAFTAR_TUPOKSI)->map(fn (string $l, string $k): array => $baris($k))->all()]);

        return [
            ...Aksi::polos(array_intersect_key($data, array_flip(['jabatan', 'unit_id', 'cakupan', 'formasi', 'urutan']))),
            'divisi_id' => $data['divisi_id'] ?? null, 'atasan_id' => $data['atasan_id'] ?? null, 'tupoksi' => $tupoksi === [] ? null : $tupoksi,
        ];
    }

    public static function table(Table $table): Table
    {
        $berlaku = fn (StrukturOrganisasi $record): string => $record->penugasanBerlaku->map(fn (PenugasanPengurus $p): string => $p->pegawai->nama())->join(', ');

        return $table
            ->defaultSort('urutan')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['user', 'atasan', 'unit', 'divisi', 'penugasanBerlaku.pegawai.user']))
            ->emptyStateIcon(Heroicon::OutlinedUserGroup)
            ->emptyStateHeading('Struktur organisasi belum diisi')
            ->columns([
                TextColumn::make('jabatan')->label('Jabatan')->searchable()->weight('bold')->description(fn (StrukturOrganisasi $record): ?string => $record->divisi?->nama)->wrap(),
                TextColumn::make('pejabat')->label('Pejabat')->wrap()
                    ->state(fn (StrukturOrganisasi $record): string => $berlaku($record) ?: ($record->user->name ?? $record->nama_pejabat ?? '—'))
                    ->description(fn (StrukturOrganisasi $record): ?string => $record->penugasanBerlaku->isEmpty() && ($record->user_id !== null || $record->nama_pejabat !== null) ? 'Data lama, belum ditugaskan' : null),
                TextColumn::make('terisi')->label('Terisi')->alignEnd()->extraAttributes(['class' => 'nq-angka'])->state(fn (StrukturOrganisasi $record): string => $record->penugasanBerlaku->count().'/'.$record->formasi),
                TextColumn::make('cakupan')->label('Cakupan')->badge()->toggleable(),
                TextColumn::make('atasan.jabatan')->label('Atasan')->placeholder('—'),
                TextColumn::make('unit.nama')->label('Unit')->placeholder('Pondok'),
                TextColumn::make('tupoksi_ada')->label('Tupoksi')->badge()->state(fn (StrukturOrganisasi $record): string => blank($record->tupoksi) ? 'Belum' : 'Ada')
                    ->color(fn (string $state): string => $state === 'Ada' ? 'success' : 'warning')->icon(fn (string $state): Heroicon => $state === 'Ada' ? Heroicon::OutlinedCheckCircle : Heroicon::OutlinedExclamationTriangle),
            ])
            ->filters([
                SelectFilter::make('unit_id')->label('Unit')->options(fn (): array => ['pondok' => 'Pondok'] + Unit::query()->orderBy('kode')->pluck('nama', 'id')->all())
                    ->query(fn (Builder $query, array $data) => match (true) {
                        blank($data['value'] ?? null) => $query,
                        $data['value'] === 'pondok' => $query->whereNull('unit_id'),
                        default => $query->where('unit_id', $data['value']),
                    }),
                SelectFilter::make('divisi_id')->label('Divisi')->options(fn (): array => Divisi::query()->orderBy('urutan')->pluck('nama', 'id')->all()),
            ])
            ->headerActions([
                Action::make('tambah')->label('Jabatan baru')->icon(Heroicon::OutlinedPlus)->visible(fn (): bool => Aksi::bisa('organisasi.kelola'))
                    ->schema(fn (): array => self::isian())->modalWidth('3xl')
                    ->action(fn (array $data) => Aksi::modal(app(SimpanStrukturOrganisasi::class), self::input($data))),
            ])
            ->recordActions([
                Action::make('ubah')->label('Ubah')->icon(Heroicon::OutlinedPencilSquare)->color('gray')->visible(fn (StrukturOrganisasi $record): bool => Aksi::bisaDiUnit('organisasi.kelola', $record->unit_id))
                    ->fillForm(fn (StrukturOrganisasi $record): array => self::terisi($record))
                    ->schema(fn (StrukturOrganisasi $record): array => self::isian($record))->modalWidth('3xl')
                    ->action(fn (array $data, StrukturOrganisasi $record) => Aksi::modal(app(SimpanStrukturOrganisasi::class), [...self::input($data), 'struktur_organisasi_id' => $record->id])),
                Action::make('arsipkan')->label('Arsipkan')->icon(Heroicon::OutlinedArchiveBox)->color('danger')->visible(fn (StrukturOrganisasi $record): bool => Aksi::bisaDiUnit('organisasi.kelola', $record->unit_id))
                    ->requiresConfirmation()->modalDescription('Jabatan yang masih dijabat, menjadi atasan, atau menjadi sasaran SOP tidak bisa diarsipkan.')
                    ->action(fn (StrukturOrganisasi $record) => Aksi::jalankanAtauBeritahu(app(ArsipkanOrganisasi::class), ['jenis' => 'jabatan', 'id' => $record->id])),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageStrukturOrganisasi::route('/')];
    }
}
