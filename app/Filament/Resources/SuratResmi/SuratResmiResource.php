<?php

namespace App\Filament\Resources\SuratResmi;

use App\Actions\Surat\AjukanSurat;
use App\Actions\Surat\BatalkanDrafSurat;
use App\Actions\Surat\BuatSpaMassal;
use App\Actions\Surat\CabutSurat;
use App\Actions\Surat\CetakSuratMassal;
use App\Actions\Surat\GantiSurat;
use App\Actions\Surat\KembalikanSurat;
use App\Actions\Surat\SahkanSurat;
use App\Actions\Surat\SimpanSuratResmi;
use App\Enums\JenisSurat;
use App\Enums\StatusCetak;
use App\Enums\StatusLayanan;
use App\Filament\Pages\Surat\KopSurat;
use App\Filament\Resources\SuratResmi\Pages\ManageSuratResmi;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\PenandaMenu;
use App\Filament\Support\Pilihan;
use App\Models\MasaKhidmat;
use App\Models\SuratCetak;
use App\Models\SuratKeluar;
use App\Models\SuratTemplate;
use App\Models\Unit;
use App\Support\AksesUnit;
use App\Support\Surat\AksesSurat;
use App\Support\Surat\RedaksiSurat;
use App\Support\Surat\TanggalSurat;
use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use UnitEnum;

/** SK pengurus, SPA, Surat Tugas, dan Surat Keterangan per penerbit: draf, ajukan, sahkan, cabut, ganti (Tahap 12G-2, D-224…D-228). */
class SuratResmiResource extends Resource
{
    use PenandaMenu;

    /** Bagian SK yang ditulis satu butir per baris. */
    private const BUTIR = ['menimbang' => 'Menimbang', 'mengingat' => 'Mengingat', 'memperhatikan' => 'Memperhatikan', 'diktum' => 'Diktum (KESATU, KEDUA, …)', 'tembusan' => 'Tembusan'];

    protected static ?string $model = SuratKeluar::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentCheck;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Sdm;

    protected static ?string $navigationLabel = 'Surat Resmi';

    protected static ?string $modelLabel = 'surat resmi';

    protected static ?string $pluralModelLabel = 'Surat Resmi';

    protected static ?string $slug = 'surat/resmi';

    protected static ?int $navigationSort = 71;

    protected static function kunciPenanda(): array
    {
        return ['surat_pengesahan'];
    }

    /** Model ini berbagi policy dengan Surat Keluar, jadi hak bukanya ditentukan di sini. */
    public static function canAccess(): bool
    {
        return Aksi::bisa('surat_resmi.view') || (auth()->check() && Unit::query()->withoutGlobalScopes()->whereNull('deleted_at')->where('kepala_user_id', auth()->id())->exists());
    }

    public static function canViewAny(): bool
    {
        return self::canAccess();
    }

    /** @return Builder<SuratKeluar> */
    public static function getEloquentQuery(): Builder
    {
        return AksesSurat::resmi(Aksi::actor())->with(['unit', 'pegawai.user', 'santri', 'menggantikan']);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->emptyStateIcon(Heroicon::OutlinedDocumentCheck)
            ->emptyStateHeading('Belum ada surat resmi')
            ->emptyStateDescription('Lengkapi Kop & Nomor Surat, lalu buat surat pertama.')
            ->columns([
                TextColumn::make('nomor')->label('Nomor')->fontFamily('mono')->placeholder('Draf')->searchable()->wrap(),
                TextColumn::make('jenis_surat')->label('Jenis')->state(fn (SuratKeluar $record): string => $record->jenis_surat->getLabel())->wrap()
                    ->description(fn (SuratKeluar $record): ?string => $record->pegawai?->nama() ?? $record->santri?->nama),
                TextColumn::make('perihal')->label('Perihal')->state(fn (SuratKeluar $record): string => $record->data['isi']['tentang'] ?? $record->perihal)->searchable()->wrap()
                    ->description(fn (SuratKeluar $record): ?string => $record->catatan !== null ? 'Dikembalikan: '.$record->catatan : ($record->menggantikan !== null ? 'Mengganti '.$record->menggantikan->nomor : null)),
                TextColumn::make('unit.nama')->label('Penerbit')->placeholder('Pondok')->wrap(),
                TextColumn::make('tanggal')->label('Tanggal')->date('d/m/Y')->sortable()->extraAttributes(['class' => 'nq-angka']),
                TextColumn::make('status')->label('Status')->badge(),
            ])
            ->filters([
                SelectFilter::make('jenis_surat')->label('Jenis')->options(self::jenis(true)),
                SelectFilter::make('status')->label('Status')->options(collect([StatusLayanan::Draf, StatusLayanan::Diajukan, StatusLayanan::Disahkan, StatusLayanan::Dicabut, StatusLayanan::Diganti, StatusLayanan::Dibatalkan])
                    ->mapWithKeys(fn (StatusLayanan $s): array => [$s->value => $s->getLabel()])->all()),
                SelectFilter::make('penerbit')->label('Penerbit')->options(fn (): array => ['pondok' => 'Pondok'] + Pilihan::unit())
                    ->query(fn (Builder $query, array $data): Builder => blank($data['value'] ?? null) ? $query : ($data['value'] === 'pondok' ? $query->whereNull('unit_id') : $query->where('unit_id', $data['value']))),
            ])
            ->headerActions([
                Action::make('buat')->label('Buat surat')->icon(Heroicon::OutlinedPlus)->visible(fn (): bool => Aksi::bisa('surat_resmi.kelola'))->extraAttributes(['data-nq-tur' => 'surat-buat'])
                    ->schema(fn (): array => self::isianBaru())->modalWidth('4xl')->modalSubmitActionLabel('Simpan draf')
                    ->action(fn (array $data) => Aksi::modal(app(SimpanSuratResmi::class), self::input($data))),
                Action::make('kop')->label('Kop & nomor')->icon(Heroicon::OutlinedBuildingLibrary)->color('gray')->visible(fn (): bool => KopSurat::canAccess())->extraAttributes(['data-nq-tur' => 'surat-kop'])
                    ->url(fn (): string => KopSurat::getUrl()),
                Action::make('hasilCetak')->label('Hasil cetak')->icon(Heroicon::OutlinedPrinter)->color('gray')->visible(fn (): bool => self::cetakan()->isNotEmpty())
                    ->modalHeading('Cetak gabungan Anda')->modalContent(fn () => view('filament.pages.surat.hasil-cetak', ['cetakan' => self::cetakan()]))->modalSubmitAction(false)->modalCancelActionLabel('Tutup'),
                Action::make('ekspor')->label('Ekspor agenda')->icon(Heroicon::OutlinedArrowDownTray)->color('gray')->url(fn (): string => route('filament.admin.surat.agenda', ['arah' => 'keluar'])),
            ])
            ->recordActions([
                Action::make('pdf')->label(fn (SuratKeluar $record): string => $record->data === null ? 'Pratinjau' : 'PDF')->icon(Heroicon::OutlinedPrinter)->color('gray')
                    ->url(fn (SuratKeluar $record): string => route('filament.admin.surat.resmi', $record->id), shouldOpenInNewTab: true),
                self::ajukan(),
                self::sahkan(),
                ActionGroup::make([
                    Action::make('ubah')->label('Ubah')->icon(Heroicon::OutlinedPencilSquare)->visible(fn (SuratKeluar $record): bool => self::kelola($record, StatusLayanan::Draf))
                        ->fillForm(fn (SuratKeluar $record): array => self::isi($record))->schema(fn (SuratKeluar $record): array => self::isian($record->jenis_surat, $record))->modalWidth('4xl')
                        ->action(fn (array $data, SuratKeluar $record) => Aksi::modal(app(SimpanSuratResmi::class), [...self::input($data), 'surat_keluar_id' => $record->id])),
                    Action::make('spa')->label('Buat SPA massal')->icon(Heroicon::OutlinedUserGroup)
                        ->visible(fn (SuratKeluar $record): bool => $record->jenis_surat === JenisSurat::SkPengurus && self::kelola($record, StatusLayanan::Disahkan))
                        ->modalDescription('Satu draf SPA untuk tiap orang di Lampiran SK. Rangkap jabatan digabung dan penandatangan SK dilewati. Yang sudah punya SPA tidak dibuatkan lagi.')
                        ->fillForm(fn (SuratKeluar $record): array => ['tanggal' => $record->tanggal->toDateString(), 'saksi' => RedaksiSurat::rincian(JenisSurat::Spa)['saksi']])
                        ->schema([self::tanggal('tanggal', 'Tanggal SPA')->required(), self::saksi('saksi')])->modalSubmitActionLabel('Buat draf SPA')
                        ->action(fn (array $data, SuratKeluar $record) => Aksi::modal(app(BuatSpaMassal::class), ['surat_keluar_id' => $record->id, 'tanggal' => $data['tanggal'], 'saksi' => array_values($data['saksi'] ?? [])])),
                    Action::make('kembalikan')->label('Kembalikan ke draf')->icon(Heroicon::OutlinedArrowUturnLeft)
                        ->visible(fn (SuratKeluar $record): bool => $record->status === StatusLayanan::Diajukan && (AksesSurat::putuskan(Aksi::actor(), $record->unit_id) || AksesSurat::kelola(Aksi::actor(), $record->unit_id)))
                        ->schema([Textarea::make('catatan')->label('Catatan perbaikan')->required()->minLength(5)->maxLength(255)])
                        ->action(fn (array $data, SuratKeluar $record) => Aksi::modal(app(KembalikanSurat::class), ['surat_keluar_id' => $record->id, 'catatan' => $data['catatan']])),
                    Action::make('ganti')->label('Ganti')->icon(Heroicon::OutlinedArrowPathRoundedSquare)->visible(fn (SuratKeluar $record): bool => self::kelola($record, StatusLayanan::Disahkan))
                        ->modalDescription('Dibuat draf pengganti dengan isi yang sama. Surat ini tetap berlaku sampai penggantinya disahkan.')
                        ->schema([self::alasan()])->action(fn (array $data, SuratKeluar $record) => Aksi::modal(app(GantiSurat::class), ['surat_keluar_id' => $record->id, 'alasan' => $data['alasan']])),
                    Action::make('cabut')->label('Cabut')->icon(Heroicon::OutlinedXCircle)->color('danger')
                        ->visible(fn (SuratKeluar $record): bool => $record->status === StatusLayanan::Disahkan && AksesSurat::putuskan(Aksi::actor(), $record->unit_id, 'surat_resmi.cabut'))
                        ->modalHeading(fn (SuratKeluar $record): string => "Cabut {$record->nomor}?")->modalDescription(fn (SuratKeluar $record): string => self::dampakCabut($record))
                        ->schema([self::alasan()])->action(fn (array $data, SuratKeluar $record) => Aksi::modal(app(CabutSurat::class), ['surat_keluar_id' => $record->id, 'alasan' => $data['alasan']])),
                    Action::make('batal')->label('Batalkan draf')->icon(Heroicon::OutlinedNoSymbol)->color('danger')->visible(fn (SuratKeluar $record): bool => self::kelola($record, StatusLayanan::Draf))->requiresConfirmation()
                        ->action(fn (SuratKeluar $record) => Aksi::jalankanAtauBeritahu(app(BatalkanDrafSurat::class), ['surat_keluar_id' => $record->id])),
                ]),
            ])
            ->toolbarActions([BulkActionGroup::make([
                BulkAction::make('ajukanBanyak')->label('Ajukan')->icon(Heroicon::OutlinedPaperAirplane)->visible(fn (): bool => Aksi::bisa('surat_resmi.kelola'))->requiresConfirmation()->deselectRecordsAfterCompletion()
                    ->action(fn (Collection $records) => self::banyak($records, StatusLayanan::Draf, AjukanSurat::class, 'diajukan')),
                BulkAction::make('sahkanBanyak')->label('Sahkan')->icon(Heroicon::OutlinedCheckBadge)->requiresConfirmation()->deselectRecordsAfterCompletion()
                    ->modalDescription('Nomor diberikan berurutan sesuai urutan pembuatan, yaitu susunan pengurus untuk SPA. Isi surat dibekukan dan tidak bisa diubah lagi.')
                    ->action(fn (Collection $records) => self::banyak($records, StatusLayanan::Diajukan, SahkanSurat::class, 'disahkan')),
                BulkAction::make('cetakBanyak')->label('Cetak gabungan')->icon(Heroicon::OutlinedPrinter)->color('gray')->deselectRecordsAfterCompletion()
                    ->action(function (Collection $records): void {
                        $h = Aksi::jalankanAtauBeritahu(app(CetakSuratMassal::class), ['surat_ids' => $records->pluck('id')->all()]);
                        $c = $h === null ? null : SuratCetak::query()->find($h->data['cetak_id']);

                        if ($c?->status === StatusCetak::Selesai) {
                            Notification::make()->title("{$c->jumlah} surat siap dicetak")->success()->persistent()
                                ->actions([Action::make('buka')->label('Buka PDF')->button()->url(route('filament.admin.surat.cetak', $c->id), shouldOpenInNewTab: true)])->send();
                        }
                    }),
            ])]);
    }

    private static function ajukan(): Action
    {
        return Action::make('ajukan')->label('Ajukan')->icon(Heroicon::OutlinedPaperAirplane)->visible(fn (SuratKeluar $record): bool => self::kelola($record, StatusLayanan::Draf))
            ->requiresConfirmation()->modalDescription('Surat dikirim ke pengesah. Periksa pratinjaunya lebih dulu.')
            ->action(fn (SuratKeluar $record) => Aksi::jalankanAtauBeritahu(app(AjukanSurat::class), ['surat_keluar_id' => $record->id]));
    }

    private static function sahkan(): Action
    {
        return Action::make('sahkan')->label('Sahkan')->icon(Heroicon::OutlinedCheckBadge)
            ->visible(fn (SuratKeluar $record): bool => $record->status === StatusLayanan::Diajukan && ! in_array(auth()->id(), [$record->created_by, $record->diajukan_oleh], true) && AksesSurat::putuskan(Aksi::actor(), $record->unit_id))
            ->requiresConfirmation()->modalDescription('Nomor surat dan QR diterbitkan sekarang. Isi, kop, dan logo dibekukan.')
            ->action(fn (SuratKeluar $record) => Aksi::jalankanAtauBeritahu(app(SahkanSurat::class), ['surat_keluar_id' => $record->id]));
    }

    /**
     * Satu Action per surat, berurutan. Berhenti di kegagalan pertama supaya pesannya jelas dan nomor tetap berurutan.
     *
     * @param  Collection<int, SuratKeluar>  $records
     * @param  class-string<AjukanSurat|SahkanSurat>  $aksi
     */
    private static function banyak(Collection $records, StatusLayanan $status, string $aksi, string $hasil): void
    {
        $surat = $records->where('status', $status)->sortBy('id');

        if ($surat->isEmpty()) {
            Aksi::beritahuGagal('Tidak ada surat berstatus '.$status->getLabel().' di pilihan Anda.');

            return;
        }

        $jumlah = 0;

        foreach ($surat as $s) {
            try {
                $r = Aksi::jalankan(app($aksi), ['surat_keluar_id' => $s->id]);
            } catch (ValidationException|AuthorizationException $e) {
                Aksi::beritahuGagal(($s->pegawai?->nama() ?? $s->perihal).': '.($e instanceof ValidationException ? collect($e->errors())->flatten()->implode(' ') : $e->getMessage()));

                break;
            }

            if (! $r->isOk()) {
                break;
            }

            $jumlah++;
        }

        if ($jumlah > 0) {
            Notification::make()->title("{$jumlah} surat {$hasil}")->success()->send();
        }
    }

    private static function kelola(SuratKeluar $s, StatusLayanan $status): bool
    {
        return $s->status === $status && AksesSurat::kelola(Aksi::actor(), $s->unit_id);
    }

    private static function dampakCabut(SuratKeluar $s): string
    {
        $spa = $s->jenis_surat !== JenisSurat::SkPengurus ? 0
            : SuratKeluar::query()->withoutGlobalScope('unit')->where('induk_id', $s->id)->where('jenis_surat', JenisSurat::Spa->value)->where('status', StatusLayanan::Disahkan->value)->count();

        return 'QR surat ini langsung berstatus dicabut dan tidak bisa dipulihkan.'.($spa > 0 ? " {$spa} SPA dari SK ini ikut dicabut." : '');
    }

    /** @return Collection<int, SuratCetak> */
    private static function cetakan(): Collection
    {
        return SuratCetak::query()->where('created_by', auth()->id())->where('created_at', '>=', now()->subDays(7))->latest('id')->limit(5)->get();
    }

    /** @return array<string, string> */
    private static function jenis(bool $denganSpa = false): array
    {
        return collect(JenisSurat::resmi())->reject(fn (JenisSurat $j): bool => ! $denganSpa && $j === JenisSurat::Spa)->mapWithKeys(fn (JenisSurat $j): array => [$j->value => $j->getLabel()])->all();
    }

    /** @return array<int, Component> */
    private static function isianBaru(): array
    {
        $untuk = fn (JenisSurat $j): Closure => fn (Get $get): bool => $get('jenis_surat') === $j->value;

        return [
            Section::make()->columns(2)->schema([
                Select::make('jenis_surat')->label('Jenis surat')->options(self::jenis())->required()->live()->selectablePlaceholder(false)->helperText('SPA dibuat dari SK yang sudah sah.'),
                Pilihan::penerbit()->label('Penerbit')->live(),
            ]),
            ...array_map(fn (JenisSurat $j): Section => Section::make($j->getLabel())->visible($untuk($j))->schema(self::isian($j)), [JenisSurat::SkPengurus, JenisSurat::Tugas, JenisSurat::Keterangan]),
        ];
    }

    /** @return array<int, Component> isian satu jenis surat; $s null = surat baru */
    private static function isian(JenisSurat $jenis, ?SuratKeluar $s = null): array
    {
        $waktu = [self::tanggal('tanggal', 'Tanggal surat')->default(now()->toDateString())->required()->live(),
            Select::make('koreksi_hijriah')->label('Tanggal Hijriah')->live()->options([-2 => 'Mundur 2 hari', -1 => 'Mundur 1 hari', 0 => 'Tanpa koreksi', 1 => 'Maju 1 hari', 2 => 'Maju 2 hari'])->placeholder('Ikuti pengaturan')
                ->helperText(fn (Get $get): string => blank($get('tanggal')) ? '' : TanggalSurat::ganda($get('tanggal'), is_numeric($get('koreksi_hijriah')) ? (int) $get('koreksi_hijriah') : null)['hijriah'])];
        $ttd = Section::make('Penandatangan')->columns(2)->collapsed()->description('Kosongkan untuk memakai penandatangan di Kop & Nomor Surat.')->schema([
            Select::make('penandatangan_pegawai_id')->label('Pegawai')->options(fn (): array => Pilihan::pegawai(false) + ($s?->penandatangan_pegawai_id === null ? [] : [$s->penandatangan_pegawai_id => (string) $s->penandatangan_nama]))->searchable()->live(),
            TextInput::make('penandatangan_jabatan')->label('Jabatan')->maxLength(150),
            TextInput::make('penandatangan_nama')->label('Nama (bila bukan pegawai)')->maxLength(150)->visible(fn (Get $get): bool => blank($get('penandatangan_pegawai_id'))),
            TextInput::make('penandatangan_nomor')->label('NIY/NIP')->maxLength(50)->visible(fn (Get $get): bool => blank($get('penandatangan_pegawai_id'))),
        ]);
        $isi = fn (string $bantuan): Textarea => Textarea::make('isi')->label('Isi')->rows(5)->maxLength(10000)->default(RedaksiSurat::isi($jenis))->helperText($bantuan)->columnSpanFull();

        return [Section::make()->columns(2)->schema(match ($jenis) {
            JenisSurat::SkPengurus => [
                ...($s !== null ? [] : [
                    Select::make('masa_khidmat_id')->label('Masa khidmat')->required()->options(fn (Get $get): array => MasaKhidmat::query()->withoutGlobalScope('unit')->when(blank($get('unit_id')), fn (Builder $q) => $q->whereNull('unit_id'), fn (Builder $q) => $q->where('unit_id', $get('unit_id')))
                        ->when(blank($get('unit_id')) && AksesUnit::ids(Aksi::actor()) !== null, fn (Builder $q) => $q->whereRaw('1 = 0'))->orderByDesc('mulai_at')->pluck('nama', 'id')->all()),
                    Toggle::make('susulan')->label('SK susulan')->inline(false)->helperText('Hanya memuat pengurus yang belum ada di SK sebelumnya.'),
                ]),
                ...$waktu,
                self::tanggal('rincian.tanggal_rapat', 'Tanggal rapat Dewan Pembina')->helperText('Dipakai di bagian Memperhatikan.'),
                ...($s === null ? [] : [
                    TextInput::make('perihal')->label('Tentang')->required()->maxLength(255),
                    ...array_map(fn (string $k, string $l): Textarea => Textarea::make("butir.{$k}")->label($l)->rows(5)->required()->helperText('Satu butir per baris.')->columnSpanFull(), array_keys(self::BUTIR), self::BUTIR),
                ]),
            ],
            JenisSurat::Spa => [
                ...$waktu,
                TextInput::make('rincian.tenggat_hari')->label('Tenggat program kerja')->numeric()->integer()->minValue(1)->maxValue(90)->suffix('hari')->required(),
                self::saksi('rincian.saksi')->columnSpanFull(),
                Repeater::make('rincian.pasal')->label('Pasal')->schema([TextInput::make('judul')->label('Judul')->required()->maxLength(150), Textarea::make('isi')->label('Isi')->rows(3)->required()->maxLength(2000)])
                    ->itemLabel(fn (array $state): ?string => $state['judul'] ?? null)->collapsed()->minItems(1)->maxItems(15)->addActionLabel('Tambah pasal')->columnSpanFull(),
            ],
            JenisSurat::Tugas => [
                TextInput::make('perihal')->label('Perihal tugas')->required()->maxLength(255)->columnSpanFull(),
                Select::make('rincian.pegawai_ids')->label('Pegawai yang ditugaskan')->options(fn (): array => Pilihan::pegawai(false))->multiple()->searchable()->required()->maxItems(20)->columnSpanFull(),
                ...$waktu,
                self::tanggal('rincian.mulai', 'Mulai tugas'), self::tanggal('rincian.selesai', 'Selesai tugas'),
                TextInput::make('rincian.tempat')->label('Tempat')->maxLength(200), TextInput::make('rincian.dasar')->label('Dasar penugasan')->maxLength(1000),
                $isi('Penanda: {lembaga} {tanggal} {penandatangan}.'),
            ],
            default => [
                TextInput::make('perihal')->label('Judul surat')->default('Surat Keterangan')->required()->maxLength(255)->columnSpanFull(),
                ...($s !== null ? [] : [
                    Select::make('surat_template_id')->label('Templat')->options(fn (): array => SuratTemplate::query()->where('aktif', true)->orderBy('nama')->pluck('nama', 'id')->all())->live()
                        ->afterStateUpdated(fn (mixed $state, callable $set) => $set('isi', SuratTemplate::query()->whereKey($state)->value('isi') ?? RedaksiSurat::isi(JenisSurat::Keterangan))),
                    Select::make('subjek')->label('Yang diterangkan')->options(['pegawai' => 'Pegawai', 'santri' => istilah('santri')])->default('pegawai')->live()->selectablePlaceholder(false)->dehydrated(false),
                    Select::make('pegawai_id')->label('Pegawai')->options(fn (): array => Pilihan::pegawai(false))->searchable()->required()->visible(fn (Get $get): bool => $get('subjek') !== 'santri'),
                    Pilihan::santri()->required()->visible(fn (Get $get): bool => $get('subjek') === 'santri'),
                ]),
                ...$waktu,
                TextInput::make('rincian.keperluan')->label('Keperluan')->maxLength(255),
                $isi('Penanda: {lembaga} {nama_pegawai} {jabatan} {tmt} atau {nama_santri} {nis} {kelas} {ttl}.'),
            ],
        }), $ttd];
    }

    private static function tanggal(string $nama, string $label): DatePicker
    {
        return DatePicker::make($nama)->label($label)->native(false)->displayFormat('d/m/Y')->format('Y-m-d');
    }

    private static function alasan(): Textarea
    {
        return Textarea::make('alasan')->label('Alasan')->required()->minLength(10)->maxLength(255);
    }

    private static function saksi(string $nama): Repeater
    {
        return Repeater::make($nama)->label('Saksi')->columns(2)->maxItems(2)->defaultItems(0)->addActionLabel('Tambah saksi')->schema([
            TextInput::make('nama')->label('Nama')->maxLength(150)->placeholder('Kosong = garis untuk diisi tangan'), TextInput::make('jabatan')->label('Jabatan')->required()->maxLength(150),
        ]);
    }

    /** @return array<string, mixed> */
    private static function isi(SuratKeluar $s): array
    {
        $r = $s->isi_json ?? [];

        return [...$s->only(['perihal', 'isi', 'koreksi_hijriah', 'penandatangan_pegawai_id', 'penandatangan_nama', 'penandatangan_jabatan', 'penandatangan_nomor']), 'tanggal' => $s->tanggal->toDateString(),
            'rincian' => array_diff_key($r, self::BUTIR), 'butir' => array_map(fn (array $b): string => implode("\n", $b), array_intersect_key($r, self::BUTIR))];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function input(array $data): array
    {
        $butir = array_map(fn (?string $t): array => array_values(array_filter(array_map('trim', preg_split('/\R/', (string) $t) ?: []))), $data['butir'] ?? []);
        $rincian = [...($data['rincian'] ?? []), ...$butir];

        foreach (['pasal', 'saksi'] as $k) {
            if (isset($rincian[$k])) {
                $rincian[$k] = array_values($rincian[$k]);
            }
        }

        return [...Aksi::polos(array_diff_key($data, ['butir' => 1, 'rincian' => 1])), 'koreksi_hijriah' => $data['koreksi_hijriah'] ?? null, ...($rincian === [] ? [] : ['rincian' => $rincian])];
    }

    public static function getPages(): array
    {
        return ['index' => ManageSuratResmi::route('/')];
    }
}
