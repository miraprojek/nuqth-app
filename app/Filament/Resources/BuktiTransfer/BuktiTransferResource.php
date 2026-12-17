<?php

namespace App\Filament\Resources\BuktiTransfer;

use App\Accounting\Rupiah;
use App\Actions\Keuangan\CatatBuktiTransfer;
use App\Actions\Keuangan\TolakBuktiTransfer;
use App\Actions\Keuangan\VerifikasiBuktiTransfer;
use App\Enums\StatusBuktiTransfer;
use App\Filament\Resources\BuktiTransfer\Pages\ManageBuktiTransfer;
use App\Filament\Resources\Pembayaran\PembayaranResource;
use App\Filament\Support\Aksi;
use App\Filament\Support\AksiKeuangan;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\PenandaMenu;
use App\Filament\Support\Pilihan;
use App\Filament\Support\PilihanKeuangan;
use App\Models\BuktiTransfer;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Layar verifikasi bukti transfer oleh bendahara (SPEC §6.11). Kode unik 2 digit di akhir nominal
 * membantu mencocokkan mutasi rekening dengan santri. Bukti > N hari belum diverifikasi → Papan Kendali kuning.
 */
class BuktiTransferResource extends Resource
{
    use PenandaMenu;

    protected static function kunciPenanda(): array
    {
        return ['bukti_transfer'];
    }

    protected static ?string $model = BuktiTransfer::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentMagnifyingGlass;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Keuangan;

    protected static ?string $navigationParentItem = 'Pembayaran';

    protected static ?string $navigationLabel = 'Verifikasi Transfer';

    protected static ?string $modelLabel = 'bukti transfer';

    protected static ?string $pluralModelLabel = 'Verifikasi Bukti Transfer';

    protected static ?string $slug = 'keuangan/bukti-transfer';

    protected static ?int $navigationSort = 31;

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'asc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['santri.kelas', 'pembayaran']))
            ->emptyStateIcon(Heroicon::OutlinedDocumentMagnifyingGlass)
            ->emptyStateHeading('Tidak ada bukti transfer')
            ->emptyStateDescription('Bukti transfer dari '.mb_strtolower(istilah('wali')).' atau yang dicatat petugas muncul di sini untuk diverifikasi.')
            ->columns([
                TextColumn::make('created_at')->label('Masuk')->since()->sortable()
                    ->color(fn (BuktiTransfer $r): ?string => $r->status === StatusBuktiTransfer::Menunggu && $r->created_at->lt(now()->subDays(self::batasHari())) ? 'danger' : null)
                    ->description(fn (BuktiTransfer $r): ?string => $r->status === StatusBuktiTransfer::Menunggu && $r->created_at->lt(now()->subDays(self::batasHari())) ? 'Lewat batas '.self::batasHari().' hari' : null),
                TextColumn::make('santri.nama')->label(istilah('santri'))->searchable()
                    ->description(fn (BuktiTransfer $r): string => 'Kode unik '.str_pad((string) $r->santri->kode_unik_bayar, 2, '0', STR_PAD_LEFT)),
                TextColumn::make('tanggal_transfer')->label('Tgl transfer')->date('d/m/Y'),
                TextColumn::make('tujuan')->label('Tujuan')->badge()->color('gray')
                    ->formatStateUsing(fn (string $state): string => $state === 'tabungan' ? 'Setoran tabungan' : 'Tagihan'),
                AksiKeuangan::kolomRupiah('jumlah_transfer', 'Nominal')
                    ->description(fn (BuktiTransfer $r): ?string => self::kodeCocok($r) ? 'Kode unik cocok' : null),
                TextColumn::make('nama_pengirim')->label('Pengirim')->placeholder('—')->description(fn (BuktiTransfer $r): ?string => $r->bank_pengirim),
                TextColumn::make('status')->label('Status')->badge()
                    ->description(fn (BuktiTransfer $r): ?string => $r->pembayaran_id !== null ? $r->pembayaran->nomor : $r->alasan_tolak),
            ])
            ->filters([
                SelectFilter::make('status')->label('Status')->options(StatusBuktiTransfer::class)->default(StatusBuktiTransfer::Menunggu->value),
                SelectFilter::make('unit_id')->label('Unit')->options(fn (): array => Pilihan::unit()),
            ])
            ->headerActions([
                Action::make('catat')->label('Catat bukti transfer')->icon(Heroicon::OutlinedPlus)
                    ->visible(fn (): bool => Aksi::bisa('pembayaran.terima'))
                    ->schema([Grid::make(2)->schema([
                        Pilihan::santri()->required()->columnSpanFull(),
                        DatePicker::make('tanggal_transfer')->label('Tanggal transfer')->required()->default(now()->toDateString())->maxDate(now())->native(false)->displayFormat('d/m/Y'),
                        PilihanKeuangan::rupiah('jumlah_transfer', 'Nominal ditransfer')->required()->minValue(1),
                        TextInput::make('bank_pengirim')->label('Bank pengirim')->maxLength(60),
                        TextInput::make('nama_pengirim')->label('Nama pengirim')->maxLength(120),
                        FileUpload::make('berkas_path')->label('Foto/berkas bukti')->disk('local')->directory('bukti-transfer')->visibility('private')
                            ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp', 'application/pdf'])->maxSize(4096)->columnSpanFull(),
                        TextInput::make('catatan')->label('Catatan')->maxLength(255)->columnSpanFull(),
                    ])])
                    ->action(fn (array $data) => Aksi::modal(app(CatatBuktiTransfer::class), [...Aksi::polos($data), 'santri_id' => (int) $data['santri_id'], 'jumlah_transfer' => (int) $data['jumlah_transfer'], 'sumber' => 'petugas'])),
            ])
            ->recordActions([
                Action::make('berkas')->label('Berkas')->icon(Heroicon::OutlinedPaperClip)->color('gray')
                    ->visible(fn (BuktiTransfer $r): bool => $r->berkas_path !== null)
                    ->url(fn (BuktiTransfer $r): string => route('filament.admin.keuangan.bukti-transfer', $r->id), shouldOpenInNewTab: true),
                Action::make('verifikasi')->label('Verifikasi')->icon(Heroicon::OutlinedCheckBadge)->color('success')
                    ->visible(fn (BuktiTransfer $r): bool => $r->status === StatusBuktiTransfer::Menunggu && Aksi::bisa('pembayaran.verifikasi'))
                    ->modalHeading('Verifikasi bukti transfer')
                    ->modalDescription(fn (BuktiTransfer $r): string => 'Pastikan dana benar-benar masuk di mutasi rekening sebelum memverifikasi. '.($r->tujuan === 'tabungan' ? 'Setoran tabungan & jurnal titipan dibuat otomatis.' : 'Pembayaran & jurnal dibuat otomatis.'))
                    ->modalContent(fn (BuktiTransfer $r): View => self::ringkasVerifikasi($r))
                    ->schema([Grid::make(2)->schema([
                        Select::make('akun_kas_id')->label('Rekening penerima')->options(fn (): array => PilihanKeuangan::kasBank('bank'))->placeholder('Bank utama'),
                        DatePicker::make('tanggal')->label('Tanggal diterima')->default(fn (BuktiTransfer $r): string => $r->tanggal_transfer->toDateString())->maxDate(now())->native(false)->displayFormat('d/m/Y'),
                    ])])
                    ->modalSubmitActionLabel(fn (BuktiTransfer $r): string => $r->tujuan === 'tabungan' ? 'Verifikasi & setor tabungan' : 'Verifikasi & buat pembayaran')
                    ->action(fn (BuktiTransfer $r, array $data) => Aksi::modal(app(VerifikasiBuktiTransfer::class), ['id' => $r->id, ...Aksi::polos($data)])),
                Action::make('tolak')->label('Tolak')->icon(Heroicon::OutlinedXCircle)->color('danger')
                    ->visible(fn (BuktiTransfer $r): bool => $r->status === StatusBuktiTransfer::Menunggu && Aksi::bisa('pembayaran.verifikasi'))
                    ->schema([TextInput::make('alasan')->label('Alasan penolakan')->required()->minLength(5)->maxLength(255)->placeholder('Mis. dana tidak ditemukan di mutasi rekening')])
                    ->action(fn (BuktiTransfer $r, array $data) => Aksi::modal(app(TolakBuktiTransfer::class), ['id' => $r->id, 'alasan' => $data['alasan']])),
            ]);
    }

    private static function batasHari(): int
    {
        return max(1, (int) pengaturan('keuangan.hari_verifikasi_bukti', 2));
    }

    private static function kodeCocok(BuktiTransfer $r): bool
    {
        return VerifikasiBuktiTransfer::kodeUnikDari($r->jumlah_transfer, (int) $r->santri->kode_unik_bayar) > 0;
    }

    private static function ringkasVerifikasi(BuktiTransfer $r): View
    {
        $data = PembayaranResource::dataTagihanTerbuka($r->santri_id);
        $kode = VerifikasiBuktiTransfer::kodeUnikDari($r->jumlah_transfer, (int) $r->santri->kode_unik_bayar);
        $data['info'] = [
            'Nominal transfer '.Rupiah::format($r->jumlah_transfer).($kode > 0
                ? ' — kode unik '.str_pad((string) $kode, 2, '0', STR_PAD_LEFT).' cocok; pembayaran tagihan '.Rupiah::format($r->jumlah_transfer - $kode).'.'
                : ' — tanpa kode unik; seluruh nominal dialokasikan ke tagihan.'),
        ];

        return view('filament.keuangan.tagihan-terbuka', $data);
    }

    public static function getPages(): array
    {
        return ['index' => ManageBuktiTransfer::route('/')];
    }
}
