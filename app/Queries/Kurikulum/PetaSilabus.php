<?php

namespace App\Queries\Kurikulum;

use App\Enums\JalurKurikulum;
use App\Enums\Semester;
use App\Models\Kelas;
use App\Models\Silabus;
use App\Models\SilabusButir;
use App\Models\SilabusPemetaan;
use App\Models\TahunAjaran;
use Illuminate\Database\Eloquent\Collection;

/**
 * Silabus yang berlaku untuk satu tingkat, mapel, dan semester (Tahap 12B, D-140). Kelas biasa & formal memakai
 * silabusnya sendiri; kelas intensif memakai pemetaan (6 Int Sem 1 → Kelas V, Sem 2 → Kelas VI, dst.).
 * Tahun ajaran dicocokkan lewat nama periode.
 *
 * @phpstan-type Sumber array{silabus: Silabus, semester: int|null, label: string, catatan: string|null}
 * @phpstan-type Peta array{silabus: Silabus|null, sumber: list<Sumber>, butir: Collection<int, SilabusButir>}
 */
final class PetaSilabus
{
    /** @return Peta */
    public function untukKelas(Kelas $kelas, int $mapelId, Semester $semester): array
    {
        $ta = (string) TahunAjaran::query()->withoutGlobalScopes()->whereKey($kelas->tahun_ajaran_id)->value('nama');

        return $this->untuk($mapelId, $ta, JalurKurikulum::dariKelas($kelas), $kelas->tingkat, $semester);
    }

    /** @return Peta */
    public function untuk(int $mapelId, string $tahunAjaran, JalurKurikulum $jalur, int $tingkat, Semester $semester): array
    {
        /** @var Silabus|null $sendiri */
        $sendiri = Silabus::query()->withoutGlobalScopes()->where('mapel_id', $mapelId)->where('tahun_ajaran', $tahunAjaran)->where('jalur', $jalur->value)
            ->where('tingkat', '<=', $tingkat)->where('tingkat_akhir', '>=', $tingkat)->orderByDesc('tingkat')->first();
        $sumber = $jalur === JalurKurikulum::Intensif ? $this->pemetaan($mapelId, $tahunAjaran, $tingkat, $semester) : [];

        if ($sumber === [] && $sendiri !== null) {
            $sumber = [['silabus' => $sendiri, 'semester' => $semester->value, 'label' => $sendiri->labelTingkat(), 'catatan' => null]];
        }

        $butir = new Collection;

        foreach ($sumber as $s) {
            $butir = $butir->merge(SilabusButir::query()->where('silabus_id', $s['silabus']->id)
                // Butir tanpa semester (CP satu fase) berlaku di kedua semester.
                ->when($s['semester'] !== null, fn ($q) => $q->where(fn ($w) => $w->where('semester', $s['semester'])->orWhereNull('semester')))
                ->orderBy('semester')->orderBy('urutan')->orderBy('id')->get());
        }

        return ['silabus' => $sendiri, 'sumber' => $sumber, 'butir' => $butir];
    }

    /** @return list<Sumber> */
    private function pemetaan(int $mapelId, string $tahunAjaran, int $tingkat, Semester $semester): array
    {
        $hasil = [];

        foreach (SilabusPemetaan::query()->with(['silabus' => fn ($q) => $q->withoutGlobalScopes()])->where('mapel_id', $mapelId)->where('tahun_ajaran', $tahunAjaran)
            ->where('tingkat', $tingkat)->where('semester', $semester->value)->orderBy('urutan')->orderBy('id')->get() as $p) {
            $hasil[] = [
                'silabus' => $p->silabus,
                'semester' => $p->semester_sumber,
                'label' => $p->silabus->labelTingkat().($p->semester_sumber === null ? ' (seluruh materi)' : ' semester '.Semester::from($p->semester_sumber)->getLabel()),
                'catatan' => $p->catatan,
            ];
        }

        return $hasil;
    }
}
