<?php

namespace App\Filament\Resources\PerpustakaanPinjam;

use App\Actions\Komunikasi\Perpustakaan\BayarDenda;
use App\Actions\Komunikasi\Perpustakaan\BebaskanDenda;
use App\Actions\Komunikasi\Perpustakaan\KembalikanBuku;
use App\Actions\Komunikasi\Perpustakaan\PinjamBuku;
use App\Enums\KondisiBarang;
use App\Filament\Resources\PerpustakaanPinjam\Pages\ManagePerpustakaanPinjam;
use App\Filament\Support\Aksi;
use App\Filament\Support\AksiKeuangan;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\PenandaMenu;
use App\Filament\Support\Pilihan;
use App\Filament\Support\PilihanKeuangan;
use App\Models\PerpustakaanPinjam;
use App\Support\FeatureFlags;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Sirkulasi perpustakaan (D-101): pinjam/kembali via barcode, denda otomatis per hari kalender terlambat
 * (pengaturan), pembayaran denda dijurnal (D Kas / K Pendapatan lain), pembebasan denda dengan alasan.
 */
class PerpustakaanPinjamResource extends Resource
{
    use PenandaMenu;

    protected static function kunciPenanda(): array
    {
        return ['buku_terlambat'];
    }

    protected static ?string $model = PerpustakaanPinjam::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowsRightLeft;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Sdm;

    protected static ?string $navigationLabel = 'Sirkulasi Perpustakaan';

    protected static ?string $modelLabel = 'peminjaman';

    protected static ?string $pluralModelLabel = 'Sirkulasi Perpustakaan';

    protected static ?string $slug = 'layanan/sirkulasi';

    protected static ?int $navigationSort = 81;

    public static function canAccess(): bool
    {
        return app(FeatureFlags::class)->enabled('perpustakaan') && parent::canAccess();
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['eksemplar.buku', 'santri', 'user']))
            ->emptyStateIcon(Heroicon::OutlinedArrowsRightLeft)
            ->emptyStateHeading('Belum ada peminjaman')
            ->columns([
                TextColumn::make('eksemplar.barcode')->label('Barcode')->fontFamily('mono')->searchable(),
                TextColumn::make('eksemplar.buku.judul')->label('Buku')->wrap()->searchable(),
                TextColumn::make('peminjam')->label('Peminjam')->state(fn (PerpustakaanPinjam $r): string => $r->santri->nama ?? $r->user->name ?? '—'),
                TextColumn::make('tanggal_pinjam')->label('Pinjam')->date('d/m/Y')->sortable(),
                TextColumn::make('jatuh_tempo')->label('Jatuh tempo')->date('d/m/Y')->sortable()
                    ->color(fn (PerpustakaanPinjam $r): ?string => $r->tanggal_kembali === null && $r->jatuh_tempo->isPast() ? 'danger' : null)
                    ->description(fn (PerpustakaanPinjam $r): ?string => $r->tanggal_kembali === null && $r->jatuh_tempo->lt(today()) ? '⚠ terlambat' : null),
                TextColumn::make('tanggal_kembali')->label('Kembali')->date('d/m/Y')->placeholder('Dipinjam'),
                AksiKeuangan::kolomRupiah('denda', 'Denda'),
                TextColumn::make('status_denda')->label('Status denda')->badge()
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'belum' => '⚠ Belum bayar', 'lunas' => '✓ Lunas', 'dibebaskan' => 'Dibebaskan', default => '—'
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'belum' => 'warning', 'lunas' => 'success', default => 'gray'
                    }),
            ])
            ->filters([
                Filter::make('dipinjam')->label('Sedang dipinjam')->query(fn (Builder $q) => $q->whereNull('tanggal_kembali')),
                Filter::make('terlambat')->label('Terlambat')->query(fn (Builder $q) => $q->whereNull('tanggal_kembali')->whereDate('jatuh_tempo', '<', today())),
                SelectFilter::make('status_denda')->label('Denda')->options(['belum' => 'Belum bayar', 'lunas' => 'Lunas', 'dibebaskan' => 'Dibebaskan']),
            ])
            ->headerActions([
                Action::make('pinjam')->label('Pinjam')->icon(Heroicon::OutlinedArrowUpTray)->visible(fn (): bool => Aksi::bisa('perpustakaan.sirkulasi'))
                    ->modalDescription(fn (): string => 'Lama pinjam '.(int) pengaturan('perpustakaan.lama_pinjam_hari', 7).' hari, maks. '.(int) pengaturan('perpustakaan.maks_pinjam', 3).' buku per orang.')
                    ->schema([
                        TextInput::make('barcode')->label('Barcode eksemplar')->required()->maxLength(30)->autofocus(),
                        Pilihan::santri('santri_id'),
                        Pilihan::pengguna('user_id', 'atau Pegawai/pengguna'),
                        DatePicker::make('tanggal')->label('Tanggal pinjam')->default(now()->toDateString())->maxDate(now())->native(false)->displayFormat('d/m/Y'),
                    ])
                    ->action(fn (array $data) => Aksi::modal(app(PinjamBuku::class), Aksi::polos($data))),
                Action::make('kembali')->label('Kembalikan')->icon(Heroicon::OutlinedArrowDownTray)->color('gray')->visible(fn (): bool => Aksi::bisa('perpustakaan.sirkulasi'))
                    ->schema([
                        TextInput::make('barcode')->label('Barcode eksemplar')->required()->maxLength(30)->autofocus(),
                        Select::make('kondisi')->label('Kondisi buku')->options(KondisiBarang::class)->default(KondisiBarang::Baik->value),
                        DatePicker::make('tanggal')->label('Tanggal kembali')->default(now()->toDateString())->maxDate(now())->native(false)->displayFormat('d/m/Y'),
                    ])
                    ->action(fn (array $data) => Aksi::modal(app(KembalikanBuku::class), Aksi::polos($data))),
            ])
            ->recordActions([
                Action::make('bayar')->label('Bayar denda')->icon(Heroicon::OutlinedBanknotes)
                    ->visible(fn (PerpustakaanPinjam $r): bool => $r->status_denda === 'belum' && Aksi::bisa('perpustakaan.sirkulasi'))
                    ->modalDescription(fn (PerpustakaanPinjam $r): string => 'Denda '.AksiKeuangan::rp($r->denda).' dicatat sebagai pendapatan lain di jurnal.')
                    ->schema([Select::make('akun_kas_id')->label('Diterima di')->options(fn (): array => PilihanKeuangan::kasBank())->placeholder('Kas tunai')])
                    ->action(fn (array $data, PerpustakaanPinjam $r) => Aksi::modal(app(BayarDenda::class), [...Aksi::polos($data), 'perpustakaan_pinjam_id' => $r->id])),
                Action::make('bebaskan')->label('Bebaskan')->icon(Heroicon::OutlinedGift)->color('gray')
                    ->visible(fn (PerpustakaanPinjam $r): bool => $r->status_denda === 'belum' && Aksi::bisa('perpustakaan.kelola'))
                    ->schema([Textarea::make('alasan')->label('Alasan')->required()->minLength(5)->maxLength(255)])
                    ->action(fn (array $data, PerpustakaanPinjam $r) => Aksi::modal(app(BebaskanDenda::class), ['perpustakaan_pinjam_id' => $r->id, 'alasan' => $data['alasan']])),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManagePerpustakaanPinjam::route('/')];
    }
}
