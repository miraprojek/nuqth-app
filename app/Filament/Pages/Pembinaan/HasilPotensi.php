<?php

namespace App\Filament\Pages\Pembinaan;

use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Models\PotensiHasil;
use App\Models\PotensiSesi;
use App\Queries\Potensi\ProfilPotensi;
use App\Support\Potensi\AksesPotensi;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Url;
use Livewire\WithPagination;
use UnitEnum;

/** Hasil & narasi individu: skor, persentil kelas, triangulasi, dan riwayat lintas periode (Tahap 12E-1). */
class HasilPotensi extends Page
{
    use WithPagination;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedIdentification;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Pembinaan;

    protected static ?string $navigationLabel = 'Hasil Individu';

    protected static ?string $title = 'Hasil & Narasi Individu';

    protected static ?string $slug = 'pembinaan/potensi-hasil';

    protected static ?int $navigationSort = 62;

    protected string $view = 'filament.pages.potensi.hasil';

    #[Url]
    public string $cari = '';

    #[Url]
    public string $sesi = '';

    #[Url(as: 'hasil')]
    public ?int $hasilId = null;

    /** Filament membuang item yang induknya tidak terlihat, jadi musyrif mendapat menu ini tanpa induk. */
    public static function getNavigationParentItem(): ?string
    {
        return DasborPotensi::canAccess() ? 'Analisis Potensi' : null;
    }

    public static function canAccess(): bool
    {
        return Aksi::bisa('potensi.hasil_semua') || Aksi::bisa('potensi.hasil_kelas') || Aksi::bisa('potensi.hasil_kamar');
    }

    public function updated(string $properti): void
    {
        if (in_array($properti, ['cari', 'sesi'], true)) {
            $this->resetPage();
        }
    }

    public function buka(?int $id): void
    {
        $this->hasilId = $id;
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $actor = Aksi::actor();
        $h = $this->hasilId === null ? null : AksesPotensi::hasil($actor)->with(['santri', 'kelas', 'sesi.tahunAjaran', 'instrumen', 'verifikasi'])->find($this->hasilId);

        if ($h !== null) {
            return ['h' => $h, 'km' => $h->jenis_analisis === 'KM', 'banding' => ProfilPotensi::perbandingan($h), 'tri' => ProfilPotensi::triangulasi($h), 'riwayat' => ProfilPotensi::riwayat($h)];
        }

        return [
            'h' => null,
            'pilihanSesi' => AksesPotensi::sesi($actor)->latest('id')->limit(100)->get()->mapWithKeys(fn (PotensiSesi $s): array => [$s->id => $s->nama])->all(),
            'daftar' => AksesPotensi::hasil($actor)->with(['santri', 'kelas', 'sesi', 'instrumen'])
                ->when(is_numeric($this->sesi), fn (Builder $q) => $q->where('sesi_id', (int) $this->sesi))
                ->when(trim($this->cari) !== '', fn (Builder $q) => $q->whereHas('santri', fn (Builder $s) => $s->where(fn (Builder $w) => $w->where('nama', 'like', '%'.trim($this->cari).'%')->orWhere('nis', 'like', trim($this->cari).'%'))))
                ->latest('dihitung_at')->latest('id')->paginate(25),
        ];
    }

    public static function tautan(PotensiHasil $h): string
    {
        return self::getUrl(['hasil' => $h->id]);
    }
}
