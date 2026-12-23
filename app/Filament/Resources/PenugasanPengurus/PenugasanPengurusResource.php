<?php

namespace App\Filament\Resources\PenugasanPengurus;

use App\Actions\Organisasi\AturJabatanUtama;
use App\Actions\Organisasi\CabutPenugasan;
use App\Actions\Organisasi\GantiPengurus;
use App\Actions\Organisasi\TugaskanPengurus;
use App\Enums\StatusMasaKhidmat;
use App\Enums\StatusPenugasan;
use App\Filament\Resources\PenugasanPengurus\Pages\ManagePenugasanPengurus;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\Pilihan;
use App\Models\MasaKhidmat;
use App\Models\PenugasanPengurus;
use App\Models\StrukturOrganisasi;
use App\Support\AksesUnit;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** Penugasan pengurus per masa khidmat: jabatan utama, rangkap jabatan, ganti, dan cabut (Tahap 12G-1, D-220). */
class PenugasanPengurusResource extends Resource
{
    protected static ?string $model = PenugasanPengurus::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedIdentification;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Sdm;

    protected static ?string $navigationLabel = 'Penugasan Pengurus';

    protected static ?string $modelLabel = 'penugasan';

    protected static ?string $pluralModelLabel = 'Penugasan Pengurus';

    protected static ?string $slug = 'organisasi/penugasan';

    protected static ?int $navigationSort = 53;

    /** @return array<int, string> */
    public static function pilihanMasa(bool $hanyaTerbuka = false): array
    {
        $actor = Aksi::actor();

        return MasaKhidmat::query()->with('unit')->when($hanyaTerbuka, fn (Builder $q) => $q->where('status', '!=', StatusMasaKhidmat::Selesai->value))
            ->orderBy('unit_id')->orderByDesc('mulai_at')->get()
            ->filter(fn (MasaKhidmat $m): bool => ! $hanyaTerbuka || AksesUnit::boleh($actor, $m->unit_id))
            ->mapWithKeys(fn (MasaKhidmat $m): array => [$m->id => "{$m->penerbit()} · {$m->nama} ({$m->status->getLabel()})"])->all();
    }

    /** @return array<int, string> */
    private static function pilihanJabatan(?int $masaId): array
    {
        $masa = $masaId === null ? null : MasaKhidmat::query()->find($masaId);

        return $masa === null ? [] : StrukturOrganisasi::query()->with('divisi')->where('unit_id', $masa->unit_id)->orderBy('divisi_id')->orderBy('urutan')->get()
            ->mapWithKeys(fn (StrukturOrganisasi $j): array => [$j->id => $j->jabatan.($j->divisi === null ? '' : " · {$j->divisi->nama}")])->all();
    }

    public static function table(Table $table): Table
    {
        $bisa = fn (PenugasanPengurus $record): bool => $record->status === StatusPenugasan::Aktif && $record->masa->status !== StatusMasaKhidmat::Selesai && Aksi::bisaDiUnit('organisasi.tugaskan', $record->unit_id);
        $alasan = fn (): Textarea => Textarea::make('alasan')->label('Alasan')->required()->minLength(5)->maxLength(255)->rows(2);

        return $table
            ->defaultSort('id', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['jabatan.divisi', 'pegawai.user', 'masa.unit']))
            ->emptyStateIcon(Heroicon::OutlinedIdentification)
            ->emptyStateHeading('Belum ada penugasan')
            ->emptyStateDescription('Siapkan masa khidmat dan jabatannya, lalu tugaskan pengurus.')
            ->columns([
                TextColumn::make('nama')->label('Pengurus')->state(fn (PenugasanPengurus $record): string => $record->pegawai->nama())->weight('bold')
                    ->searchable(query: fn (Builder $query, string $search) => $query->whereHas('pegawai.user', fn (Builder $q) => $q->where('name', 'like', "%{$search}%"))),
                TextColumn::make('jabatan.jabatan')->label('Jabatan')->description(fn (PenugasanPengurus $record): ?string => $record->jabatan->divisi?->nama)->wrap(),
                TextColumn::make('is_utama')->label('Sifat')->badge()->formatStateUsing(fn (bool $state): string => $state ? 'Utama' : 'Rangkap')
                    ->color(fn (bool $state): string => $state ? 'success' : 'info')->icon(fn (bool $state): Heroicon => $state ? Heroicon::OutlinedStar : Heroicon::OutlinedSquare2Stack),
                TextColumn::make('masa.nama')->label('Masa khidmat')->description(fn (PenugasanPengurus $record): string => $record->masa->penerbit()),
                TextColumn::make('mulai_at')->label('Mulai')->date('d/m/Y')->extraAttributes(['class' => 'nq-angka']),
                TextColumn::make('nomor_sk')->label('Nomor SK')->placeholder('—')->toggleable(),
                TextColumn::make('status')->label('Status')->badge(),
                TextColumn::make('alasan')->label('Alasan')->placeholder('—')->wrap()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('masa_khidmat_id')->label('Masa khidmat')->options(fn (): array => self::pilihanMasa()),
                SelectFilter::make('status')->label('Status')->options(StatusPenugasan::class)->default(StatusPenugasan::Aktif->value),
            ])
            ->headerActions([
                Action::make('ekspor')->label('Ekspor Excel')->icon(Heroicon::OutlinedArrowDownTray)->color('gray')->visible(fn (): bool => Aksi::bisa('organisasi.tugaskan'))
                    ->schema([Select::make('masa')->label('Masa khidmat')->options(fn (): array => self::pilihanMasa())->required()])->modalWidth('md')->modalSubmitActionLabel('Unduh')
                    ->action(fn (array $data) => redirect()->route('filament.admin.organisasi.pengurus', ['masa' => $data['masa']])),
                Action::make('tugaskan')->label('Tugaskan')->icon(Heroicon::OutlinedPlus)->visible(fn (): bool => Aksi::bisa('organisasi.tugaskan'))
                    ->extraAttributes(['data-nq-tur' => 'organisasi-tugaskan'])
                    ->modalDescription('Jabatan pertama seseorang menjadi jabatan utama; berikutnya tercatat sebagai rangkap jabatan.')
                    ->schema([
                        Select::make('masa_khidmat_id')->label('Masa khidmat')->options(fn (): array => self::pilihanMasa(true))->required()->live()
                            ->default(fn (): ?int => array_key_first(self::pilihanMasa(true))),
                        Select::make('struktur_organisasi_id')->label('Jabatan')->searchable()->required()
                            ->options(fn (Get $get): array => self::pilihanJabatan(filled($get('masa_khidmat_id')) ? (int) $get('masa_khidmat_id') : null)),
                        Select::make('pegawai_id')->label('Pengurus')->searchable()->options(fn (): array => Pilihan::pegawai(false))->required(),
                        Grid::make(2)->schema([
                            DatePicker::make('mulai_at')->label('Mulai bertugas')->native(false)->displayFormat('d/m/Y')->format('Y-m-d')->placeholder('Awal masa khidmat'),
                            TextInput::make('nomor_sk')->label('Nomor SK')->maxLength(100),
                        ]),
                        TextInput::make('keterangan')->label('Keterangan')->maxLength(150)->placeholder('Kosongkan untuk keterangan otomatis'),
                    ])->modalWidth('2xl')
                    ->action(fn (array $data) => Aksi::modal(app(TugaskanPengurus::class), Aksi::polos($data))),
            ])
            ->recordActions([
                Action::make('utama')->label('Jadikan utama')->icon(Heroicon::OutlinedStar)->color('gray')->visible(fn (PenugasanPengurus $record): bool => ! $record->is_utama && $bisa($record))
                    ->requiresConfirmation()->modalDescription('Jabatan utama yang sekarang menjadi rangkap jabatan.')
                    ->action(fn (PenugasanPengurus $record) => Aksi::jalankanAtauBeritahu(app(AturJabatanUtama::class), ['penugasan_id' => $record->id])),
                Action::make('ganti')->label('Ganti')->icon(Heroicon::OutlinedArrowsRightLeft)->color('gray')->visible($bisa)
                    ->modalHeading(fn (PenugasanPengurus $record): string => "Ganti {$record->jabatan->jabatan}")
                    ->modalDescription('Penugasan lama tetap tersimpan sebagai riwayat.')
                    ->schema(fn (): array => [
                        Select::make('pegawai_id')->label('Pengurus baru')->searchable()->options(fn (): array => Pilihan::pegawai(false))->required(),
                        Grid::make(2)->schema([
                            DatePicker::make('tanggal')->label('Berlaku mulai')->native(false)->displayFormat('d/m/Y')->format('Y-m-d')->default(today()->toDateString())->required(),
                            TextInput::make('nomor_sk')->label('Nomor SK')->maxLength(100),
                        ]),
                        $alasan(),
                    ])
                    ->action(fn (array $data, PenugasanPengurus $record) => Aksi::modal(app(GantiPengurus::class), [...Aksi::polos($data), 'penugasan_id' => $record->id])),
                Action::make('cabut')->label('Cabut')->icon(Heroicon::OutlinedNoSymbol)->color('danger')->visible($bisa)
                    ->modalDescription('Posisi ini menjadi kosong sampai ada penugasan baru.')->schema(fn (): array => [$alasan()])->modalWidth('lg')
                    ->action(fn (array $data, PenugasanPengurus $record) => Aksi::modal(app(CabutPenugasan::class), ['alasan' => $data['alasan'], 'penugasan_id' => $record->id])),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManagePenugasanPengurus::route('/')];
    }
}
