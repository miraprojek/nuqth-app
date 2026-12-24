<?php

namespace App\Filament\Resources\Santri;

use App\Actions\Koperasi\ResetPinBelanja;
use App\Actions\Santri\HapusSantri;
use App\Actions\Santri\MutasiSantri;
use App\Enums\JenisKelamin;
use App\Enums\JenisMutasi;
use App\Enums\StatusSantri;
use App\Filament\Pages\PusatImpor;
use App\Filament\Resources\Santri\Pages\CreateSantri;
use App\Filament\Resources\Santri\Pages\EditSantri;
use App\Filament\Resources\Santri\Pages\ListSantri;
use App\Filament\Resources\Santri\Pages\ViewSantri;
use App\Filament\Resources\Santri\RelationManagers\MutasiRelationManager;
use App\Filament\Resources\Santri\RelationManagers\RiwayatKelasRelationManager;
use App\Filament\Resources\Santri\RelationManagers\WaliRelationManager;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\Pilihan;
use App\Models\BatasBelanja;
use App\Models\KelasSantri;
use App\Models\Santri;
use App\Support\Akademik\AnggotaRombel;
use App\Support\FeatureFlags;
use App\Support\Koperasi\PinBelanja;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Component;
use UnitEnum;

/**
 * Data santri (SPEC §6.1): biodata, alamat, wali, kesehatan terbatas, riwayat kelas, mutasi,
 * kartu santri & buku induk. NIK & catatan kesehatan hanya untuk pemegang `santri.lihat_nik`.
 */
class SantriResource extends Resource
{
    protected static ?string $model = Santri::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Akademik;

    protected static ?string $slug = 'santri';

    protected static ?string $recordTitleAttribute = 'nama';

    protected static ?int $navigationSort = 30;

    public static function getNavigationLabel(): string
    {
        return 'Data '.istilah('santri');
    }

    public static function getModelLabel(): string
    {
        return mb_strtolower(istilah('santri'));
    }

    public static function getPluralModelLabel(): string
    {
        return 'Data '.istilah('santri');
    }

    public static function bolehRahasia(): bool
    {
        return auth()->user()?->can('santri.lihat_nik') ?? false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Tabs::make('santri')->columnSpanFull()->tabs([
                Tab::make('Biodata')->icon(Heroicon::OutlinedIdentification)->columns(2)->schema([
                    Select::make('unit_id')
                        ->label('Unit')
                        ->options(fn (): array => Pilihan::unit())
                        ->required()
                        ->live()
                        ->disabledOn('edit'),
                    Select::make('kelas_id')
                        ->label('Kelas')
                        ->helperText('Opsional. Bisa juga ditempatkan nanti dari halaman kelas.')
                        ->options(fn (Get $get): array => filled($get('unit_id')) ? Pilihan::kelas((int) $get('unit_id')) : [])
                        ->visibleOn('create'),
                    TextInput::make('nis')->label('NIS')->required()->maxLength(30),
                    TextInput::make('nisn')->label('NISN')->length(10)->numeric(),
                    TextInput::make('nik')
                        ->label('NIK')
                        ->length(16)
                        ->helperText('Disimpan terenkripsi.')
                        ->visible(fn (): bool => self::bolehRahasia()),
                    TextInput::make('nama')->label('Nama lengkap')->required()->maxLength(150),
                    TextInput::make('nama_panggilan')->label('Nama panggilan')->maxLength(50),
                    Select::make('jk')->label('Jenis kelamin')->options(JenisKelamin::class)->required(),
                    TextInput::make('tempat_lahir')->label('Tempat lahir')->maxLength(100),
                    DatePicker::make('tanggal_lahir')->label('Tanggal lahir')->maxDate(now()),
                    TextInput::make('anak_ke')->label('Anak ke-')->numeric()->minValue(1)->maxValue(30),
                    TextInput::make('asal_sekolah')->label('Asal sekolah')->maxLength(150),
                    DatePicker::make('tanggal_masuk')->label('Tanggal masuk')->default(now()),
                    Select::make('status')
                        ->label('Status')
                        ->options([StatusSantri::Aktif->value => StatusSantri::Aktif->getLabel(), StatusSantri::Cuti->value => StatusSantri::Cuti->getLabel()])
                        ->helperText('Keluar, lulus, dan pindah dicatat lewat Mutasi atau Kenaikan Kelas.')
                        ->visible(fn (?Santri $record): bool => $record !== null && in_array($record->status, [StatusSantri::Aktif, StatusSantri::Cuti], true)),
                    FileUpload::make('foto')
                        ->label('Foto (3×4)')
                        ->image()
                        ->imageAspectRatio('3:4')
                        ->maxSize(1024)
                        ->disk('local')
                        ->directory('foto/santri')
                        ->visibility('private'),
                ]),
                Tab::make('Alamat')->icon(Heroicon::OutlinedHome)->columns(2)->schema([
                    Textarea::make('alamat')->label('Alamat (jalan, RT/RW)')->rows(2)->maxLength(500)->columnSpanFull(),
                    TextInput::make('desa')->label('Desa/kelurahan')->maxLength(100),
                    TextInput::make('kecamatan')->label('Kecamatan')->maxLength(100),
                    TextInput::make('kabupaten')->label('Kabupaten/kota')->maxLength(100),
                    TextInput::make('provinsi')->label('Provinsi')->maxLength(100),
                    TextInput::make('kode_pos')->label('Kode pos')->length(5)->numeric(),
                ]),
                Tab::make('Kesehatan')
                    ->icon(Heroicon::OutlinedHeart)
                    ->visible(fn (): bool => self::bolehRahasia())
                    ->schema([
                        Textarea::make('catatan_kesehatan_terbatas')
                            ->label('Catatan kesehatan (terbatas)')
                            ->helperText('Hanya terlihat oleh pemegang izin data sensitif. Disimpan terenkripsi.')
                            ->rows(4)
                            ->maxLength(2000),
                    ]),
            ]),
        ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Biodata')->columns(3)->schema([
                TextEntry::make('nama')->label('Nama'),
                TextEntry::make('nis')->label('NIS'),
                TextEntry::make('nisn')->label('NISN')->placeholder('—'),
                TextEntry::make('nik_samar')->label('NIK')->state(fn (Santri $record): ?string => $record->nikSamar())->placeholder('—'),
                TextEntry::make('jk')->label('Jenis kelamin'),
                TextEntry::make('ttl')->label('Tempat, tanggal lahir')
                    ->state(fn (Santri $record): string => trim(($record->tempat_lahir ?? '').', '.($record->tanggal_lahir?->translatedFormat('j F Y') ?? ''), ', ') ?: '—'),
                TextEntry::make('unit.nama')->label('Unit'),
                TextEntry::make('kelas.nama')->label('Rombel utama')->placeholder('—'),
                TextEntry::make('status')->label('Status')->badge(),
                TextEntry::make('tanggal_masuk')->label('Tanggal masuk')->date('j F Y')->placeholder('—'),
                TextEntry::make('tanggal_keluar')->label('Tanggal keluar')->date('j F Y')->placeholder('—'),
                TextEntry::make('asal_sekolah')->label('Asal sekolah')->placeholder('—'),
            ]),
            Section::make('Rombel')->description('Rombel pondok / TMI dan formal yang sedang diikuti.')->schema([
                View::make('components.nq.identitas-rombel')->viewData(fn (Santri $record): array => ['rombel' => AnggotaRombel::perTipe($record)]),
            ]),
            Section::make('Alamat')->columns(3)->collapsed()->schema([
                TextEntry::make('alamat')->label('Alamat')->placeholder('—')->columnSpanFull(),
                TextEntry::make('desa')->label('Desa')->placeholder('—'),
                TextEntry::make('kecamatan')->label('Kecamatan')->placeholder('—'),
                TextEntry::make('kabupaten')->label('Kabupaten/kota')->placeholder('—'),
                TextEntry::make('provinsi')->label('Provinsi')->placeholder('—'),
                TextEntry::make('kode_pos')->label('Kode pos')->placeholder('—'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->emptyStateIcon(Heroicon::OutlinedUserGroup)
            ->emptyStateHeading(fn (): string => 'Belum ada data '.mb_strtolower(istilah('santri')))
            ->emptyStateDescription('Mulai dengan mengimpor dari Excel (template tersedia), atau tambah satu per satu.')
            ->emptyStateActions([
                Action::make('imporKosong')->label(fn (): string => 'Impor Data '.istilah('santri'))->icon(Heroicon::OutlinedArrowUpTray)
                    ->visible(fn (): bool => PusatImpor::canAccess())->url(fn (): string => PusatImpor::getUrl()),
            ])
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['unit', 'kelas', 'rombelAktif.kelas' => fn ($q) => $q->withoutGlobalScopes()]))
            ->defaultSort('nama')
            ->columns([
                TextColumn::make('nis')->label('NIS')->searchable()->sortable(),
                TextColumn::make('nama')->label('Nama')->searchable()->sortable(),
                TextColumn::make('jk')->label('L/P'),
                TextColumn::make('unit.kode')->label('Unit'),
                TextColumn::make('rombel')->label('Rombel')->placeholder('—')->badge()
                    ->state(fn (Santri $record): array => $record->rombelAktif->map(fn (KelasSantri $b): string => $b->tipe_rombel->getLabel().': '.$b->kelas->nama)->all()),
                TextColumn::make('status')->label('Status')->badge(),
                TextColumn::make('nisn')->label('NISN')->searchable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('unit_id')->label('Unit')->options(fn (): array => Pilihan::unit()),
                SelectFilter::make('kelas_id')->label('Kelas')->options(fn (): array => Pilihan::kelas())->searchable()
                    ->query(fn (Builder $query, array $data): Builder => filled($data['value'] ?? null) ? AnggotaRombel::saring($query, [(int) $data['value']]) : $query),
                SelectFilter::make('status')->label('Status')->options(StatusSantri::class)->default(StatusSantri::Aktif->value),
                SelectFilter::make('jk')->label('Jenis kelamin')->options(JenisKelamin::class),
            ])
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
                ActionGroup::make([
                    ...self::aksiCetak(),
                    self::aksiPinBelanja(),
                    self::aksiMutasi(),
                    self::aksiHapus(),
                ]),
            ])
            ->toolbarActions([
                self::aksiKartuMassal('cetakKartu', 'Cetak kartu'),
                self::aksiKartuMassal('cetakKartuA4', 'Kartu lembar A4', 'a4'),
            ]);
    }

    /** Kartu untuk baris terpilih; $lembar 'a4' = 3 × 3 bolak-balik, null = satu kartu per halaman (printer PVC). */
    private static function aksiKartuMassal(string $nama, string $label, ?string $lembar = null): BulkAction
    {
        return BulkAction::make($nama)
            ->label($label)
            ->icon(Heroicon::OutlinedIdentification)
            ->visible(fn (): bool => auth()->user()?->can('santri.cetak') ?? false)
            ->deselectRecordsAfterCompletion()
            ->action(function (Collection $records, Component $livewire) use ($lembar): void {
                $url = route('filament.admin.cetak.kartu-santri', ['santri' => implode(',', $records->modelKeys()), ...($lembar === null ? [] : ['lembar' => $lembar])]);
                $livewire->js('window.open('.json_encode($url).', "_blank")');
            });
    }

    /** @return list<Action> */
    public static function aksiCetak(): array
    {
        $boleh = fn (): bool => auth()->user()?->can('santri.cetak') ?? false;

        return [
            Action::make('kartu')
                ->label('Cetak kartu')
                ->icon(Heroicon::OutlinedIdentification)
                ->visible($boleh)
                ->url(fn (Santri $record): string => route('filament.admin.cetak.kartu-santri', ['santri' => $record->id]), shouldOpenInNewTab: true),
            Action::make('bukuInduk')
                ->label('Buku induk')
                ->icon(Heroicon::OutlinedBookOpen)
                ->visible($boleh)
                ->url(fn (Santri $record): string => route('filament.admin.cetak.buku-induk', ['santri' => $record->id]), shouldOpenInNewTab: true),
        ];
    }

    /** Reset PIN belanja koperasi oleh bendahara/admin unit; kasir tidak memegang izin ini (D-209). */
    public static function aksiPinBelanja(): Action
    {
        return Action::make('pinBelanja')
            ->label('PIN belanja')
            ->icon(Heroicon::OutlinedKey)
            ->visible(fn (): bool => Aksi::bisa('koperasi.pin_reset') && app(FeatureFlags::class)->enabled('koperasi'))
            ->modalHeading(fn (Santri $record): string => 'PIN belanja '.$record->nama)
            ->modalDescription(fn (Santri $record): string => match (PinBelanja::status(BatasBelanja::query()->where('santri_id', $record->id)->first())) {
                'terkunci' => 'Status: terkunci karena salah berturut-turut.',
                'aktif' => 'Status: PIN aktif.',
                default => 'Status: belum ada PIN.',
            })
            ->schema([
                Select::make('tindakan')->label('Tindakan')->options(ResetPinBelanja::TINDAKAN)->default('buka_kunci')->required()->live(),
                TextInput::make('pin_baru')->label('PIN baru (6 digit)')->password()->revealable()->autocomplete('off')->length(6)->extraInputAttributes(['inputmode' => 'numeric'])
                    ->required()->visible(fn (Get $get): bool => $get('tindakan') === 'ganti'),
            ])
            ->action(fn (Santri $record, array $data) => Aksi::modal(app(ResetPinBelanja::class), [...Aksi::polos($data), 'santri_id' => $record->id]));
    }

    public static function aksiMutasi(): Action
    {
        return Action::make('mutasi')
            ->label('Mutasi')
            ->icon(Heroicon::OutlinedArrowsRightLeft)
            ->color('warning')
            ->visible(fn (Santri $record): bool => (auth()->user()?->can('mutasi.create') ?? false) && in_array($record->status, [StatusSantri::Aktif, StatusSantri::Cuti], true))
            ->modalHeading(fn (Santri $record): string => 'Mutasi '.$record->nama)
            ->schema([
                Select::make('jenis')->label('Jenis mutasi')->options(JenisMutasi::class)->required()->live(),
                DatePicker::make('tanggal')->label('Tanggal')->default(now())->maxDate(now())->required(),
                Select::make('status_akhir')
                    ->label('Status akhir')
                    ->options([StatusSantri::MutasiKeluar->value => 'Pindah ke sekolah lain', StatusSantri::Keluar->value => 'Keluar/berhenti'])
                    ->default(StatusSantri::MutasiKeluar->value)
                    ->visible(fn (Get $get): bool => self::jenis($get) === JenisMutasi::Keluar),
                TextInput::make('sekolah_tujuan')->label('Sekolah tujuan')->maxLength(150)
                    ->visible(fn (Get $get): bool => self::jenis($get) === JenisMutasi::Keluar),
                TextInput::make('sekolah_asal')->label('Sekolah asal')->maxLength(150)->required()
                    ->visible(fn (Get $get): bool => self::jenis($get) === JenisMutasi::Masuk),
                Select::make('unit_tujuan_id')->label('Unit tujuan')->options(fn (): array => Pilihan::unit())->required()->live()
                    ->visible(fn (Get $get): bool => self::jenis($get) === JenisMutasi::PindahUnit),
                Select::make('kelas_tujuan_id')->label('Kelas tujuan')
                    ->options(fn (Get $get): array => filled($get('unit_tujuan_id')) ? Pilihan::kelas((int) $get('unit_tujuan_id')) : [])
                    ->visible(fn (Get $get): bool => self::jenis($get) === JenisMutasi::PindahUnit),
                TextInput::make('nis_baru')->label('NIS baru')->helperText('Kosongkan bila NIS tetap.')->maxLength(30)
                    ->visible(fn (Get $get): bool => self::jenis($get) === JenisMutasi::PindahUnit),
                Textarea::make('alasan')->label('Alasan')->required()->minLength(5)->maxLength(500),
            ])
            ->action(function (Santri $record, array $data): void {
                $hasil = Aksi::jalankanAtauBeritahu(app(MutasiSantri::class), ['santri_id' => $record->id, ...$data]);

                if ($hasil !== null && is_array($hasil->data) && isset($hasil->data['id'])) {
                    Notification::make()
                        ->title('Surat mutasi '.$hasil->data['nomor_surat'])
                        ->actions([
                            Action::make('cetakSurat')->label('Cetak surat')->button()
                                ->url(route('filament.admin.cetak.surat-mutasi', ['mutasi' => $hasil->data['id']]), shouldOpenInNewTab: true),
                        ])
                        ->persistent()
                        ->success()
                        ->send();
                }
            });
    }

    public static function aksiHapus(): Action
    {
        return Action::make('hapus')
            ->label('Hapus')
            ->icon(Heroicon::OutlinedTrash)
            ->color('danger')
            ->visible(fn (Santri $record): bool => auth()->user()?->can('delete', $record) ?? false)
            ->modalDescription('Hanya untuk data yang salah input. Santri yang punya riwayat kelas atau mutasi tidak dapat dihapus — gunakan Mutasi.')
            ->schema([
                Textarea::make('alasan')->label('Alasan')->required()->minLength(5)->maxLength(500),
            ])
            ->action(fn (Santri $record, array $data) => Aksi::jalankanAtauBeritahu(app(HapusSantri::class), ['santri_id' => $record->id, 'alasan' => $data['alasan']]));
    }

    private static function jenis(Get $get): ?JenisMutasi
    {
        $jenis = $get('jenis');

        return $jenis instanceof JenisMutasi ? $jenis : JenisMutasi::tryFrom((string) $jenis);
    }

    public static function getRelations(): array
    {
        return [
            WaliRelationManager::class,
            RiwayatKelasRelationManager::class,
            MutasiRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSantri::route('/'),
            'create' => CreateSantri::route('/tambah'),
            'view' => ViewSantri::route('/{record}'),
            'edit' => EditSantri::route('/{record}/ubah'),
        ];
    }
}
