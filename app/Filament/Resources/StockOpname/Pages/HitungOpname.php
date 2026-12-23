<?php

namespace App\Filament\Resources\StockOpname\Pages;

use App\Actions\Koperasi\AjukanOpname;
use App\Actions\Koperasi\BatalkanOpname;
use App\Actions\Koperasi\CatatHitungan;
use App\Actions\Koperasi\SahkanOpname;
use App\Enums\StatusKoperasi;
use App\Filament\Resources\StockOpname\StockOpnameResource;
use App\Filament\Support\Aksi;
use App\Models\KoperasiOpname;
use App\Models\KoperasiOpnameItem;
use App\Models\Produk;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Livewire\Attributes\Locked;

/** Lembar hitung satu sesi opname, dipakai dari HP di depan rak: pindai, isi jumlah, simpan (D-208). */
class HitungOpname extends Page
{
    use InteractsWithRecord;

    protected static string $resource = StockOpnameResource::class;

    protected string $view = 'filament.pages.keuangan.hitung-opname';

    public string $kode = '';

    #[Locked]
    public ?int $produkId = null;

    public ?int $fisik = null;

    public string $catatan = '';

    public string $saring = 'semua';

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);
        abort_unless(StockOpnameResource::canAccess(), 403);
    }

    public function getTitle(): string
    {
        return 'Opname '.$this->opname()->outlet->nama;
    }

    public function getSubheading(): string
    {
        return $this->opname()->nomor.' · '.$this->opname()->tanggal->translatedFormat('j F Y');
    }

    private function opname(): KoperasiOpname
    {
        /** @var KoperasiOpname $o */
        $o = $this->getRecord();

        return $o;
    }

    public function pindai(): void
    {
        $kode = trim($this->kode);
        $this->kode = '';
        $p = $kode === '' ? null : Produk::query()->where('outlet_id', $this->opname()->outlet_id)->where('is_aktif', true)
            ->where(fn ($q) => $q->where('barcode', $kode)->orWhere('kode', $kode))->orderByRaw('barcode = ? DESC', [$kode])->first();

        if ($p === null) {
            Notification::make()->danger()->title('Barang tidak ditemukan')->body('Kode ini tidak terdaftar di outlet ini.')->send();

            return;
        }

        $this->pilih($p->id);
    }

    public function pilih(int $produkId): void
    {
        $i = $this->opname()->item()->where('produk_id', $produkId)->first();
        $this->produkId = $produkId;
        $this->fisik = $i === null || $i->hitung_ulang ? null : $i->stok_fisik;
        $this->catatan = $i->catatan ?? '';
    }

    public function batalPilih(): void
    {
        $this->reset('produkId', 'fisik', 'catatan');
    }

    public function simpan(): void
    {
        $this->validate(['fisik' => ['required', 'integer', 'min:0']], [], ['fisik' => 'jumlah fisik']);
        $hasil = Aksi::jalankanAtauBeritahu(app(CatatHitungan::class), ['id' => $this->opname()->id, 'produk_id' => $this->produkId, 'stok_fisik' => $this->fisik, 'catatan' => $this->catatan === '' ? null : $this->catatan]);

        if ($hasil !== null) {
            $this->batalPilih();
        }
    }

    protected function getHeaderActions(): array
    {
        $o = fn (): KoperasiOpname => $this->opname();

        return [
            Action::make('ajukan')->label('Ajukan')->icon(Heroicon::OutlinedPaperAirplane)
                ->visible(fn (): bool => $o()->status === StatusKoperasi::Hitung && Aksi::bisa('koperasi.opname'))
                ->requiresConfirmation()->modalDescription('Hitungan dikunci dan dikirim ke pengesah. Barang yang belum dihitung tidak berubah.')
                ->action(fn () => $this->lalu(Aksi::modal(app(AjukanOpname::class), ['id' => $o()->id]))),
            Action::make('sahkan')->label('Sahkan')->icon(Heroicon::OutlinedCheckBadge)->visible(fn (): bool => $this->bolehSahkan())
                ->requiresConfirmation()->modalDescription('Stok disesuaikan dengan hitungan fisik, dan selisih nilainya dijurnal ke Beban Selisih Persediaan.')
                ->action(function () use ($o): void {
                    // Ditolak karena stok berubah tetap mengubah status, jadi halaman disegarkan pada kedua hasil.
                    Aksi::jalankanAtauBeritahu(app(SahkanOpname::class), ['id' => $o()->id, 'setujui' => true]);
                    $this->lalu();
                }),
            Action::make('kembalikan')->label('Kembalikan')->icon(Heroicon::OutlinedArrowUturnLeft)->color('gray')->visible(fn (): bool => $this->bolehSahkan())
                ->schema([Textarea::make('catatan')->label('Yang perlu dihitung ulang')->required()->minLength(5)->maxLength(255)])
                ->action(fn (array $data) => $this->lalu(Aksi::modal(app(SahkanOpname::class), ['id' => $o()->id, 'setujui' => false, 'catatan' => $data['catatan']]))),
            Action::make('batalkan')->label('Batalkan')->icon(Heroicon::OutlinedXCircle)->color('danger')
                ->visible(fn (): bool => in_array($o()->status, [StatusKoperasi::Hitung, StatusKoperasi::Diajukan], true) && Aksi::bisa('koperasi.opname'))
                ->schema([Textarea::make('catatan')->label('Alasan')->required()->minLength(5)->maxLength(255)])
                ->action(fn (array $data) => $this->lalu(Aksi::modal(app(BatalkanOpname::class), ['id' => $o()->id, 'catatan' => $data['catatan']]))),
        ];
    }

    private function lalu(mixed $hasil = null): void
    {
        $this->opname()->refresh();
        $this->batalPilih();
    }

    private function bolehSahkan(): bool
    {
        $o = $this->opname();

        return $o->status === StatusKoperasi::Diajukan && Aksi::bisa('koperasi.opname_sahkan') && ! in_array(auth()->id(), [$o->created_by, $o->diajukan_oleh], true)
            && ! $o->item()->where('dihitung_oleh', auth()->id())->exists();
    }

    protected function getViewData(): array
    {
        $o = $this->opname();
        $item = $o->item()->get()->keyBy('produk_id');
        $produk = Produk::query()->where('outlet_id', $o->outlet_id)->where(fn ($q) => $q->where('is_aktif', true)->orWhereIn('id', $item->keys()))->orderBy('nama')->get();
        $baris = $produk->map(fn (Produk $p): array => ['produk' => $p, 'item' => $item->get($p->id)]);

        return [
            'opname' => $o, 'bisaHitung' => $o->status === StatusKoperasi::Hitung && Aksi::bisa('koperasi.opname'), 'dipilih' => $produk->firstWhere('id', $this->produkId),
            'baris' => $baris->filter(fn (array $b): bool => match ($this->saring) {
                'belum' => $b['item'] === null || $b['item']->hitung_ulang,
                'selisih' => $b['item'] !== null && $b['item']->stok_fisik !== $b['item']->stok_buku,
                default => true,
            })->values(),
            'jumlah' => ['semua' => $baris->count(), 'belum' => $baris->filter(fn (array $b): bool => $b['item'] === null || $b['item']->hitung_ulang)->count(),
                'selisih' => $item->filter(fn (KoperasiOpnameItem $i): bool => $i->stok_fisik !== $i->stok_buku)->count()],
        ];
    }
}
