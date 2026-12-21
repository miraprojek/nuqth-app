<?php

namespace App\Filament\Resources\LaporanKeamanan;

use App\Actions\Absensi\TindakLanjutLaporanKeamanan;
use App\Enums\StatusLaporanKeamanan;
use App\Enums\StatusSantri;
use App\Filament\Resources\LaporanKeamanan\Pages\CreateLaporanKeamanan;
use App\Filament\Resources\LaporanKeamanan\Pages\ListLaporanKeamanan;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\PenandaMenu;
use App\Filament\Support\Pilihan;
use App\Models\Jadwal;
use App\Models\LaporanKeamananKelas;
use App\Models\Santri;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TimePicker;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** Laporan keamanan kelas: santri tidak di kelas saat jam pelajaran (SPEC §6.4). */
class LaporanKeamananResource extends Resource
{
    use PenandaMenu;

    protected static function kunciPenanda(): array
    {
        return ['keamanan_kelas'];
    }

    protected static ?string $model = LaporanKeamananKelas::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedExclamationTriangle;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Pembinaan;

    protected static ?string $navigationLabel = 'Keamanan Kelas';

    protected static ?string $modelLabel = 'laporan keamanan kelas';

    protected static ?string $pluralModelLabel = 'Keamanan Kelas';

    protected static ?string $slug = 'keamanan-kelas';

    protected static ?int $navigationSort = 30;

    /** Pelapor tanpa izin melihat semua laporan hanya melihat laporannya sendiri. */
    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery()->with(['kelas', 'pelapor', 'penangan', 'santri.santri' => fn ($q) => $q->withoutGlobalScopes()]);

        if (! (auth()->user()?->can('keamanan_kelas.view') ?? false)) {
            $query->where('pelapor_id', auth()->id());
        }

        return $query;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Laporan')->columns(2)->schema([
                Select::make('kelas_id')->label('Kelas')->options(fn (): array => Pilihan::kelas())->searchable()->required()->live()
                    ->afterStateUpdated(fn (callable $set) => $set('santri_ids', [])),
                Select::make('jadwal_id')->label('Jam pelajaran')
                    ->options(fn (Get $get): array => $get('kelas_id') === null ? [] : Jadwal::query()->withoutGlobalScopes()
                        ->with(['mapelKelas.mapel', 'jamPelajaran' => fn ($q) => $q->withoutGlobalScopes()])
                        ->where('kelas_id', $get('kelas_id'))->where('hari', now()->dayOfWeekIso)->get()
                        ->sortBy(fn (Jadwal $j): string => $j->jamPelajaran->mulai)
                        ->mapWithKeys(fn (Jadwal $j): array => [$j->id => substr($j->jamPelajaran->mulai, 0, 5).' · '.$j->mapelKelas->mapel->nama])->all())
                    ->placeholder('— di luar jadwal —'),
                DatePicker::make('tanggal')->label('Tanggal')->default(now())->maxDate(now())->required(),
                TimePicker::make('jam')->label('Jam')->seconds(false)->default(now()->format('H:i'))->required(),
                Select::make('santri_ids')->label(istilah('santri').' yang tidak di kelas')->multiple()->required()->columnSpanFull()
                    ->options(fn (Get $get): array => $get('kelas_id') === null ? [] : Santri::query()->withoutGlobalScopes()->whereNull('deleted_at')
                        ->anggotaRombel((int) $get('kelas_id'))->where('status', StatusSantri::Aktif->value)->orderBy('nama')->pluck('nama', 'id')->all()),
                Textarea::make('catatan')->label('Catatan')->maxLength(1000)->columnSpanFull(),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('tanggal')->label('Waktu')->date('d/m/Y')->sortable()
                    ->description(fn (LaporanKeamananKelas $r): string => substr((string) $r->jam, 0, 5)),
                TextColumn::make('kelas.nama')->label('Kelas'),
                TextColumn::make('santri_count')->label(istilah('santri'))->counts('santri')
                    ->description(fn (LaporanKeamananKelas $r): string => $r->santri->map(fn ($s) => $s->santri->nama)->filter()->take(3)->implode(', ')),
                TextColumn::make('pelapor.name')->label('Pelapor'),
                TextColumn::make('status')->label('Status')->badge()
                    ->description(fn (LaporanKeamananKelas $r): ?string => $r->tindak_lanjut),
            ])
            ->filters([
                SelectFilter::make('status')->label('Status')->options(StatusLaporanKeamanan::class),
                SelectFilter::make('kelas_id')->label('Kelas')->options(fn (): array => Pilihan::kelas()),
            ])
            ->recordActions([
                Action::make('teruskan')->label('Teruskan ke BK')->icon(Heroicon::OutlinedArrowUturnRight)->color('warning')
                    ->visible(fn (LaporanKeamananKelas $r): bool => $r->status === StatusLaporanKeamanan::Menunggu && (auth()->user()?->can('keamanan_kelas.tindak_lanjut') ?? false))
                    ->requiresConfirmation()
                    ->action(fn (LaporanKeamananKelas $r) => Aksi::jalankanAtauBeritahu(app(TindakLanjutLaporanKeamanan::class), ['laporan_id' => $r->id, 'status' => 'diteruskan_bk'])),
                Action::make('selesai')->label('Selesaikan')->icon(Heroicon::OutlinedCheck)->color('success')
                    ->visible(fn (LaporanKeamananKelas $r): bool => $r->status !== StatusLaporanKeamanan::Selesai && (auth()->user()?->can('keamanan_kelas.tindak_lanjut') ?? false))
                    ->schema([Textarea::make('tindak_lanjut')->label('Tindak lanjut')->required()->maxLength(1000)])
                    ->action(fn (LaporanKeamananKelas $r, array $data) => Aksi::jalankanAtauBeritahu(app(TindakLanjutLaporanKeamanan::class), ['laporan_id' => $r->id, 'status' => 'selesai', 'tindak_lanjut' => $data['tindak_lanjut']])),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListLaporanKeamanan::route('/'),
            'create' => CreateLaporanKeamanan::route('/tambah'),
        ];
    }
}
