<?php

namespace App\Filament\Pages\Keuangan;

use App\Accounting\Rupiah;
use App\Checkers\Keuangan\HasilPemeriksaan;
use App\Checkers\Keuangan\PapanKendali;
use App\Enums\StatusBuktiTransfer;
use App\Enums\StatusPersetujuan;
use App\Enums\StatusTagihan;
use App\Filament\Resources\Akun\AkunResource;
use App\Filament\Resources\AsetTetap\AsetTetapResource;
use App\Filament\Resources\BuktiTransfer\BuktiTransferResource;
use App\Filament\Resources\GajiPeriode\GajiPeriodeResource;
use App\Filament\Resources\Jurnal\JurnalResource;
use App\Filament\Resources\KasTransaksi\KasTransaksiResource;
use App\Filament\Resources\OpnameKas\OpnameKasResource;
use App\Filament\Resources\PaymentInvoice\PaymentInvoiceResource;
use App\Filament\Resources\Pembayaran\PembayaranResource;
use App\Filament\Resources\Persetujuan\PersetujuanResource;
use App\Filament\Resources\Produk\ProdukResource;
use App\Filament\Resources\RekonsiliasiBank\RekonsiliasiBankResource;
use App\Filament\Resources\RewardPegawai\RewardPegawaiResource;
use App\Filament\Resources\TabunganMutasi\TabunganMutasiResource;
use App\Filament\Resources\Tagihan\TagihanResource;
use App\Filament\Resources\TitipanMutasi\TitipanMutasiResource;
use App\Filament\Resources\TopupRequest\TopupRequestResource;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Models\Akun;
use App\Queries\Keuangan\SaldoAkun;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\DB;
use UnitEnum;

/**
 * Papan Kendali Keuangan (SPEC §9 butir 5): ±25 pemeriksaan otomatis merah/kuning/hijau saat halaman dibuka
 * (cache 60 detik), tiap lampu dengan ikon + teks. Hanya baca.
 */
class PapanKendaliKeuangan extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldCheck;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Keuangan;

    protected static ?string $navigationLabel = 'Papan Kendali';

    protected static ?string $title = 'Papan Kendali Keuangan';

    protected static ?string $slug = 'keuangan/papan-kendali';

    protected static ?int $navigationSort = 10;

    protected string $view = 'filament.pages.keuangan.papan-kendali';

    public static function canAccess(): bool
    {
        return Aksi::bisa('keuangan.view');
    }

    public function getSubheading(): ?string
    {
        return 'Pemeriksaan otomatis integritas pembukuan. Hasil disimpan sementara 1 menit; tekan "Periksa ulang" untuk menghitung sekarang.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('periksaUlang')->label('Periksa ulang')->icon(Heroicon::OutlinedArrowPath)->color('gray')
                ->action(function (): void {
                    PapanKendali::lupakan();
                }),
        ];
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $hasil = app(PapanKendali::class)->jalankan();
        $hitung = ['merah' => 0, 'kuning' => 0, 'hijau' => 0];

        foreach ($hasil as $h) {
            $hitung[$h->lampu->value]++;
        }

        usort($hasil, fn (HasilPemeriksaan $a, HasilPemeriksaan $b): int => $a->lampu->bobot() <=> $b->lampu->bobot());
        $perKategori = [];

        foreach ($hasil as $h) {
            $perKategori[$h->kategori][] = $h;
        }

        $kas = 0;

        foreach (Akun::query()->where('is_kas_bank', true)->get() as $a) {
            $kas += SaldoAkun::saldo($a);
        }

        return [
            'hitung' => $hitung,
            'perKategori' => $perKategori,
            'tautan' => self::tautan(),
            'ikhtisar' => [
                ['Kas & bank', Rupiah::format($kas)],
                ['Piutang '.mb_strtolower(istilah('santri')), Rupiah::format((int) DB::table('tagihan')->whereNull('deleted_at')->where('status', '<>', StatusTagihan::Batal->value)->sum(DB::raw('jumlah - diskon - terbayar')))],
                ['Bukti transfer menunggu', (string) DB::table('bukti_transfer')->where('status', StatusBuktiTransfer::Menunggu->value)->count()],
                ['Persetujuan menunggu', (string) DB::table('persetujuan')->where('status', StatusPersetujuan::Menunggu->value)->count()],
            ],
        ];
    }

    /** @return array<string, string> */
    public static function tautan(): array
    {
        return [
            'jurnal' => JurnalResource::getUrl(),
            'akun' => AkunResource::getUrl(),
            'saldo_awal' => AkunResource::getUrl(),
            'kas' => KasTransaksiResource::getUrl(),
            'opname' => OpnameKasResource::getUrl(),
            'rekonsiliasi' => RekonsiliasiBankResource::getUrl(),
            'pembayaran' => PembayaranResource::getUrl(),
            'tagihan' => TagihanResource::getUrl(),
            'bukti_transfer' => BuktiTransferResource::getUrl(),
            'persetujuan' => PersetujuanResource::getUrl(),
            'tutup_buku' => TutupBuku::getUrl(),
            'titipan' => TitipanMutasiResource::getUrl(),
            'tabungan' => TabunganMutasiResource::getUrl(),
            'topup' => TopupRequestResource::getUrl(),
            'reward' => RewardPegawaiResource::getUrl(),
            'produk' => ProdukResource::getUrl(),
            'aset' => AsetTetapResource::getUrl(),
            'gaji' => GajiPeriodeResource::getUrl(),
            'pembayaran_daring' => PaymentInvoiceResource::getUrl(),
        ];
    }
}
