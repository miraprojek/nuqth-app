<?php

namespace App\Filament\Resources\Sop;

use App\Actions\Mutu\CabutSop;
use App\Actions\Mutu\SimpanSop;
use App\Actions\Mutu\TerbitkanVersiSop;
use App\Enums\StatusSop;
use App\Filament\Resources\Sop\Pages\ManageSop;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\Pilihan;
use App\Models\Divisi;
use App\Models\DokumenResmi;
use App\Models\Sop;
use App\Models\SopSasaran;
use App\Models\StrukturOrganisasi;
use App\Mutu\Bidang;
use App\Queries\Organisasi\SopPegawai;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** SOP berversi (SPEC §6.9): identitas SOP + riwayat versi; versi baru tidak menimpa versi lama. */
class SopResource extends Resource
{
    protected static ?string $model = Sop::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedQueueList;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Sdm;

    protected static ?string $navigationLabel = 'SOP';

    protected static ?string $modelLabel = 'SOP';

    protected static ?string $pluralModelLabel = 'Standar Operasional Prosedur';

    protected static ?string $slug = 'mutu/sop';

    protected static ?int $navigationSort = 63;

    /** @return array<int, Component> */
    private static function isian(): array
    {
        return [
            TextInput::make('kode')->label('Kode')->required()->maxLength(30)->placeholder('mis. SOP-KES-01'),
            TextInput::make('judul')->label('Judul')->required()->maxLength(191),
            Select::make('bidang')->label('Bidang')->options(Bidang::DAFTAR)->required(),
            Pilihan::pengguna('pemilik_user_id', 'Pemilik proses'),
            Pilihan::penerbit()->live()->afterStateUpdated(function (Set $set): void {
                $set('divisi_ids', []);
                $set('jabatan_ids', []);
            }),
            Select::make('divisi_ids')->label('Wajib dibaca divisi')->multiple()->searchable()->placeholder('Semua pegawai')
                ->options(fn (Get $get): array => self::pilihanSasaran(Divisi::class, 'nama', $get('unit_id')))
                ->helperText('Kosongkan divisi dan jabatan bila SOP berlaku untuk semua pegawai unit ini.'),
            Select::make('jabatan_ids')->label('Wajib dibaca jabatan')->multiple()->searchable()->placeholder('Semua pegawai')
                ->options(fn (Get $get): array => self::pilihanSasaran(StrukturOrganisasi::class, 'jabatan', $get('unit_id'))),
        ];
    }

    /**
     * SOP pondok boleh menyasar unit mana pun; SOP unit hanya unitnya.
     *
     * @param  class-string<Divisi|StrukturOrganisasi>  $model
     * @return array<int, string>
     */
    private static function pilihanSasaran(string $model, string $kolom, mixed $unit): array
    {
        return $model::query()->with('unit')->when(filled($unit), fn (Builder $q) => $q->where('unit_id', $unit))->orderBy('unit_id')->orderBy('urutan')->get()
            ->mapWithKeys(fn (Divisi|StrukturOrganisasi $m): array => [$m->id => $m->getAttribute($kolom).($m->unit === null ? '' : " · {$m->unit->nama}")])->all();
    }

    /**
     * Unit dan sasaran dikirim eksplisit supaya bisa dikosongkan.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function input(array $data): array
    {
        return [...Aksi::polos($data), 'unit_id' => $data['unit_id'] ?? null, 'pemilik_user_id' => $data['pemilik_user_id'] ?? null, 'divisi_ids' => $data['divisi_ids'] ?? [], 'jabatan_ids' => $data['jabatan_ids'] ?? []];
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('kode')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['pemilik', 'unit', 'sasaran.divisi', 'sasaran.jabatan'])->withCount('versi'))
            ->emptyStateIcon(Heroicon::OutlinedQueueList)
            ->emptyStateHeading('Belum ada SOP')
            ->emptyStateDescription('Buat SOP, lalu terbitkan versi pertama agar berlaku.')
            ->columns([
                TextColumn::make('kode')->label('Kode')->searchable()->extraAttributes(['class' => 'nq-kode']),
                TextColumn::make('judul')->label('Judul')->searchable()->wrap(),
                TextColumn::make('bidang')->label('Bidang')->formatStateUsing(fn (string $state): string => Bidang::DAFTAR[$state] ?? $state),
                TextColumn::make('versi_berlaku')->label('Versi berlaku')->alignEnd()->extraAttributes(['class' => 'nq-angka'])->placeholder('—')
                    ->formatStateUsing(fn (?int $state): string => $state === null ? '—' : 'v'.$state),
                TextColumn::make('untuk')->label('Wajib dibaca')->wrap()->state(fn (Sop $record): string => $record->sasaran->isEmpty() ? 'Semua pegawai '.($record->unit->nama ?? 'pondok')
                    : $record->sasaran->map(fn (SopSasaran $s): string => $s->divisi->nama ?? $s->jabatan->jabatan ?? '')->join(', ')),
                TextColumn::make('versi_count')->label('Riwayat')->alignEnd()->extraAttributes(['class' => 'nq-angka'])->suffix(' versi')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('status')->label('Status')->badge(),
                TextColumn::make('pemilik.name')->label('Pemilik')->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('bidang')->label('Bidang')->options(Bidang::DAFTAR),
                SelectFilter::make('status')->label('Status')->options(StatusSop::class),
            ])
            ->headerActions([
                Action::make('tambah')->label('SOP baru')->icon(Heroicon::OutlinedPlus)->visible(fn (): bool => Aksi::bisa('mutu.kelola'))
                    ->schema(self::isian())
                    ->action(fn (array $data) => Aksi::modal(app(SimpanSop::class), self::input($data))),
            ])
            ->recordActions([
                Action::make('versi')->label('Terbitkan versi')->icon(Heroicon::OutlinedDocumentPlus)
                    ->visible(fn (Sop $record): bool => $record->status !== StatusSop::Dicabut && Aksi::bisaDiUnit('mutu.kelola', $record->unit_id))
                    ->modalDescription('Versi baru langsung berlaku dan perlu dikonfirmasi ulang oleh sasarannya; versi lama tetap tersimpan sebagai riwayat.')
                    ->fillForm(fn (Sop $record): array => ['isi' => $record->versi()->orderByDesc('versi')->value('isi'), 'berlaku_mulai' => today()->toDateString()])
                    ->schema([
                        Textarea::make('isi')->label('Langkah-langkah')->rows(12)->required()->maxLength(20000),
                        FileUpload::make('berkas')->label('Berkas PDF (opsional)')->disk('local')->directory(TerbitkanVersiSop::UNGGAHAN)->visibility('private')->acceptedFileTypes(['application/pdf'])->maxSize(8192),
                        TextInput::make('catatan_perubahan')->label('Catatan perubahan')->maxLength(500),
                        DatePicker::make('berlaku_mulai')->label('Berlaku mulai')->native(false)->displayFormat('d/m/Y')->required(),
                        Select::make('dokumen_resmi_id')->label('Dokumen pengesahan (opsional)')->searchable()
                            ->options(fn (): array => DokumenResmi::query()->latest('tanggal')->limit(200)->pluck('judul', 'id')->all()),
                    ])->modalWidth('4xl')
                    ->action(fn (array $data, Sop $record) => Aksi::modal(app(TerbitkanVersiSop::class), [...Aksi::polos($data), 'sop_id' => $record->id,
                        'berlaku_mulai' => substr((string) $data['berlaku_mulai'], 0, 10)])),
                Action::make('rekap')->label('Konfirmasi')->icon(Heroicon::OutlinedClipboardDocumentCheck)->color('gray')
                    ->visible(fn (Sop $record): bool => $record->status === StatusSop::Berlaku && Aksi::bisa('organisasi.pantau'))
                    ->modalHeading(fn (Sop $record): string => 'Konfirmasi '.$record->kode.' v'.$record->versi_berlaku)->modalDescription(fn (Sop $record): string => $record->judul)
                    ->modalContent(fn (Sop $record) => view('filament.mutu.sop-rekap', ['rekap' => SopPegawai::rekap($record)]))
                    ->modalSubmitAction(false)->modalCancelActionLabel('Tutup')->modalWidth('2xl'),
                ActionGroup::make([
                    Action::make('riwayat')->label('Riwayat')->icon(Heroicon::OutlinedClock)->color('gray')
                        ->visible(fn (Sop $record): bool => $record->versi_berlaku !== null)
                        ->modalHeading(fn (Sop $record): string => $record->kode.' · '.$record->judul)
                        ->modalContent(fn (Sop $record) => view('filament.mutu.sop-riwayat', ['sop' => $record, 'versi' => $record->versi()->with('pengesah')->orderByDesc('versi')->get()]))
                        ->modalSubmitAction(false)->modalCancelActionLabel('Tutup')->modalWidth('4xl'),
                    Action::make('ubah')->label('Ubah')->icon(Heroicon::OutlinedPencilSquare)->color('gray')->visible(fn (Sop $record): bool => Aksi::bisaDiUnit('mutu.kelola', $record->unit_id))
                        ->fillForm(fn (Sop $record): array => ['kode' => $record->kode, 'judul' => $record->judul, 'bidang' => $record->bidang,
                            'pemilik_user_id' => $record->pemilik_user_id, 'unit_id' => $record->unit_id,
                            'divisi_ids' => $record->sasaran->pluck('divisi_id')->filter()->values()->all(), 'jabatan_ids' => $record->sasaran->pluck('struktur_organisasi_id')->filter()->values()->all()])
                        ->schema(self::isian())
                        ->action(fn (array $data, Sop $record) => Aksi::modal(app(SimpanSop::class), [...self::input($data), 'sop_id' => $record->id])),
                    Action::make('cabut')->label('Cabut')->icon(Heroicon::OutlinedNoSymbol)->color('danger')
                        ->visible(fn (Sop $record): bool => $record->status === StatusSop::Berlaku && Aksi::bisaDiUnit('mutu.kelola', $record->unit_id))
                        ->modalDescription('SOP dicabut dan tidak berlaku lagi; riwayat versinya tetap tersimpan.')->modalWidth('lg')
                        ->schema([Textarea::make('alasan')->label('Alasan')->required()->minLength(5)->maxLength(255)->rows(2)])
                        ->action(fn (array $data, Sop $record) => Aksi::modal(app(CabutSop::class), ['sop_id' => $record->id, 'alasan' => $data['alasan']])),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageSop::route('/')];
    }
}
