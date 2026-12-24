<?php

namespace App\Filament\Pages\Keuangan;

use App\Accounting\Rupiah;
use App\Actions\Koperasi\BukaShift;
use App\Actions\Koperasi\CatatPenjualan;
use App\Filament\Resources\ShiftKasir\ShiftKasirResource;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\PilihanKeuangan;
use App\Models\KoperasiShift;
use App\Models\Outlet;
use App\Models\Penjualan;
use App\Models\Produk;
use App\Support\AksesUnit;
use App\Support\FeatureFlags;
use App\Support\Keuangan\KartuPegawai;
use App\Support\Keuangan\KartuSantri;
use App\Support\Koperasi\ShiftKasir;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use UnitEnum;

/**
 * Kasir POS koperasi & laundry (⚙ koperasi, D-091, D-205): satu kotak pindai untuk barcode produk, kartu santri, dan kartu pegawai,
 * ketuk produk (target sentuh ≥ 44 px), bayar saldo, saldo pegawai (D-217), atau tunai. Logika transaksi di Action CatatPenjualan.
 */
class KasirKoperasi extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShoppingCart;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Keuangan;

    protected static ?string $navigationLabel = 'Kasir Koperasi';

    protected static ?string $title = 'Kasir Koperasi';

    protected static ?string $slug = 'keuangan/kasir';

    protected static ?int $navigationSort = 60;

    protected string $view = 'filament.pages.keuangan.kasir-koperasi';

    protected Width|string|null $maxContentWidth = Width::Full;

    public ?int $outletId = null;

    public string $kode = '';

    /** @var array<int, int> produk_id => qty */
    public array $keranjang = [];

    public string $metode = 'saldo';

    public ?int $uangDiterima = null;

    /** Diketik untuk satu percobaan bayar, lalu langsung dikosongkan. */
    public string $pin = '';

    /** @var array{santri_id: int, nama: string, nis: string|null, rombel: string, saldo: int, batas_harian: int, sisa_batas: int|null, pin: string}|null */
    #[Locked]
    public ?array $santri = null;

    /** @var array{pegawai_id: int, nama: string, niy: string|null, saldo: int, pin: string}|null */
    #[Locked]
    public ?array $pegawai = null;

    #[Locked]
    public ?string $kodeTerpindai = null;

    #[Locked]
    public ?string $fotoUrl = null;

    /** Kunci idempoten transaksi berikutnya. */
    #[Locked]
    public string $kunci = '';

    /** @var array{id: int, nomor: string}|null transaksi terakhir, untuk cetak struk */
    #[Locked]
    public ?array $struk = null;

    public static function canAccess(): bool
    {
        return app(FeatureFlags::class)->enabled('koperasi') && Aksi::bisa('koperasi.kasir');
    }

    public function mount(): void
    {
        $this->outletId = $this->outlets()->first()?->id;
        $this->kunci = (string) Str::uuid();
    }

    public function getSubheading(): ?string
    {
        return 'Pindai barcode barang atau kartu '.istilah('santri').' atau pegawai di kotak yang sama, lalu bayar.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('bukaShift')->label('Buka shift')->icon(Heroicon::OutlinedPlay)
                ->visible(fn (): bool => $this->outletId !== null && $this->shift() === null)
                ->modalDescription('Hitung uang yang sudah ada di laci. Satu outlet hanya punya satu shift terbuka.')
                ->schema([PilihanKeuangan::rupiah('modal_awal', 'Modal awal di laci')->minValue(0)->default(0)->required()])
                ->action(fn (array $data) => Aksi::modal(app(BukaShift::class), ['outlet_id' => $this->outletId, 'modal_awal' => (int) $data['modal_awal']])),
            ShiftKasirResource::formTutup(Action::make('tutupShift')->label('Tutup shift'))->color('gray')
                ->visible(fn (): bool => $this->shift()?->kasir_id === auth()->id())
                ->action(fn (array $data) => ($s = $this->shift()) === null ? null : ShiftKasirResource::tutup($s->id, $data)),
        ];
    }

    private function shift(): ?KoperasiShift
    {
        return $this->outletId === null ? null : ShiftKasir::terbuka($this->outletId);
    }

    public function updatedOutletId(): void
    {
        $this->keranjang = [];
    }

    /**
     * Kode yang persis sama dengan barcode/kode produk outlet ini menambah barang; selain itu dicari sebagai kartu.
     * `$hanyaSantri` untuk kartu yang nomornya kebetulan sama dengan barcode.
     */
    public function pindai(bool $hanyaSantri = false): void
    {
        $kode = trim($this->kode);
        $this->kode = '';
        $produk = $hanyaSantri || $kode === '' ? null : Produk::query()->where('outlet_id', $this->outletId)->where('is_aktif', true)
            ->where(fn ($q) => $q->where('barcode', $kode)->orWhere('kode', $kode))->orderByRaw('barcode = ? DESC', [$kode])->first();

        if ($produk !== null) {
            $this->tambah($produk->id);

            return;
        }

        $s = KartuSantri::cari($kode);
        $this->lepasSantri();

        // Sebelum mencoba pegawai: NIS ganda tidak boleh jatuh ke NIY yang kebetulan sama.
        if ($s === null && ($pesan = KartuSantri::pesanNisGanda($kode)) !== null) {
            Notification::make()->danger()->title('NIS tidak unik')->body($pesan)->send();

            return;
        }

        if ($s === null && ($p = KartuPegawai::cari($kode)) !== null) {
            $this->kodeTerpindai = $kode;
            $this->pegawai = KartuPegawai::ringkas($p);
            $this->metode = 'saldo_pegawai';

            return;
        }

        if ($s === null) {
            Notification::make()->danger()->title('Kode tidak dikenali')->body('Bukan barcode barang di outlet ini, dan bukan kartu aktif.')->send();

            return;
        }

        $this->kodeTerpindai = (string) $s->uuid;
        $this->santri = KartuSantri::ringkas($s, Carbon::today()->toDateString());
        $this->fotoUrl = filled($s->foto) ? URL::temporarySignedRoute('filament.admin.koperasi.foto-santri', now()->addMinutes(10), ['santri' => $s->id]) : null;
        $this->metode = 'saldo';
    }

    public function lepasSantri(): void
    {
        $this->santri = null;
        $this->pegawai = null;
        $this->kodeTerpindai = null;
        $this->fotoUrl = null;
        $this->pin = '';
        $this->metode = 'tunai';
    }

    public function tambah(int $produkId): void
    {
        $produk = Produk::query()->whereKey($produkId)->where('outlet_id', $this->outletId)->where('is_aktif', true)->first();

        if ($produk === null) {
            return;
        }

        if (($this->keranjang[$produkId] ?? 0) >= $produk->stok && $produk->outlet?->tipe === 'barang') {
            Notification::make()->warning()->title("Stok {$produk->nama} tinggal {$produk->stok}")->send();

            return;
        }

        $this->keranjang[$produkId] = ($this->keranjang[$produkId] ?? 0) + 1;
        $this->struk = null;
    }

    public function kurang(int $produkId): void
    {
        $qty = ($this->keranjang[$produkId] ?? 0) - 1;

        if ($qty <= 0) {
            unset($this->keranjang[$produkId]);
        } else {
            $this->keranjang[$produkId] = $qty;
        }
    }

    public function kosongkan(): void
    {
        $this->keranjang = [];
        $this->uangDiterima = null;
    }

    public function bayar(): void
    {
        $pin = $this->pin;
        $this->pin = '';

        if ($this->outletId === null || $this->keranjang === []) {
            return;
        }

        $input = [
            'outlet_id' => $this->outletId, 'metode' => $this->metode,
            'item' => collect($this->keranjang)->map(fn (int $qty, int $id): array => ['produk_id' => $id, 'qty' => $qty])->values()->all(),
            // Tunai dengan kartu pegawai dicatat sebagai pembeli umum.
            'kode_kartu' => $this->pegawai !== null && $this->metode !== 'saldo_pegawai' ? null : $this->kodeTerpindai, 'uang_diterima' => $this->metode === 'tunai' ? $this->uangDiterima : null,
            'kunci' => $this->kunci, 'pin_belanja' => $this->metode === 'tunai' ? null : $pin,
        ];

        try {
            $hasil = Aksi::jalankan(app(CatatPenjualan::class), $input);
        } catch (ValidationException $e) {
            Notification::make()->danger()->title('Transaksi ditolak')->body(collect($e->errors())->flatten()->first())->send();

            return;
        }

        if (! $hasil->isOk()) {
            $this->segarkanSantri();

            return;
        }

        $kembali = (int) ($hasil->data['kembalian'] ?? 0);
        Notification::make()->success()->title($hasil->message ?? 'Transaksi berhasil')
            ->body($kembali > 0 ? 'Kembalian '.Rupiah::format($kembali) : null)->send();
        $this->struk = ['id' => (int) $hasil->data['id'], 'nomor' => (string) $hasil->data['nomor']];
        $this->segarkanSantri();
        $this->kunci = (string) Str::uuid();
        $this->kosongkan();
    }

    /** Setelah bayar atau PIN ditolak, saldo dan status kunci di kartu harus ikut berubah. */
    private function segarkanSantri(): void
    {
        if ($this->pegawai !== null) {
            $p = KartuPegawai::cari((string) $this->kodeTerpindai);
            $this->pegawai = $p === null ? null : KartuPegawai::ringkas($p);

            return;
        }

        $s = $this->kodeTerpindai === null ? null : KartuSantri::cari($this->kodeTerpindai);
        $this->santri = $s === null ? null : KartuSantri::ringkas($s, Carbon::today()->toDateString());
    }

    /** @return Collection<int, Outlet> */
    private function outlets()
    {
        $ids = AksesUnit::idsTerbatasSaatIni();

        return Outlet::query()->where('is_aktif', true)
            ->when($ids !== null, fn ($q) => $q->where(fn ($w) => $w->whereNull('unit_id')->orWhereIn('unit_id', $ids)))
            ->orderBy('nama')->get();
    }

    protected function getViewData(): array
    {
        $outlets = $this->outlets();
        $outlet = $outlets->firstWhere('id', $this->outletId);
        $produk = $outlet === null ? collect() : Produk::query()->where('outlet_id', $outlet->id)->where('is_aktif', true)->orderBy('nama')->get();
        $isi = $produk->whereIn('id', array_keys($this->keranjang))->map(fn (Produk $p): array => [
            'id' => $p->id, 'nama' => $p->nama, 'harga' => $p->harga_jual, 'qty' => $this->keranjang[$p->id], 'subtotal' => $p->harga_jual * $this->keranjang[$p->id],
        ])->values();
        $total = (int) $isi->sum('subtotal');
        $hariIni = Carbon::today()->toDateString();

        $rekap = Penjualan::query()->whereDate('tanggal', $hariIni)->where('status', 'selesai')->whereIn('outlet_id', $outlets->pluck('id'))
            ->selectRaw('outlet_id, metode, COUNT(*) AS n, SUM(total) AS jumlah')->groupBy('outlet_id', 'metode')->toBase()->get()
            ->groupBy('outlet_id')->map(fn ($r, $id): array => [
                'outlet' => (string) $outlets->firstWhere('id', $id)?->nama,
                'saldo' => (int) $r->firstWhere('metode', 'saldo')?->jumlah, 'tunai' => (int) $r->firstWhere('metode', 'tunai')?->jumlah, 'pegawai' => (int) $r->firstWhere('metode', 'saldo_pegawai')?->jumlah, 'n' => (int) $r->sum('n'),
            ])->values();

        $shift = $this->shift();
        $peringatan = match (true) {
            $shift === null && (bool) pengaturan('koperasi.wajib_shift') => 'Buka shift kasir dulu sebelum menjual.',
            $shift !== null && $shift->kasir_id !== auth()->id() => 'Shift outlet ini dipegang '.($shift->kasir->name ?? 'kasir lain').'.',
            default => null,
        };

        if ($peringatan === null && $this->santri !== null && $this->metode === 'saldo') {
            if ($total > $this->santri['saldo']) {
                $peringatan = 'Saldo tidak cukup.';
            } elseif ($this->santri['sisa_batas'] !== null && $total > $this->santri['sisa_batas']) {
                $peringatan = 'Melebihi batas belanja harian.';
            } elseif ($this->santri['pin'] === 'terkunci') {
                $peringatan = 'PIN terkunci sementara. Bayar tunai atau hubungi bendahara.';
            } elseif ($this->santri['pin'] === 'belum' && pengaturan('koperasi.wajib_pin')) {
                $peringatan = 'Belum punya PIN belanja.';
            }
        }

        if ($peringatan === null && $this->pegawai !== null && $this->metode === 'saldo_pegawai') {
            $peringatan = match (true) {
                $this->pegawai['pin'] === 'belum' => 'Belum punya PIN belanja. Pegawai memasangnya di halaman Saldo Saya.',
                $this->pegawai['pin'] === 'terkunci' => 'PIN terkunci sementara. Bayar tunai atau hubungi bendahara.',
                $total > $this->pegawai['saldo'] => 'Saldo tidak cukup.',
                default => null,
            };
        }

        return [
            'outlets' => $outlets, 'outlet' => $outlet, 'produk' => $produk, 'isi' => $isi, 'total' => $total, 'rekap' => $rekap,
            'shift' => $shift, 'peringatan' => $peringatan, 'kembalian' => $this->metode === 'tunai' && $this->uangDiterima !== null ? $this->uangDiterima - $total : null,
        ];
    }

    public function render(): View
    {
        return parent::render();
    }
}
