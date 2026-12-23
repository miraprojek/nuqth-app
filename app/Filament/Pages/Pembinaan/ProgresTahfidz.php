<?php

namespace App\Filament\Pages\Pembinaan;

use App\Enums\StatusSantri;
use App\Filament\Concerns\MerekamSetoran;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\Pilihan;
use App\Models\Halaqah;
use App\Models\Santri;
use App\Queries\Pembinaan\ProgresTahfidz as QueryProgres;
use App\Support\Pembinaan\AksesPembinaan;
use App\Support\Tahfidz\AksesAudio;
use App\Support\Tahfidz\HitungTahfidz;
use App\Support\Tahfidz\Mushaf;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Url;
use UnitEnum;

/**
 * Progres tahfidz 30 juz (SPEC §6.7, kriteria selesai Fase 5): daftar santri dengan bilah 30 juz & status
 * terhadap target, serta peta 30 juz per santri (juz penuh = zamrud cerah bertinta gelap + ✓, D-114). Hanya membaca, kecuali rekaman
 * suara setoran yang sudah tercatat (D-202).
 */
class ProgresTahfidz extends Page
{
    use MerekamSetoran;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBookOpen;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Pembinaan;

    protected static ?string $navigationLabel = 'Tahfidz';

    protected static ?string $title = 'Progres Tahfidz 30 Juz';

    protected static ?string $slug = 'tahfidz';

    protected static ?int $navigationSort = 50;

    protected string $view = 'filament.pages.pembinaan.progres-tahfidz';

    public const BATAS = 300;

    #[Url(as: 'kelas')]
    public ?int $kelasId = null;

    #[Url(as: 'halaqah')]
    public ?int $halaqahId = null;

    #[Url(as: 'status')]
    public string $status = '';

    public string $cari = '';

    #[Url(as: 'santri')]
    public ?int $santriId = null;

    public static function canAccess(): bool
    {
        return Aksi::bisa('tahfidz.view');
    }

    public function pilih(?int $santriId): void
    {
        $this->santriId = $santriId;
        $this->bukaPerekam(null);
    }

    /** @return array<int, string> */
    public static function pilihanHalaqah(): array
    {
        $ids = AksesPembinaan::halaqah(Aksi::actor());

        return Halaqah::query()->where('is_aktif', true)->when($ids !== null, fn (Builder $q) => $q->whereIn('id', $ids))
            ->orderBy('nama')->pluck('nama', 'id')->all();
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $santri = Santri::query()->with('kelas')->where('status', StatusSantri::Aktif->value)
            ->when($this->kelasId, fn (Builder $q) => $q->anggotaRombel((int) $this->kelasId))
            ->when($this->halaqahId, fn (Builder $q) => $q->whereHas('keanggotaanHalaqah', fn (Builder $h) => $h->where('halaqah_id', $this->halaqahId)->whereNull('selesai')))
            ->when(trim($this->cari) !== '', fn (Builder $q) => $q->where(fn (Builder $w) => $w->where('nama', 'like', '%'.trim($this->cari).'%')->orWhere('nis', 'like', '%'.trim($this->cari).'%')))
            ->orderBy('nama')->limit(self::BATAS)->get();

        $baris = collect(app(QueryProgres::class)->daftar($santri));
        $ringkas = $baris->countBy('status');

        if ($this->status !== '') {
            $baris = $baris->where('status', $this->status);
        }

        $detail = null;

        if ($this->santriId !== null) {
            $s = Santri::query()->with('kelas')->find($this->santriId);
            $detail = $s === null ? null : ['santri' => $s, ...app(QueryProgres::class)->rinci($s)];
        }

        return [
            'baris' => $baris->sortByDesc('ayat_hafal')->values(),
            'ringkas' => $ringkas,
            'terpotong' => $santri->count() >= self::BATAS,
            'kelasPilihan' => Pilihan::kelas(),
            'halaqahPilihan' => self::pilihanHalaqah(),
            'detail' => $detail,
            'bisaRekam' => $detail === null ? [] : AksesAudio::bisaDirekam(Aksi::actor(), $detail['setoran']),
            'juz' => range(1, Mushaf::JUMLAH_JUZ),
            'bolehCetak' => Aksi::bisa('tahfidz.cetak') || Aksi::bisa('tahfidz.setoran'),
        ];
    }

    public static function persenJuz(int $juz, int $hafal): int
    {
        return HitungTahfidz::persenJuz($juz, $hafal);
    }

    /** Label status TANPA simbol: simbol dipasang oleh <x-nq.status> (tepat satu simbol, D-115) atau simbolStatus(). */
    public static function labelStatus(string $status): string
    {
        return match ($status) {
            'ok' => 'Sesuai target',
            'warn' => 'Sedikit tertinggal',
            'danger' => 'Tertinggal',
            default => 'Belum ada target',
        };
    }

    /** Simbol tunggal untuk chip saringan (bukan lencana). */
    public static function simbolStatus(string $status): string
    {
        return match ($status) {
            'ok' => '✓',
            'warn' => '▲',
            'danger' => '✕',
            default => '○',
        };
    }
}
