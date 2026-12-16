<?php

namespace App\Filament\Resources\LaporanKerusakan;

use App\Actions\Sarpras\LaporKerusakan;
use App\Actions\Sarpras\TanganiKerusakan;
use App\Enums\ModeLaporan;
use App\Enums\PrioritasKerusakan;
use App\Enums\StatusLayanan;
use App\Filament\Resources\LaporanKerusakan\Pages\ManageLaporanKerusakan;
use App\Filament\Support\Aksi;
use App\Filament\Support\AksiKeuangan;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\PenandaMenu;
use App\Filament\Support\Pilihan;
use App\Filament\Support\PilihanKeuangan;
use App\Models\LaporanKerusakan;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Laporan kerusakan (SPEC §6.14): masuk dari QR ruang publik (/lapor/{kode}, boleh anonim) atau dari panel;
 * penugasan teknisi → dikerjakan → selesai (catatan & biaya) atau ditolak. Identitas pelapor rahasia hanya
 * terlihat oleh pengelola sarpras.
 */
class LaporanKerusakanResource extends Resource
{
    use PenandaMenu;

    protected static function kunciPenanda(): array
    {
        return ['laporan_kerusakan'];
    }

    protected static ?string $model = LaporanKerusakan::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedWrenchScrewdriver;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Sdm;

    protected static ?string $navigationLabel = 'Laporan Kerusakan';

    protected static ?string $modelLabel = 'laporan kerusakan';

    protected static ?string $pluralModelLabel = 'Laporan Kerusakan';

    protected static ?string $slug = 'sarpras/kerusakan';

    protected static ?int $navigationSort = 83;

    public static function canViewAny(): bool
    {
        return Aksi::bisa('sarpras.view') || Aksi::bisa('sarpras.lapor');
    }

    private static function pelapor(LaporanKerusakan $r): string
    {
        return match (true) {
            $r->mode === ModeLaporan::Anonim => 'Anonim',
            $r->mode === ModeLaporan::Rahasia && ! Aksi::bisa('sarpras.kelola') => 'Dirahasiakan',
            default => (string) ($r->pelapor_nama ?? '—'),
        };
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['ruang', 'petugas'])
                ->when(! Aksi::bisa('sarpras.view'), fn (Builder $w) => $w->where(fn (Builder $x) => $x->where('pelapor_user_id', auth()->id())->orWhere('ditugaskan_ke', auth()->id()))))
            ->emptyStateIcon(Heroicon::OutlinedWrenchScrewdriver)
            ->emptyStateHeading('Tidak ada laporan kerusakan')
            ->columns([
                TextColumn::make('nomor')->label('Nomor')->fontFamily('mono')->searchable(),
                TextColumn::make('judul')->label('Kerusakan')->searchable()->wrap()->description(fn (LaporanKerusakan $r): string => $r->ruang->nama ?? '—'),
                TextColumn::make('prioritas')->label('Prioritas')->badge(),
                TextColumn::make('pelapor')->label('Pelapor')->state(fn (LaporanKerusakan $r): string => self::pelapor($r)),
                TextColumn::make('petugas.name')->label('Petugas')->placeholder('—'),
                TextColumn::make('target_selesai')->label('Target')->date('d/m/Y')->placeholder('—'),
                TextColumn::make('status')->label('Status')->badge(),
                TextColumn::make('created_at')->label('Masuk')->since()->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->label('Status')->options(StatusLayanan::class),
                SelectFilter::make('prioritas')->label('Prioritas')->options(PrioritasKerusakan::class),
                SelectFilter::make('ruang_id')->label('Ruang')->options(fn (): array => Pilihan::ruang())->searchable(),
            ])
            ->headerActions([
                Action::make('lapor')->label('Lapor kerusakan')->icon(Heroicon::OutlinedPlus)->visible(fn (): bool => Aksi::bisa('sarpras.lapor'))
                    ->schema([
                        Select::make('ruang_id')->label('Ruang')->searchable()->options(fn (): array => Pilihan::ruang())->required(),
                        TextInput::make('judul')->label('Apa yang rusak?')->required()->minLength(3)->maxLength(150),
                        Textarea::make('uraian')->label('Uraian')->required()->minLength(5)->rows(3)->maxLength(3000),
                        Select::make('prioritas')->label('Prioritas')->options(PrioritasKerusakan::class)->default(PrioritasKerusakan::Sedang->value),
                    ])
                    ->action(fn (array $data) => Aksi::modal(app(LaporKerusakan::class), [...Aksi::polos($data), 'mode' => ModeLaporan::Biasa->value, 'pelapor_nama' => auth()->user()?->name])),
                Action::make('label')->label('Cetak label QR ruang')->icon(Heroicon::OutlinedQrCode)->color('gray')->visible(fn (): bool => Aksi::bisa('sarpras.kelola'))
                    ->url(fn (): string => route('filament.admin.layanan.label-ruang'), shouldOpenInNewTab: true),
            ])
            ->recordActions([
                Action::make('lihat')->label('Detail')->icon(Heroicon::OutlinedEye)->color('gray')
                    ->modalHeading(fn (LaporanKerusakan $r): string => "{$r->nomor} · {$r->judul}")
                    ->modalContent(fn (LaporanKerusakan $r) => view('filament.layanan.kerusakan-detail', ['r' => $r, 'pelapor' => self::pelapor($r)]))
                    ->modalSubmitAction(false)->modalCancelActionLabel('Tutup'),
                ActionGroup::make([
                    Action::make('tugaskan')->label('Tugaskan')->icon(Heroicon::OutlinedUserPlus)
                        ->visible(fn (LaporanKerusakan $r): bool => Aksi::bisa('sarpras.kelola') && in_array($r->status, [StatusLayanan::Baru, StatusLayanan::Ditugaskan], true))
                        ->schema([
                            Pilihan::pengguna('petugas_id', 'Petugas/teknisi')->required(),
                            DatePicker::make('target_selesai')->label('Target selesai')->minDate(now())->native(false)->displayFormat('d/m/Y'),
                            Select::make('prioritas')->label('Prioritas')->options(PrioritasKerusakan::class),
                        ])
                        ->action(fn (array $data, LaporanKerusakan $r) => Aksi::modal(app(TanganiKerusakan::class), [...Aksi::polos($data), 'laporan_kerusakan_id' => $r->id, 'aksi' => 'tugaskan'])),
                    Action::make('kerjakan')->label('Mulai kerjakan')->icon(Heroicon::OutlinedPlay)
                        ->visible(fn (LaporanKerusakan $r): bool => $r->status === StatusLayanan::Ditugaskan && ($r->ditugaskan_ke === auth()->id() || Aksi::bisa('sarpras.kelola')))
                        ->action(fn (LaporanKerusakan $r) => Aksi::jalankanAtauBeritahu(app(TanganiKerusakan::class), ['laporan_kerusakan_id' => $r->id, 'aksi' => 'kerjakan'])),
                    Action::make('selesai')->label('Selesai')->icon(Heroicon::OutlinedCheckCircle)
                        ->visible(fn (LaporanKerusakan $r): bool => in_array($r->status, [StatusLayanan::Ditugaskan, StatusLayanan::Dikerjakan], true) && ($r->ditugaskan_ke === auth()->id() || Aksi::bisa('sarpras.kelola')))
                        ->schema([
                            Textarea::make('catatan')->label('Catatan penyelesaian')->required()->rows(3)->maxLength(2000),
                            PilihanKeuangan::rupiah('biaya', 'Biaya perbaikan'),
                        ])
                        ->action(fn (array $data, LaporanKerusakan $r) => Aksi::modal(app(TanganiKerusakan::class), ['laporan_kerusakan_id' => $r->id, 'aksi' => 'selesai',
                            'catatan' => $data['catatan'], 'biaya' => filled($data['biaya'] ?? null) ? (int) $data['biaya'] : null])),
                    Action::make('tolak')->label('Tolak')->icon(Heroicon::OutlinedXCircle)->color('danger')
                        ->visible(fn (LaporanKerusakan $r): bool => Aksi::bisa('sarpras.kelola') && in_array($r->status, [StatusLayanan::Baru, StatusLayanan::Ditugaskan], true))
                        ->schema([Textarea::make('catatan')->label('Alasan')->required()->rows(2)->maxLength(2000)])
                        ->action(fn (array $data, LaporanKerusakan $r) => Aksi::modal(app(TanganiKerusakan::class), ['laporan_kerusakan_id' => $r->id, 'aksi' => 'tolak', 'catatan' => $data['catatan']])),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageLaporanKerusakan::route('/')];
    }

    /** @internal untuk tampilan biaya di modal detail */
    public static function rp(?int $n): string
    {
        return $n === null ? '—' : AksiKeuangan::rp($n);
    }
}
