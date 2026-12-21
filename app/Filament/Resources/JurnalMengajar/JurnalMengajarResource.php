<?php

namespace App\Filament\Resources\JurnalMengajar;

use App\Actions\Absensi\VerifikasiJurnal;
use App\Filament\Resources\JurnalMengajar\Pages\ListJurnalMengajar;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\Pilihan;
use App\Models\JurnalMengajar;
use App\Support\AksesKelas;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\URL;
use UnitEnum;

/** Jurnal mengajar & verifikasi oleh wakil kurikulum (SPEC §6.4). Jurnal diisi dari layar absen kelas. */
class JurnalMengajarResource extends Resource
{
    protected static ?string $model = JurnalMengajar::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBookOpen;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Akademik;

    protected static ?string $navigationLabel = 'Jurnal Mengajar';

    protected static ?string $modelLabel = 'jurnal';

    protected static ?string $pluralModelLabel = 'Jurnal Mengajar';

    protected static ?string $slug = 'jurnal-mengajar';

    protected static ?int $navigationSort = 12;

    /** Ustadz tanpa izin verifikasi hanya melihat jurnalnya sendiri. */
    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery()->with(['jadwal.mapelKelas.mapel', 'jadwal.jamPelajaran', 'kelas', 'pengajar.user', 'verifikator', 'rencanaAjar', 'butir']);
        $user = auth()->user();

        if ($user !== null && ! $user->can('jurnal.verifikasi') && ! $user->can('santri.view')) {
            $query->where('pegawai_id', AksesKelas::pegawaiId($user->id) ?? 0);
        }

        return $query;
    }

    public static function table(Table $table): Table
    {
        $bolehVerifikasi = fn (): bool => auth()->user()?->can('jurnal.verifikasi') ?? false;

        return $table
            ->emptyStateIcon(Heroicon::OutlinedBookOpen)
            ->emptyStateHeading('Belum ada jurnal')
            ->emptyStateDescription('Jurnal terisi otomatis saat ustadz menyimpan absen sesi beserta materi yang diajarkan.')
            ->defaultSort('tanggal', 'desc')
            ->columns([
                TextColumn::make('tanggal')->label('Tanggal')->date('d/m/Y')->sortable()
                    ->description(fn (JurnalMengajar $r): string => substr($r->jadwal->jamPelajaran->mulai, 0, 5)),
                TextColumn::make('kelas.nama')->label('Rombel')->formatStateUsing(fn (JurnalMengajar $r): string => $r->rombel())
                    ->description(fn (JurnalMengajar $r): string => $r->jadwal->mapelKelas->mapel->nama),
                TextColumn::make('pengajar.user.name')->label(istilah('ustadz'))
                    ->description(fn (JurnalMengajar $r): ?string => $r->penugasan_pengganti_id ? 'Pengganti' : null),
                TextColumn::make('materi')->label('Materi')->wrap()->limit(80)->searchable()
                    ->description(fn (JurnalMengajar $r): ?string => $r->butir->isEmpty() ? null : $r->butir->count().' butir silabus'),
                TextColumn::make('ketercapaian')->label('Ketercapaian')->badge()->placeholder('—'),
                TextColumn::make('foto')->label('Foto')->badge()->placeholder('Tanpa foto')
                    ->formatStateUsing(fn (JurnalMengajar $r): string => $r->tanpaGps() ? 'GPS tidak tersedia' : 'Ber-GPS')
                    ->icon(fn (JurnalMengajar $r): Heroicon => $r->tanpaGps() ? Heroicon::OutlinedExclamationTriangle : Heroicon::OutlinedMapPin)
                    ->color(fn (JurnalMengajar $r): string => $r->tanpaGps() ? 'warning' : 'success'),
                TextColumn::make('diverifikasi_pada')->label('Verifikasi')->dateTime('d/m H:i')->placeholder('Belum')
                    ->badge()->color(fn (JurnalMengajar $r): string => $r->sudahDiverifikasi() ? 'success' : 'warning')
                    ->description(fn (JurnalMengajar $r): ?string => $r->verifikator?->name),
            ])
            ->filters([
                TernaryFilter::make('diverifikasi')->label('Status verifikasi')
                    ->trueLabel('Sudah diverifikasi')->falseLabel('Belum diverifikasi')
                    ->queries(true: fn (Builder $query) => $query->whereNotNull('diverifikasi_pada'), false: fn (Builder $query) => $query->whereNull('diverifikasi_pada')),
                Filter::make('tanpa_gps')->label('Foto tanpa GPS')->query(fn (Builder $query) => $query->whereNotNull('foto')->whereNull('latitude')),
                SelectFilter::make('kelas_id')->label('Kelas')->options(fn (): array => Pilihan::kelas()),
                SelectFilter::make('pegawai_id')->label(istilah('ustadz'))->options(fn (): array => Pilihan::pegawai()),
                Filter::make('rentang')->schema([
                    DatePicker::make('dari')->label('Dari'),
                    DatePicker::make('sampai')->label('Sampai'),
                ])->query(fn (Builder $query, array $data) => $query
                    ->when($data['dari'] ?? null, fn ($q, $v) => $q->whereDate('tanggal', '>=', $v))
                    ->when($data['sampai'] ?? null, fn ($q, $v) => $q->whereDate('tanggal', '<=', $v))),
            ])
            ->recordActions([
                Action::make('rincian')->label('Rincian')->icon(Heroicon::OutlinedEye)->color('gray')
                    ->modalHeading(fn (JurnalMengajar $r): string => $r->jadwal->mapelKelas->mapel->nama.' · '.$r->tanggal->translatedFormat('j F Y'))
                    ->modalContent(fn (JurnalMengajar $r): View => view('filament.resources.jurnal.rincian', ['jurnal' => $r, 'urlFoto' => self::urlFoto($r)]))
                    ->modalSubmitAction(false)->modalCancelActionLabel('Tutup'),
                Action::make('verifikasi')->label('Verifikasi')->icon(Heroicon::OutlinedCheckBadge)->color('success')
                    ->visible(fn (JurnalMengajar $r): bool => ! $r->sudahDiverifikasi() && $bolehVerifikasi())
                    ->schema([TextInput::make('catatan')->label('Catatan (opsional)')->maxLength(255)])
                    ->action(fn (JurnalMengajar $r, array $data) => Aksi::jalankanAtauBeritahu(app(VerifikasiJurnal::class), ['jurnal_ids' => [$r->id], 'catatan' => $data['catatan'] ?? null])),
            ])
            ->toolbarActions([
                BulkAction::make('verifikasi_massal')->label('Verifikasi terpilih')->icon(Heroicon::OutlinedCheckBadge)
                    ->visible($bolehVerifikasi)
                    ->requiresConfirmation()
                    ->deselectRecordsAfterCompletion()
                    ->action(fn (Collection $records) => Aksi::jalankanAtauBeritahu(app(VerifikasiJurnal::class), ['jurnal_ids' => $records->modelKeys()])),
            ]);
    }

    /** Tautan foto berstempel, berlaku 10 menit. */
    public static function urlFoto(JurnalMengajar $jurnal): ?string
    {
        return $jurnal->foto === null ? null : URL::temporarySignedRoute('filament.admin.akademik.jurnal-foto', now()->addMinutes(10), ['jurnal' => $jurnal->id]);
    }

    public static function getPages(): array
    {
        return ['index' => ListJurnalMengajar::route('/')];
    }
}
