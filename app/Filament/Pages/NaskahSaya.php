<?php

namespace App\Filament\Pages;

use App\Enums\StatusEvent;
use App\Filament\Resources\UjianEvent\Pages\AksiNaskah;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Models\UjianTulisJadwal;
use App\Support\Ujian\AksesNaskah;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use UnitEnum;

/**
 * Naskah soal yang menjadi tugas pengguna (Tahap 12C-2, D-153): ustadz penyusun mengirim berkas untuk mapel yang ia
 * ampu tanpa perlu akses ke pengelolaan event.
 */
class NaskahSaya extends Page
{
    use AksiNaskah;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentArrowUp;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Akademik;

    protected static ?string $navigationLabel = 'Naskah Soal Saya';

    protected static ?string $title = 'Naskah Soal Saya';

    protected static ?string $slug = 'naskah-saya';

    protected static ?int $navigationSort = 22;

    protected string $view = 'filament.pages.ujian.naskah-saya';

    public static function canAccess(): bool
    {
        return Aksi::bisa('ujian_naskah.susun') && auth()->user()?->pegawai !== null;
    }

    public static function getNavigationBadge(): ?string
    {
        $n = self::jadwal()->filter(fn (UjianTulisJadwal $j): bool => $j->naskah === null || $j->naskah->status->bisaDikirim() && $j->naskah->status->value !== 'dikirim')->count();

        return $n > 0 ? (string) $n : null;
    }

    /** @return Collection<int, UjianTulisJadwal> */
    private static function jadwal(): Collection
    {
        $pegawai = AksesNaskah::pegawaiId(Aksi::actor());

        if ($pegawai === null) {
            return collect();
        }

        $ampu = DB::table('ujian_tulis_jadwal_kelas as jk')->join('mapel_kelas as mk', 'mk.id', '=', 'jk.mapel_kelas_id')->where('mk.pegawai_id', $pegawai)->select('jk.ujian_tulis_jadwal_id');

        return UjianTulisJadwal::query()
            ->where(fn ($q) => $q->whereIn('id', $ampu)->orWhereHas('naskah', fn ($n) => $n->where('pembuat_id', $pegawai)))
            ->whereHas('event', fn ($e) => $e->whereNotIn('status', [StatusEvent::Selesai->value, StatusEvent::Arsip->value]))
            ->with(['mapel', 'event', 'naskah.pembuat.user', 'naskah.penelaah.user'])->orderBy('mulai')->get();
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        return ['jadwal' => self::jadwal()];
    }
}
