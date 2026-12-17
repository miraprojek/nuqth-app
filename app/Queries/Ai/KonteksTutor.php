<?php

namespace App\Queries\Ai;

use App\Enums\StatusPeserta;
use App\Integrations\Ai\KuotaAi;
use App\Models\AiTutorSesi;
use App\Models\Santri;
use App\Models\UjianPeserta;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Data halaman AI Tutor portal (Fase 12, D-131): mapel kelas santri, riwayat sesi miliknya, sisa kuota, status CBT.
 * Semua dibatasi pada santri dari KonteksPortal — tidak pernah lintas santri.
 */
final class KonteksTutor
{
    public function __construct(private readonly KuotaAi $kuota) {}

    /** @return array<int, string> mapel_id => nama (mapel yang diajarkan di kelas santri) */
    public function mapel(Santri $santri): array
    {
        if ($santri->kelas_id === null) {
            return [];
        }

        /** @var array<int, string> $mapel */
        $mapel = DB::table('mapel_kelas as mk')->join('mapel as m', 'm.id', '=', 'mk.mapel_id')
            ->where('mk.kelas_id', $santri->kelas_id)->whereNull('m.deleted_at')
            ->orderBy('m.nama')->distinct()->pluck('m.nama', 'm.id')->all();

        return $mapel;
    }

    /** @return Collection<int, AiTutorSesi> */
    public function riwayat(Santri $santri, int $batas = 8): Collection
    {
        return AiTutorSesi::query()->with('mapel')->where('santri_id', $santri->id)
            ->latest('terakhir_aktif_pada')->latest('id')->limit($batas)->get();
    }

    /** @return array{sisa: int|null, batas: int} */
    public function kuota(int $userId): array
    {
        return ['sisa' => $this->kuota->sisaHarian('tutor', $userId), 'batas' => $this->kuota->batasHarian('tutor')];
    }

    /** Santri sedang mengerjakan ujian CBT: Tutor dinonaktifkan selama ujian berlangsung. */
    public function sedangUjian(Santri $santri): bool
    {
        return UjianPeserta::query()->where('santri_id', $santri->id)->where('status', StatusPeserta::Mengerjakan)
            ->where(fn ($q) => $q->whereNull('batas_pada')->orWhere('batas_pada', '>', now()))->exists();
    }
}
