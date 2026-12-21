<?php

namespace App\Filament\Pages\Pembinaan;

use App\Actions\Santri\Kesiswaan\IsiKebiasaanHarian;
use App\Enums\Kebiasaan;
use App\Enums\StatusSantri;
use App\Enums\SumberKebiasaan;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\Pilihan;
use App\Models\KamarPenghuni;
use App\Models\KebiasaanHarian;
use App\Models\Santri;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;
use UnitEnum;

/**
 * Jurnal 7 Kebiasaan Anak Indonesia Hebat (SPEC §6.7 Kesiswaan): centang harian per santri, per kelas
 * (wali kelas) atau per kamar (musyrif). Maks. 7 hari ke belakang.
 */
class JurnalKebiasaan extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSun;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Pembinaan;

    protected static ?string $navigationLabel = 'Kesiswaan';

    protected static ?string $title = 'Jurnal 7 Kebiasaan Anak Indonesia Hebat';

    protected static ?string $slug = 'jurnal-kebiasaan';

    protected static ?int $navigationSort = 90;

    protected string $view = 'filament.pages.pembinaan.jurnal-kebiasaan';

    #[Url(as: 'kelas')]
    public ?int $kelasId = null;

    #[Url(as: 'kamar')]
    public ?int $kamarId = null;

    public string $tanggal = '';

    /** @var array<int, array<string, bool>> santri_id => kolom => centang */
    public array $centang = [];

    public static function canAccess(): bool
    {
        return Aksi::bisa('kesiswaan.kebiasaan') || Aksi::bisa('kesiswaan.view');
    }

    public function mount(): void
    {
        $this->tanggal = today()->toDateString();
        $this->muat();
    }

    public function updated(string $properti): void
    {
        if ($properti === 'kelasId' && $this->kelasId !== null) {
            $this->kamarId = null;
        }

        if ($properti === 'kamarId' && $this->kamarId !== null) {
            $this->kelasId = null;
        }

        if (in_array($properti, ['kelasId', 'kamarId', 'tanggal'], true)) {
            $this->muat();
        }
    }

    /** @return Collection<int, Santri> */
    private function santri(): Collection
    {
        if ($this->kamarId !== null && array_key_exists($this->kamarId, PresensiAsrama::pilihanKamar())) {
            $ids = KamarPenghuni::query()->where('kamar_id', $this->kamarId)->whereNull('selesai')->pluck('santri_id');

            return Santri::query()->withoutGlobalScope('kelas')->whereIn('id', $ids)->where('status', StatusSantri::Aktif->value)->orderBy('nama')->get();
        }

        if ($this->kelasId !== null) {
            return Santri::query()->anggotaRombel((int) $this->kelasId)->where('status', StatusSantri::Aktif->value)->orderBy('nama')->get();
        }

        return collect();
    }

    public function muat(): void
    {
        $santri = $this->santri();
        $ada = KebiasaanHarian::query()->whereIn('santri_id', $santri->pluck('id'))->whereDate('tanggal', $this->tanggal)->get()->keyBy('santri_id');
        $this->centang = [];

        foreach ($santri as $s) {
            /** @var KebiasaanHarian|null $r */
            $r = $ada->get($s->id);

            foreach (Kebiasaan::kolom() as $k) {
                $this->centang[$s->id][$k] = $r !== null && (bool) $r->getAttribute($k);
            }
        }
    }

    public function semua(string $kolom): void
    {
        $nilai = collect($this->centang)->contains(fn (array $b): bool => ! ($b[$kolom] ?? false));

        foreach (array_keys($this->centang) as $id) {
            $this->centang[$id][$kolom] = $nilai;
        }
    }

    public function simpan(): void
    {
        $entri = [];

        foreach ($this->centang as $id => $baris) {
            $entri[] = ['santri_id' => (int) $id, ...array_map(fn (mixed $v): bool => (bool) $v, $baris)];
        }

        $sumber = $this->kamarId !== null ? SumberKebiasaan::Musyrif : SumberKebiasaan::WaliKelas;

        try {
            $hasil = Aksi::jalankan(app(IsiKebiasaanHarian::class), ['tanggal' => $this->tanggal, 'sumber' => $sumber->value, 'entri' => $entri]);
        } catch (ValidationException $e) {
            Aksi::beritahuGagal((string) Arr::first(Arr::flatten($e->errors())));

            return;
        } catch (AuthorizationException $e) {
            Aksi::beritahuGagal($e->getMessage());

            return;
        }

        if ($hasil->isOk()) {
            Notification::make()->title((string) $hasil->message)->success()->send();
        }
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $santri = $this->santri();
        $rata = KebiasaanHarian::query()->whereIn('santri_id', $santri->pluck('id'))
            ->whereBetween('tanggal', [today()->subDays(6)->toDateString(), today()->toDateString()])
            ->groupBy('santri_id')->selectRaw('santri_id, AVG(skor) AS rata')->pluck('rata', 'santri_id');

        return [
            'santri' => $santri,
            'kebiasaan' => Kebiasaan::cases(),
            'kelasPilihan' => Pilihan::kelas(),
            'kamarPilihan' => PresensiAsrama::pilihanKamar(),
            'rata' => $rata,
            'bolehIsi' => Aksi::bisa('kesiswaan.kebiasaan'),
            'minTanggal' => today()->subDays(7)->toDateString(),
        ];
    }
}
