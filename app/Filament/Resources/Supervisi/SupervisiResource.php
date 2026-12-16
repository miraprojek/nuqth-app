<?php

namespace App\Filament\Resources\Supervisi;

use App\Actions\Kinerja\CatatHasilSupervisi;
use App\Actions\Kinerja\JadwalkanSupervisi;
use App\Enums\KategoriMutu;
use App\Enums\StatusSupervisi;
use App\Filament\Resources\Supervisi\Pages\ManageSupervisi;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\Pilihan;
use App\Kinerja\PegawaiAktor;
use App\Models\Supervisi;
use App\Models\SupervisiInstrumen;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Supervisi Akademik (SPEC §6.8): jadwal, pengisian skor per butir instrumen (1–4) → nilai berbobot 0–100.
 * Ustadz (kinerja.mandiri) hanya melihat supervisi dirinya.
 */
class SupervisiResource extends Resource
{
    public const SKALA = [1 => '1 — Perlu bimbingan', 2 => '2 — Cukup', 3 => '3 — Baik', 4 => '4 — Sangat baik'];

    protected static ?string $model = Supervisi::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedEye;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Sdm;

    protected static ?string $navigationLabel = 'Supervisi Akademik';

    protected static ?string $modelLabel = 'supervisi';

    protected static ?string $pluralModelLabel = 'Supervisi Akademik';

    protected static ?string $slug = 'kinerja/supervisi';

    protected static ?int $navigationSort = 41;

    private static function semuaPegawai(): bool
    {
        return Aksi::bisa('kinerja.supervisi') || Aksi::bisa('kinerja.view');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('tanggal', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['pegawai.user', 'instrumen', 'kelas', 'supervisor'])
                ->when(! self::semuaPegawai(), fn (Builder $q) => $q->where('pegawai_id', PegawaiAktor::id(Aksi::actor()) ?? 0)))
            ->emptyStateIcon(Heroicon::OutlinedEye)
            ->emptyStateHeading('Belum ada supervisi')
            ->emptyStateDescription('Buat instrumen supervisi terlebih dahulu, lalu jadwalkan supervisi kelas.')
            ->columns([
                TextColumn::make('tanggal')->label('Tanggal')->date('d/m/Y')->sortable(),
                TextColumn::make('pegawai.user.name')->label(istilah('ustadz'))->searchable(),
                TextColumn::make('kelas.nama')->label('Kelas')->placeholder('—'),
                TextColumn::make('instrumen.nama')->label('Instrumen'),
                TextColumn::make('status')->label('Status')->badge(),
                TextColumn::make('nilai')->label('Nilai')->alignEnd()->extraAttributes(['class' => 'nq-angka'])->placeholder('—')
                    ->formatStateUsing(fn (?string $state): string => $state === null ? '—' : number_format((float) $state, 1, ',', '.').' · '.KategoriMutu::dariSkor((float) $state)->simbol().' '.KategoriMutu::dariSkor((float) $state)->getLabel()),
                TextColumn::make('supervisor.name')->label('Supervisor')->placeholder('—')->toggleable(),
            ])
            ->filters([
                SelectFilter::make('status')->label('Status')->options(StatusSupervisi::class),
            ])
            ->headerActions([
                Action::make('jadwalkan')->label('Jadwalkan supervisi')->icon(Heroicon::OutlinedCalendarDays)
                    ->visible(fn (): bool => Aksi::bisa('kinerja.supervisi'))
                    ->schema([
                        Select::make('pegawai_id')->label(istilah('ustadz'))->options(fn (): array => Pilihan::pegawai())->searchable()->required(),
                        Select::make('supervisi_instrumen_id')->label('Instrumen')->required()
                            ->options(fn (): array => SupervisiInstrumen::query()->where('is_aktif', true)->orderBy('nama')->pluck('nama', 'id')->all()),
                        DatePicker::make('tanggal')->label('Tanggal')->native(false)->displayFormat('d/m/Y')->required()->default(today()),
                        Select::make('kelas_id')->label('Kelas (opsional)')->options(fn (): array => Pilihan::kelas())->searchable(),
                        Pilihan::pengguna('supervisor_id', 'Supervisor (kosong = saya)'),
                    ])
                    ->action(fn (array $data) => Aksi::modal(app(JadwalkanSupervisi::class), [...Aksi::polos($data), 'tanggal' => substr((string) $data['tanggal'], 0, 10)])),
            ])
            ->recordActions([
                Action::make('hasil')->label('Isi hasil')->icon(Heroicon::OutlinedPencilSquare)
                    ->visible(fn (Supervisi $record): bool => $record->status === StatusSupervisi::Terjadwal && Aksi::bisa('kinerja.supervisi'))
                    ->modalHeading(fn (Supervisi $record): string => 'Hasil supervisi · '.$record->pegawai->nama())
                    ->modalDescription('Skor tiap butir 1–4. Nilai akhir = rata-rata berbobot × 25.')
                    ->schema(fn (Supervisi $record): array => [
                        ...array_map(fn (array $b): Select => Select::make('skor.'.$b['kode'])->label($b['kode'].'. '.$b['aspek'].' (bobot '.$b['bobot'].')')
                            ->options(self::SKALA)->required(), (array) $record->instrumen->butir),
                        Textarea::make('catatan')->label('Catatan supervisor')->rows(3)->maxLength(2000),
                        Textarea::make('tindak_lanjut')->label('Rencana tindak lanjut')->rows(2)->maxLength(2000),
                    ])->modalWidth('3xl')
                    ->action(fn (array $data, Supervisi $record) => Aksi::modal(app(CatatHasilSupervisi::class), [
                        'supervisi_id' => $record->id, 'skor' => array_map('intval', (array) ($data['skor'] ?? [])),
                        'catatan' => $data['catatan'] ?? null, 'tindak_lanjut' => $data['tindak_lanjut'] ?? null,
                    ], 'Hasil supervisi tersimpan')),
                Action::make('lihat')->label('Rincian')->icon(Heroicon::OutlinedDocumentText)->color('gray')
                    ->visible(fn (Supervisi $record): bool => $record->status === StatusSupervisi::Selesai)
                    ->modalHeading(fn (Supervisi $record): string => 'Hasil supervisi · '.$record->pegawai->nama())
                    ->modalContent(fn (Supervisi $record) => view('filament.mutu.supervisi-hasil', ['s' => $record, 'skala' => self::SKALA]))
                    ->modalSubmitAction(false)->modalCancelActionLabel('Tutup'),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageSupervisi::route('/')];
    }
}
