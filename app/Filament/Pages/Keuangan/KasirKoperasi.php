<?php

namespace App\Filament\Pages\Keuangan;

use App\Accounting\Rupiah;
use App\Actions\Koperasi\CatatPenjualan;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Models\Outlet;
use App\Models\Penjualan;
use App\Models\Produk;
use App\Support\AksesUnit;
use App\Support\FeatureFlags;
use App\Support\Keuangan\KartuSantri;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use UnitEnum;

/**
 * Kasir POS koperasi & laundry (⚙ koperasi, D-091): pindai kartu RFID/QR → tampil saldo & sisa batas harian,
 * ketuk produk (target sentuh ≥ 44 px), bayar saldo atau tunai. Logika transaksi di Action CatatPenjualan.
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

    /** @var array{santri_id: int, nama: string, nis: string|null, saldo: int, batas_harian: int, sisa_batas: int|null}|null */
    #[Locked]
    public ?array $santri = null;

    #[Locked]
    public ?string $kodeTerpindai = null;

    public static function canAccess(): bool
    {
        return app(FeatureFlags::class)->enabled('koperasi') && Aksi::bisa('koperasi.kasir');
    }

    public function mount(): void
    {
        $this->outletId = $this->outlets()->first()?->id;
    }

    public function getSubheading(): ?string
    {
        return 'Pindai kartu '.istilah('santri').' (RFID/QR) atau ketik NIS, ketuk barang, lalu bayar.';
    }

    public function updatedOutletId(): void
    {
        $this->keranjang = [];
    }

    public function pindai(): void
    {
        $s = KartuSantri::cari($this->kode);
        $this->kode = '';

        if ($s === null) {
            $this->santri = null;
            $this->kodeTerpindai = null;
            Notification::make()->danger()->title('Kartu tidak dikenali')->body('Kartu hilang/nonaktif atau belum terdaftar.')->send();

            return;
        }

        $this->kodeTerpindai = (string) $s->uuid;
        $this->santri = KartuSantri::ringkas($s, Carbon::today()->toDateString());
        $this->metode = 'saldo';
    }

    public function lepasSantri(): void
    {
        $this->santri = null;
        $this->kodeTerpindai = null;
        $this->metode = 'tunai';
    }

    public function tambah(int $produkId): void
    {
        $produk = Produk::query()->whereKey($produkId)->where('outlet_id', $this->outletId)->where('is_aktif', true)->first();

        if ($produk !== null) {
            $this->keranjang[$produkId] = ($this->keranjang[$produkId] ?? 0) + 1;
        }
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
        if ($this->outletId === null || $this->keranjang === []) {
            return;
        }

        $input = [
            'outlet_id' => $this->outletId, 'metode' => $this->metode,
            'item' => collect($this->keranjang)->map(fn (int $qty, int $id): array => ['produk_id' => $id, 'qty' => $qty])->values()->all(),
            'kode_kartu' => $this->kodeTerpindai, 'uang_diterima' => $this->metode === 'tunai' ? $this->uangDiterima : null,
        ];

        try {
            $hasil = Aksi::jalankan(app(CatatPenjualan::class), $input);
        } catch (ValidationException $e) {
            Notification::make()->danger()->title('Transaksi ditolak')->body(collect($e->errors())->flatten()->first())->send();

            return;
        }

        if (! $hasil->isOk()) {
            Notification::make()->danger()->title('Transaksi ditolak')->body($hasil->message)->send();

            return;
        }

        $kembali = (int) ($hasil->data['kembalian'] ?? 0);
        Notification::make()->success()->title($hasil->message ?? 'Transaksi berhasil')
            ->body($kembali > 0 ? 'Kembalian '.Rupiah::format($kembali) : null)->send();
        $this->santri = $hasil->data['santri'] ?? null;
        $this->kosongkan();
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
                'saldo' => (int) $r->firstWhere('metode', 'saldo')?->jumlah, 'tunai' => (int) $r->firstWhere('metode', 'tunai')?->jumlah, 'n' => (int) $r->sum('n'),
            ])->values();

        $peringatan = null;

        if ($this->santri !== null && $this->metode === 'saldo') {
            if ($total > $this->santri['saldo']) {
                $peringatan = 'Saldo tidak cukup.';
            } elseif ($this->santri['sisa_batas'] !== null && $total > $this->santri['sisa_batas']) {
                $peringatan = 'Melebihi batas belanja harian.';
            }
        }

        return [
            'outlets' => $outlets, 'outlet' => $outlet, 'produk' => $produk, 'isi' => $isi, 'total' => $total, 'rekap' => $rekap,
            'peringatan' => $peringatan, 'kembalian' => $this->metode === 'tunai' && $this->uangDiterima !== null ? $this->uangDiterima - $total : null,
        ];
    }

    public function render(): View
    {
        return parent::render();
    }
}
