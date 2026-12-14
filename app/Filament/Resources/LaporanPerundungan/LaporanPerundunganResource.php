<?php

namespace App\Filament\Resources\LaporanPerundungan;

use App\Actions\Santri\Bsan\TindakLanjutLaporanPerundungan;
use App\Enums\ModeLaporan;
use App\Enums\StatusLaporanPerundungan;
use App\Filament\Resources\LaporanPerundungan\Pages\ManageLaporanPerundungan;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\Pilihan;
use App\Models\LaporanPerundungan;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Program Pondok Aman & Nyaman (BSAN): laporan perundungan dari halaman publik /lapor-aman (anonim, rahasia,
 * atau biasa). Isi terenkripsi; identitas pelapor tidak pernah disimpan untuk mode anonim (D-070).
 */
class LaporanPerundunganResource extends Resource
{
    protected static ?string $model = LaporanPerundungan::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedHandRaised;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Pembinaan;

    protected static ?string $navigationLabel = 'Aman & Nyaman';

    protected static ?string $modelLabel = 'laporan perundungan';

    protected static ?string $pluralModelLabel = 'Laporan Perundungan';

    protected static ?string $slug = 'laporan-perundungan';

    protected static ?int $navigationSort = 95;

    public static function getNavigationBadge(): ?string
    {
        $n = LaporanPerundungan::query()->where('status', StatusLaporanPerundungan::Baru->value)->count();

        return $n > 0 ? (string) $n : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger';
    }

    public static function table(Table $table): Table
    {
        return $table
            ->emptyStateIcon(Heroicon::OutlinedHandRaised)
            ->emptyStateHeading('Belum ada laporan')
            ->emptyStateDescription('Laporan dari halaman publik "Lapor Aman" akan tampil di sini. Bagikan tautannya kepada '.mb_strtolower(istilah('santri')).' dan '.mb_strtolower(istilah('wali')).'.')
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('kode_lacak')->label('Kode')->fontFamily('mono')->searchable(),
                TextColumn::make('jenis')->label('Jenis')->badge(),
                TextColumn::make('mode')->label('Mode')->badge(),
                TextColumn::make('tanggal_kejadian')->label('Tanggal kejadian')->date('d/m/Y')->placeholder('—'),
                TextColumn::make('created_at')->label('Masuk')->dateTime('d/m/Y H:i')->sortable(),
                TextColumn::make('status')->label('Status')->badge(),
            ])
            ->filters([
                SelectFilter::make('status')->label('Status')->options(StatusLaporanPerundungan::class),
                SelectFilter::make('mode')->label('Mode')->options(ModeLaporan::class),
            ])
            ->headerActions([
                Action::make('tautan')->label('Tautan Lapor Aman')->icon(Heroicon::OutlinedLink)->color('gray')
                    ->url(fn (): string => route('bsan.lapor'), shouldOpenInNewTab: true),
            ])
            ->recordActions([
                Action::make('lihat')->label('Lihat')->icon(Heroicon::OutlinedEye)->color('gray')
                    ->modalSubmitAction(false)->modalCancelActionLabel('Tutup')
                    ->schema(fn (LaporanPerundungan $r): array => [
                        TextEntry::make('pelapor')->label('Pelapor')->state($r->mode === ModeLaporan::Anonim ? 'Anonim (identitas tidak disimpan)' : trim(($r->pelapor_nama ?? '—').' · '.($r->pelapor_kontak ?? ''), ' ·')),
                        TextEntry::make('lokasi')->label('Lokasi')->state($r->lokasi)->placeholder('—'),
                        TextEntry::make('korban')->label('Korban')->state($r->korban),
                        TextEntry::make('terlapor')->label('Terlapor')->state($r->terlapor)->placeholder('—'),
                        TextEntry::make('uraian')->label('Uraian')->state($r->uraian),
                        TextEntry::make('tanggapan')->label('Tanggapan untuk pelapor')->state($r->tanggapan)->placeholder('—'),
                    ]),
                Action::make('tindak')->label('Tindak lanjut')->icon(Heroicon::OutlinedClipboardDocumentCheck)
                    ->visible(fn (LaporanPerundungan $r): bool => $r->status !== StatusLaporanPerundungan::Selesai && Aksi::bisa('bsan.kelola'))
                    ->fillForm(fn (LaporanPerundungan $r): array => ['status' => $r->status->value, 'tanggapan_laporan' => $r->tanggapan])
                    ->schema([
                        Select::make('status')->label('Status')->options(StatusLaporanPerundungan::class)->required(),
                        Textarea::make('tanggapan_laporan')->label('Tanggapan (dapat dilihat pelapor lewat kode lacak)')->rows(3)->maxLength(2000),
                        Pilihan::santri('buka_kasus_santri_id', false, 'Buka kasus BK untuk '.mb_strtolower(istilah('santri')).' (opsional)')
                            ->visible(fn (LaporanPerundungan $r): bool => $r->kasus_bk_id === null),
                    ])
                    ->action(fn (LaporanPerundungan $r, array $data) => Aksi::modal(app(TindakLanjutLaporanPerundungan::class), ['id' => $r->id, ...Aksi::polos($data)])),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageLaporanPerundungan::route('/')];
    }
}
