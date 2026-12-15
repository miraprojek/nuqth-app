<?php

namespace App\Filament\Resources\AbsensiWajah;

use App\Actions\Absensi\PutuskanAbsenLokasi;
use App\Enums\JenisOrang;
use App\Enums\StatusPersetujuanAbsen;
use App\Enums\TujuanAbsenWajah;
use App\Filament\Resources\AbsensiWajah\Pages\ListAbsensiWajah;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Models\AbsensiWajah;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\Layout\Split;
use Filament\Tables\Columns\Layout\Stack;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\URL;
use UnitEnum;

/**
 * Riwayat absen wajah & lokasi + antrean persetujuan absen di luar geofence / curiga fake GPS (SPEC §6.4).
 */
class AbsensiWajahResource extends Resource
{
    protected static ?string $model = AbsensiWajah::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMapPin;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Sdm;

    protected static ?string $navigationLabel = 'Absen Wajah & Lokasi';

    protected static ?string $modelLabel = 'absen wajah & lokasi';

    protected static ?string $pluralModelLabel = 'Absen Wajah & Lokasi';

    protected static ?string $slug = 'absen-lokasi';

    protected static ?int $navigationSort = 30;

    public static function getNavigationBadge(): ?string
    {
        $n = AbsensiWajah::query()->where('status_persetujuan', StatusPersetujuanAbsen::Menunggu->value)->count();

        return $n > 0 ? (string) $n : null;
    }

    public static function getNavigationBadgeColor(): string
    {
        return 'warning';
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['santri', 'pegawai', 'perangkat', 'pemutus']);
    }

    public static function bolehPutuskan(AbsensiWajah $r): bool
    {
        return $r->status_persetujuan === StatusPersetujuanAbsen::Menunggu
            && $r->person_type === JenisOrang::Pegawai
            && (auth()->user()?->can('absensi_wajah.putuskan') ?? false);
    }

    public static function urlFoto(AbsensiWajah $r): ?string
    {
        return $r->foto_bukti === null ? null
            : URL::temporarySignedRoute('filament.admin.absensi-lokasi.foto', now()->addMinutes(10), ['absensiWajah' => $r->id]);
    }

    public static function lokasi(AbsensiWajah $r): string
    {
        return match (true) {
            $r->di_geofence === null => $r->perangkat !== null ? 'Kiosk '.$r->perangkat->nama : '—',
            $r->di_geofence => 'Di area '.$r->nama_geofence,
            default => '±'.number_format((int) $r->jarak_m, 0, ',', '.').' m dari '.$r->nama_geofence,
        };
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Absen')->columns(2)->schema([
                TextEntry::make('orang')->label('Nama')->state(fn (AbsensiWajah $r): string => $r->namaOrang()),
                TextEntry::make('waktu')->label('Waktu')->dateTime('d/m/Y H.i'),
                TextEntry::make('tujuan')->label('Tujuan')->badge(),
                TextEntry::make('status_persetujuan')->label('Status')->badge(),
                TextEntry::make('lokasi')->label('Lokasi')->state(fn (AbsensiWajah $r): string => self::lokasi($r))
                    ->url(fn (AbsensiWajah $r): ?string => $r->urlPeta(), shouldOpenInNewTab: true),
                TextEntry::make('akurasi_m')->label('Akurasi GPS')->suffix(' m')->placeholder('—'),
                TextEntry::make('skor_kemiripan')->label('Jarak wajah')->placeholder('—')
                    ->helperText('Makin kecil makin mirip.'),
                TextEntry::make('keterangan')->label('Keterangan')->placeholder('—'),
                TextEntry::make('alasan_fakegps')->label('Tanda fake GPS')->listWithLineBreaks()->bulleted()->color('danger')
                    ->visible(fn (AbsensiWajah $r): bool => $r->flag_fakegps)->columnSpanFull(),
                TextEntry::make('foto')->label('Foto bukti')->columnSpanFull()
                    ->state(fn (AbsensiWajah $r): ?string => $r->foto_bukti === null ? null : 'Buka foto (tautan berlaku 10 menit)')
                    ->url(fn (AbsensiWajah $r): ?string => self::urlFoto($r), shouldOpenInNewTab: true)
                    ->placeholder(fn (AbsensiWajah $r): string => $r->status_persetujuan === StatusPersetujuanAbsen::Otomatis ? 'Tidak perlu foto' : 'Foto sudah dihapus (lewat masa simpan)'),
                TextEntry::make('pemutus.name')->label('Diputuskan oleh')->placeholder('—')
                    ->helperText(fn (AbsensiWajah $r): ?string => $r->diputuskan_pada?->format('d/m/Y H.i')),
                TextEntry::make('alasan_tolak')->label('Alasan ditolak')->placeholder('—'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        // Tampilan kartu (SPEC §15A.6): border #D9EAE7, badge Amber "Menunggu", fake GPS sebagai teks + ikon.
        return $table
            ->defaultSort('waktu', 'desc')
            ->contentGrid(['md' => 2, 'xl' => 3])
            ->columns([
                Stack::make([
                    Split::make([
                        TextColumn::make('person_id')->label('Nama')->weight(FontWeight::Bold)->grow()
                            ->formatStateUsing(fn (AbsensiWajah $r): string => $r->namaOrang())
                            ->description(fn (AbsensiWajah $r): string => $r->person_type->getLabel()),
                        TextColumn::make('status_persetujuan')->label('Status')->badge()->grow(false),
                    ]),
                    TextColumn::make('waktu')->label('Waktu')->dateTime('d/m H.i')->sortable()
                        ->icon(Heroicon::OutlinedClock)->color('gray'),
                    TextColumn::make('nama_geofence')->label('Lokasi')
                        ->state(fn (AbsensiWajah $r): string => self::lokasi($r))
                        ->icon(Heroicon::OutlinedMapPin)
                        ->url(fn (AbsensiWajah $r): ?string => $r->urlPeta(), shouldOpenInNewTab: true)
                        ->color(fn (AbsensiWajah $r): ?string => $r->di_geofence === false ? 'warning' : null),
                    Split::make([
                        TextColumn::make('tujuan')->label('Tujuan')->badge()->color('gray')->grow(false),
                        TextColumn::make('flag_fakegps')->label('Fake GPS')->badge()->grow(false)
                            ->state(fn (AbsensiWajah $r): ?string => $r->flag_fakegps ? 'Curiga fake GPS' : null)
                            ->icon(Heroicon::OutlinedExclamationTriangle)->color('danger')
                            ->tooltip(fn (AbsensiWajah $r): ?string => $r->flag_fakegps ? implode(' ', $r->alasan_fakegps ?? []) : null),
                    ]),
                    TextColumn::make('alasan_tolak')->label('Alasan ditolak')->color('gray')->prefix('Alasan: '),
                ])->space(2),
            ])
            ->emptyStateIcon(Heroicon::OutlinedMapPin)
            ->emptyStateHeading('Antrean kosong')
            ->emptyStateDescription('Absen di luar area pondok atau yang curiga fake GPS akan menunggu keputusan di sini.')
            ->filters([
                SelectFilter::make('status_persetujuan')->label('Status')->options(StatusPersetujuanAbsen::class)
                    ->default(fn (): ?string => (auth()->user()?->can('absensi_wajah.putuskan') ?? false) ? StatusPersetujuanAbsen::Menunggu->value : null),
                SelectFilter::make('tujuan')->label('Tujuan')->options(TujuanAbsenWajah::class),
                SelectFilter::make('person_type')->label('Jenis')->options(JenisOrang::class),
                TernaryFilter::make('flag_fakegps')->label('Curiga fake GPS'),
                Filter::make('luar')->label('Di luar area')->query(fn (Builder $q): Builder => $q->where('di_geofence', false)),
            ])
            ->recordActions([
                Action::make('lihat')->label('Rincian')->icon(Heroicon::OutlinedEye)->color('gray')
                    ->modalHeading('Rincian absen')->modalSubmitAction(false)->modalCancelActionLabel('Tutup')
                    ->schema(fn (Schema $schema): Schema => self::infolist($schema)),
                Action::make('setujui')->label('Setujui')->icon(Heroicon::OutlinedCheck)->color('primary')->button()
                    ->visible(fn (AbsensiWajah $r): bool => self::bolehPutuskan($r))
                    ->requiresConfirmation()
                    ->modalDescription(fn (AbsensiWajah $r): string => $r->di_geofence === false
                        ? 'Absen akan dicatat sebagai Dinas Luar.'
                        : 'Absen akan dicatat sebagai Hadir.')
                    ->action(fn (AbsensiWajah $r) => Aksi::jalankanAtauBeritahu(app(PutuskanAbsenLokasi::class), ['absensi_wajah_id' => $r->id, 'keputusan' => 'setujui'])),
                Action::make('tolak')->label('Tolak')->icon(Heroicon::OutlinedXMark)->color('danger')->button()->outlined()
                    ->visible(fn (AbsensiWajah $r): bool => self::bolehPutuskan($r))
                    ->schema([Textarea::make('alasan')->label('Alasan')->required()->maxLength(255)])
                    ->action(fn (AbsensiWajah $r, array $data) => Aksi::jalankanAtauBeritahu(app(PutuskanAbsenLokasi::class), ['absensi_wajah_id' => $r->id, 'keputusan' => 'tolak', 'alasan' => $data['alasan']])),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListAbsensiWajah::route('/')];
    }
}
